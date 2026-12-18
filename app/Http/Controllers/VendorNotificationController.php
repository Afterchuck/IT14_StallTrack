<?php

namespace App\Http\Controllers;

use App\Models\Vendor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * Shows vendor-owned notifications and routes each one to its related bill, payment, or support thread.
 */
class VendorNotificationController extends Controller
{
    public function index(Request $request): View
    {
        $vendor = Vendor::forUser($request->user());

        return view('vendor.notifications', [
            'notifications' => $vendor
                ? $vendor->notifications()->paginate(15)
                : new LengthAwarePaginator([], 0, 15),
        ]);
    }

    /**
     * Resolve notification targets through the authenticated vendor's relationships before marking them read.
     */
    public function read(Request $request, string $notification): RedirectResponse
    {
        $vendor = Vendor::forUser($request->user());
        abort_unless($vendor, 404);
        $notice = $vendor->notifications()->findOrFail($notification);

        if (isset($notice->data['support_request_id'])) {
            $vendor->supportRequests()->findOrFail($notice->data['support_request_id']);
            $notice->markAsRead();

            return redirect()->route('vendor.support');
        }

        if (($notice->data['kind'] ?? null) === 'e_wallet_payment_verified') {
            $vendor->payments()->findOrFail($notice->data['payment_id']);
            $notice->markAsRead();

            return redirect()->route('vendor.payments');
        }

        if (($notice->data['kind'] ?? null) === 'e_wallet_payment_submitted') {
            $vendor->payments()->findOrFail($notice->data['payment_id']);
            $notice->markAsRead();

            return redirect()->route('vendor.payment.submitted', $notice->data['payment_id']);
        }

        if (($notice->data['kind'] ?? null) === 'e_wallet_payment_rejected') {
            $vendor->payments()->findOrFail($notice->data['payment_id']);
            $notice->markAsRead();

            return redirect()->route('vendor.payments');
        }

        $bill = $vendor->bills()->findOrFail($notice->data['bill_id']);
        $notice->markAsRead();

        return redirect()->route('vendor.bills.show', $bill);
    }

    public function showBill(Request $request, int $bill): View
    {
        $vendor = Vendor::forUser($request->user());
        abort_unless($vendor, 404);

        $bill = $vendor->bills()->with('payments')->findOrFail($bill);

        return view('vendor.bill', [
            'bill' => $bill,
            'transactions' => $bill->transactions()->get(),
        ]);
    }
}
