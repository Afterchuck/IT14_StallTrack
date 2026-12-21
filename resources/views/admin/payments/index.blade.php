<x-layouts.admin title="Collections" active="payments">
    {{-- Page heading with shortcuts: Payment Methods, Filter & Export, Record Payment. --}}
    <section class="mb-5 flex flex-wrap items-end justify-between gap-4">
        <div class="page-heading mb-0">
            <h1>Collections</h1>
            <p>Track rent billed to vendors, payments received, and balances still owed for the current billing cycle.</p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a class="outline-button gap-2" href="{{ route('payment-methods.index') }}">
                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 6h9m4 0h5M3 12h3m4 0h11M3 18h11m4 0h3M14 4v4M8 10v4M16 16v4" /></svg>
                Payment Methods
            </a>
            <a class="outline-button gap-2" href="#billing-periods">
                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 6h9m4 0h5M3 12h3m4 0h11M3 18h11m4 0h3M14 4v4M8 10v4M16 16v4" /></svg>
                Filter &amp; Export
            </a>
            <a class="black-button gap-2" href="{{ route('payments', ['status' => 'Outstanding']) }}#billing-periods">
                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                Record Payment
            </a>
        </div>
    </section>

    {{-- Four summary cards for this month: billed, cash collected, e-cash collected, and all overdue balances. --}}
    <section class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Current billing cycle summary">
        @foreach ([
            ['label' => 'Total billed ('.$cycle['month'].')', 'amount' => $cycle['billed'], 'note' => $cycle['billCount'].' '.Str::plural('bill', $cycle['billCount']), 'value' => 'text-slate-900', 'accent' => 'bg-slate-400', 'pill' => 'bg-slate-100 text-slate-700'],
            ['label' => 'Collected cash', 'amount' => $cycle['cash'], 'note' => null, 'value' => 'text-emerald-700', 'accent' => 'bg-emerald-600', 'pill' => ''],
            ['label' => 'Collected e-cash', 'amount' => $cycle['digital'], 'note' => null, 'value' => 'text-slate-900', 'accent' => 'bg-amber-600', 'pill' => ''],
            ['label' => 'Overdue', 'amount' => $cycle['overdue'], 'note' => $cycle['overdueVendors'].' '.Str::plural('vendor', $cycle['overdueVendors']), 'value' => 'text-slate-900', 'accent' => 'bg-rose-600', 'pill' => 'bg-rose-50 text-rose-700'],
        ] as $card)
            {{-- One card: label, amount, optional note and a colored line. --}}
            <article class="flex flex-col rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $card['label'] }}</h2>
                    <span class="size-2 shrink-0 rounded-full {{ $card['accent'] }}" aria-hidden="true"></span>
                </div>
                <p class="mt-2 text-2xl font-bold {{ $card['value'] }}">₱{{ number_format((float) $card['amount'], 2) }}</p>
                @if ($card['note'])
                    <span class="mt-1 inline-flex self-start rounded-full px-2 py-0.5 text-xs font-semibold {{ $card['pill'] }}">{{ $card['note'] }}</span>
                @endif
                <div class="mt-auto pt-3" aria-hidden="true">
                    <div class="h-1 rounded-full {{ $card['accent'] }}"></div>
                </div>
            </article>
        @endforeach
    </section>

    {{-- Shortcut to rental billing. --}}
    <section class="vendor-directory-card mb-5 p-5">
        <div class="panel-title">
            <div>
                <h2>Bill your rented stalls</h2>
                <p>See vendors, stalls, contract rates, and billing periods. Review before sending a bill and notifying the vendor.</p>
            </div>
            <a class="app-btn-primary" href="{{ route('rental-billing', ['vendor_id' => request('vendor_id')]) }}">Rental billing · Review &amp; send</a>
        </div>
    </section>

    <p class="mb-5">
        <a class="app-btn-secondary inline-flex items-center gap-2" href="{{ route('payments.verifications') }}">
            <span>Review vendor payments (E-Wallet &amp; Cash)</span>
            <span class="min-w-6 rounded-full bg-[#087e69] px-2 py-0.5 text-center text-xs font-semibold text-white" aria-label="{{ $pendingReviewCount }} pending payments">{{ $pendingReviewCount }}</span>
        </a>
    </p>

    {{-- Success and error messages. --}}
    @if (session('success'))
        <div class="success-alert" role="status">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="form-alert" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Collections chart with its own filters. --}}
    <x-collection-chart :chart="$chart" />

    {{-- Totals for the current filters. --}}
    <section class="vendor-summary-grid">
        <article>
            <small>Confirmed collections · all dates, matching search/vendor/method</small>
            <strong>₱{{ number_format((float) $paidTotal, 2) }}</strong>
        </article>
        <article>
            <small>Outstanding · matching bill filters</small>
            <strong>₱{{ number_format((float) $balanceTotal, 2) }}</strong>
        </article>
    </section>

    {{-- Search across bills and receipts. --}}
    <form method="GET" action="{{ route('payments') }}" class="my-5 flex flex-wrap items-end gap-4 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
        <x-collection-query :except="['q', 'vendor_id']" />
        <label class="field grow">
            Search bills &amp; receipts
            <input type="search" name="q" maxlength="100" value="{{ request('q') }}" placeholder="Vendor, email, stall, contract, receipt">
        </label>
        <button class="app-btn-primary" type="submit">Search</button>
        <a href="{{ route('payments') }}">Reset all</a>
    </form>

    {{-- Bills table with status, due-date and sort filters, plus CSV export. --}}
    <section class="vendor-directory-card scroll-mt-4 p-5" id="billing-periods">
        <div class="panel-title">
            <div>
                <h2>Billing periods</h2>
                <p>{{ $bills->total() }} matching bills. Due-date and status filters apply here only; the chart uses payment dates.</p>
            </div>
        </div>

        <form method="GET" action="{{ route('payments') }}" class="mb-5 flex flex-wrap items-end gap-4 rounded-lg border border-slate-200 bg-slate-50 p-4">
            <x-collection-query :except="['status', 'due_from', 'due_to', 'sort']" />
            <label class="field">
                Status
                <select name="status">
                    <option value="" @selected(request()->has('status') && !request('status'))>All bills</option>
                    @foreach (['Outstanding', 'Unpaid', 'Partially paid', 'Fully paid', 'Overdue'] as $status)
                        <option value="{{ $status }}" @selected(request('status', 'Outstanding') === $status)>{{ $status }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field">
                Due from
                <input type="date" name="due_from" value="{{ request('due_from') }}">
            </label>
            <label class="field">
                Due to
                <input type="date" name="due_to" value="{{ request('due_to') }}">
            </label>
            <label class="field">
                Sort
                <select name="sort">
                    @foreach (['due_asc' => 'Due date: earliest', 'due_desc' => 'Due date: latest', 'newest' => 'Newest bill', 'amount_desc' => 'Highest amount'] as $key => $label)
                        <option value="{{ $key }}" @selected(request('sort', 'due_asc') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button class="app-btn-primary" type="submit">Filter</button>
            <button class="outline-button" type="submit" formaction="{{ route('payments.export') }}">Export CSV</button>
        </form>

        {{-- The filtered bills. --}}
        <x-bill-table :bills="$bills" :manage="true" />
        <div class="mt-4">{{ $bills->links() }}</div>
    </section>

    {{-- Form to create a bill by hand; opens automatically after an error or from a rental link. --}}
    <details class="mt-5 rounded-lg border border-slate-200 bg-white p-5 shadow-sm" id="new-bill" @if ($errors->any() || request('rental_id')) open @endif>
        <summary class="cursor-pointer text-lg font-bold">Manual exception bill</summary>
        <p class="mt-3 text-sm text-slate-500">For an agreed shortened period or legacy rental only. Use Rental billing for regular rent. Manual bills do not notify vendors until you click Notify vendor on the bill. Existing overlapping bills are blocked.</p>

        {{-- Vendor, optional contract, period, due date and amount. --}}
        <form method="POST" action="{{ route('bills.store') }}" class="portal-form">
            @csrf
            <label class="field">
                Vendor
                <select name="vendor_id" id="bill-vendor" required>
                    <option value="">Select vendor</option>
                    @foreach ($vendors as $vendor)
                        <option value="{{ $vendor->id }}" data-rate="{{ $vendor->monthly_rent }}" @selected(old('vendor_id', request('vendor_id')) == $vendor->id)>{{ $vendor->name }} — {{ $vendor->stall_number ?: 'Unassigned' }} ({{ $vendor->billing_cycle }})</option>
                    @endforeach
                </select>
            </label>
            <div class="form-grid">
                <label class="field">
                    Period starts
                    <input type="date" name="period_start" value="{{ old('period_start', request('period_start', today()->startOfMonth()->toDateString())) }}" required>
                </label>
                <label class="field">
                    Period ends
                    <input type="date" name="period_end" value="{{ old('period_end', request('period_end', today()->endOfMonth()->toDateString())) }}" required>
                </label>
            </div>
            <label class="field">
                Rental / stall (select for contract exceptions)
                <select name="rental_id">
                    <option value="">Legacy bill — no linked rental</option>
                    @foreach ($rentals as $rental)
                        <option value="{{ $rental->id }}" @selected(old('rental_id', request('rental_id')) == $rental->id)>{{ $rental->vendor->name }} · {{ $rental->stall->stall_number }} · {{ $rental->contract_number }}</option>
                    @endforeach
                </select>
            </label>
            <div class="form-grid">
                <label class="field">
                    Amount due (₱)
                    <input id="bill-amount" type="number" name="amount" min="0.01" max="99999999.99" step="0.01" value="{{ old('amount') }}" required>
                </label>
                <label class="field">
                    Due date
                    <input type="date" name="due_date" value="{{ old('due_date') }}" required>
                </label>
            </div>
            <button type="submit" class="app-btn-primary">Create bill</button>
        </form>
    </details>

    {{-- Payment receipts list with status and assignment filters. --}}
    <section class="vendor-directory-card mt-5 p-5">
        <div class="panel-title">
            <div>
                <h2>Payment receipts</h2>
                <p>{{ $receipts->total() }} matching receipts in the chart’s payment-date range. Receipt status and assignment filters below do not change the confirmed-collections chart. For unassigned receipts, open the matching bill and choose “Apply existing receipt”.</p>
            </div>
        </div>

        <form method="GET" action="{{ route('payments') }}" class="mb-4 flex flex-wrap items-end gap-4 rounded-lg border border-slate-200 bg-slate-50 p-4">
            <x-collection-query :except="['receipt_status', 'assignment']" />
            <label class="field">
                Receipt status
                <select name="receipt_status">
                    <option value="">All statuses</option>
                    @foreach (['Paid' => 'Confirmed', 'Recorded' => 'Unconfirmed', 'Pending Verification' => 'Pending verification', 'Rejected' => 'Rejected', 'Reversed' => 'Reversed'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('receipt_status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field">
                Assignment
                <select name="assignment">
                    <option value="">All receipts</option>
                    <option value="linked" @selected(request('assignment') === 'linked')>Linked to bill</option>
                    <option value="unassigned" @selected(request('assignment') === 'unassigned')>Unassigned</option>
                </select>
            </label>
            <button class="app-btn-primary" type="submit">Filter receipts</button>
        </form>

        <div class="vendor-directory-scroll">
            {{-- One row per receipt: status, method, proof and which bill it belongs to. --}}
            <table class="vendor-directory-table">
                <thead>
                    <tr>
                        <th>Vendor</th>
                        <th>Receipt</th>
                        <th>Amount</th>
                        <th>Date</th>
                        <th>Method</th>
                        <th>Reference / proof</th>
                        <th>Status</th>
                        <th>Bill</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($receipts as $payment)
                        <tr>
                            <td>{{ $payment->vendor_name }}</td>
                            <td>
                                {{ $payment->receipt_number }}
                                @if ($payment->status === 'Paid')
                                    <small>
                                        <a href="{{ route('payments.receipt.show', $payment) }}">View receipt</a>
                                        ·
                                        <a href="{{ route('payments.receipt.download', $payment) }}">Download image</a>
                                    </small>
                                @endif
                            </td>
                            <td>₱{{ number_format((float) $payment->amount, 2) }}</td>
                            <td>{{ $payment->paid_at->format('M d, Y') }}</td>
                            <td>{{ $payment->payment_method ?: 'Unspecified' }}</td>
                            <td>
                                {{ $payment->reference_number ?: '—' }}
                                @if ($payment->proof_path)
                                    <div class="mt-1"><x-proof-viewer :payment="$payment" /></div>
                                @endif
                            </td>
                            <td>{{ $payment->status === 'Paid' ? 'Confirmed' : ($payment->status === 'Recorded' ? 'Unconfirmed' : $payment->status) }}</td>
                            <td>
                                {{-- Which bill the receipt was applied to, or that it is waiting for review. --}}
                                @if ($payment->bill)
                                    <a href="{{ route('bills.show', $payment->bill) }}">#{{ $payment->bill_id }} · {{ $payment->bill->stall_number }}</a>
                                @elseif ($payment->status === 'Pending Verification' || ($payment->status === 'Recorded' && $payment->submission_bill_id))
                                    <a href="{{ route('payments.verifications', ['method' => $payment->payment_method === 'Cash' ? 'cash' : 'e-wallet', 'q' => $payment->receipt_number]) }}">Review payment{{ $payment->submission_bill_id ? ' for bill #'.$payment->submission_bill_id : '' }}</a>
                                @elseif ($payment->submissionBill)
                                    <a href="{{ route('bills.show', $payment->submissionBill) }}">Submitted for bill #{{ $payment->submission_bill_id }}</a>
                                @else
                                    Unassigned
                                @endif
                            </td>
                        </tr>
                    {{-- Message when no receipts match. --}}
                    @empty
                        <tr>
                            <td colspan="8">No receipts match these filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $receipts->links() }}
    </section>
</x-layouts.admin>
