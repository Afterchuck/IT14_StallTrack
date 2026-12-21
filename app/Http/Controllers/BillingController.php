<?php

namespace App\Http\Controllers;

use App\CollectionChart;
use App\Models\ActivityLog;
use App\Models\Bill;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\Vendor;
use App\Notifications\CollectionRecorded;
use App\Notifications\EWalletPaymentRejected;
use App\Notifications\EWalletPaymentVerified;
use App\Notifications\PaymentReversed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Coordinates bill creation and the staff review, recording, allocation, and reversal of payments.
 */
class BillingController extends Controller
{
    /**
     * Prepare the admin collections view. Bill filters, receipt filters, and chart date filters intentionally apply to separate queries.
     */
    public function index(Request $request, CollectionChart $charts): View
    {
        $this->validateCollectionFilters($request);
        // Bills that match the page's filters.
        $query = $this->filteredBills($request);
        // Payments filtered by vendor, search text and payment method, for the chart and receipt list.
        $payments = Payment::query();
        if ($request->filled('vendor_id')) {
            $payments->where('vendor_id', $request->integer('vendor_id'));
        }
        if ($request->filled('q')) {
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($request->input('q'))).'%';
            $payments->where(fn ($receipts) => $receipts->whereRaw("vendor_name LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("receipt_number LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("reference_number LIKE ? ESCAPE '!'", [$term])
                ->orWhereHas('vendor', fn ($vendors) => $vendors->whereRaw("first_name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("last_name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("email LIKE ? ESCAPE '!'", [$term]))
                ->orWhereHas('bill', fn ($bills) => $bills->whereRaw("stall_number LIKE ? ESCAPE '!'", [$term])->orWhereRaw("contract_number LIKE ? ESCAPE '!'", [$term])));
        }
        if ($request->filled('method')) {
            $request->input('method') === 'Unspecified'
                ? $payments->whereNull('payment_method')
                : $payments->where('payment_method', $request->input('method'));
        }
        // Chart data plus the receipts list for the same dates, with optional status and linked/unassigned filters.
        $chart = $charts->build($payments, $request->input('group') ?: 'daily', $request->input('from'), $request->input('to'));
        $receipts = (clone $payments)->whereDate('paid_at', '>=', $chart['from'])->whereDate('paid_at', '<=', $chart['to'])
            ->when($request->filled('receipt_status'), fn ($receipts) => $receipts->where('status', $request->input('receipt_status')))
            ->when($request->input('assignment') === 'linked', fn ($receipts) => $receipts->whereNotNull('bill_id'))
            ->when($request->input('assignment') === 'unassigned', fn ($receipts) => $receipts->whereNull('bill_id'));
        // Totals of the filtered bills, without sorting.
        $summaryQuery = (clone $query)->reorder();

        // Payments waiting for admin action: pending e-wallet plus cash requests not yet collected.
        $pendingReviewCount = Payment::where('payment_method', '!=', 'Cash')
            ->where('status', Payment::STATUS_PENDING_VERIFICATION)
            ->count()
            + Payment::where('payment_method', 'Cash')
                ->where('status', 'Recorded')
                ->whereNotNull('submission_bill_id')
                ->count();

        // Show the Collections page.
        return view('admin.payments.index', [
            'bills' => $query->paginate(10)->withQueryString(),
            'vendors' => Vendor::orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'stall_number', 'monthly_rent', 'billing_cycle']),
            'rentals' => Rental::with(['vendor', 'stall'])->orderBy('vendor_id')->get(),
            'balanceTotal' => (clone $summaryQuery)->sum('amount') - (clone $summaryQuery)->sum('paid_amount'),
            'paidTotal' => (clone $payments)->where('status', 'Paid')->whereNull('reversed_at')->sum('amount'),
            'chart' => $chart,
            'receipts' => $receipts->with(['bill', 'submissionBill'])->latest('paid_at')->latest('id')
                ->paginate(10, ['*'], 'receipts_page')->withQueryString(),
            'pendingReviewCount' => $pendingReviewCount,
            'cycle' => $this->cycleSummary(),
        ]);
    }

    /**
     * Download every bill matching the current bill filters, not only the visible page, as a CSV file.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->validateCollectionFilters($request);
        // Same bills as the page, but all of them, not just one page.
        $bills = $this->filteredBills($request);

        return response()->streamDownload(function () use ($bills): void {
            // Write the CSV straight to the browser, with a BOM so Excel reads accents correctly.
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['Vendor', 'Stall', 'Contract', 'Period start', 'Period end', 'Due date', 'Amount', 'Paid', 'Balance', 'Status']);

            // One row per bill.
            foreach ($bills->cursor() as $bill) {
                fputcsv($stream, [
                    $this->csvText($bill->vendor_name),
                    $this->csvText($bill->stall_number),
                    $this->csvText($bill->contract_number),
                    $bill->period_start->toDateString(),
                    $bill->period_end->toDateString(),
                    $bill->due_date->toDateString(),
                    $bill->amount,
                    $bill->paid_amount,
                    $bill->balance,
                    $bill->status.($bill->is_overdue ? ' (Overdue)' : ''),
                ]);
            }

            fclose($stream);
        }, 'stalltrack-bills-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Check the Collections page filters; the due-date range must run forwards.
     */
    private function validateCollectionFilters(Request $request): void
    {
        $request->validate([
            'status' => ['nullable', 'in:Outstanding,Unpaid,Partially paid,Fully paid,Overdue'],
            'vendor_id' => ['nullable', 'integer', 'exists:vendors,id'],
            'q' => ['nullable', 'string', 'max:100'],
            'group' => ['nullable', 'in:daily,weekly,monthly,yearly'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'due_from' => ['nullable', 'date_format:Y-m-d'],
            'due_to' => ['nullable', 'date_format:Y-m-d'],
            'method' => ['nullable', 'in:Cash,E-Wallet,Bank transfer,Unspecified'],
            'receipt_status' => ['nullable', 'in:Paid,Recorded,Pending Verification,Rejected,Reversed'],
            'assignment' => ['nullable', 'in:linked,unassigned'],
            'sort' => ['nullable', 'in:due_asc,due_desc,newest,amount_desc'],
        ]);
        if ($request->filled('due_from') && $request->filled('due_to') && $request->input('due_from') > $request->input('due_to')) {
            throw ValidationException::withMessages(['due_to' => 'The due-date end must be on or after its start.']);
        }
    }

    /**
     * Bills matching the vendor, search, due-date and status filters, in the selected order.
     *
     * @return Builder<Bill>
     */
    private function filteredBills(Request $request): Builder
    {
        // Start from all bills with their vendors.
        $query = Bill::query()->with('vendor');
        if ($request->filled('vendor_id')) {
            $query->where('vendor_id', $request->integer('vendor_id'));
        }
        // Search by vendor, stall, contract, email or receipt number, matching the text literally.
        if ($request->filled('q')) {
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($request->input('q'))).'%';
            $query->where(fn ($bills) => $bills->whereRaw("vendor_name LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("stall_number LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("contract_number LIKE ? ESCAPE '!'", [$term])
                ->orWhereHas('vendor', fn ($vendors) => $vendors->whereRaw("first_name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("last_name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("email LIKE ? ESCAPE '!'", [$term]))
                ->orWhereHas('payments', fn ($receipts) => $receipts->whereRaw("receipt_number LIKE ? ESCAPE '!'", [$term])));
        }
        $query->when($request->filled('due_from'), fn ($bills) => $bills->whereDate('due_date', '>=', $request->input('due_from')))
            ->when($request->filled('due_to'), fn ($bills) => $bills->whereDate('due_date', '<=', $request->input('due_to')));
        switch ($request->input('status', 'Outstanding')) {
            case 'Outstanding':
                $query->outstanding();
                break;
            case 'Unpaid':
                $query->where('paid_amount', 0);
                break;
            case 'Partially paid':
                $query->outstanding()->where('paid_amount', '>', 0);
                break;
            case 'Fully paid':
                $query->whereColumn('paid_amount', 'amount');
                break;
            case 'Overdue':
                $query->outstanding()->whereDate('due_date', '<', today());
                break;
        }
        [$column, $direction] = match ($request->input('sort') ?: 'due_asc') {
            'due_asc' => ['due_date', 'asc'],
            'due_desc' => ['due_date', 'desc'],
            'newest' => ['id', 'desc'],
            'amount_desc' => ['amount', 'desc'],
        };
        $query->orderBy($column, $direction)->orderBy('id');

        return $query;
    }

    /**
     * Market-wide totals for bills whose period started this month, plus every overdue balance. Page filters do not apply.
     *
     * @return array{month: string, billed: string, billCount: int, cash: string, digital: string, overdue: string, overdueVendors: int}
     */
    private function cycleSummary(): array
    {
        // Bills whose billing period starts this month.
        $cycleBills = Bill::query()
            ->whereDate('period_start', '>=', today()->startOfMonth())
            ->whereDate('period_start', '<=', today()->endOfMonth());
        // Total of confirmed payments on this month's bills for the given payment methods.
        $collected = fn (array $methods): int => Bill::cents((string) Payment::query()
            ->whereIn('bill_id', (clone $cycleBills)->select('id'))
            ->where('status', Payment::STATUS_APPROVED)
            ->whereIn('payment_method', $methods)
            ->sum('amount'));
        $billed = Bill::cents((string) (clone $cycleBills)->sum('amount'));
        $cash = $collected(['Cash']);
        $digital = $collected(['Bank transfer', 'E-Wallet', 'Maya']);
        // Unpaid bills whose due date has passed, in any month.
        $overdueBills = Bill::query()->outstanding()->whereDate('due_date', '<', today())->get(['vendor_id', 'amount', 'paid_amount']);

        // Figures shown on the four Collections cards.
        return [
            'month' => today()->format('M'),
            'billed' => Bill::decimal($billed),
            'billCount' => (clone $cycleBills)->count(),
            'cash' => Bill::decimal($cash),
            'digital' => Bill::decimal($digital),
            'overdue' => Bill::decimal($overdueBills->sum(fn (Bill $bill): int => Bill::cents($bill->balance))),
            'overdueVendors' => $overdueBills->unique('vendor_id')->count(),
        ];
    }

    /**
     * Keep spreadsheet programs from running text that begins like a formula.
     */
    private function csvText(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^\s*[=+\-@]|^[\t\r\n]/', $value) === 1 ? "'".$value : $value;
    }

    /**
     * Show the staff review queue; cash submissions and e-wallet submissions use different pending statuses.
     */
    public function verifications(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'method' => ['nullable', 'in:e-wallet,cash'],
            'status' => ['nullable', 'in:pending,approved,rejected'],
        ]);
        // Which list to show: e-wallet or cash, and pending, approved or rejected.
        $methodFilter = $filters['method'] ?? 'e-wallet';
        $isCash = $methodFilter === 'cash';
        $statusFilter = $filters['status'] ?? 'pending';
        $pendingStatus = $isCash ? 'Recorded' : Payment::STATUS_PENDING_VERIFICATION;
        $storedStatus = [
            'pending' => $pendingStatus,
            'approved' => Payment::STATUS_APPROVED,
            'rejected' => Payment::STATUS_REJECTED,
        ][$statusFilter];

        // E-wallet submissions and cash requests are looked up differently.
        $eWalletSubmissions = fn (): Builder => Payment::query()
            ->where('payment_method', '!=', 'Cash')
            ->where(fn (Builder $submissions) => $submissions->where('status', Payment::STATUS_PENDING_VERIFICATION)
                ->orWhereNotNull('reviewed_at')
                ->orWhereNotNull('account_name')
                ->orWhereNotNull('reference_number'));
        $cashSubmissions = fn (): Builder => Payment::query()
            ->where('payment_method', 'Cash')
            ->whereNotNull('submission_bill_id');
        $submissions = $isCash ? $cashSubmissions : $eWalletSubmissions;

        // The selected list, newest first.
        $payments = $submissions()
            ->with(['vendor', 'submissionBill', 'bill', 'reviewer', 'recorder'])
            ->where('status', $storedStatus)
            ->when($filters['q'] ?? null, function (Builder $payments, string $search): void {
                $payments->where(function (Builder $query) use ($search): void {
                    $query->where('vendor_name', 'like', '%'.$search.'%')
                        ->orWhere('account_name', 'like', '%'.$search.'%')
                        ->orWhere('reference_number', 'like', '%'.$search.'%')
                        ->orWhere('stalltrack_reference', 'like', '%'.$search.'%')
                        ->orWhere('receipt_number', 'like', '%'.$search.'%');
                });
            })
            ->when($statusFilter === 'pending', fn (Builder $payments) => $payments->oldest('created_at')->oldest('id'))
            ->when($statusFilter !== 'pending', fn (Builder $payments) => $payments->latest('confirmed_at')->latest('reviewed_at')->latest('id'))
            ->paginate(12)
            ->withQueryString();

        // Number of submissions in each status, for the filter tabs.
        $countByStatus = fn (Builder $query): Collection => $query
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $statusCounts = $countByStatus($submissions());
        $pendingCounts = [
            'e-wallet' => $countByStatus($eWalletSubmissions())[Payment::STATUS_PENDING_VERIFICATION] ?? 0,
            'cash' => $countByStatus($cashSubmissions())['Recorded'] ?? 0,
        ];

        // Show the review page.
        return view('admin.payments.verifications', compact('payments', 'methodFilter', 'statusFilter', 'statusCounts', 'pendingCounts', 'pendingStatus'));
    }

    /**
     * Confirm that a vendor's cash payment request was actually received, apply it to its bill and issue the official receipt.
     */
    public function confirmCash(Request $request, Payment $payment): RedirectResponse
    {
        $request->validate([
            'confirmed' => ['accepted'],
        ], [
            'confirmed.accepted' => 'Confirm that the cash was actually received before recording it.',
        ]);

        // Lock the payment so it is not confirmed twice at the same time.
        $payment = DB::transaction(function () use ($request, $payment): Payment {
            $lockedPayment = Payment::lockForUpdate()->findOrFail($payment->id);

            // Only cash requests still waiting for collection can be confirmed.
            if ($lockedPayment->payment_method !== 'Cash' || $lockedPayment->status !== 'Recorded' || ! $lockedPayment->submission_bill_id) {
                throw ValidationException::withMessages(['payment' => 'Only cash payment requests that are still awaiting collection can be confirmed here.']);
            }

            // Lock the bill and make sure the amount fits its balance.
            $bill = Bill::where('vendor_id', $lockedPayment->vendor_id)->lockForUpdate()->findOrFail($lockedPayment->submission_bill_id);
            $this->assertAmountFitsBalance($bill, $lockedPayment->amount);

            // Mark the payment paid and apply it to the bill.
            $lockedPayment->update([
                'status' => Payment::STATUS_APPROVED,
                'bill_id' => $bill->id,
                'paid_at' => today(),
                'recorded_by' => $request->user()->id,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'notes' => 'Cash payment received and confirmed by Market Administration.',
            ]);
            // Recalculate the bill's paid amount and log the action.
            $bill->syncPaidAmount();
            $this->audit($request, $bill, 'cash_payment_confirmed', 'Confirmed cash payment '.$lockedPayment->receipt_number.' for bill #'.$bill->id, $lockedPayment);

            return $lockedPayment;
        });

        $payment->load(['bill', 'vendor']);
        // Tell the vendor the cash was received.
        $payment->vendor?->notify(new CollectionRecorded($payment, 'Cash'));

        return redirect()->route('payments.verifications', ['method' => 'cash'])
            ->with('success', 'Cash payment confirmed. Official receipt '.$payment->receipt_number.' was issued and the vendor was notified.');
    }

    /**
     * Approve an e-wallet submission after its transaction reference is checked, then apply it to its selected bill.
     */
    public function verify(Request $request, Payment $payment): RedirectResponse
    {
        $request->validate([
            'confirmed' => ['accepted'],
        ], [
            'confirmed.accepted' => 'Confirm that you checked the e-wallet account for this payment before approving.',
        ]);

        $appliedToBill = false;

        // Lock the payment while it is approved.
        DB::transaction(function () use ($request, $payment, &$appliedToBill): void {
            $lockedPayment = Payment::lockForUpdate()->findOrFail($payment->id);

            // Only pending e-wallet submissions with a reference can be approved, and the reference must not already be approved elsewhere.
            if ($lockedPayment->status !== Payment::STATUS_PENDING_VERIFICATION || $lockedPayment->payment_method === 'Cash') {
                throw ValidationException::withMessages(['payment' => 'Only pending e-wallet submissions can be verified here.']);
            }

            if (blank($lockedPayment->reference_number)) {
                throw ValidationException::withMessages(['payment' => 'This payment has no transaction reference number yet. Wait for the vendor to upload their receipt and reference number before approving.']);
            }

            if (Payment::eWalletReferenceIsTaken($lockedPayment->reference_number, $lockedPayment->id, approvedOnly: true)) {
                throw ValidationException::withMessages(['payment' => 'Reference '.$lockedPayment->reference_number.' already belongs to an approved payment. Reject this duplicate submission instead.']);
            }

            // Apply it to the bill the vendor chose, if the amount still fits.
            $bill = null;
            if ($lockedPayment->submission_bill_id) {
                $bill = Bill::where('vendor_id', $lockedPayment->vendor_id)
                    ->lockForUpdate()
                    ->findOrFail($lockedPayment->submission_bill_id);
                $this->assertAmountFitsBalance($bill, $lockedPayment->amount);
                $appliedToBill = true;
            }

            // Mark it approved and record who approved it.
            $lockedPayment->update([
                'status' => Payment::STATUS_APPROVED,
                'bill_id' => $bill?->id,
                'recorded_by' => $request->user()->id,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
            // Update the bill's balance and tell the vendor.
            $bill?->syncPaidAmount();
            $lockedPayment->load('vendor');
            $lockedPayment->vendor?->notify(new EWalletPaymentVerified($lockedPayment));

            // Log the approval.
            if ($bill) {
                $this->audit($request, $bill, 'e_wallet_payment_verified', 'Verified and applied e-wallet submission #'.$lockedPayment->id.' to bill #'.$bill->id, $lockedPayment);
            } else {
                ActivityLog::create([
                    'user_id' => $request->user()->id,
                    'action' => 'e_wallet_payment_verified',
                    'subject_type' => Payment::class,
                    'subject_id' => $lockedPayment->id,
                    'description' => 'Verified e-wallet submission #'.$lockedPayment->id.'.',
                    'metadata' => ['payment_id' => $lockedPayment->id],
                ]);
            }
        });

        return redirect()->route('payments.verifications')->with('success', $appliedToBill
            ? 'E-wallet submission verified. Its amount has been applied to the selected bill.'
            : 'E-wallet submission verified.');
    }

    /**
     * Reject a pending e-wallet submission or an uncollected cash request without changing the bill balance, and notify the vendor with the reason.
     */
    public function reject(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ]);

        // Lock the payment while it is rejected.
        $isCash = DB::transaction(function () use ($data, $payment, $request): bool {
            $lockedPayment = Payment::lockForUpdate()->findOrFail($payment->id);
            $isCash = $lockedPayment->payment_method === 'Cash';
            // Only payments still waiting for review can be rejected.
            $isPending = $isCash
                ? $lockedPayment->status === 'Recorded' && $lockedPayment->submission_bill_id !== null
                : $lockedPayment->status === Payment::STATUS_PENDING_VERIFICATION;

            if (! $isPending) {
                throw ValidationException::withMessages(['payment' => 'Only vendor payments that are still awaiting review can be rejected here.']);
            }

            $submission = $isCash ? 'cash payment request' : 'e-wallet submission';

            // Mark it rejected with the reason; the bill balance is not touched.
            $lockedPayment->update([
                'status' => Payment::STATUS_REJECTED,
                'recorded_by' => $request->user()->id,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => $data['rejection_reason'],
                'notes' => 'Rejected '.$submission.': '.$data['rejection_reason'],
            ]);
            // Tell the vendor why, and log it.
            $lockedPayment->load('vendor');
            $lockedPayment->vendor?->notify(new EWalletPaymentRejected($lockedPayment, $data['rejection_reason']));

            ActivityLog::create([
                'user_id' => $request->user()->id,
                'action' => $isCash ? 'cash_payment_rejected' : 'e_wallet_payment_rejected',
                'subject_type' => Payment::class,
                'subject_id' => $lockedPayment->id,
                'description' => 'Rejected '.$submission.' #'.$lockedPayment->id.'.',
                'metadata' => ['payment_id' => $lockedPayment->id],
            ]);

            return $isCash;
        });

        // Back to the list the admin came from.
        return redirect()->route('payments.verifications', $isCash ? ['method' => 'cash'] : [])
            ->with('success', ($isCash ? 'Cash payment request' : 'E-wallet submission').' rejected and the vendor was notified.');
    }

    /**
     * Create a manual bill after checking that its vendor, optional rental, and billing period are valid and non-overlapping.
     */
    public function store(Request $request): RedirectResponse
    {
        // Check the vendor, optional contract, period, due date and amount.
        $data = $request->validate([
            'vendor_id' => ['required', 'integer', 'exists:vendors,id'],
            'rental_id' => ['nullable', 'integer', 'exists:rentals,id'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'numeric', 'min:0.01', 'max:99999999.99'],
        ]);

        // Lock the vendor and contract while the bill is created.
        $bill = DB::transaction(function () use ($data, $request): Bill {
            $vendor = Vendor::lockForUpdate()->findOrFail($data['vendor_id']);
            $rental = ! empty($data['rental_id']) ? Rental::with('stall')->lockForUpdate()->findOrFail($data['rental_id']) : null;
            // The period must fit the chosen contract.
            if ($rental && ($rental->vendor_id !== $vendor->id
                || $data['period_start'] < $rental->start_date->toDateString()
                || ($rental->end_date && $data['period_end'] > $rental->end_date->toDateString()))) {
                throw ValidationException::withMessages(['rental_id' => 'Choose this vendor’s rental and a period within its contract dates.']);
            }
            // Refuse a bill that overlaps an existing one.
            $overlappingBills = $rental
                ? Bill::overlappingPeriod($vendor->id, $rental->id, $rental->stall?->stall_number, $data['period_start'], $data['period_end'])
                : $vendor->bills()->whereDate('period_start', '<=', $data['period_end'])->whereDate('period_end', '>=', $data['period_start']);
            if ($overlappingBills->exists()) {
                throw ValidationException::withMessages(['period_start' => 'A bill already covers part or all of this period. Open that bill to record another payment.']);
            }
            // Create the bill and log it.
            $bill = Bill::create([
                ...$data, 'vendor_name' => $vendor->name, 'stall_number' => $rental?->stall->stall_number ?? $vendor->stall_number,
                'contract_number' => $rental?->contract_number,
                'paid_amount' => '0.00', 'created_by' => $request->user()->id,
            ]);
            $this->audit($request, $bill, 'bill_created', 'Created bill #'.$bill->id);

            return $bill;
        });

        // Open the new bill.
        return redirect()->route('bills.show', $bill)->with('success', 'Bill created. Record the amount actually received, or apply an existing receipt.');
    }

    /**
     * Show a bill with its payments and the vendor's unassigned receipts; vendor submissions stay in the review queue.
     */
    public function show(Bill $bill): View
    {
        // Show the bill with its payments and receipts that could be applied to it.
        return view('admin.payments.bill', [
            'bill' => $bill->load(['vendor', 'payments.recorder', 'payments.reverser']),
            'legacyPayments' => Payment::where('vendor_id', $bill->vendor_id)->whereNull('bill_id')
                ->whereNull('submission_bill_id')->whereIn('status', ['Paid', 'Recorded'])->orderByDesc('paid_at')->get(),
        ]);
    }

    /**
     * Record money received against a locked bill, recalculate its verified paid amount, and issue a receipt.
     */
    public function record(Request $request, Bill $bill): RedirectResponse
    {
        // Admin records a cash payment received at the office.
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'numeric', 'min:0.01', 'max:99999999.99'],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'payment_method' => ['required', 'in:Cash'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'confirmed' => ['accepted'],
        ]);

        // Lock the bill, check the amount fits, create the payment and update the balance.
        try {
            $payment = DB::transaction(function () use ($request, $data, $bill): Payment {
                $lockedBill = Bill::lockForUpdate()->findOrFail($bill->id);
                $this->assertAmountFitsBalance($lockedBill, (string) $data['amount']);
                $payment = $lockedBill->payments()->create([
                    'vendor_id' => $lockedBill->vendor_id,
                    'vendor_name' => $lockedBill->vendor_name,
                    'amount' => Bill::decimal(Bill::cents((string) $data['amount'])),
                    'paid_at' => $data['paid_at'],
                    'payment_method' => $data['payment_method'], 'notes' => $data['notes'] ?? null,
                    'status' => 'Paid', 'recorded_by' => $request->user()->id,
                ]);
                $lockedBill->syncPaidAmount();
                $this->audit($request, $lockedBill, 'payment_recorded', 'Received '.$payment->amount.' for bill #'.$lockedBill->id, $payment);

                return $payment;
            });
        } catch (UniqueConstraintViolationException) {
            // Very rare clash of receipt numbers: ask the admin to try again.
            throw ValidationException::withMessages(['payment' => 'A unique receipt could not be issued. Please try recording the payment again.']);
        }

        $this->notifyVendorOfPayment($payment);

        // Tell the vendor and return to the bill.
        return redirect()->route('bills.show', $bill)->with('success', 'Payment confirmed. Receipt '.$payment->receipt_number.' was generated automatically. The remaining balance has been updated.');
    }

    /**
     * Link an existing unassigned receipt to a bill rather than creating a duplicate payment record.
     */
    public function allocate(Request $request, Bill $bill): RedirectResponse
    {
        $data = $request->validate(['payment_id' => ['required', 'integer'], 'confirmed' => ['accepted']]);
        // Lock the bill and the receipt being applied.
        $payment = DB::transaction(function () use ($data, $bill, $request): Payment {
            $lockedBill = Bill::lockForUpdate()->findOrFail($bill->id);
            $payment = Payment::where('vendor_id', $lockedBill->vendor_id)->lockForUpdate()->findOrFail($data['payment_id']);
            // Only an unassigned confirmed or recorded receipt can be applied.
            if ($payment->bill_id || ! in_array($payment->status, ['Paid', 'Recorded'], true)) {
                throw ValidationException::withMessages(['payment_id' => 'This receipt is already assigned, or it is not a confirmed or recorded receipt.']);
            }
            // Vendor payment requests must go through the review queue instead.
            if ($payment->submission_bill_id) {
                throw ValidationException::withMessages(['payment_id' => 'This is a vendor payment request. Confirm or reject it in Vendor payment review.']);
            }
            $this->assertAmountFitsBalance($lockedBill, $payment->amount);
            // Apply the receipt and update the balance.
            $payment->update([
                'bill_id' => $lockedBill->id, 'status' => 'Paid',
                'recorded_by' => $payment->recorded_by ?? $request->user()->id,
            ]);
            $lockedBill->syncPaidAmount();
            $this->audit($request, $lockedBill, 'payment_allocated', 'Applied existing receipt '.$payment->receipt_number.' to bill #'.$lockedBill->id, $payment);

            return $payment;
        });
        $this->notifyVendorOfPayment($payment);

        return redirect()->route('bills.show', $bill)->with('success', 'Existing receipt applied. No duplicate payment was created.');
    }

    /**
     * Show a vendor's uploaded payment receipt image to the admin.
     */
    public function showProof(Payment $payment): StreamedResponse
    {
        abort_unless($payment->proof_path && Payment::proofDisk()->exists($payment->proof_path), 404);

        return Payment::proofDisk()->response($payment->proof_path);
    }

    /**
     * Mark a payment reversed and recalculate the bill so the reversed amount becomes outstanding again.
     */
    public function reverse(Request $request, Bill $bill, Payment $payment): RedirectResponse
    {
        // A reason is required.
        $data = $request->validate(['reversal_reason' => ['required', 'string', 'max:1000']]);
        // Lock the bill and payment, mark it reversed and put the amount back on the balance.
        $reversedPayment = DB::transaction(function () use ($request, $data, $bill, $payment): Payment {
            $lockedBill = Bill::lockForUpdate()->findOrFail($bill->id);
            $lockedPayment = Payment::where('bill_id', $lockedBill->id)->lockForUpdate()->findOrFail($payment->id);
            if ($lockedPayment->status !== 'Paid') {
                throw ValidationException::withMessages(['reversal_reason' => 'This payment has already been reversed.']);
            }
            $lockedPayment->update([
                'status' => 'Reversed', 'reversed_at' => now(),
                'reversed_by' => $request->user()->id, 'reversal_reason' => $data['reversal_reason'],
            ]);
            $lockedBill->syncPaidAmount();
            $this->audit($request, $lockedBill, 'payment_reversed', 'Reversed receipt '.$lockedPayment->receipt_number, $lockedPayment);

            return $lockedPayment;
        });
        $reversedPayment->load(['bill', 'vendor']);
        $reversedPayment->vendor?->notify(new PaymentReversed($reversedPayment));

        // Back to the bill.
        return redirect()->route('bills.show', $bill)->with('success', 'Payment reversed. The amount is outstanding again; the receipt remains in history.');
    }

    /**
     * Tell the vendor that Market Administration recorded or confirmed a payment on their bill.
     */
    private function notifyVendorOfPayment(Payment $payment): void
    {
        $payment->load(['bill', 'vendor']);
        $payment->vendor?->notify(new CollectionRecorded($payment, $payment->payment_method ?: 'Payment'));
    }

    /**
     * Reject amounts that are zero or larger than the bill's remaining balance (call with the bill locked).
     */
    private function assertAmountFitsBalance(Bill $bill, string $amount): void
    {
        $centavos = Bill::cents($amount);
        if ($centavos <= 0 || $centavos > Bill::cents($bill->balance)) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount greater than zero and no more than the remaining balance of ₱'.$bill->balance.'.']);
        }
    }

    /**
     * Save an audit log entry for a bill action.
     */
    private function audit(Request $request, Bill $bill, string $action, string $description, ?Payment $payment = null): void
    {
        ActivityLog::create([
            'user_id' => $request->user()->id, 'action' => $action,
            'subject_type' => Bill::class, 'subject_id' => $bill->id,
            'description' => $description,
            'metadata' => ['payment_id' => $payment?->id, 'paid_amount' => $bill->paid_amount, 'balance' => $bill->balance, 'reversal_reason' => $payment?->reversal_reason],
        ]);
    }
}
