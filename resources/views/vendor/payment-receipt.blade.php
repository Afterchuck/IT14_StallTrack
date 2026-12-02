<x-layouts.vendor title="Official Payment Receipt" active="payments">
    <style>
        @media print {
            body { background: #fff !important; }
            .no-print, .vendor-portal > div > aside, main > header, main > nav { display: none !important; }
            main, .receipt-page { width: 100% !important; max-width: none !important; margin: 0 !important; padding: 0 !important; }
            .receipt-card { border: 0 !important; box-shadow: none !important; }
        }
    </style>
    <div class="receipt-page mx-auto max-w-3xl px-5 py-8 md:px-8">
        <div class="no-print mb-4 flex flex-wrap items-center justify-between gap-3"><a class="text-sm font-semibold text-emerald-800" href="{{ route('vendor.payments') }}">← Back to payments</a><div class="flex gap-2"><button class="rounded-md border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700" type="button" onclick="window.print()">Download PDF</button><button class="rounded-md bg-emerald-800 px-4 py-2 text-sm font-semibold text-white" type="button" onclick="window.print()">Print receipt</button></div></div>
        <article class="receipt-card rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-10">
            <header class="text-center">
                <div class="mx-auto grid size-14 place-items-center rounded-full bg-emerald-100 text-2xl font-bold text-emerald-800" aria-hidden="true">✓</div>
                <p class="mb-0 mt-4 text-[10px] font-bold uppercase tracking-[.14em] text-emerald-800">Payment confirmed</p>
                <h1 class="mb-0 mt-2 text-2xl font-bold text-slate-900">Stall Rent Payment Receipt</h1>
                <p class="mb-0 mt-1 text-sm text-slate-500">StallTrack · Vendor payment record</p>
                <small class="mt-6 block text-[10px] font-semibold uppercase tracking-wide text-slate-400">Total amount paid</small>
                <strong class="mt-1 block font-mono text-4xl font-bold text-emerald-900">₱{{ number_format((float) $payment->amount, 2) }}</strong>
            </header>
            <dl class="mt-8 grid grid-cols-[minmax(0,1fr)_auto] gap-x-5 gap-y-4 rounded-lg bg-slate-50 p-5 text-sm">
                <dt class="text-slate-500">Receipt number</dt><dd class="m-0 text-right font-semibold text-slate-900">{{ $payment->receipt_number }}</dd>
                <dt class="text-slate-500">Date received</dt><dd class="m-0 text-right font-semibold text-slate-900">{{ $payment->paid_at->format('M d, Y') }}</dd>
                <dt class="text-slate-500">Payment method</dt><dd class="m-0 text-right font-semibold text-slate-900">{{ $payment->payment_method ?: 'Not recorded' }}</dd>
                <dt class="text-slate-500">Transaction reference</dt><dd class="m-0 break-all text-right font-semibold text-slate-900">{{ $payment->reference_number ?: 'Not recorded' }}</dd>
                <dt class="text-slate-500">Paid by</dt><dd class="m-0 text-right font-semibold text-slate-900">{{ $payment->vendor?->name ?: $payment->vendor_name }}</dd>
                <dt class="text-slate-500">Stall</dt><dd class="m-0 text-right font-semibold text-slate-900">{{ $payment->bill?->stall_number ?: $payment->submissionBill?->stall_number ?: $payment->vendor?->stall_number ?: 'Not assigned' }}</dd>
                <dt class="text-slate-500">Billing period</dt><dd class="m-0 text-right font-semibold text-slate-900">@php($bill = $payment->bill ?? $payment->submissionBill){{ $bill ? $bill->period_start->format('M d, Y').' – '.$bill->period_end->format('M d, Y') : 'Not linked to a bill' }}</dd>
                <dt class="text-slate-500">Verified by</dt><dd class="m-0 text-right font-semibold text-slate-900">{{ $payment->recorder?->name ?: 'Market Administration' }}</dd>
                <dt class="border-t border-slate-200 pt-4 font-semibold text-slate-800">Status</dt><dd class="m-0 border-t border-slate-200 pt-4 text-right font-bold text-emerald-800">Verified</dd>
            </dl>
            <section class="mt-7">
                <h2 class="m-0 text-[10px] font-bold uppercase tracking-wide text-slate-500">Payment breakdown</h2>
                <div class="mt-3 flex justify-between gap-4 border-b border-slate-100 py-3 text-sm"><span class="text-slate-600">{{ $bill ? 'Stall rent · '.$bill->period_start->format('F Y') : 'Stall rent payment' }}</span><strong class="text-slate-900">₱{{ number_format((float) $payment->amount, 2) }}</strong></div>
                <div class="mt-2 flex justify-between gap-4 py-2 text-sm font-bold"><span>Total settled</span><span class="text-emerald-900">₱{{ number_format((float) $payment->amount, 2) }}</span></div>
            </section>
            <p class="mb-0 mt-7 text-center text-xs text-slate-500">Keep this receipt with your payment records. Contact Market Administration if any detail is incorrect.</p>
        </article>
    </div>
</x-layouts.vendor>
