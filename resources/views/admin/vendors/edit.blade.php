<x-layouts.admin title="Edit Vendor" active="vendors">
    {{-- Page heading. --}}
    <section class="page-heading"><h1>Edit Vendor Details</h1><p>Update the vendor's contact details and status.</p></section>
    {{-- Validation errors. --}}
    @if ($errors->any())<div class="form-alert" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    {{-- Edit form for the vendor's name, email, phone, address and status. --}}
    <section class="form-panel max-w-4xl"><form class="portal-form" method="POST" action="{{ route('vendors.update', $vendor) }}">@csrf @method('PUT')
        <div class="form-grid"><label class="field">First name<input name="first_name" value="{{ old('first_name', $vendor->first_name) }}" required></label><label class="field">Last name<input name="last_name" value="{{ old('last_name', $vendor->last_name) }}" required></label></div>
        <label class="field">Email<input name="email" type="email" value="{{ old('email', $vendor->email) }}"></label>
        <div class="form-grid"><label class="field">Contact number<input name="contact_number" value="{{ old('contact_number', $vendor->contact_number) }}"></label><label class="field">Status<select name="status"><option value="Active" @selected(old('status', $vendor->status) === 'Active')>Active</option><option value="Inactive" @selected(old('status', $vendor->status) === 'Inactive')>Inactive</option></select></label></div>
        <label class="field">Residential address<textarea name="residential_address">{{ old('residential_address', $vendor->residential_address) }}</textarea></label>
        <label class="field">Date registered<input type="text" value="{{ $vendor->created_at?->format('M d, Y') ?? 'Not recorded' }}" readonly></label>
        {{-- Stall assignments are changed on the Rentals page, not here. --}}
        <p class="m-0 text-sm text-slate-500">Stalls and rentals are managed on the <a class="font-semibold text-emerald-700" href="{{ route('rentals') }}">Rentals page</a>.</p>
        {{-- Cancel or save. --}}
        <div class="form-actions"><a href="{{ route('vendors.show', $vendor) }}">Cancel</a><button class="black-button" type="submit">Save changes</button></div>
    </form></section>
</x-layouts.admin>
