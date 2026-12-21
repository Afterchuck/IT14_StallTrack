<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Bill;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vendor;
use App\Notifications\RentalBillSent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Previews contract billing periods and sends non-duplicate bills or reminders to vendors and collectors.
 */
class RentalBillingController extends Controller
{
    /**
     * List active rentals with the bill, if any, that overlaps the selected billing period.
     */
    public function index(Request $request): View
    {
        // Check the optional filters.
        $request->validate([
            'billing_date' => ['nullable', 'date_format:Y-m-d'],
            'vendor_id' => ['nullable', 'integer', 'exists:vendors,id'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        // Bill for today unless another date was chosen.
        $date = $request->input('billing_date') ?: today()->toDateString();
        // Active contracts running on that date, 15 per page.
        $rentals = Rental::active()->with(['vendor', 'stall'])
            ->search($request->input('search'))
            ->whereDate('start_date', '<=', $date)
            ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $date))
            ->when($request->filled('vendor_id'), fn ($query) => $query->where('vendor_id', $request->integer('vendor_id')))
            ->orderBy('vendor_id')->orderBy('stall_id')->paginate(15)->withQueryString();
        // Bills already issued to these vendors, to spot duplicates.
        $existingBills = Bill::whereIn('vendor_id', $rentals->pluck('vendor_id'))->get();
        // For each contract, work out its billing period, any existing bill and the next date that can be billed.
        $rows = $rentals->getCollection()->map(function (Rental $rental) use ($date, $existingBills): array {
            try {
                $period = $rental->billingPeriod($date);
                $bill = $existingBills->first(fn (Bill $bill): bool => $this->billOverlapsPeriod($bill, $rental, $period['start']->toDateString(), $period['end']->toDateString()));
                $nextBillingDate = null;

                if ($bill && ($rental->end_date === null || $period['end']->lt($rental->end_date))) {
                    $candidateDate = $period['end']->addDay();
                    $nextPeriod = $rental->billingPeriod($candidateDate->toDateString());
                    $nextBillExists = $existingBills->contains(fn (Bill $existingBill): bool => $this->billOverlapsPeriod(
                        $existingBill,
                        $rental,
                        $nextPeriod['start']->toDateString(),
                        $nextPeriod['end']->toDateString()
                    ));

                    if (! $nextPeriod['partial'] && ! $nextBillExists) {
                        $nextBillingDate = $candidateDate->toDateString();
                    }
                }

                return compact('rental', 'period', 'bill', 'nextBillingDate') + ['error' => null];
            } catch (ValidationException $exception) {
                return ['rental' => $rental, 'period' => null, 'bill' => null, 'nextBillingDate' => null, 'error' => $exception->getMessage()];
            }
        });

        // Show the rental billing page.
        return view('admin.payments.rentals', [
            'rentals' => $rentals, 'rows' => $rows, 'billingDate' => $date,
            'vendors' => Vendor::orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name']),
        ]);
    }

    /**
     * Calculate a period and show any overlapping bill before staff confirms that a new bill should be sent.
     */
    public function preview(Request $request, Rental $rental): View
    {
        // A billing date is required, and only active contracts can be billed.
        $data = $request->validate(['billing_date' => ['required', 'date_format:Y-m-d']]);
        $this->assertActive($rental);
        $rental->load(['vendor', 'stall']);
        // Work out the period, any existing bill and earlier unpaid amounts.
        $period = $rental->billingPeriod($data['billing_date']);
        $existingBill = $this->overlappingBill($rental, $period['start']->toDateString(), $period['end']->toDateString());
        $arrears = $rental->vendor->bills()->outstanding()->where('period_end', '<', $period['start'])->get()
            ->sum(fn (Bill $bill): int => Bill::cents($bill->balance));

        // Show the preview before anything is sent.
        return view('admin.payments.preview', [
            'rental' => $rental, 'period' => $period, 'billingDate' => $data['billing_date'],
            'existingBill' => $existingBill, 'arrears' => Bill::decimal($arrears),
            'reviewToken' => $this->reviewToken($rental),
        ]);
    }

    /**
     * Recheck the preview against the locked contract, then create one bill and notify the vendor and collectors.
     */
    public function send(Request $request, Rental $rental): RedirectResponse
    {
        // Require the date, the due-day offset, the preview token and the confirmation tick.
        $data = $request->validate([
            'billing_date' => ['required', 'date_format:Y-m-d'],
            'due_days' => ['required', 'integer', 'min:0', 'max:365'],
            'review_token' => ['required', 'string'],
            'confirmed' => ['accepted'],
        ]);
        // Lock the vendor and contract so two admins cannot send the same bill at once.
        $bill = DB::transaction(function () use ($request, $rental, $data): Bill {
            $vendor = Vendor::lockForUpdate()->findOrFail($rental->vendor_id);
            $locked = Rental::with('stall')->lockForUpdate()->findOrFail($rental->id);
            $this->assertActive($locked);
            // Refuse if the contract changed after the preview was opened.
            if ($locked->vendor_id !== $vendor->id || ! hash_equals($this->reviewToken($locked), $data['review_token'])) {
                throw ValidationException::withMessages(['review_token' => 'The contract changed. Open a fresh preview before sending.']);
            }
            // Refuse duplicate, shortened final or zero-amount periods.
            $period = $locked->billingPeriod($data['billing_date']);
            if ($this->overlappingBill($locked, $period['start']->toDateString(), $period['end']->toDateString())) {
                throw ValidationException::withMessages(['billing_date' => 'A bill already covers this rental period. View it or send a reminder instead.']);
            }
            if ($period['partial']) {
                throw ValidationException::withMessages(['billing_date' => 'This is a shortened final period. Agree the amount and use a manual exception bill; no proration is assumed.']);
            }
            if (Bill::cents($locked->rent_amount) <= 0) {
                throw ValidationException::withMessages(['billing_date' => 'Set a positive rent amount on the contract before sending.']);
            }
            // Create the bill with the contract's rent amount.
            $bill = Bill::create([
                'vendor_id' => $vendor->id, 'rental_id' => $locked->id,
                'vendor_name' => $vendor->name, 'stall_number' => $locked->stall->stall_number,
                'contract_number' => $locked->contract_number,
                'period_start' => $period['start'], 'period_end' => $period['end'],
                'due_date' => $period['start']->addDays((int) $data['due_days']),
                'amount' => $locked->rent_amount, 'paid_amount' => '0.00',
                'created_by' => $request->user()->id, 'sent_at' => now(),
            ]);
            // Remember the due-day offset, notify the vendor and every collector, and log the action.
            $locked->billing_due_days = (int) $data['due_days'];
            $locked->save();
            $vendor->notify(new RentalBillSent($bill));
            foreach (User::where('role', 'collector')->lazyById() as $collector) {
                $collector->notify(new RentalBillSent($bill));
            }
            $this->audit($request, $bill, 'bill_sent');

            return $bill;
        });

        // Open the new bill.
        return redirect()->route('bills.show', $bill)->with('success', 'Bill sent to the vendor portal. No payment has been recorded.');
    }

    /**
     * Send the initial bill notice or a reminder without changing the bill amount or balance.
     */
    public function notify(Request $request, Bill $bill): RedirectResponse
    {
        // The admin must tick the confirmation box.
        $request->validate(['confirmed' => ['accepted']]);
        // Lock the bill while the notice is sent.
        DB::transaction(function () use ($request, $bill): void {
            $locked = Bill::with('vendor')->lockForUpdate()->findOrFail($bill->id);
            // No reminder for a bill that is already paid.
            if (Bill::cents($locked->balance) <= 0) {
                throw ValidationException::withMessages(['bill' => 'This bill is fully paid. No reminder is needed.']);
            }
            // At most one notice per bill every 24 hours.
            $lastDelivery = $locked->last_reminded_at ?? $locked->sent_at;
            if ($lastDelivery?->gt(now()->subDay())) {
                throw ValidationException::withMessages(['bill' => 'Wait 24 hours between notifications for the same bill.']);
            }
            // First notice or reminder, sent to the vendor and every collector, then logged.
            $reminder = $locked->sent_at !== null;
            $locked->vendor->notify(new RentalBillSent($locked, $reminder));
            foreach (User::where('role', 'collector')->lazyById() as $collector) {
                $collector->notify(new RentalBillSent($locked, $reminder));
            }
            $locked->update($reminder ? ['last_reminded_at' => now()] : ['sent_at' => now()]);
            $this->audit($request, $locked, $reminder ? 'bill_reminder_sent' : 'bill_sent');
        });

        // Back to the bill; the amount and balance are not changed.
        return back()->with('success', 'Notification sent to the vendor portal. The bill and its balance are unchanged.');
    }

    /**
     * Stop unless the contract is active.
     */
    private function assertActive(Rental $rental): void
    {
        if ($rental->status !== 'Active') {
            throw ValidationException::withMessages(['billing_date' => 'Only active rental contracts can be billed here.']);
        }
    }

    /**
     * The existing bill, if any, that already covers this period.
     */
    private function overlappingBill(Rental $rental, string $start, string $end): ?Bill
    {
        return Bill::overlappingPeriod($rental->vendor_id, $rental->id, $rental->stall?->stall_number, $start, $end)->first();
    }

    /**
     * Whether a bill already covers this contract's period (same contract, same stall, or an old bill with no contract).
     */
    private function billOverlapsPeriod(Bill $bill, Rental $rental, string $start, string $end): bool
    {
        return ($bill->rental_id === $rental->id || ($bill->rental_id === null && $bill->contract_number === null)
            || ($rental->stall?->stall_number !== null && $bill->stall_number === $rental->stall->stall_number))
            && $bill->vendor_id === $rental->vendor_id
            && $bill->period_start->lte($end)
            && $bill->period_end->gte($start);
    }

    /**
     * Fingerprint of the contract terms, used to detect changes between preview and send.
     */
    private function reviewToken(Rental $rental): string
    {
        return hash_hmac('sha256', json_encode([
            $rental->id, $rental->vendor_id, $rental->stall_id, $rental->contract_number,
            $rental->start_date->toDateString(), $rental->end_date?->toDateString(),
            $rental->rent_amount, $rental->billing_cycle, $rental->status,
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }

    /**
     * Save an audit log entry for a sent bill or reminder.
     */
    private function audit(Request $request, Bill $bill, string $action): void
    {
        ActivityLog::create([
            'user_id' => $request->user()->id, 'action' => $action,
            'subject_type' => Bill::class, 'subject_id' => $bill->id,
            'description' => ($action === 'bill_sent' ? 'Sent bill #' : 'Sent reminder for bill #').$bill->id,
            'metadata' => ['rental_id' => $bill->rental_id, 'balance' => $bill->balance],
        ]);
    }
}
