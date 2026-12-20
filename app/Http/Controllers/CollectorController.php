<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\Payment;
use App\Models\PaymentChannel;
use App\Models\Rental;
use App\Models\Stall;
use App\Models\Vendor;
use App\Notifications\CollectionRecorded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Handles field collections: showing active rentals, confirming received payments, and notifying vendors.
 */
class CollectorController extends Controller
{
    public function notifications(Request $request): View
    {
        return view('Collector.notifications', [
            'notifications' => $request->user()->notifications()->latest()->paginate(15),
        ]);
    }

    /**
     * Confirm cash already submitted by a vendor or record a field collection, then sync the bill inside a transaction.
     */
    public function confirmCollection(Request $request, Vendor $vendor): RedirectResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', 'in:QR Pay,Cash'],
            'amount' => ['nullable', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'numeric', 'min:0.01', 'max:99999999.99'],
        ]);
        $pendingCashSubmission = Payment::where('vendor_id', $vendor->id)
            ->where('payment_method', 'Cash')
            ->where('status', 'Recorded')
            ->whereNotNull('submission_bill_id')
            ->oldest('id')
            ->first();

        if ($pendingCashSubmission && $data['payment_method'] !== 'Cash') {
            throw ValidationException::withMessages([
                'payment_method' => 'Confirm the vendor cash submission using Cash after the payment has been received.',
            ]);
        }
        if ($pendingCashSubmission) {
            $pendingCashSubmission->load('submissionBill');

            if (! $pendingCashSubmission->submissionBill || Bill::cents($pendingCashSubmission->submissionBill->balance) <= 0) {
                throw ValidationException::withMessages([
                    'payment_method' => 'This cash submission no longer belongs to an outstanding bill.',
                ]);
            }
        }

        $rental = Rental::with('stall')->where('vendor_id', $vendor->id)->active()->latest()->first();

        abort_unless($rental !== null, 404);

        $cashSubmission = $data['payment_method'] === 'Cash' ? $pendingCashSubmission : null;
        $bill = $cashSubmission?->submissionBill;

        if (! $bill || Bill::cents($bill->balance) <= 0) {
            $cashSubmission = null;
            $bill = $this->oldestOutstandingBill($vendor);
        }

        if ($bill === null) {
            return redirect()->route('collector.vendor', $vendor)
                ->with('error', 'There is no outstanding bill to collect for this vendor.');
        }

        $payment = DB::transaction(function () use ($data, $request, $bill, $vendor): Payment {
            $lockedBill = Bill::where('vendor_id', $vendor->id)->lockForUpdate()->findOrFail($bill->id);
            $billBalanceCents = Bill::cents($lockedBill->balance);

            if ($billBalanceCents <= 0) {
                abort(422, 'This bill has already been paid.');
            }

            $cashSubmission = $data['payment_method'] === 'Cash'
                ? Payment::where('vendor_id', $vendor->id)
                    ->where('submission_bill_id', $lockedBill->id)
                    ->where('payment_method', 'Cash')
                    ->where('status', 'Recorded')
                    ->oldest('id')
                    ->lockForUpdate()
                    ->first()
                : null;
            $cashTenderedCents = $cashSubmission
                ? Bill::cents((string) ($cashSubmission->amount_received ?? $cashSubmission->amount))
                : $billBalanceCents;
            $maximumCollectibleCents = min(
                $billBalanceCents,
                $cashSubmission ? Bill::cents((string) $cashSubmission->amount) : $billBalanceCents,
                $cashTenderedCents,
            );
            $amountCents = filled($data['amount'] ?? null)
                ? Bill::cents((string) $data['amount'])
                : $maximumCollectibleCents;

            if ($amountCents > $maximumCollectibleCents) {
                throw ValidationException::withMessages([
                    'amount' => 'The collection amount cannot exceed the outstanding balance or the vendor cash submission.',
                ]);
            }

            if ($amountCents <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'The collection amount must be greater than zero.',
                ]);
            }

            if ($cashSubmission) {
                $cashSubmission->update([
                    'bill_id' => $lockedBill->id,
                    'amount' => Bill::decimal($amountCents),
                    'change_amount' => Bill::decimal(max(0, $cashTenderedCents - $amountCents)),
                    'remaining_balance' => Bill::decimal(max(0, $billBalanceCents - $amountCents)),
                    'paid_at' => today(),
                    'status' => 'Paid',
                    'recorded_by' => $request->user()->id,
                    'notes' => 'Cash payment received and confirmed by collector.',
                ]);
                $lockedBill->syncPaidAmount();

                return $cashSubmission;
            }

            $payment = $lockedBill->payments()->create([
                'vendor_id' => $lockedBill->vendor_id,
                'vendor_name' => $lockedBill->vendor_name,
                'amount' => Bill::decimal($amountCents),
                'paid_at' => today(),
                'payment_method' => $data['payment_method'] === 'Cash' ? 'Cash' : 'Bank transfer',
                'notes' => 'Collected by collector via '.$data['payment_method'].'.',
                'status' => 'Paid',
                'recorded_by' => $request->user()->id,
            ]);
            $lockedBill->syncPaidAmount();

            return $payment;
        });

        $payment->load('bill');
        $vendor->notify(new CollectionRecorded($payment, $data['payment_method']));

        return redirect()->route('collector.vendor', $vendor)->with('success', 'Payment confirmed and the vendor was notified.');
    }

    /**
     * Show the collector the vendor's active rental, next outstanding bill, pending cash submission, and recent payments.
     */
    public function vendor(Vendor $vendor): View
    {
        $rental = Rental::with('stall')->where('vendor_id', $vendor->id)->active()->latest()->first();

        abort_unless($rental !== null, 404);

        $cashSubmission = Payment::with('submissionBill')
            ->where('vendor_id', $vendor->id)
            ->where('payment_method', 'Cash')
            ->where('status', 'Recorded')
            ->whereNotNull('submission_bill_id')
            ->oldest('id')
            ->first();
        $bill = $cashSubmission?->submissionBill;

        if (! $bill || Bill::cents($bill->balance) <= 0) {
            $cashSubmission = null;
            $bill = $this->oldestOutstandingBill($vendor);
        }
        $maximumCollectionCents = $bill ? Bill::cents((string) $bill->balance) : 0;
        if ($cashSubmission) {
            $maximumCollectionCents = min(
                $maximumCollectionCents,
                Bill::cents((string) $cashSubmission->amount),
                Bill::cents((string) ($cashSubmission->amount_received ?? $cashSubmission->amount)),
            );
        }

        return view('Collector.vendor', [
            'vendor' => $vendor,
            'rental' => $rental,
            'stall' => $rental->stall,
            'bill' => $bill,
            'cashSubmission' => $cashSubmission,
            'maximumCollectionAmount' => Bill::decimal($maximumCollectionCents),
            'payments' => Payment::where('vendor_id', $vendor->id)
                ->where('status', 'Paid')
                ->latest('paid_at')
                ->limit(3)
                ->get(),
            'paymentChannel' => PaymentChannel::query()
                ->where('is_enabled', true)
                ->whereNotNull('qr_path')
                ->orderByDesc('is_default')
                ->orderBy('provider')
                ->first(),
            'qrReference' => 'ST-'.$vendor->id.'-'.($bill?->id ?? $rental->id),
        ]);
    }

    /**
     * List active rentals and their outstanding bills for the collector's daily work queue.
     */
    public function dashboard(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $today = today();
        $rentals = Rental::with([
            'vendor' => fn ($query) => $query
                ->withCount('bills')
                ->with(['bills' => fn (HasMany $bills) => $bills->outstanding()->orderBy('due_date')->orderBy('id')]),
            'stall',
        ])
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

    /**
     * The bill to collect next. Debts from a vendor's previous stall count, so this matches the roster.
     */
    private function oldestOutstandingBill(Vendor $vendor): ?Bill
    {
        return $vendor->bills()->outstanding()->orderBy('due_date')->orderBy('id')->first();
    }
}
