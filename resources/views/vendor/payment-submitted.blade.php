<x-layouts.vendor title="Payment Submission" active="payments">
    <div class="mx-auto max-w-2xl px-5 py-10 md:px-8">
        <article class="rounded-xl border border-slate-200 bg-white p-6 text-center shadow-sm sm:p-10">
            <div class="mx-auto grid size-14 place-items-center rounded-full bg-emerald-100 text-2xl text-emerald-800" aria-hidden="true">✓</div>
            <p class="mb-0 mt-4 text-xs font-bold uppercase tracking-wider {{ $payment->status === 'Paid' ? 'text-emerald-700' : 'text-amber-700' }}">{{ $payment->status === 'Paid' ? 'Payment verified' : 'Pending verification' }}</p>
            <h1 class="mb-0 mt-2 text-2xl font-bold text-slate-900">{{ $payment->status === 'Paid' ? 'Payment confirmed' : 'Payment submitted for review' }}</h1>
            <p class="mb-0 mt-3 text-sm leading-6 text-slate-600">{{ $payment->status === 'Paid' ? 'Market Administration verified this payment and applied it to your bill.' : 'Market Administration will check your payment details. The bill balance stays outstanding until verification and application.' }}</p>
            <dl class="mx-auto mt-6 grid max-w-md grid-cols-[1fr_auto] gap-x-6 gap-y-3 rounded-lg bg-slate-50 p-4 text-left text-sm">
                <dt class="text-slate-500">Submission record</dt><dd class="m-0 text-right font-semibold text-slate-900">#{{ $payment->id }}</dd>
                <dt class="text-slate-500">Bill</dt><dd class="m-0 text-right font-semibold text-slate-900">{{ $payment->submissionBill?->period_start?->format('F Y') ?: 'Billing period' }}</dd>
                <dt class="text-slate-500">Amount submitted</dt><dd class="m-0 text-right font-bold text-slate-900">₱{{ number_format((float) $payment->amount, 2) }}</dd>
                <dt class="text-slate-500">Method</dt><dd class="m-0 text-right font-semibold text-slate-900">{{ $payment->payment_method }}</dd>
                <dt class="text-slate-500">Transaction reference</dt><dd class="m-0 break-all text-right font-semibold text-slate-900">{{ $payment->reference_number }}</dd>
            </dl>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                <a class="rounded-md bg-emerald-800 px-4 py-2.5 text-sm font-semibold text-white no-underline" href="{{ route('vendor.payments') }}">View payment history</a>
                <a class="rounded-md border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 no-underline" href="{{ route('vendor.dashboard') }}">Back to dashboard</a>
            </div>
            <p class="mb-0 mt-6 text-xs text-slate-500">{{ $payment->status === 'Paid' ? 'This payment has been verified. Open the receipt page to print your official payment record.' : 'This page confirms receipt of your submission only. It is not an official payment receipt.' }}</p>
        </article>
    </div>
</x-layouts.vendor>
