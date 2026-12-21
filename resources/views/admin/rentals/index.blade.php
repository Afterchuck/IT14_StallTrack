<x-layouts.admin title="Rental Management" active="rentals">
    {{-- Page heading. --}}
    <section class="page-heading">
        <div class="flex items-start gap-4">
            <div class="size-12 rounded-xl bg-emerald-800 flex items-center justify-center text-white shrink-0 shadow-sm">
                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
            </div>
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Rental Management</h1>
                <p class="text-xs text-slate-500 mt-1 max-w-2xl">Track active leases, rental periods, and official tenancy contract execution across all public market stalls.</p>
            </div>
        </div>
    </section>

    {{-- Success, error and validation messages. --}}
    @if (session('success'))
        <div class="success-alert">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="form-alert" role="alert">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="form-alert" role="alert">{{ $errors->first() }}</div>
    @endif

    {{-- Summary cards: total, active, expiring soon and expired. --}}
    <section class="vendor-summary-grid">
        <article><small>Total contracts</small><strong>{{ $rentalCounts->total }}</strong></article>
        <article><small>Active contracts</small><strong>{{ $rentalCounts->active }}</strong></article>
        <article><small>Expiring soon</small><strong>{{ $expiringSoonCount }}</strong></article>
        <article><small>Expired</small><strong>{{ $rentalCounts->expired }}</strong></article>
    </section>

    {{-- Search and status filter. --}}
    <form method="GET" class="mt-4 flex flex-wrap items-end gap-3">
        <label class="app-modal-field min-w-56">
            <span>Search contracts</span>
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Contract, vendor, stall">
        </label>
        <label class="app-modal-field w-44">
            <span>Status</span>
            <select name="status">
                <option value="">All statuses</option>
                @foreach (['Active', 'Pending', 'Expired', 'Terminated', 'Inactive'] as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="app-btn-primary">Filter</button>
        <a href="{{ route('rentals') }}" class="app-btn-cancel">Clear</a>
    </form>

    <div class="vendor-management-actions mt-4 flex items-center gap-3">
        <button type="button" class="app-btn-primary cursor-pointer text-sm font-semibold inline-flex items-center gap-2" onclick="openModal('addRentalModal')">
            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
            + Add Rental
        </button>
    </div>

    {{-- Contract list. --}}
    <section class="vendor-directory-card mt-5">
        <div class="vendor-directory-scroll">
            <table class="vendor-directory-table">
                <thead><tr><th>Rental</th><th>Vendor</th><th>Stall</th><th>Rental dates</th><th>Monthly rent</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    {{-- One row per contract. --}}
                    @forelse ($rentals as $rental)
                        {{-- Work out whether the contract ends soon, for the status label. --}}
                        @php
                            $isExpiringSoon = $rental->status === 'Active' && $rental->end_date && $rental->end_date->isBetween(today(), today()->addDays(30));
                        @endphp
                        <tr>
                            <td><strong>{{ $rental->contract_number }}</strong></td>
                            <td>{{ $rental->vendor->name }}</td>
                            <td>{{ $rental->stall->stall_number }}</td>
                            <td>{{ $rental->start_date->format('M d, Y') }} – {{ $rental->end_date?->format('M d, Y') ?? 'Month-to-month' }}</td>
                            <td>₱{{ number_format((float) $rental->rent_amount, 2) }} / month</td>
                            <td class="whitespace-nowrap">
                                @if ($isExpiringSoon)
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-700">
                                        <span class="size-1.5 rounded-full bg-indigo-500"></span> Expiring Soon
                                    </span>
                                @elseif ($rental->status === 'Active')
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
                                        <span class="size-1.5 rounded-full bg-emerald-500"></span> Active
                                    </span>
                                @elseif ($rental->status === 'Expired')
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-700">
                                        <span class="size-1.5 rounded-full bg-rose-500"></span> Expired
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">
                                        <span class="size-1.5 rounded-full bg-slate-400"></span> {{ $rental->status }}
                                    </span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    <button type="button"
                                        title="Edit Contract"
                                        aria-label="Edit contract {{ $rental->contract_number }}"
                                        class="inline-flex size-8 items-center justify-center rounded border border-slate-300 bg-white text-slate-500 hover:border-emerald-700 hover:bg-emerald-50 hover:text-emerald-700 transition cursor-pointer"
                                        data-rental-id="{{ $rental->id }}"
                                        onclick='openEditRentalModal(@json($rental))'>
                                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                                    </button>
                                    {{-- Active contracts can be ended (the vendor leaves the stall). --}}
                                    @if ($rental->status === 'Active')
                                        <button type="button" class="app-btn-cancel text-xs"
                                            data-end-rental-url="{{ route('rentals.end', $rental) }}"
                                            data-vendor-name="{{ $rental->vendor->name }}"
                                            data-stall-number="{{ $rental->stall->stall_number }}"
                                            aria-label="End rental for {{ $rental->vendor->name }}"
                                            title="End rental and release stall">End Rental</button>
                                    @endif
                                    {{-- Delete is allowed only without bills, or for terminated contracts. --}}
                                    @if ($rental->bills_count === 0 || $rental->status === 'Terminated')
                                        <button type="button"
                                            class="inline-flex size-8 items-center justify-center rounded border border-rose-200 bg-white text-rose-700 transition hover:bg-rose-50"
                                            data-delete-url="{{ route('rentals.destroy', $rental) }}"
                                            data-contract-number="{{ $rental->contract_number }}"
                                            data-has-bills="{{ $rental->bills_count > 0 ? '1' : '0' }}"
                                            aria-label="Delete rental {{ $rental->contract_number }}"
                                            title="Delete rental">
                                            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4h6v3m-9 0h12" /></svg>
                                        </button>
                                    @else
                                        <button type="button" disabled class="inline-flex size-8 items-center justify-center rounded border border-slate-200 bg-slate-50 text-slate-300" aria-label="Cannot delete rental {{ $rental->contract_number }} because it has billing history" title="End this rental before deleting it. It has billing history.">
                                            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4h6v3m-9 0h12" /></svg>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    {{-- Message when no contracts match. --}}
                    @empty
                        <tr><td colspan="7">No rental contracts have been registered yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="mt-4">{{ $rentals->links() }}</div>

    {{-- MODAL: CREATE RENTAL CONTRACT POP-UP WINDOW --}}
    {{-- Add rental pop-up, step 1: vendor, available stall, rate, status and first due date. --}}
    <div id="addRentalModal" class="app-modal-overlay {{ $errors->any() && old('_form', 'add_rental') === 'add_rental' ? '' : 'hidden' }}" role="dialog" aria-modal="true" aria-label="Create Rental Contract">
        <div class="app-modal-panel">
            <div class="app-modal-header">
                <div class="flex items-center gap-3">
                    <div class="app-modal-icon bg-emerald-800">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-slate-900 m-0">Add Monthly Rental</h2>
                        <p class="text-xs text-slate-500 m-0 mt-0.5">Assign a stall with monthly billing until the vendor leaves.</p>
                    </div>
                </div>
                <button type="button" class="app-modal-close" onclick="closeModal('addRentalModal')">&times;</button>
            </div>

            <form id="addRentalForm" method="POST" action="{{ route('rentals.store') }}" onsubmit="event.preventDefault(); proceedToRentalConfirmation()">
                @csrf
                <input type="hidden" name="_form" value="add_rental">
                <input type="hidden" name="send_initial_bill" id="rental_send_initial_bill" value="{{ old('send_initial_bill', 0) }}">
                <div class="app-modal-body">
                    @if ($errors->any())
                        <div class="form-alert" role="alert">
                            <strong>Please correct the following:</strong>
                            <ul>
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    {{-- Explain why the form cannot be used when there are no available stalls or vendors. --}}
                    @if ($availableStalls->isEmpty())
                        <div class="app-modal-banner" role="status">
                            <p>No stalls are available for a new rental. Register a stall or review existing assignments first.</p>
                            <a class="app-btn-primary" href="{{ route('stalls') }}">Manage stalls</a>
                        </div>
                    @endif
                    @if ($vendors->isEmpty())
                        <div class="app-modal-banner" role="status">
                            <p>No vendors without an active rental are available.</p>
                            <a class="app-btn-cancel" href="{{ route('vendors.index') }}">Manage vendors</a>
                        </div>
                    @endif
                    <div class="space-y-3">
                        <span class="app-modal-section-title">1. Parties & Stall Assignment</span>
                        <div class="app-modal-grid">
                            <label class="app-modal-field">
                                <span>Vendor <span class="text-rose-500">*</span></span>
                                <select name="vendor_id" id="rental_vendor_select" required>
                                    <option value="">Select vendor</option>
                                    @foreach ($vendors as $v)
                                        <option value="{{ $v->id }}" data-name="{{ $v->name }}" data-section="{{ $v->market_section }}" @selected(old('vendor_id') == $v->id)>
                                            {{ $v->name }} ({{ $v->market_section ?: 'Vendor' }})
                                        </option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="app-modal-field">
                                <span>Stall Assignment <span class="text-rose-500">*</span></span>
                                <select name="stall_id" id="rental_stall_select" required>
                                    <option value="">Select available stall</option>
                                    @forelse ($availableStalls as $st)
                                        <option value="{{ $st->id }}"
                                            data-number="{{ $st->stall_number }}"
                                            data-rate="{{ $st->monthly_rate }}"
                                            data-section="{{ $st->market_section }}"
                                            data-location="{{ $st->location }}"
                                            data-dimensions="{{ $st->dimensions }}" @selected(old('stall_id') == $st->id)>
                                            {{ $st->stall_number }} - {{ $st->market_section }} (₱{{ number_format((float) $st->monthly_rate, 2) }})
                                        </option>
                                    @empty
                                        <option value="" disabled>No available stalls in inventory</option>
                                    @endforelse
                                </select>
                            </label>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <span class="app-modal-section-title">2. Monthly Payment Details</span>
                        <div class="app-modal-grid">
                            <label class="app-modal-field">
                                <span>Contract Number</span>
                                <input type="text" id="rental_contract_number" value="Auto-generated on save" readonly aria-describedby="rental_contract_number_help">
                                <small id="rental_contract_number_help" class="text-slate-500">A short unique reference will be assigned automatically.</small>
                            </label>
                            <label class="app-modal-field">
                                <span>Rental Rate (₱ / month) <span class="text-rose-500">*</span></span>
                                <div class="relative">
                                    <span class="absolute top-1/2 left-3 -translate-y-1/2 text-slate-400 font-semibold text-sm">₱</span>
                                    <input type="number" step="0.01" min="0" name="rent_amount" id="rental_rent_amount" class="pl-8" value="{{ old('rent_amount') }}" placeholder="3500.00" readonly required>
                                </div>
                            </label>
                        </div>

                        <div class="app-modal-grid">
                            <label class="app-modal-field">
                                <span>Billing Cycle</span>
                                <input type="text" value="Monthly" readonly aria-label="Billing cycle, Monthly">
                                <input type="hidden" name="billing_cycle" id="rental_billing_cycle" value="Monthly">
                            </label>
                            <label class="app-modal-field">
                                <span>Contract Status <span class="text-rose-500">*</span></span>
                                <select name="status" id="rental_status" required>
                                    @foreach (['Active', 'Pending', 'Inactive'] as $status)
                                        <option value="{{ $status }}" @selected(old('status', 'Active') === $status)>{{ $status }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>

                        <label class="app-modal-field">
                            <span>First Payment Due Date</span>
                            <input type="date" name="initial_bill_due_date" id="rental_initial_bill_due_date" value="{{ old('initial_bill_due_date', today()->addDays(7)->toDateString()) }}" min="{{ today()->toDateString() }}">
                            <small class="text-slate-500">Used only when you send the first bill with this contract.</small>
                        </label>

                        <input type="hidden" name="start_date" id="rental_start_date" value="{{ old('start_date', today()->toDateString()) }}">

                        <div class="app-modal-banner">
                            <span class="text-slate-700 font-medium">Deposit estimate (2 billing cycles; not recorded):</span>
                            <strong id="rental_deposit_display" class="text-emerald-700 font-bold text-sm">₱0.00</strong>
                        </div>
                    </div>
                </div>

                <div class="app-modal-footer">
                    <button type="button" class="app-btn-cancel" onclick="closeModal('addRentalModal')">Cancel</button>
                    <button type="submit" class="app-btn-primary" @disabled($availableStalls->isEmpty() || $vendors->isEmpty())>Save & Review Contract</button>
                </div>
            </form>
        </div>
    </div>

    {{-- CONFIRM RENTAL CONTRACT POPUP WINDOW --}}
    {{-- Add rental pop-up, step 2: review, optionally send the first bill, and confirm. --}}
    <div id="confirmRentalModal" class="app-modal-overlay hidden">
        <div class="app-modal-panel">
            <div class="app-modal-header">
                <div class="flex items-center gap-3">
                    <div class="app-modal-icon bg-emerald-800">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-slate-900 m-0">Confirm Contract & Lease Execution</h2>
                        <p class="text-xs text-slate-500 m-0 mt-0.5">Review tenancy agreement terms before committing contract to database.</p>
                    </div>
                </div>
                <button type="button" class="app-modal-close" onclick="closeModal('confirmRentalModal')">&times;</button>
            </div>

            <div class="app-modal-body space-y-4">
                <div class="app-confirm-card">
                    <div class="app-confirm-row">
                        <div class="app-confirm-label">Vendor & Stall Allocation</div>
                        <div class="app-confirm-value">
                            <span id="cr_vendor_name" class="font-bold text-slate-900 block text-sm"></span>
                            <div class="flex flex-wrap items-center gap-2 mt-1">
                                <span id="cr_stall_pill" class="app-stall-pill"></span>
                                <span id="cr_stall_details" class="text-slate-500 text-xs"></span>
                            </div>
                        </div>
                    </div>
                    <div class="app-confirm-row">
                        <div class="app-confirm-label">Financial Terms</div>
                        <div class="app-confirm-value">
                            <span id="cr_rate_text" class="font-bold text-slate-900 block text-sm"></span>
                            <span id="cr_deposit_text" class="text-slate-500 text-xs block"></span>
                        </div>
                    </div>
                    <div class="app-confirm-row">
                        <div class="app-confirm-label">Monthly Rental</div>
                        <div class="app-confirm-value">
                            <span id="cr_tenure_dates" class="font-bold text-slate-900 block text-sm"></span>
                            <span id="cr_duration_text" class="text-slate-500 text-xs block">Continues month to month until ended.</span>
                        </div>
                    </div>
                    <div class="app-confirm-row">
                        <div class="app-confirm-label">Contract Reference</div>
                        <div class="app-confirm-value">
                            <span id="cr_contract_number" class="font-mono text-emerald-800 font-bold block text-sm"></span>
                            <span id="cr_cycle_text" class="text-slate-500 text-xs block"></span>
                        </div>
                    </div>
                </div>

                <div class="app-notice-box">
                    <svg class="size-5 text-sky-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    <p id="rental_status_notice" class="m-0 leading-relaxed text-slate-700">
                        An active contract occupies the stall. Pending and inactive contracts do not reserve it.
                    </p>
                </div>

                <label id="cr_send_initial_bill_label" class="flex items-start gap-2.5 text-xs font-medium text-slate-700 cursor-pointer select-none bg-sky-50 p-3 rounded-lg border border-sky-200">
                    <input type="checkbox" id="cr_send_initial_bill_checkbox" class="accent-emerald-700 size-4 mt-0.5 shrink-0" onchange="toggleInitialBillNotification()">
                    <span id="cr_send_initial_bill_text">Notify the vendor and send the first rental bill.</span>
                </label>

                <label class="flex items-start gap-2.5 text-xs font-medium text-slate-700 cursor-pointer select-none bg-slate-50 p-3 rounded-lg border border-slate-200">
                    <input type="checkbox" id="cr_agree_checkbox" class="accent-emerald-700 size-4 mt-0.5 shrink-0" onchange="toggleRentalSubmitButton()">
                    <span>I confirm that the tenancy terms, vendor credentials, and stall specifications have been verified against municipal records.</span>
                </label>
            </div>

            <div class="app-modal-footer">
                <button type="button" class="app-btn-cancel" onclick="backToEditRental()">Back to Edit</button>
                <button type="button" id="cr_submit_btn" class="app-btn-primary opacity-50 cursor-not-allowed" disabled onclick="executeRentalSubmit()">
                    Confirm & Execute Contract
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                </button>
            </div>
        </div>
    </div>

    {{-- Edit rental pop-up; the form address is filled in for the chosen contract. --}}
    <div id="editRentalModal" class="app-modal-overlay hidden" role="dialog" aria-modal="true" aria-labelledby="editRentalTitle"
        data-old-rental-id="{{ old('_rental_id') }}"
        data-old-vendor-id="{{ old('vendor_id') }}"
        data-old-stall-id="{{ old('stall_id') }}"
        data-old-start-date="{{ old('start_date') }}"
        data-old-rent-amount="{{ old('rent_amount') }}"
        data-old-status="{{ old('status') }}">
        <div class="app-modal-panel">
            <div class="app-modal-header">
                <div class="flex items-center gap-3">
                    <div class="app-modal-icon bg-emerald-800">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                    </div>
                    <div>
                        <h2 id="editRentalTitle" class="m-0 text-base font-bold text-slate-900">Edit Rental Contract</h2>
                        <p class="m-0 mt-0.5 text-xs text-slate-500">Update the vendor, stall assignment, dates, and financial terms.</p>
                    </div>
                </div>
                <button type="button" class="app-modal-close" onclick="closeModal('editRentalModal')" aria-label="Close edit rental">&times;</button>
            </div>

            <form id="editRentalForm" method="POST" data-update-url-template="{{ route('rentals.update', ['rental' => '__rental__']) }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="_form" value="edit_rental">
                <input type="hidden" name="_rental_id" id="edit_rental_id">
                <div class="app-modal-body">
                    <div class="app-modal-grid">
                        <label class="app-modal-field">
                            <span>Contract Number</span>
                            <input type="text" id="edit_rental_contract_number" readonly>
                        </label>
                        <label class="app-modal-field">
                            <span>Vendor <span class="text-rose-500">*</span></span>
                            <select name="vendor_id" id="edit_rental_vendor_id" required>
                                @foreach ($allVendors as $vendor)
                                    <option value="{{ $vendor->id }}">{{ $vendor->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <div class="app-modal-grid">
                        <label class="app-modal-field">
                            <span>Stall <span class="text-rose-500">*</span></span>
                            <select name="stall_id" id="edit_rental_stall_id" required>
                                @foreach ($stalls as $stall)
                                    <option value="{{ $stall->id }}" data-rate="{{ $stall->monthly_rate }}">{{ $stall->stall_number }} — {{ $stall->market_section }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="app-modal-field">
                            <span>Rental Rate (₱ / month) <span class="text-rose-500">*</span></span>
                            <input type="number" name="rent_amount" id="edit_rental_rent_amount" min="0" step="0.01" readonly required>
                        </label>
                    </div>
                    <div class="app-modal-grid">
                        <label class="app-modal-field">
                            <span>Billing Cycle</span>
                            <input type="text" value="Monthly" readonly aria-label="Billing cycle, Monthly">
                            <input type="hidden" name="billing_cycle" id="edit_rental_billing_cycle" value="Monthly">
                        </label>
                        <label class="app-modal-field">
                            <span>Contract Status <span class="text-rose-500">*</span></span>
                            <select name="status" id="edit_rental_status" required>
                                @foreach (['Active', 'Pending', 'Expired', 'Terminated', 'Inactive'] as $status)
                                    <option value="{{ $status }}">{{ $status }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <input type="hidden" name="start_date" id="edit_rental_start_date">
                </div>
                <div class="app-modal-footer">
                    <button type="button" class="app-btn-cancel" onclick="closeModal('editRentalModal')">Cancel</button>
                    <button type="submit" class="app-btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    {{-- End rental confirmation pop-up. --}}
    <div id="endRentalModal" class="app-modal-overlay hidden" role="dialog" aria-modal="true" aria-labelledby="endRentalTitle">
        <div class="app-modal-panel max-w-md">
            <div class="app-modal-header">
                <div>
                    <h2 id="endRentalTitle" class="m-0 text-base font-bold text-slate-900">End monthly rental?</h2>
                    <p class="m-0 mt-0.5 text-xs text-slate-500">Record the vendor's departure and release the stall.</p>
                </div>
                <button type="button" class="app-modal-close" onclick="closeModal('endRentalModal')" aria-label="Close end rental confirmation">&times;</button>
            </div>
            <div class="app-modal-body">
                <p class="m-0 text-sm text-slate-600">End <strong id="endRentalVendorName"></strong>'s rental of stall <strong id="endRentalStallNumber"></strong> effective today? Future monthly bills will stop.</p>
            </div>
            <form id="endRentalForm" method="POST">
                @csrf
                <div class="app-modal-footer">
                    <button type="button" class="app-btn-cancel" onclick="closeModal('endRentalModal')">Cancel</button>
                    <button type="submit" class="app-btn-primary">End Rental</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Delete rental confirmation pop-up. --}}
    <div id="deleteRentalModal" class="app-modal-overlay hidden" role="dialog" aria-modal="true" aria-labelledby="deleteRentalTitle">
        <div class="app-modal-panel max-w-md">
            <div class="app-modal-header">
                <div class="flex items-center gap-3">
                    <div class="app-modal-icon bg-rose-600">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18.6A1.6 1.6 0 003.2 21h17.6a1.6 1.6 0 001.4-2.4L13.7 3.9a2 2 0 00-3.4 0z" /></svg>
                    </div>
                    <div>
                        <h2 id="deleteRentalTitle" class="m-0 text-base font-bold text-slate-900">Delete rental?</h2>
                        <p class="m-0 mt-0.5 text-xs text-slate-500">This action cannot be undone.</p>
                    </div>
                </div>
                <button type="button" class="app-modal-close" onclick="closeModal('deleteRentalModal')" aria-label="Close delete confirmation">&times;</button>
            </div>
            <div class="app-modal-body">
                <p class="m-0 text-sm text-slate-600">
                    Are you sure you want to permanently delete rental contract <strong id="deleteRentalContractNumber" class="text-slate-900"></strong>?
                </p>
                <p id="deleteRentalBillsNote" class="mb-0 mt-3 text-sm text-slate-600" hidden>Its bills, payments and any unpaid balance will stay on the vendor's record.</p>
            </div>
            <form id="deleteRentalForm" method="POST">
                @csrf
                @method('DELETE')
                <div class="app-modal-footer sm:justify-end">
                    <button type="button" class="app-btn-cancel" onclick="closeModal('deleteRentalModal')">Cancel</button>
                    <button type="submit" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border-0 bg-rose-700 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-800">
                        Delete rental
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Page behaviour for the rental pop-ups. --}}
    <script>
        {{-- Open or close a pop-up by its id. --}}
        function openModal(modalId) {
            document.getElementById(modalId)?.classList.remove('hidden');
        }

        function closeModal(modalId) {
            document.getElementById(modalId)?.classList.add('hidden');
        }

        {{-- Fill the edit pop-up with the chosen contract's details. --}}
        function openEditRentalModal(rental) {
            const form = document.getElementById('editRentalForm');
            const modal = document.getElementById('editRentalModal');
            const isRetry = modal.dataset.oldRentalId === String(rental.id);

            form.action = form.dataset.updateUrlTemplate.replace('__rental__', encodeURIComponent(rental.id));
            document.getElementById('edit_rental_id').value = rental.id;
            document.getElementById('edit_rental_contract_number').value = rental.contract_number;
            document.getElementById('edit_rental_vendor_id').value = isRetry ? modal.dataset.oldVendorId : rental.vendor_id;
            document.getElementById('edit_rental_stall_id').value = isRetry ? modal.dataset.oldStallId : rental.stall_id;
            updateEditRentalRate();
            document.getElementById('edit_rental_billing_cycle').value = 'Monthly';
            document.getElementById('edit_rental_status').value = isRetry ? modal.dataset.oldStatus : rental.status;
            document.getElementById('edit_rental_start_date').value = (isRetry ? modal.dataset.oldStartDate : rental.start_date).slice(0, 10);

            openModal('editRentalModal');
        }

        {{-- Use the chosen stall's monthly rate as the rent in the edit pop-up. --}}
        function updateEditRentalRate() {
            const stallSelect = document.getElementById('edit_rental_stall_id');
            const rentInput = document.getElementById('edit_rental_rent_amount');
            const selectedStall = stallSelect.options[stallSelect.selectedIndex];

            rentInput.value = selectedStall?.dataset.rate ? parseFloat(selectedStall.dataset.rate).toFixed(2) : '';
        }

        {{-- Fill in the rent and deposit estimate as stalls are chosen, reopen the edit pop-up after a failed save, and wire up the End and Delete buttons. --}}
        document.addEventListener('DOMContentLoaded', function () {
            const stallSelect = document.getElementById('rental_stall_select');
            const rentInput = document.getElementById('rental_rent_amount');
            const depositDisplay = document.getElementById('rental_deposit_display');

            function updateDeposit() {
                const rate = parseFloat(rentInput.value) || 0;
                const deposit = rate * 2;
                depositDisplay.textContent = '₱' + deposit.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            if (stallSelect) {
                stallSelect.addEventListener('change', function () {
                    const opt = this.options[this.selectedIndex];
                    rentInput.value = opt?.dataset.rate ? parseFloat(opt.dataset.rate).toFixed(2) : '';
                    updateDeposit();
                });
            }

            document.getElementById('edit_rental_stall_id')?.addEventListener('change', updateEditRentalRate);

            if (rentInput) {
                rentInput.addEventListener('input', updateDeposit);
            }
            stallSelect?.dispatchEvent(new Event('change'));
            updateDeposit();
            const editModal = document.getElementById('editRentalModal');
            if (editModal.dataset.oldRentalId) {
                const editButton = Array.from(document.querySelectorAll('[data-rental-id]'))
                    .find(button => button.dataset.rentalId === editModal.dataset.oldRentalId);
                if (editButton) {
                    editButton.click();
                }
            }

            document.querySelectorAll('[data-delete-url]').forEach(function (button) {
                button.addEventListener('click', function () {
                    document.getElementById('deleteRentalForm').action = button.dataset.deleteUrl;
                    document.getElementById('deleteRentalContractNumber').textContent = button.dataset.contractNumber;
                    document.getElementById('deleteRentalBillsNote').hidden = button.dataset.hasBills !== '1';
                    openModal('deleteRentalModal');
                });
            });

            document.querySelectorAll('[data-end-rental-url]').forEach(function (button) {
                button.addEventListener('click', function () {
                    document.getElementById('endRentalForm').action = button.dataset.endRentalUrl;
                    document.getElementById('endRentalVendorName').textContent = button.dataset.vendorName;
                    document.getElementById('endRentalStallNumber').textContent = button.dataset.stallNumber;
                    openModal('endRentalModal');
                });
            });
        });

        {{-- Check the add form, then show its details in the review step. --}}
        function proceedToRentalConfirmation() {
            const form = document.getElementById('addRentalForm');
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }

            const vendorSelect = document.getElementById('rental_vendor_select');
            const vendorOpt = vendorSelect.options[vendorSelect.selectedIndex];
            const vendorName = vendorOpt.dataset.name || vendorOpt.text;

            const stallSelect = document.getElementById('rental_stall_select');
            const stallOpt = stallSelect.options[stallSelect.selectedIndex];
            const stallNumber = stallOpt.dataset.number || 'Stall';
            const stallDetails = `${stallOpt.dataset.section || ''} · ${stallOpt.dataset.dimensions || ''} · ${stallOpt.dataset.location || ''}`;

            const rate = parseFloat(document.getElementById('rental_rent_amount').value) || 0;
            const deposit = rate * 2;
            const contractNumber = 'Assigned automatically after saving';
            const cycle = document.getElementById('rental_billing_cycle').value;
            const startDate = document.getElementById('rental_start_date').value;
            const dueDate = document.getElementById('rental_initial_bill_due_date').value;

            document.getElementById('cr_vendor_name').textContent = vendorName;
            document.getElementById('cr_stall_pill').textContent = `Stall ${stallNumber}`;
            document.getElementById('cr_stall_details').textContent = stallDetails;

            const formattedRate = '₱' + rate.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const formattedDeposit = '₱' + deposit.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            document.getElementById('cr_rate_text').textContent = `${formattedRate} / ${cycle}`;
            document.getElementById('cr_deposit_text').textContent = 'Deposit estimate: ' + formattedDeposit + ' (2 billing cycles; not recorded)';
            const status = document.getElementById('rental_status').value;
            document.getElementById('rental_status_notice').textContent = status === 'Active'
                ? 'Confirming creates an active rental and marks this stall as occupied.'
                : 'Confirming creates a ' + status.toLowerCase() + ' contract. The stall remains available.';

            const startFormatted = new Date(startDate).toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' });
            document.getElementById('cr_tenure_dates').textContent = `Monthly from ${startFormatted}; ends when the vendor leaves`;
            document.getElementById('cr_contract_number').textContent = contractNumber;
            document.getElementById('cr_cycle_text').textContent = `Billing Schedule: ${cycle}`;

            const dueFormatted = new Date(`${dueDate}T00:00:00`).toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' });
            const sendBillCheckbox = document.getElementById('cr_send_initial_bill_checkbox');
            const sendBillLabel = document.getElementById('cr_send_initial_bill_label');
            const sendBillText = document.getElementById('cr_send_initial_bill_text');
            sendBillCheckbox.checked = document.getElementById('rental_send_initial_bill').value === '1';
            sendBillCheckbox.disabled = status !== 'Active';
            sendBillLabel.classList.toggle('opacity-50', status !== 'Active');
            sendBillLabel.classList.toggle('cursor-not-allowed', status !== 'Active');
            sendBillText.textContent = status === 'Active'
                ? `Notify ${vendorName} and send the first ${formattedRate} ${cycle.toLowerCase()} bill, due ${dueFormatted}. The vendor can open and pay it in their portal.`
                : 'Vendor billing is available once this contract is active.';
            toggleInitialBillNotification();

            const agreeCheckbox = document.getElementById('cr_agree_checkbox');
            agreeCheckbox.checked = false;
            toggleRentalSubmitButton();

            closeModal('addRentalModal');
            openModal('confirmRentalModal');
        }

        {{-- Go back from the review step to edit. --}}
        function backToEditRental() {
            closeModal('confirmRentalModal');
            openModal('addRentalModal');
        }

        {{-- Enable the Confirm button only after the box is ticked. --}}
        function toggleRentalSubmitButton() {
            const checked = document.getElementById('cr_agree_checkbox').checked;
            const submitBtn = document.getElementById('cr_submit_btn');
            submitBtn.disabled = !checked;
            if (checked) {
                submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
            } else {
                submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
            }
        }

        {{-- Show or hide the first-bill notice. --}}
        function toggleInitialBillNotification() {
            const checkbox = document.getElementById('cr_send_initial_bill_checkbox');
            document.getElementById('rental_send_initial_bill').value = checkbox.checked && !checkbox.disabled ? '1' : '0';
        }

        {{-- Submit the add form. --}}
        function executeRentalSubmit() {
            if (!document.getElementById('cr_agree_checkbox').checked) {
                return;
            }
            const form = document.getElementById('addRentalForm');
            if (!form.checkValidity()) {
                backToEditRental();
                form.reportValidity();
                return;
            }
            const button = document.getElementById('cr_submit_btn');
            button.disabled = true;
            button.textContent = 'Saving contract…';
            HTMLFormElement.prototype.submit.call(form);
        }
    </script>
</x-layouts.admin>
