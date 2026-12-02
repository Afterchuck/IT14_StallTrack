<x-layouts.admin title="Collections" active="payments">
    <nav class="mb-2 text-xs text-slate-400" aria-label="Breadcrumb">
        <span class="font-semibold text-emerald-700">Collections</span>
    </nav>

    <section class="mb-5 flex flex-wrap items-end justify-between gap-4">
        <div class="page-heading mb-0">
            <h1>Collections</h1>
            <p>Track rent billed to vendors, payments received, and balances still owed for {{ today()->format('F') }}.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a class="outline-button" href="{{ route('payment-methods.index') }}">Payment Methods</a>
            <a class="outline-button" href="#vendor-collection-list">Filter &amp; Export</a>
            <a class="app-btn-primary" href="{{ route('rental-billing') }}">＋ Record Payment</a>
        </div>
    </section>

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

    @php
        $cashCollectionRate = $monthlyBilledTotal > 0
            ? min(100, $monthlyCashCollected / $monthlyBilledTotal * 100)
            : 0;
        $digitalCollectionRate = $monthlyBilledTotal > 0
            ? min(100, $monthlyDigitalCollected / $monthlyBilledTotal * 100)
            : 0;
    @endphp

    <section class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Monthly collection summary">
        <article class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
            <small class="block text-[10px] font-semibold uppercase tracking-wide text-slate-500">Total billed ({{ today()->format('M') }})</small>
            <strong class="mt-2 block text-2xl font-bold text-slate-900">₱{{ number_format((float) $monthlyBilledTotal, 2) }}</strong>
            <span class="mt-1 block text-xs text-slate-500">{{ number_format($monthlyBillCount) }} invoices</span>
            <div class="mt-3 h-1 rounded-full bg-slate-100">
                <div class="h-full rounded-full bg-slate-400" style="width: 100%"></div>
            </div>
        </article>

        <article class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
            <small class="block text-[10px] font-semibold uppercase tracking-wide text-slate-500">Collected cash</small>
            <strong class="mt-2 block text-2xl font-bold text-emerald-700">₱{{ number_format((float) $monthlyCashCollected, 2) }}</strong>
            <span class="mt-1 block text-xs text-emerald-700">{{ number_format($cashCollectionRate, 0) }}% of billed</span>
            <div class="mt-3 h-1 rounded-full bg-slate-100">
                <div class="h-full rounded-full bg-emerald-600" style="width: {{ $cashCollectionRate }}%"></div>
            </div>
        </article>

        <article class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
            <small class="block text-[10px] font-semibold uppercase tracking-wide text-slate-500">Collected e-cash</small>
            <strong class="mt-2 block text-2xl font-bold text-amber-700">₱{{ number_format((float) $monthlyDigitalCollected, 2) }}</strong>
            <span class="mt-1 block text-xs text-emerald-700">{{ number_format($digitalCollectionRate, 0) }}% of billed</span>
            <div class="mt-3 h-1 rounded-full bg-slate-100">
                <div class="h-full rounded-full bg-amber-600" style="width: {{ $digitalCollectionRate }}%"></div>
            </div>
        </article>

        <article class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
            <small class="block text-[10px] font-semibold uppercase tracking-wide text-slate-500">Overdue</small>
            <strong class="mt-2 block text-2xl font-bold text-rose-700">₱{{ number_format((float) $monthlyOverdueBalance, 2) }}</strong>
            <span class="mt-1 block text-xs text-rose-700">{{ number_format($overdueVendorCount) }} vendors with overdue bills</span>
            <div class="mt-3 h-1 rounded-full bg-rose-600"></div>
        </article>
    </section>

    <section id="vendor-collection-list" class="vendor-directory-card mb-5">
        <form method="GET" action="{{ route('payments') }}" class="flex flex-wrap items-center gap-2 border-b border-slate-200 p-4">
            <label class="sr-only" for="vendor-search">Search vendors</label>
            <input
                class="min-w-56 flex-1 rounded-md border border-slate-300 px-3 py-2 text-sm"
                id="vendor-search"
                type="search"
                name="vendor_search"
                value="{{ request('vendor_search') }}"
                placeholder="Search vendor by name, trade name, or ID…"
            >

            <label class="sr-only" for="stall-type">Stall type</label>
            <select class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm" id="stall-type" name="stall_type">
                <option value="">All Stall Types</option>
                @foreach ($stallTypes as $stallType)
                    <option value="{{ $stallType }}" @selected(request('stall_type') === $stallType)>{{ $stallType }}</option>
                @endforeach
            </select>

            <label class="sr-only" for="contract-status">Contract status</label>
            <select class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm" id="contract-status" name="contract_status">
                <option value="">All Contract Statuses</option>
                @foreach (['Active', 'Expiring Soon', 'Pending Review', 'Inactive'] as $contractStatus)
                    <option value="{{ $contractStatus }}" @selected(request('contract_status') === $contractStatus)>{{ $contractStatus }}</option>
                @endforeach
            </select>

            <button class="app-btn-primary" type="submit">Search</button>
            <button class="outline-button" type="button" data-export-table="vendor-collections-table">Export CSV</button>
            <span class="ml-auto text-xs text-slate-500">
                Showing {{ $collectionVendors->firstItem() ?? 0 }}–{{ $collectionVendors->lastItem() ?? 0 }} of {{ $collectionVendors->total() }} vendors
            </span>
        </form>

        <div class="vendor-directory-scroll">
            <table class="vendor-directory-table" id="vendor-collections-table">
                <thead>
                    <tr>
                        <th>Vendor ID</th>
                        <th>Vendor name &amp; business</th>
                        <th>Contact number</th>
                        <th>Stall no.</th>
                        <th>Stall type</th>
                        <th>Rental rate</th>
                        <th>Contract status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($collectionVendors as $vendor)
                        @php
                            $currentRental = $vendor->rentals->first(fn ($rental) => $rental->status === 'Active' && $rental->end_date->gte(today()));
                            $pendingRental = $vendor->rentals->first(fn ($rental) => $rental->status === 'Pending');
                            $currentBill = $vendor->bills->first();
                            $contractStatus = $currentRental
                                ? ($currentRental->end_date->lte(today()->addDays(30)) ? 'Expiring Soon' : 'Active')
                                : (($pendingRental || $vendor->approval_status === 'Pending') ? 'Pending Review' : 'Inactive');
                            $stallNumber = $currentRental?->stall?->stall_number ?: $vendor->stall_number;
                            $stallType = $currentRental?->stall?->stall_type ?: $vendor->market_section;
                            $rentalRate = $currentRental?->rent_amount ?: $vendor->monthly_rent;
                        @endphp

                        <tr>
                            <td class="whitespace-nowrap font-mono text-xs text-emerald-700">
                                VEN-{{ str_pad((string) $vendor->id, 4, '0', STR_PAD_LEFT) }}
                            </td>
                            <td>
                                <strong class="text-slate-800">{{ $vendor->name }}</strong>
                                <small>{{ $vendor->market_section ?: 'Market Vendor' }}</small>
                            </td>
                            <td class="whitespace-nowrap">{{ $vendor->contact_number ?: '—' }}</td>
                            <td><span class="rounded bg-slate-100 px-2 py-1 font-mono text-xs">{{ $stallNumber ?: '—' }}</span></td>
                            <td>{{ $stallType ?: '—' }}</td>
                            <td class="whitespace-nowrap font-semibold text-slate-800">
                                {{ $rentalRate ? '₱'.number_format((float) $rentalRate, 2).'/mo' : '—' }}
                            </td>
                            <td>
                                <span @class([
                                    'vendor-status-pill',
                                    'active' => $contractStatus === 'Active',
                                    'pending' => $contractStatus === 'Pending Review',
                                    'bg-slate-100 text-slate-600' => $contractStatus === 'Inactive',
                                    'bg-sky-50 text-sky-700' => $contractStatus === 'Expiring Soon',
                                ])>{{ $contractStatus }}</span>
                            </td>
                            <td>
                                <div class="flex min-w-max items-center gap-2">
                                    @if ($currentBill)
                                        <a class="rounded bg-emerald-700 px-3 py-2 text-xs font-semibold text-white no-underline hover:bg-emerald-800" href="{{ route('bills.show', $currentBill) }}">View Current Payment</a>
                                    @elseif ($currentRental)
                                        <a class="rounded bg-emerald-700 px-3 py-2 text-xs font-semibold text-white no-underline hover:bg-emerald-800" href="{{ route('rental-billing', ['vendor_id' => $vendor->id]) }}">View Current Payment</a>
                                    @else
                                        <span class="text-xs text-slate-400">No current bill</span>
                                    @endif
                                    <a class="rounded border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 no-underline hover:bg-slate-50" href="{{ route('vendors.show', $vendor) }}">View Bills</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-10 text-center text-slate-500">No vendors match these filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="vendor-directory-footer">
            <span>Displaying {{ $collectionVendors->firstItem() ?? 0 }} to {{ number_format($collectionVendors->total()) }} registered vendor units</span>
            {{ $collectionVendors->links() }}
        </div>
    </section>

    <details class="mt-5 rounded-lg border border-slate-200 bg-white p-5 shadow-sm" id="new-bill" @if ($errors->any() || request('rental_id')) open @endif>
        <summary class="cursor-pointer text-lg font-bold">Manual exception bill</summary>
        <p class="mt-3 text-sm text-slate-500">
            For an agreed shortened period or legacy rental only. Use Rental billing for regular rent.
            Manual bills do not notify vendors until you click Notify vendor on the bill. Existing overlapping bills are blocked.
        </p>

        <form method="POST" action="{{ route('bills.store') }}" class="portal-form">
            @csrf
            <label class="field">
                Vendor
                <select name="vendor_id" id="bill-vendor" required>
                    <option value="">Select vendor</option>
                    @foreach ($vendors as $vendor)
                        <option value="{{ $vendor->id }}" data-rate="{{ $vendor->monthly_rent }}" @selected(old('vendor_id', request('vendor_id')) == $vendor->id)>
                            {{ $vendor->name }} — {{ $vendor->stall_number ?: 'Unassigned' }} ({{ $vendor->billing_cycle }})
                        </option>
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
                        <option value="{{ $rental->id }}" @selected(old('rental_id', request('rental_id')) == $rental->id)>
                            {{ $rental->vendor->name }} · {{ $rental->stall->stall_number }} · {{ $rental->contract_number }}
                        </option>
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

    <section class="vendor-directory-card mt-5 p-5">
        <div class="panel-title">
            <div>
                <h2>Payment receipts</h2>
                <p>
                    {{ $receipts->total() }} matching receipts in the chart’s payment-date range. Receipt status and assignment filters below do not change the confirmed-collections chart.
                    For unassigned receipts, open the matching bill and choose “Apply existing receipt”.
                </p>
            </div>
        </div>

        <form method="GET" action="{{ route('payments') }}" class="mb-4 flex flex-wrap items-end gap-4 rounded-lg border border-slate-200 bg-slate-50 p-4">
            <x-collection-query :except="['receipt_status', 'assignment']" />
            <label class="field">
                Receipt status
                <select name="receipt_status">
                    <option value="">All statuses</option>
                    @foreach (['Paid' => 'Confirmed', 'Recorded' => 'Unconfirmed', 'Reversed' => 'Reversed'] as $value => $label)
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
                            <td>{{ $payment->receipt_number }}</td>
                            <td>₱{{ number_format((float) $payment->amount, 2) }}</td>
                            <td>{{ $payment->paid_at->format('M d, Y') }}</td>
                            <td>{{ $payment->payment_method ?: 'Unspecified' }}</td>
                            <td>
                                {{ $payment->reference_number ?: '—' }}
                                @if ($payment->proof_path)
                                    <small><a href="{{ route('payments.proof', $payment) }}" target="_blank" rel="noopener">View proof</a></small>
                                @endif
                            </td>
                            <td>{{ $payment->status === 'Paid' ? 'Confirmed' : ($payment->status === 'Recorded' ? 'Pending review' : $payment->status) }}</td>
                            <td>
                                @if ($payment->bill)
                                    <a href="{{ route('bills.show', $payment->bill) }}">#{{ $payment->bill_id }} · {{ $payment->bill->stall_number }}</a>
                                @elseif ($payment->submissionBill)
                                    <a href="{{ route('bills.show', $payment->submissionBill) }}">Review bill #{{ $payment->submission_bill_id }}</a>
                                @else
                                    Unassigned
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8">No receipts match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $receipts->links() }}
    </section>
</x-layouts.admin>
