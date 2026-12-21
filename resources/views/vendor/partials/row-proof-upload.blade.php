@php($reopen = (string) old('payment_id') === (string) $payment->id)
<button type="button" class="inline-flex cursor-pointer items-center gap-1.5 rounded-md border border-emerald-700 bg-emerald-700 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-emerald-800" onclick="document.getElementById('row-proof-{{ $payment->id }}').showModal()">
    <svg class="size-3.5 shrink-0 fill-none stroke-current stroke-2" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V4m0 0-4 4m4-4 4 4M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3" /></svg>
    {{ $payment->proof_path ? 'Replace receipt' : 'Upload receipt' }}
</button>
{{-- Pop-up for uploading an e-wallet receipt for one payment in the history list. --}}
<dialog id="row-proof-{{ $payment->id }}" class="m-auto w-full max-w-lg rounded-lg border border-slate-200 p-5 shadow-2xl backdrop:bg-slate-950/70" aria-labelledby="row-proof-title-{{ $payment->id }}" onclick="if (event.target === this) this.close()">
    <div class="flex items-start justify-between gap-4">
        <div>
            <h2 id="row-proof-title-{{ $payment->id }}" class="m-0 text-base font-bold text-slate-900">Upload e-wallet receipt</h2>
            <p class="mb-0 mt-1 text-sm text-slate-600">For {{ $payment->stalltrack_reference }} · PHP {{ number_format((float) $payment->amount, 2) }}</p>
        </div>
        <button type="button" class="cursor-pointer border-0 bg-transparent text-2xl leading-none text-slate-500 hover:text-slate-800" onclick="this.closest('dialog').close()" aria-label="Close">&times;</button>
    </div>

    {{-- Errors from the last attempt, shown only in this payment's pop-up. --}}
    @if ($reopen && $errors->any())
        <div class="mt-3 rounded-md border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert"><ul class="m-0 list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    {{-- Upload form: receipt image, reference number and account details. --}}
    <form method="POST" action="{{ route('vendor.payment.proof.store') }}" enctype="multipart/form-data" class="mt-4 grid gap-4">
        @csrf
        <input type="hidden" name="payment_id" value="{{ $payment->id }}">
        <label class="block text-xs font-semibold text-slate-600">Account name
            <input name="account_name" type="text" maxlength="120" value="{{ $reopen ? old('account_name') : $payment->account_name }}" placeholder="Name shown on your receipt" class="mt-2 h-11 w-full rounded-md border border-slate-300 px-3 text-sm" required>
        </label>
        <label class="block text-xs font-semibold text-slate-600">Reference number
            <input name="reference_number" type="text" maxlength="100" value="{{ $reopen ? old('reference_number') : $payment->reference_number }}" placeholder="Reference shown on your receipt" class="mt-2 h-11 w-full rounded-md border border-slate-300 px-3 text-sm" required>
        </label>
        <div>
            <span class="block text-xs font-semibold text-slate-600">Receipt image</span>
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <input id="row-proof-file-{{ $payment->id }}" name="proof" type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="sr-only" @required(! $payment->proof_path) data-row-proof-input>
                <label for="row-proof-file-{{ $payment->id }}" class="inline-flex cursor-pointer items-center gap-2 rounded-md border border-emerald-700 bg-white px-4 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-50">
                    <svg class="size-4 shrink-0 fill-none stroke-current stroke-2" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H4zM4 15l4-4 4 4 3-3 5 5M15 9h.01" /></svg>
                    Choose file
                </label>
                <span class="min-w-0 truncate text-xs text-slate-500" data-row-proof-filename>{{ $payment->proof_path ? 'A receipt is already uploaded. Choose a new one to replace it.' : 'No file chosen' }}</span>
            </div>
            <small class="mt-1 block text-xs text-slate-500">JPG or PNG, up to 5 MB.</small>
            <img class="mt-3 hidden max-h-56 w-full rounded-md border border-slate-200 bg-slate-50 object-contain" alt="Selected receipt preview" data-row-proof-preview>
        </div>
        <button class="w-full cursor-pointer rounded-md bg-emerald-800 px-4 py-3 text-sm font-bold text-white hover:bg-emerald-900" type="submit">Upload receipt</button>
    </form>
</dialog>
@once
    {{-- Show a preview of the chosen image before uploading. --}}
    <script>
        document.addEventListener('change', (event) => {
            const input = event.target.closest('[data-row-proof-input]');
            if (! input) {
                return;
            }
            const form = input.closest('form');
            const filename = form.querySelector('[data-row-proof-filename]');
            const preview = form.querySelector('[data-row-proof-preview]');
            const file = input.files[0];

            input.setCustomValidity('');
            preview.classList.add('hidden');
            preview.removeAttribute('src');
            filename.textContent = 'No file chosen';
            if (! file) {
                return;
            }
            if (! ['image/jpeg', 'image/png'].includes(file.type) || file.size > 5 * 1024 * 1024) {
                input.value = '';
                input.setCustomValidity('Choose a JPG or PNG image smaller than 5 MB.');
                input.reportValidity();
                filename.textContent = 'Only JPG or PNG images up to 5 MB can be uploaded.';

                return;
            }
            filename.textContent = file.name;
            preview.src = URL.createObjectURL(file);
            preview.classList.remove('hidden');
        });
    </script>
@endonce
{{-- Reopen the pop-up after a failed upload so the vendor can fix it. --}}
@if ($reopen)
    <script>document.getElementById('row-proof-{{ $payment->id }}').showModal();</script>
@endif
