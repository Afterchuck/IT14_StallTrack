<x-layouts.vendor title="Rental bill" active="payments">
    {{-- Bill details for the vendor. --}}
    <section class="mx-auto flex max-w-6xl flex-col gap-5 p-4 sm:p-5 md:p-8">
        <div><h1 class="text-2xl font-bold">Bill #{{ $bill->id }} · Stall {{ $bill->stall_number ?: 'Unassigned' }}</h1><p>{{ $bill->vendor_name }} @if ($bill->contract_number)· Contract {{ $bill->contract_number }}@endif</p></div>
        <div class="rounded-xl border border-slate-200 bg-white p-5"><x-bill-table :bills="collect([$bill])" /></div>
        {{-- Unpaid bills show the balance and a Pay button; paid bills say so. --}}
        @if (\App\Models\Bill::cents($bill->balance) > 0)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                <p class="m-0 text-sm text-emerald-900">Remaining balance: <strong>₱{{ number_format((float) $bill->balance, 2) }}</strong>. You can pay the full balance or part of it now, and pay the rest later.</p>
                <a class="rounded-md bg-emerald-800 px-4 py-2.5 text-sm font-semibold text-white no-underline hover:bg-emerald-900" href="{{ route('vendor.payment.create', ['bill' => $bill->id]) }}">Pay this bill</a>
            </div>
        @else
            <p class="m-0 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-900">This bill is fully paid. No further payment is needed.</p>
        @endif
        <p class="text-sm text-slate-600">Each payment is listed separately. Only confirmed payments reduce this bill’s balance; contact the office if a receipt is missing or incorrect.</p>
        {{-- Every payment made toward this bill, including pending and rejected ones. --}}
        <section class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="mb-4 text-lg font-bold">Payment history for this bill</h2>
            <div class="overflow-x-auto"><table class="w-full min-w-[720px] text-left text-sm">
                <thead><tr><th class="p-2">Receipt</th><th class="p-2">Date</th><th class="p-2">Method</th><th class="p-2">Transaction reference</th><th class="p-2">Amount</th><th class="p-2">Status</th><th class="p-2">Export</th></tr></thead>
                <tbody>@forelse ($transactions as $payment)<tr class="border-t border-slate-100"><td class="p-2">{{ $payment->stalltrack_reference }}</td><td class="p-2">{{ $payment->paid_at->format('M d, Y') }}</td><td class="p-2">{{ $payment->payment_method ?: 'Unspecified' }}</td><td class="p-2">{{ $payment->reference_number ?: '—' }}</td><td class="p-2">₱{{ number_format((float) $payment->amount, 2) }}</td><td class="p-2">{{ match ($payment->status) { 'Paid' => 'Confirmed', 'Recorded' => 'Awaiting cash collection', default => $payment->status } }}</td><td class="p-2"><x-receipt-download :payment="$payment" :bill="$bill" /></td></tr>
                @empty<tr><td colspan="7" class="p-2">No payments recorded yet.</td></tr>@endforelse</tbody>
            </table></div>
        </section>
    </section>
</x-layouts.vendor>
