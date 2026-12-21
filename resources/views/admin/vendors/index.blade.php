<x-layouts.admin title="Vendor Management" active="vendors">
    {{-- Page heading. --}}
    <section class="page-heading">
        <div class="flex items-start gap-4">
            <div class="size-12 rounded-xl bg-emerald-700 flex items-center justify-center text-white shrink-0 shadow-sm">
                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" /></svg>
            </div>
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Vendor Management</h1>
                <p class="text-xs text-slate-500 mt-1 max-w-2xl">Unified control center for digital vendor records, stall inventory allocation, and active rental leasing contracts across all sectors.</p>
            </div>
        </div>
    </section>

    {{-- Success, error, import and validation messages. --}}
    @if (session('success'))
        <div class="success-alert">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="form-alert" role="alert">{{ session('error') }}</div>
    @endif
    @if (session('import_errors'))
        <div class="form-alert" role="alert"><ul>@foreach (session('import_errors') as $importError)<li>Row {{ $importError['row'] }}: {{ $importError['reason'] }}</li>@endforeach</ul></div>
    @endif
    @if ($errors->any())
        <div class="form-alert" role="alert">{{ $errors->first() }}</div>
    @endif

    {{-- Summary cards: registered, active, pending and monthly rent. --}}
    <section class="vendor-summary-grid">
        <article><small>Registered vendors</small><strong>{{ $registeredVendors }}</strong></article>
        <article><small>Active vendors</small><strong>{{ $activeVendors }}</strong></article>
        <article><small>Pending applications</small><strong>{{ $pendingApplications }}</strong></article>
        <article><small>Monthly rent volume</small><strong>₱{{ number_format((float) $monthlyRentVolume, 2) }}</strong></article>
    </section>

    <div class="vendor-management-actions mt-4 flex flex-wrap items-center gap-3">
        <button type="button" class="app-btn-primary cursor-pointer text-sm font-semibold inline-flex items-center gap-2" onclick="openModal('addVendorModal')">
            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
            + Add Vendor
        </button>
        {{-- Hidden CSV import form, started by the Import button. --}}
        <form id="vendorImportForm" class="flex flex-wrap items-center gap-2" method="POST" action="{{ route('vendors.import') }}" enctype="multipart/form-data">
            @csrf
            <button class="vendor-secondary-action inline-flex items-center gap-1.5" type="button" onclick="document.getElementById('vendorImportFile').click()">
                <svg class="size-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16V4m0 0L8 8m4-4 4 4M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3" /></svg>
                Import Vendor Accounts (CSV)
            </button>
            <input id="vendorImportFile" class="hidden" type="file" name="vendor_file" accept=".csv,text/csv" required onchange="if (this.files.length) this.form.requestSubmit()">
            <a class="text-xs text-slate-600 underline" href="{{ route('vendors.import-template') }}">Download CSV template</a>
        </form>
        <p class="basis-full text-xs text-slate-500">CSV columns: first_name, last_name, email, mobile_number (10 digits after +63). Imported accounts will be asked to create a password when they first sign in.</p>
    </div>

    {{-- Search and contract filter; results update without reloading the page. --}}
    <form id="vendorFilterForm" class="vendor-filter-bar mt-5" method="GET" action="{{ route('vendors.index') }}" role="search">
        <label class="vendor-search-control">
            <input name="search" type="search" maxlength="100" value="{{ request('search') }}" placeholder="Search vendor, stall, or section" aria-label="Search vendor, stall, or section" autocomplete="off">
        </label>
        <select name="contract_status" aria-label="Vendor status">
            <option value="">All statuses</option>
            <option value="Active" @selected(request('contract_status') === 'Active')>Active</option>
            <option value="Pending" @selected(request('contract_status') === 'Pending')>Pending</option>
            <option value="Inactive" @selected(request('contract_status') === 'Inactive')>Inactive</option>
        </select>
        <noscript><button class="vendor-secondary-action" type="submit">Filter</button></noscript>
        <a id="vendorFilterReset" href="{{ route('vendors.index') }}">Reset</a>
        <small id="vendorResultCount" role="status">{{ $vendors->total() }} {{ Str::plural('vendor', $vendors->total()) }} found</small>
    </form>

    {{-- Vendor list; the script swaps this section when searching. --}}
    <section id="vendorDirectory" class="vendor-directory-card">
        <div class="vendor-directory-scroll">
            <table class="vendor-directory-table">
                <thead><tr><th>Vendor</th><th>Contact</th><th>Stall</th><th>Section</th><th>Rate</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    {{-- One row per vendor. --}}
                    @forelse ($vendors as $vendor)
                        <tr>
                            <td>
                                <div class="flex items-center gap-3">
                                    <div>
                                        <strong>{{ $vendor->name }}</strong>
                                        <small>{{ $vendor->market_section ? $vendor->market_section : 'No section assigned' }}</small>
                                    </div>
                                </div>
                            </td>
                            <td>{{ $vendor->contact_number ?: 'Not provided' }}</td>
                            <td>{{ $vendor->stall_number ?: 'Pending assignment' }}</td>
                            <td>{{ $vendor->market_section ?: 'Not assigned' }}</td>
                            <td>{{ $vendor->monthly_rent ? '₱'.number_format((float) $vendor->monthly_rent, 2) : 'Not set' }}</td>
                            <td>
                                {{-- Account status drop-down for vendors with a login: Pending, Active (approved) or Not approved. --}}
                                @if ($vendor->user?->role === 'vendor')
                                    @php($isInactive = $vendor->approval_status === 'Approved' && $vendor->status === 'Inactive')
                                    <form method="POST" action="{{ route('vendors.approval.update', $vendor) }}" class="flex items-center gap-1.5" data-approval-form data-vendor-name="{{ $vendor->name }}">
                                        @csrf
                                        @method('PATCH')
                                        <select name="approval_status" class="vendor-approval-select" aria-label="Account status for {{ $vendor->name }}" data-saved-value="{{ $isInactive ? '' : $vendor->approval_status }}" autocomplete="off" required>
                                            @if ($isInactive)
                                                <option value="" selected>Inactive</option>
                                            @endif
                                            <option value="Pending" @selected($vendor->approval_status === 'Pending')>Pending</option>
                                            <option value="Approved" @selected($vendor->approval_status === 'Approved' && ! $isInactive)>{{ $vendor->approval_status === 'Approved' && ! $isInactive ? 'Active' : 'Approved' }}</option>
                                            <option value="Not approved" @selected($vendor->approval_status === 'Not approved')>Not approved</option>
                                        </select>
                                        <noscript><button class="vendor-secondary-action" type="submit">Save</button></noscript>
                                    </form>
                                {{-- Imported or added vendors without a login. --}}
                                @else
                                    <span class="vendor-status-pill {{ $vendor->status === 'Active' ? 'active' : 'pending' }}">{{ $vendor->status }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        class="inline-flex size-8 items-center justify-center rounded border border-slate-300 bg-white text-slate-500 hover:border-emerald-700 hover:bg-emerald-50 hover:text-emerald-700"
                                        onclick="openEditVendorModal(this)"
                                        data-vendor-id="{{ $vendor->id }}"
                                        data-vendor-name="{{ $vendor->name }}"
                                        data-vendor-first-name="{{ $vendor->first_name }}"
                                        data-vendor-last-name="{{ $vendor->last_name }}"
                                        data-vendor-email="{{ $vendor->email }}"
                                        data-vendor-contact-number="{{ $vendor->contact_number }}"
                                        data-vendor-residential-address="{{ $vendor->residential_address }}"
                                        data-vendor-date-registered="{{ $vendor->created_at?->format('M d, Y') }}"
                                        data-vendor-status="{{ $vendor->status }}"
                                        aria-label="Edit {{ $vendor->name }}"
                                        title="Edit vendor"
                                    >
                                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                    </button>
                                    {{-- Delete is only allowed for vendors with no stall or history. --}}
                                    @if ($vendor->stall_number === null && $vendor->rentals_count === 0 && $vendor->payments_count === 0 && $vendor->bills_count === 0)
                                        <button type="button"
                                            class="inline-flex size-8 items-center justify-center rounded border border-rose-200 bg-white text-rose-700 transition hover:bg-rose-50"
                                            data-delete-url="{{ route('vendors.destroy', $vendor) }}"
                                            data-vendor-name="{{ $vendor->name }}"
                                            aria-label="Delete vendor {{ $vendor->name }}"
                                            title="Delete vendor">
                                            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4h6v3m-9 0h12" /></svg>
                                        </button>
                                    @else
                                        <button type="button" disabled class="inline-flex size-8 items-center justify-center rounded border border-slate-200 bg-slate-50 text-slate-300" aria-label="Cannot delete vendor {{ $vendor->name }} because it is linked to a stall or has rental or payment history" title="Vendors linked to a stall or with rental or payment history cannot be deleted. Set them to inactive instead.">
                                            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4h6v3m-9 0h12" /></svg>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    {{-- Message when no vendors match. --}}
                    @empty
                        <tr><td colspan="7">No vendor records found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="vendor-directory-footer">{{ $vendors->links() }}</div>
    </section>

    {{-- Add vendor pop-up, step 1: enter details. --}}
    <div id="addVendorModal" class="app-modal-overlay {{ $errors->any() && old('_form') === 'add_vendor_modal' ? '' : 'hidden' }}" role="dialog" aria-modal="true" aria-labelledby="addVendorTitle">
        <div class="app-modal-panel">
            <div class="app-modal-header">
                <div class="flex items-center gap-3">
                    <div class="app-modal-icon bg-emerald-800">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 7v3m0 0v3m0-3h3m-3 0h-3m-2-4a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" /></svg>
                    </div>
                    <div>
                        <h2 id="addVendorTitle" class="m-0 text-base font-bold text-slate-900">Add Vendor</h2>
                        <p class="m-0 mt-0.5 text-xs text-slate-500">Enter vendor details, then review before saving.</p>
                    </div>
                </div>
                <button type="button" class="app-modal-close" onclick="closeModal('addVendorModal')" aria-label="Close add vendor">&times;</button>
            </div>

            <form id="addVendorForm" method="POST" action="{{ route('vendors.store') }}">
                @csrf
                <input type="hidden" name="_form" value="add_vendor_modal">
                <div class="app-modal-body">
                    @if ($errors->any() && old('_form') === 'add_vendor_modal')
                        <div class="form-alert" role="alert">
                            <strong>Please correct the following:</strong>
                            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                        </div>
                    @endif
                    <div class="app-modal-grid">
                        <label class="app-modal-field"><span>First Name <span class="text-rose-500">*</span></span><input type="text" name="first_name" maxlength="255" value="{{ old('first_name') }}" required></label>
                        <label class="app-modal-field"><span>Last Name <span class="text-rose-500">*</span></span><input type="text" name="last_name" maxlength="255" value="{{ old('last_name') }}" required></label>
                    </div>
                    <div class="app-modal-grid">
                        <label class="app-modal-field"><span>Email</span><input type="email" name="email" maxlength="255" value="{{ old('email') }}"><small class="text-xs font-normal text-slate-500">Creates a vendor login. Leave blank for no login.</small></label>
                        <label class="app-modal-field"><span>Contact Number</span><input type="text" name="contact_number" maxlength="30" value="{{ old('contact_number') }}"></label>
                    </div>
                    <label class="app-modal-field"><span>Residential Address</span><textarea name="residential_address" rows="2" maxlength="1000">{{ old('residential_address') }}</textarea></label>
                </div>
                <div class="app-modal-footer">
                    <button type="button" class="app-btn-cancel" onclick="closeModal('addVendorModal')">Cancel</button>
                    <button type="button" class="app-btn-primary" onclick="reviewNewVendor()">Save &amp; Review Vendor</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Add vendor pop-up, step 2: review and confirm. --}}
    <div id="confirmVendorModal" class="app-modal-overlay hidden" role="dialog" aria-modal="true" aria-labelledby="confirmVendorTitle">
        <div class="app-modal-panel max-w-lg">
            <div class="app-modal-header">
                <div class="flex items-center gap-3">
                    <div class="app-modal-icon bg-emerald-800">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    </div>
                    <div>
                        <h2 id="confirmVendorTitle" class="m-0 text-base font-bold text-slate-900">Confirm Vendor Registration</h2>
                        <p class="m-0 mt-0.5 text-xs text-slate-500">Review the vendor information before adding the record.</p>
                    </div>
                </div>
                <button type="button" class="app-modal-close" onclick="closeModal('confirmVendorModal')" aria-label="Close confirmation">&times;</button>
            </div>
            <div class="app-modal-body space-y-4">
                <div class="app-confirm-card">
                    <div class="app-confirm-row"><div class="app-confirm-label">Vendor</div><div id="cv_name" class="app-confirm-value font-semibold text-slate-900"></div></div>
                    <div class="app-confirm-row"><div class="app-confirm-label">Contact</div><div id="cv_contact" class="app-confirm-value text-slate-700"></div></div>
                </div>
                <label class="flex items-start gap-2.5 text-xs font-medium text-slate-700 cursor-pointer select-none bg-slate-50 p-3 rounded-lg border border-slate-200">
                    <input type="checkbox" id="cv_agree_checkbox" class="accent-emerald-700 size-4 mt-0.5 shrink-0" onchange="toggleVendorSubmitButton()">
                    <span>I confirm that these vendor details are correct and ready to be registered.</span>
                </label>
            </div>
            <div class="app-modal-footer">
                <button type="button" class="app-btn-cancel" onclick="backToNewVendor()">Back to Edit</button>
                <button type="button" id="cv_submit_btn" class="app-btn-primary opacity-50 cursor-not-allowed" disabled onclick="document.getElementById('addVendorForm').submit()">Confirm &amp; Register Vendor</button>
            </div>
        </div>
    </div>

    {{-- Edit vendor pop-up; the form address is filled in for the chosen vendor. --}}
    <div id="editVendorModal" class="app-modal-overlay {{ $errors->any() && old('_form') === 'edit_vendor_modal' ? '' : 'hidden' }}" role="dialog" aria-modal="true" aria-labelledby="editVendorTitle"
        data-old-vendor-id="{{ old('_vendor_id') }}"
        data-old-first-name="{{ old('first_name') }}"
        data-old-last-name="{{ old('last_name') }}"
        data-old-email="{{ old('email') }}"
        data-old-contact-number="{{ old('contact_number') }}"
        data-old-residential-address="{{ old('residential_address') }}"
        data-old-status="{{ old('status') }}">
        <div class="app-modal-panel">
            <div class="app-modal-header">
                <div class="flex items-center gap-3">
                    <div class="app-modal-icon bg-emerald-800">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828z" /></svg>
                    </div>
                    <div>
                        <h2 id="editVendorTitle" class="m-0 text-base font-bold text-slate-900">Edit Vendor</h2>
                        <p class="m-0 mt-0.5 text-xs text-slate-500">Update the vendor's contact details and status.</p>
                    </div>
                </div>
                <button type="button" class="app-modal-close" onclick="closeModal('editVendorModal')" aria-label="Close edit vendor">&times;</button>
            </div>

            <form id="editVendorForm" method="POST" data-update-url-template="{{ route('vendors.update', ['vendor' => '__vendor__']) }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="_form" value="edit_vendor_modal">
                <input type="hidden" name="_vendor_id" id="edit_vendor_id">
                <div class="app-modal-body">
                    @if ($errors->any() && old('_form') === 'edit_vendor_modal')
                        <div class="form-alert" role="alert">
                            <strong>Please correct the following:</strong>
                            <ul>
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <div class="app-modal-grid">
                        <label class="app-modal-field"><span>First Name <span class="text-rose-500">*</span></span><input type="text" name="first_name" id="edit_vendor_first_name" maxlength="255" required></label>
                        <label class="app-modal-field"><span>Last Name <span class="text-rose-500">*</span></span><input type="text" name="last_name" id="edit_vendor_last_name" maxlength="255" required></label>
                        <label class="app-modal-field">
                            <span>Email</span>
                            <input type="email" name="email" id="edit_vendor_email" maxlength="255">
                        </label>
                    </div>
                    <div class="app-modal-grid">
                        <label class="app-modal-field">
                            <span>Contact Number</span>
                            <input type="text" name="contact_number" id="edit_vendor_contact_number" maxlength="30">
                        </label>
                        <label class="app-modal-field">
                            <span>Status <span class="text-rose-500">*</span></span>
                            <select name="status" id="edit_vendor_status" required>
                                <option value="Active">Active</option>
                                <option value="Inactive">Inactive</option>
                            </select>
                        </label>
                    </div>
                    <label class="app-modal-field">
                        <span>Residential Address</span>
                        <textarea name="residential_address" id="edit_vendor_residential_address" rows="2" maxlength="1000"></textarea>
                    </label>
                    <label class="app-modal-field">
                        <span>Date Registered</span>
                        <input type="text" id="edit_vendor_date_registered" readonly>
                    </label>
                    <p class="m-0 text-xs text-slate-500">Stalls and rentals are managed on the <a class="font-semibold text-emerald-700" href="{{ route('rentals') }}">Rentals page</a>.</p>
                </div>
                <div class="app-modal-footer">
                    <button type="button" class="app-btn-cancel" onclick="closeModal('editVendorModal')">Cancel</button>
                    <button type="submit" class="app-btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Delete confirmation pop-up. --}}
    <div id="deleteVendorModal" class="app-modal-overlay hidden" role="dialog" aria-modal="true" aria-labelledby="deleteVendorTitle">
        <div class="app-modal-panel max-w-md">
            <div class="app-modal-header">
                <div class="flex items-center gap-3">
                    <div class="app-modal-icon bg-rose-600">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18.6A1.6 1.6 0 003.2 21h17.6a1.6 1.6 0 001.4-2.4L13.7 3.9a2 2 0 00-3.4 0z" /></svg>
                    </div>
                    <div>
                        <h2 id="deleteVendorTitle" class="m-0 text-base font-bold text-slate-900">Delete vendor?</h2>
                        <p class="m-0 mt-0.5 text-xs text-slate-500">This action cannot be undone. Past rental records are deleted; payment records are retained.</p>
                    </div>
                </div>
                <button type="button" class="app-modal-close" onclick="closeModal('deleteVendorModal')" aria-label="Close delete confirmation">&times;</button>
            </div>
            <div class="app-modal-body">
                <p class="m-0 text-sm text-slate-600">
                    Permanently delete <strong id="deleteVendorName" class="text-slate-900"></strong>'s vendor profile and login?
                </p>
            </div>
            <form id="deleteVendorForm" method="POST">
                @csrf
                @method('DELETE')
                <div class="app-modal-footer sm:justify-end">
                    <button type="button" class="app-btn-cancel" onclick="closeModal('deleteVendorModal')">Cancel</button>
                    <button type="submit" class="min-h-11 cursor-pointer rounded-lg bg-rose-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800">
                        Delete vendor
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- INTERACTIVE MODAL SCRIPTS --}}
    {{-- Page behaviour for the pop-ups, live search and status changes. --}}
    <script>
        {{-- Open or close a pop-up by its id. --}}
        function openModal(modalId) {
            document.getElementById(modalId)?.classList.remove('hidden');
        }

        function closeModal(modalId) {
            document.getElementById(modalId)?.classList.add('hidden');
        }

        {{-- Check the add form, then show its details in the review step. --}}
        function reviewNewVendor() {
            const form = document.getElementById('addVendorForm');
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }

            const formData = new FormData(form);
            document.getElementById('cv_name').textContent = `${formData.get('first_name')} ${formData.get('last_name')}`;
            document.getElementById('cv_contact').textContent = formData.get('email') || formData.get('contact_number') || 'Not provided';
            document.getElementById('cv_agree_checkbox').checked = false;
            toggleVendorSubmitButton();
            closeModal('addVendorModal');
            openModal('confirmVendorModal');
        }

        {{-- Go back from the review step to edit. --}}
        function backToNewVendor() {
            closeModal('confirmVendorModal');
            openModal('addVendorModal');
        }

        {{-- Enable the Confirm button only after the box is ticked. --}}
        function toggleVendorSubmitButton() {
            const isConfirmed = document.getElementById('cv_agree_checkbox').checked;
            const submitButton = document.getElementById('cv_submit_btn');
            submitButton.disabled = !isConfirmed;
            submitButton.classList.toggle('opacity-50', !isConfirmed);
            submitButton.classList.toggle('cursor-not-allowed', !isConfirmed);
        }

        {{-- Fill the edit pop-up with the chosen vendor's details. --}}
        function openEditVendorModal(button) {
            const modal = document.getElementById('editVendorModal');
            const form = document.getElementById('editVendorForm');
            const isRetry = modal.dataset.oldVendorId === button.dataset.vendorId;
            const fields = [
                ['first_name', 'vendorFirstName', 'oldFirstName'],
                ['last_name', 'vendorLastName', 'oldLastName'],
                ['email', 'vendorEmail', 'oldEmail'],
                ['contact_number', 'vendorContactNumber', 'oldContactNumber'],
                ['residential_address', 'vendorResidentialAddress', 'oldResidentialAddress'],
                ['status', 'vendorStatus', 'oldStatus'],
            ];

            form.action = form.dataset.updateUrlTemplate.replace('__vendor__', encodeURIComponent(button.dataset.vendorId));
            document.getElementById('edit_vendor_id').value = button.dataset.vendorId;
            fields.forEach(([field, vendorData, oldData]) => {
                document.getElementById(`edit_vendor_${field}`).value = isRetry
                    ? modal.dataset[oldData]
                    : button.dataset[vendorData] || '';
            });
            document.getElementById('edit_vendor_date_registered').value = button.dataset.vendorDateRegistered || 'Not recorded';

            openModal('editVendorModal');
        }

        {{-- Live search: load matching vendors in the background and replace the list. --}}
        document.addEventListener('DOMContentLoaded', function () {
            const directory = document.getElementById('vendorDirectory');
            const filterForm = document.getElementById('vendorFilterForm');
            let searchTimer;
            let activeRequest;

            async function loadVendors(url) {
                clearTimeout(searchTimer);
                activeRequest?.abort();
                const request = activeRequest = new AbortController();
                directory.setAttribute('aria-busy', 'true');

                try {
                    const response = await fetch(url, { headers: { Accept: 'text/html' }, credentials: 'same-origin', signal: request.signal });
                    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                    const results = page.getElementById('vendorDirectory');

                    if (request.signal.aborted) {
                        return;
                    }
                    if (!response.ok || response.redirected || !results) {
                        throw new Error('Vendor results could not be loaded.');
                    }

                    directory.replaceChildren(...results.childNodes);
                    document.getElementById('vendorResultCount').textContent = page.getElementById('vendorResultCount').textContent;
                    history.replaceState(null, '', url);
                    directory.removeAttribute('aria-busy');
                } catch (error) {
                    if (!request.signal.aborted) {
                        window.location.href = url;
                    }
                }
            }

            {{-- Build the search address from the filters and load the results. --}}
            function searchVendors() {
                const url = new URL(filterForm.action);
                new FormData(filterForm).forEach(function (value, name) {
                    if (value.trim() !== '') {
                        url.searchParams.set(name, value.trim());
                    }
                });
                loadVendors(url.href);
            }

            filterForm.elements.search.addEventListener('input', function () {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(searchVendors, 300);
            });
            filterForm.elements.contract_status.addEventListener('change', searchVendors);
            {{-- Searching and resetting without a full page reload. --}}
            filterForm.addEventListener('submit', function (event) {
                event.preventDefault();
                searchVendors();
            });
            document.getElementById('vendorFilterReset').addEventListener('click', function (event) {
                event.preventDefault();
                filterForm.elements.search.value = '';
                filterForm.elements.contract_status.value = '';
                searchVendors();
            });

            // Leaving the page cancels a search in progress, so it cannot redirect over the new page.
            {{-- Cancel an unfinished search when leaving the page. --}}
            window.addEventListener('beforeunload', function () {
                clearTimeout(searchTimer);
                activeRequest?.abort();
            });

            {{-- Ask before changing an active vendor's status; then save it. --}}
            directory.addEventListener('change', function (event) {
                const statusSelect = event.target.closest('[data-approval-form] select');
                if (!statusSelect || statusSelect.value === '') {
                    return;
                }

                const form = statusSelect.form;
                if (statusSelect.dataset.savedValue === 'Approved' && !confirm(`Change ${form.dataset.vendorName} to ${statusSelect.value}? They will not be able to sign in.`)) {
                    statusSelect.value = statusSelect.dataset.savedValue;

                    return;
                }

                form.action += window.location.search;
                form.submit();
            });

            {{-- Delete buttons and page links inside the list. --}}
            directory.addEventListener('click', function (event) {
                const deleteButton = event.target.closest('[data-delete-url]');
                if (deleteButton) {
                    document.getElementById('deleteVendorForm').action = deleteButton.dataset.deleteUrl;
                    document.getElementById('deleteVendorName').textContent = deleteButton.dataset.vendorName;
                    openModal('deleteVendorModal');

                    return;
                }

                const pageLink = event.target.closest('.vendor-directory-footer a[href]');
                if (pageLink && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
                    event.preventDefault();
                    loadVendors(pageLink.href);
                }
            });

            {{-- Reopen the edit pop-up after a failed save. --}}
            const editModal = document.getElementById('editVendorModal');
            if (editModal.dataset.oldVendorId) {
                const editButton = Array.from(document.querySelectorAll('[data-vendor-id]'))
                    .find(button => button.dataset.vendorId === editModal.dataset.oldVendorId);
                if (editButton) {
                    openEditVendorModal(editButton);
                }
            }
        });
    </script>
</x-layouts.admin>
