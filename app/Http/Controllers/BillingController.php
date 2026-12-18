<?php

namespace App\Http\Controllers;

use App\CollectionChart;
use App\Models\ActivityLog;
use App\Models\Bill;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\Stall;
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
        $request->validate([
            'status' => ['nullable', 'in:Outstanding,Unpaid,Partially paid,Fully paid,Overdue'],
            'vendor_id' => ['nullable', 'integer', 'exists:vendors,id'],
            'q' => ['nullable', 'string', 'max:100'],
            'group' => ['nullable', 'in:daily,weekly,monthly,yearly'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'due_from' => ['nullable', 'date_format:Y-m-d'],
            'due_to' => ['nullable', 'date_format:Y-m-d'],
            'method' => ['nullable', 'in:Cash,E-Wallet'],
            'receipt_status' => ['nullable', 'in:Paid,Recorded,Reversed'],
            'assignment' => ['nullable', 'in:linked,unassigned'],
            'sort' => ['nullable', 'in:due_asc,due_desc,newest,amount_desc'],
            'vendor_search' => ['nullable', 'string', 'max:100'],
            'stall_type' => ['nullable', 'string', 'max:100'],
            'contract_status' => ['nullable', 'in:Active,Expiring Soon,Pending Review,Inactive'],
        ]);
        if ($request->filled('due_from') && $request->filled('due_to') && $request->input('due_from') > $request->input('due_to')) {
            throw ValidationException::withMessages(['due_to' => 'The due-date end must be on or after its start.']);
        }
        $query = Bill::query()->with('vendor');
        $payments = Payment::query();
        if ($request->filled('vendor_id')) {
            $query->where('vendor_id', $request->integer('vendor_id'));
            $payments->where('vendor_id', $request->integer('vendor_id'));
        }
        foreach ($this->searchTerms((string) $request->input('q', '')) as $term) {
            $query->where(fn ($bills) => $bills->whereRaw("vendor_name LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("stall_number LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("contract_number LIKE ? ESCAPE '!'", [$term])
                ->orWhereHas('vendor', fn ($vendors) => $this->whereVendorMatches($vendors, $term))
                ->orWhereHas('payments', fn ($receipts) => $receipts->whereRaw("receipt_number LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("stalltrack_reference LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("reference_number LIKE ? ESCAPE '!'", [$term])));
            $payments->where(fn ($receipts) => $receipts->whereRaw("vendor_name LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("receipt_number LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("stalltrack_reference LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("reference_number LIKE ? ESCAPE '!'", [$term])
                ->orWhereHas('vendor', fn ($vendors) => $this->whereVendorMatches($vendors, $term))
                ->orWhereHas('bill', fn ($bills) => $bills->whereRaw("stall_number LIKE ? ESCAPE '!'", [$term])->orWhereRaw("contract_number LIKE ? ESCAPE '!'", [$term])));
        }
        if ($request->filled('method')) {
            $request->input('method') === 'Cash'
                ? $payments->where('payment_method', 'Cash')
                : $payments->where(fn ($nonCash) => $nonCash->whereNull('payment_method')->orWhere('payment_method', '!=', 'Cash'));
        }
        $chart = $charts->build($payments, $request->input('group') ?: 'daily', $request->input('from'), $request->input('to'));
        $receipts = (clone $payments)->whereDate('paid_at', '>=', $chart['from'])->whereDate('paid_at', '<=', $chart['to'])
            ->when($request->filled('receipt_status'), fn ($receipts) => $receipts->where('status', $request->input('receipt_status')))
            ->when($request->input('assignment') === 'linked', fn ($receipts) => $receipts->whereNotNull('bill_id'))
            ->when($request->input('assignment') === 'unassigned', fn ($receipts) => $receipts->whereNull('bill_id'));
        $query->when($request->filled('due_from'), fn ($bills) => $bills->whereDate('due_date', '>=', $request->input('due_from')))
            ->when($request->filled('due_to'), fn ($bills) => $bills->whereDate('due_date', '<=', $request->input('due_to')));
        $isSearching = $request->filled('q') || $request->filled('vendor_id');
        $billStatus = $request->has('status') ? (string) $request->input('status') : ($isSearching ? '' : 'Outstanding');
        switch ($billStatus) {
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
        $summaryQuery = clone $query;
        [$column, $direction] = match ($request->input('sort') ?: 'due_asc') {
            'due_asc' => ['due_date', 'asc'],
            'due_desc' => ['due_date', 'desc'],
            'newest' => ['id', 'desc'],
            'amount_desc' => ['amount', 'desc'],
        };
        $query->orderBy($column, $direction)->orderBy('id');

        $collectionVendorsQuery = Vendor::query()->with([
            'rentals' => fn ($rentals) => $rentals->with('stall')->orderByDesc('id'),
            'bills' => fn ($bills) => $bills->outstanding()->orderBy('due_date')->orderByDesc('id'),
        ])->orderBy('last_name')->orderBy('first_name');
        $vendorSearch = trim((string) $request->input('vendor_search', ''));
        $collectionVendorsQuery
            ->when($vendorSearch !== '', fn ($vendors) => $vendors->where(function ($vendors) use ($vendorSearch): void {
                $vendors->where('first_name', 'like', '%'.$vendorSearch.'%')
                    ->orWhere('last_name', 'like', '%'.$vendorSearch.'%')
                    ->orWhere('email', 'like', '%'.$vendorSearch.'%')
                    ->orWhere('contact_number', 'like', '%'.$vendorSearch.'%')
                    ->orWhere('stall_number', 'like', '%'.$vendorSearch.'%')
                    ->orWhereHas('rentals', fn ($rentals) => $rentals->where('contract_number', 'like', '%'.$vendorSearch.'%'));

                if (preg_match('/^(?:VEN-)?(\d+)$/i', $vendorSearch, $matches) === 1) {
                    $vendors->orWhereKey((int) $matches[1]);
                }
            }))
            ->when($request->filled('stall_type'), fn ($vendors) => $vendors->whereHas('rentals', fn ($rentals) => $rentals->where('status', 'Active')
                ->whereDate('end_date', '>=', today())->whereHas('stall', fn ($stalls) => $stalls->where('stall_type', $request->input('stall_type')))))
            ->when($request->input('contract_status') === 'Active', fn ($vendors) => $vendors->whereHas('rentals', fn ($rentals) => $rentals->where('status', 'Active')->whereDate('end_date', '>', today()->addDays(30))))
            ->when($request->input('contract_status') === 'Expiring Soon', fn ($vendors) => $vendors->whereHas('rentals', fn ($rentals) => $rentals->where('status', 'Active')->whereBetween('end_date', [today(), today()->addDays(30)])))
            ->when($request->input('contract_status') === 'Pending Review', fn ($vendors) => $vendors->where(fn ($vendors) => $vendors->where('approval_status', 'Pending')
                ->orWhereHas('rentals', fn ($rentals) => $rentals->where('status', 'Pending'))))
            ->when($request->input('contract_status') === 'Inactive', fn ($vendors) => $vendors
                ->whereDoesntHave('rentals', fn ($rentals) => $rentals->where('status', 'Active')->whereDate('end_date', '>=', today()))
                ->whereDoesntHave('rentals', fn ($rentals) => $rentals->where('status', 'Pending'))
                ->where(fn ($vendors) => $vendors->where('approval_status', '!=', 'Pending')->orWhereNull('approval_status')));

        $monthStart = today()->startOfMonth();
        $monthEnd = today()->endOfMonth();
        $currentMonthBills = Bill::whereBetween('created_at', [$monthStart, $monthEnd]);
        $currentMonthPayments = Payment::where('status', 'Paid')->whereNull('reversed_at')->whereBetween('paid_at', [$monthStart, $monthEnd]);
        $overdueBills = Bill::outstanding()->whereDate('due_date', '<', today());

        return view('admin.payments.index', [
            'bills' => $query->paginate(10)->withQueryString(),
            'billStatus' => $billStatus,
            'vendors' => Vendor::orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'stall_number', 'monthly_rent', 'billing_cycle']),
            'rentals' => Rental::with(['vendor', 'stall'])->orderBy('vendor_id')->get(),
            'balanceTotal' => (clone $summaryQuery)->sum('amount') - (clone $summaryQuery)->sum('paid_amount'),
            'paidTotal' => (clone $payments)->where('status', 'Paid')->whereNull('reversed_at')->sum('amount'),
            'chart' => $chart,
            'receipts' => $receipts->with(['bill', 'submissionBill'])->latest('paid_at')->latest('id')
                ->paginate(10, ['*'], 'receipts_page')->withQueryString(),
            'collectionVendors' => $collectionVendorsQuery->paginate(10, ['*'], 'vendors_page')->withQueryString(),
            'stallTypes' => Stall::query()->whereNotNull('stall_type')->distinct()->orderBy('stall_type')->pluck('stall_type'),
            'monthlyBilledTotal' => (clone $currentMonthBills)->sum('amount'),
            'monthlyBillCount' => (clone $currentMonthBills)->count(),
            'monthlyCashCollected' => (clone $currentMonthPayments)->where('payment_method', 'Cash')->sum('amount'),
            'monthlyDigitalCollected' => (clone $currentMonthPayments)->where(fn ($nonCash) => $nonCash->whereNull('payment_method')->orWhere('payment_method', '!=', 'Cash'))->sum('amount'),
            'monthlyOverdueBalance' => (clone $overdueBills)->sum('amount') - (clone $overdueBills)->sum('paid_amount'),
            'overdueVendorCount' => (clone $overdueBills)->distinct('vendor_id')->count('vendor_id'),
        ]);
    }

    /**
     * Split a search into escaped LIKE patterns, one per word, so "Juan Dela Cruz" matches across name columns.
     *
     * @return list<string>
     */
    private function searchTerms(string $search): array
    {
        $words = preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_map(
            fn (string $word): string => '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word).'%',
            array_slice($words, 0, 6),
        );
    }

    /**
     * Match a vendor's name, contact details, or stall against an escaped LIKE pattern.
     */
    private function whereVendorMatches(Builder $vendors, string $term): Builder
    {
        return $vendors->whereRaw("first_name LIKE ? ESCAPE '!'", [$term])
            ->orWhereRaw("last_name LIKE ? ESCAPE '!'", [$term])
            ->orWhereRaw("email LIKE ? ESCAPE '!'", [$term])
            ->orWhereRaw("contact_number LIKE ? ESCAPE '!'", [$term])
            ->orWhereRaw("stall_number LIKE ? ESCAPE '!'", [$term]);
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
        $methodFilter = $filters['method'] ?? 'e-wallet';
        $isCash = $methodFilter === 'cash';
        $statusFilter = $filters['status'] ?? 'pending';
        if ($isCash && $statusFilter === 'rejected') {
            $statusFilter = 'pending';
        }
        $pendingStatus = $isCash ? 'Recorded' : Payment::STATUS_PENDING_VERIFICATION;
        $storedStatus = [
            'pending' => $pendingStatus,
            'approved' => Payment::STATUS_APPROVED,
            'rejected' => Payment::STATUS_REJECTED,
        ][$statusFilter];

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

        $countByStatus = fn (Builder $query): Collection => $query
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $statusCounts = $countByStatus($submissions());
        $pendingCounts = [
            'e-wallet' => $countByStatus($eWalletSubmissions())[Payment::STATUS_PENDING_VERIFICATION] ?? 0,
            'cash' => $countByStatus($cashSubmissions())['Recorded'] ?? 0,
        ];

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

        $payment = DB::transaction(function () use ($request, $payment): Payment {
            $lockedPayment = Payment::lockForUpdate()->findOrFail($payment->id);

            if ($lockedPayment->payment_method !== 'Cash' || $lockedPayment->status !== 'Recorded' || ! $lockedPayment->submission_bill_id) {
                throw ValidationException::withMessages(['payment' => 'Only cash payment requests that are still awaiting collection can be confirmed here.']);
            }

            $bill = Bill::where('vendor_id', $lockedPayment->vendor_id)->lockForUpdate()->findOrFail($lockedPayment->submission_bill_id);
            $this->assertAmountFitsBalance($bill, $lockedPayment->amount);

            $lockedPayment->update([
                'status' => Payment::STATUS_APPROVED,
                'bill_id' => $bill->id,
                'paid_at' => today(),
                'recorded_by' => $request->user()->id,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'notes' => 'Cash payment received and confirmed by Market Administration.',
            ]);
            $bill->syncPaidAmount();
            $this->audit($request, $bill, 'cash_payment_confirmed', 'Confirmed cash payment '.$lockedPayment->receipt_number.' for bill #'.$bill->id, $lockedPayment);

            return $lockedPayment;
        });

        $payment->load(['bill', 'vendor']);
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

        DB::transaction(function () use ($request, $payment, &$appliedToBill): void {
            $lockedPayment = Payment::lockForUpdate()->findOrFail($payment->id);

            if ($lockedPayment->status !== Payment::STATUS_PENDING_VERIFICATION || $lockedPayment->payment_method === 'Cash') {
                throw ValidationException::withMessages(['payment' => 'Only pending e-wallet submissions can be verified here.']);
            }

            if (blank($lockedPayment->reference_number)) {
                throw ValidationException::withMessages(['payment' => 'This payment has no transaction reference number yet. Wait for the vendor to upload their receipt and reference number before approving.']);
            }

            if (Payment::eWalletReferenceIsTaken($lockedPayment->reference_number, $lockedPayment->id, approvedOnly: true)) {
                throw ValidationException::withMessages(['payment' => 'Reference '.$lockedPayment->reference_number.' already belongs to an approved payment. Reject this duplicate submission instead.']);
            }

            $bill = null;
            if ($lockedPayment->submission_bill_id) {
                $bill = Bill::where('vendor_id', $lockedPayment->vendor_id)
                    ->lockForUpdate()
                    ->findOrFail($lockedPayment->submission_bill_id);
                $this->assertAmountFitsBalance($bill, $lockedPayment->amount);
                $appliedToBill = true;
            }

            $lockedPayment->update([
                'status' => Payment::STATUS_APPROVED,
                'bill_id' => $bill?->id,
                'recorded_by' => $request->user()->id,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
            $bill?->syncPaidAmount();
            $lockedPayment->load('vendor');
            $lockedPayment->vendor?->notify(new EWalletPaymentVerified($lockedPayment));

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
     * Reject a pending e-wallet submission without changing the bill balance and notify the vendor with the reason.
     */
    public function reject(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($data, $payment, $request): void {
            $lockedPayment = Payment::lockForUpdate()->findOrFail($payment->id);

            if ($lockedPayment->status !== Payment::STATUS_PENDING_VERIFICATION || $lockedPayment->payment_method === 'Cash') {
                throw ValidationException::withMessages(['payment' => 'Only pending e-wallet submissions can be rejected here.']);
            }

            $lockedPayment->update([
                'status' => Payment::STATUS_REJECTED,
                'recorded_by' => $request->user()->id,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => $data['rejection_reason'],
                'notes' => 'Rejected e-wallet submission: '.$data['rejection_reason'],
            ]);
            $lockedPayment->load('vendor');
            $lockedPayment->vendor?->notify(new EWalletPaymentRejected($lockedPayment, $data['rejection_reason']));

            ActivityLog::create([
                'user_id' => $request->user()->id,
                'action' => 'e_wallet_payment_rejected',
                'subject_type' => Payment::class,
                'subject_id' => $lockedPayment->id,
                'description' => 'Rejected e-wallet submission #'.$lockedPayment->id.'.',
                'metadata' => ['payment_id' => $lockedPayment->id],
            ]);
        });

        return redirect()->route('payments.verifications')->with('success', 'E-wallet submission rejected and the vendor was notified.');
    }

    /**
     * Create a manual bill after checking that its vendor, optional rental, and billing period are valid and non-overlapping.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'vendor_id' => ['required', 'integer', 'exists:vendors,id'],
            'rental_id' => ['nullable', 'integer', 'exists:rentals,id'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'numeric', 'min:0.01', 'max:99999999.99'],
        ]);

        $bill = DB::transaction(function () use ($data, $request): Bill {
            $vendor = Vendor::lockForUpdate()->findOrFail($data['vendor_id']);
            $rental = ! empty($data['rental_id']) ? Rental::with('stall')->lockForUpdate()->findOrFail($data['rental_id']) : null;
            if ($rental && ($rental->vendor_id !== $vendor->id
                || $data['period_start'] < $rental->start_date->toDateString()
                || $data['period_end'] > $rental->end_date->toDateString())) {
                throw ValidationException::withMessages(['rental_id' => 'Choose this vendor’s rental and a period within its contract dates.']);
            }
            $overlappingBills = $rental
                ? Bill::overlappingPeriod($vendor->id, $rental->id, $rental->stall?->stall_number, $data['period_start'], $data['period_end'])
                : $vendor->bills()->whereDate('period_start', '<=', $data['period_end'])->whereDate('period_end', '>=', $data['period_start']);
            if ($overlappingBills->exists()) {
                throw ValidationException::withMessages(['period_start' => 'A bill already covers part or all of this period. Open that bill to record another payment.']);
            }
            $bill = Bill::create([
                ...$data, 'vendor_name' => $vendor->name, 'stall_number' => $rental?->stall->stall_number ?? $vendor->stall_number,
                'contract_number' => $rental?->contract_number,
                'paid_amount' => '0.00', 'created_by' => $request->user()->id,
            ]);
            $this->audit($request, $bill, 'bill_created', 'Created bill #'.$bill->id);

            return $bill;
        });

        return redirect()->route('bills.show', $bill)->with('success', 'Bill created. Record the amount actually received, or apply an existing receipt.');
    }

    public function show(Bill $bill): View
    {
        return view('admin.payments.bill', [
            'bill' => $bill->load(['vendor', 'payments.recorder', 'payments.reverser']),
            'legacyPayments' => Payment::where('vendor_id', $bill->vendor_id)->whereNull('bill_id')
                ->whereIn('status', ['Paid', 'Recorded'])->orderByDesc('paid_at')->get(),
        ]);
    }

    /**
     * Record money received against a locked bill, recalculate its verified paid amount, and issue a receipt.
     */
    public function record(Request $request, Bill $bill): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'numeric', 'min:0.01', 'max:99999999.99'],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'payment_method' => ['required', 'in:Cash,E-Wallet'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'confirmed' => ['accepted'],
        ]);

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
            throw ValidationException::withMessages(['payment' => 'A unique receipt could not be issued. Please try recording the payment again.']);
        }

        $this->notifyVendorOfPayment($payment);

        return redirect()->route('bills.show', $bill)->with('success', 'Payment confirmed. Receipt '.$payment->receipt_number.' was generated automatically. The remaining balance has been updated.');
    }

    /**
     * Link an existing unassigned receipt to a bill rather than creating a duplicate payment record.
     */
    public function allocate(Request $request, Bill $bill): RedirectResponse
    {
        $data = $request->validate(['payment_id' => ['required', 'integer'], 'confirmed' => ['accepted']]);
        $payment = DB::transaction(function () use ($data, $bill, $request): Payment {
            $lockedBill = Bill::lockForUpdate()->findOrFail($bill->id);
            $payment = Payment::where('vendor_id', $lockedBill->vendor_id)->lockForUpdate()->findOrFail($data['payment_id']);
            if ($payment->bill_id || ! in_array($payment->status, ['Paid', 'Recorded'], true)
                || ($payment->submission_bill_id && (int) $payment->submission_bill_id !== $lockedBill->id)) {
                throw ValidationException::withMessages(['payment_id' => 'This receipt is already assigned or has been reversed.']);
            }
            $this->assertAmountFitsBalance($lockedBill, $payment->amount);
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
        $data = $request->validate(['reversal_reason' => ['required', 'string', 'max:1000']]);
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
