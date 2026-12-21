@props(['payment', 'label' => 'View receipt'])
{{-- Button that opens the vendor's uploaded receipt in a pop-up. --}}
<button type="button" class="cursor-pointer rounded-md border border-emerald-600 bg-white px-2.5 py-1 text-xs font-semibold text-emerald-700 hover:bg-emerald-50" onclick="document.getElementById('proof-dialog-{{ $payment->id }}').showModal()">{{ $label }}</button>
{{-- Pop-up with the receipt image; clicking outside it closes it. --}}
<dialog id="proof-dialog-{{ $payment->id }}" class="m-auto w-full max-w-2xl rounded-xl border border-slate-200 p-5 shadow-xl backdrop:bg-slate-900/60" aria-labelledby="proof-title-{{ $payment->id }}" onclick="if (event.target === this) this.close()">
    <div class="mb-3 flex items-start justify-between gap-4">
        <div>
            <h2 id="proof-title-{{ $payment->id }}" class="m-0 text-lg font-bold">Receipt uploaded by {{ $payment->vendor_name }}</h2>
            <p class="m-0 text-sm text-slate-500">₱{{ number_format((float) $payment->amount, 2) }} · {{ $payment->payment_method ?: 'Unspecified' }} · Ref {{ $payment->reference_number ?: 'not provided' }}</p>
        </div>
        <button type="button" class="cursor-pointer rounded-md border-0 bg-slate-100 px-3 py-1.5 text-sm hover:bg-slate-200" onclick="this.closest('dialog').close()" aria-label="Close">✕</button>
    </div>
    {{-- The image is loaded only when the pop-up opens. --}}
    <img class="max-h-[75vh] w-full rounded-md bg-slate-50 object-contain" src="{{ route('payments.proof', $payment) }}" alt="Receipt uploaded by {{ $payment->vendor_name }}" loading="lazy">
</dialog>
