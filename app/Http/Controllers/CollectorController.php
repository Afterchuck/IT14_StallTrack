<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\Stall;
use App\Models\Vendor;
use App\Notifications\CollectionRecorded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CollectorController extends Controller
{
    public function notifications(Request $request): View
    {
        return view('Collector.notifications', [
            'notifications' => $request->user()->notifications()->latest()->paginate(15),
        ]);
    }

    public function confirmCollection(Request $request, Vendor $vendor): RedirectResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', 'in:QR Pay,Cash'],
        ]);
        $rental = Rental::with('stall')->where('vendor_id', $vendor->id)->active()->latest()->first();

        abort_unless($rental !== null, 404);

        $bill = $rental->bills()->outstanding()->orderBy('due_date')->first();

        if ($bill === null) {
            return redirect()->route('collector.vendor', $vendor)
                ->with('error', 'There is no outstanding bill to collect for this vendor.');
        }

        $payment = DB::transaction(function () use ($data, $request, $bill): Payment {
            $lockedBill = Bill::lockForUpdate()->findOrFail($bill->id);
            $amount = (string) $lockedBill->balance;

            if (Bill::cents($amount) <= 0) {
                abort(422, 'This bill has already been paid.');
            }

            $lockedBill->update(['paid_amount' => $lockedBill->amount]);

            return $lockedBill->payments()->create([
                'vendor_id' => $lockedBill->vendor_id,
                'vendor_name' => $lockedBill->vendor_name,
                'amount' => $amount,
                'paid_at' => today(),
                'payment_method' => $data['payment_method'] === 'Cash' ? 'Cash' : 'Bank transfer',
                'notes' => 'Collected by collector via '.$data['payment_method'].'.',
                'status' => 'Paid',
                'recorded_by' => $request->user()->id,
            ]);
        });

        $payment->load('bill');
        $vendor->notify(new CollectionRecorded($payment, $data['payment_method']));

        return redirect()->route('collector.vendor', $vendor)->with('success', 'Payment confirmed and the vendor was notified.');
    }

    public function vendor(Vendor $vendor): View
    {
        $rental = Rental::with([
            'stall',
            'bills' => fn (HasMany $query) => $query->outstanding()->orderBy('due_date'),
        ])->where('vendor_id', $vendor->id)->active()->latest()->first();

        abort_unless($rental !== null, 404);

        $bill = $rental->bills->first();

        return view('Collector.vendor', [
            'vendor' => $vendor,
            'rental' => $rental,
            'stall' => $rental->stall,
            'bill' => $bill,
            'payments' => Payment::where('vendor_id', $vendor->id)
                ->where('status', 'Paid')
                ->latest('paid_at')
                ->limit(3)
                ->get(),
            'qrReference' => 'ST-'.$vendor->id.'-'.($bill?->id ?? $rental->id),
        ]);
    }

    public function dashboard(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $today = today();
        $rentals = Rental::with(['vendor', 'stall', 'bills' => fn (HasMany $query) => $query->outstanding()->orderBy('due_date')])
            ->active()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereHas('vendor', fn (Builder $vendors) => $vendors->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%"))
                        ->orWhereHas('stall', fn (Builder $stalls) => $stalls->where('stall_number', 'like', "%{$search}%"));
                });
            })
            ->orderBy('stall_id')
            ->get();

        $todayPayments = Payment::whereDate('paid_at', $today)->where('status', 'Paid');
        $cashMethods = ['Cash', 'Cash (Handover)', 'Cash (Hand-over)'];
        $cashToday = (clone $todayPayments)->whereIn('payment_method', $cashMethods)->sum('amount');
        $digitalToday = (clone $todayPayments)->whereNotIn('payment_method', $cashMethods)->sum('amount');

        return view('Collector.dashboard', [
            'rentals' => $rentals,
            'totalVendors' => Vendor::where('approval_status', 'Approved')->count(),
            'totalStalls' => Stall::count(),
            'cashToday' => $cashToday,
            'digitalToday' => $digitalToday,
            'collectedToday' => $cashToday + $digitalToday,
            'expectedToday' => Bill::outstanding()->whereDate('due_date', $today)->sum('amount'),
            'unreadNotificationCount' => $request->user()->unreadNotifications()->count(),
            'notifications' => $request->user()->notifications()->latest()->limit(5)->get(),
        ]);
    }
}
