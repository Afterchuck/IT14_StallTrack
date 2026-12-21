<x-layouts.admin title="Add new vendor" active="vendors">
    {{-- Page heading. --}}
    <div class="page-heading vendor-form-heading">
        <div>
            <h1>
                Add New Vendor
            </h1>
            <p>
                Enter the details below to register a new vendor. Assign a stall afterwards from the Rentals page.
            </p>
        </div>
    </div>

    {{-- Validation errors. --}}
    @if ($errors->any())
        <div class="form-alert portal-alert">
            Please check the highlighted details and try again.
        </div>
    @endif

    {{-- Form to add a vendor: name, contact details, address and ID photo. --}}
    <form method="POST" action="{{ route('vendors.store') }}" class="vendor-form" enctype="multipart/form-data">
        @csrf

        <section class="vendor-panel vendor-details lg:col-span-2">
            <h2>
                Vendor Details
            </h2>

            <div class="form-grid">
                <div class="form-field"><label for="first_name">First name</label><input id="first_name" name="first_name" value="{{ old('first_name') }}" required></div>
                <div class="form-field"><label for="last_name">Last name</label><input id="last_name" name="last_name" value="{{ old('last_name') }}" required></div>
            </div>

            <div class="form-grid">
                <div class="form-field">
                    <label for="contact_number">
                        Contact number
                    </label>
                    <input id="contact_number" name="contact_number" value="{{ old('contact_number') }}" placeholder="(555) 000-0000">
                </div>

                <div class="form-field">
                    <label for="email">
                        Email address
                    </label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="vendor@example.com">
                    <small class="field-help">
                        Creates a vendor login. Leave blank for no login.
                    </small>
                </div>
            </div>

            <div class="form-field full">
                <label for="residential_address">
                    Residential address
                </label>
                <textarea id="residential_address" name="residential_address" placeholder="Enter full address">{{ old('residential_address') }}</textarea>
            </div>

            <div class="form-field full">
                <label for="photo">
                    Vendor photo (ID)
                </label>
                <label class="upload-box" for="photo">
                    <span class="upload-symbol">
                        ↥
                    </span>
                    <strong>
                        Click to upload or drag and drop
                    </strong>
                    <small>
                        SVG, PNG, JPG or GIF (max. 5MB)
                    </small>
                    <input id="photo" name="photo" type="file" accept="image/*">
                </label>
            </div>
        </section>

        {{-- Cancel or save. --}}
        <div class="vendor-form-actions">
            <a href="{{ route('vendors.index') }}">
                Cancel
            </a>
            <button class="black-button" type="submit">
                Save Vendor 
                <span>
                    →
                </span>
            </button>
        </div>
    </form>

</x-layouts.admin>
