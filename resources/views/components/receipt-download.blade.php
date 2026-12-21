@props(['payment', 'bill' => null])

{{-- Confirmed payments get View and Download receipt links; staff and vendors use different routes. --}}
@if ($payment->hasOfficialReceipt())
    @php($isStaff = in_array(auth()->user()?->role, ['admin', 'collector'], true))
    <span class="inline-flex flex-wrap gap-2 text-xs font-semibold">
        <a class="text-emerald-700" href="{{ $isStaff ? route('payments.receipt.show', $payment) : route('vendor.payment.receipt', $payment) }}">View</a>
        <a class="text-slate-600" href="{{ $isStaff ? route('payments.receipt.download', $payment) : route('vendor.payment.receipt.download', $payment) }}">Image</a>
    </span>
{{-- Not confirmed yet, so no official receipt. --}}
@else
    <span class="text-xs text-slate-500">{{ $payment->status === 'Recorded' ? 'Pending confirmation' : 'Receipt unavailable' }}</span>
@endif
