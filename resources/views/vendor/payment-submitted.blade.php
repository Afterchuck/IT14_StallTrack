<x-layouts.vendor title="Payment Submission" active="payments">
    <div class="mx-auto max-w-2xl px-4 py-6 sm:px-5 sm:py-10 md:px-8">
        {{-- Result card after the vendor submits a payment. --}}
        <article class="rounded-xl border border-slate-200 bg-white p-4 text-center shadow-sm sm:p-10">
            <div class="mx-auto grid size-14 place-items-center rounded-full bg-emerald-100 text-2xl text-emerald-800" aria-hidden="true">✓</div>
            {{-- Rejected payment: show the reason. --}}
            @if ($payment->status === 'Rejected')
                <p class="mb-0 mt-4 text-xs font-bold uppercase tracking-wider text-rose-700">Payment rejected</p>
                <h1 class="mb-0 mt-2 text-2xl font-bold text-slate-900">This payment was not approved</h1>
                <p class="mb-0 mt-3 text-sm leading-6 text-slate-600">{{ $payment->rejection_reason ?: 'Market Administration could not verify this payment.' }} Your balance was not changed. <a class="font-semibold text-emerald-700" href="{{ route('vendor.payment.create') }}">Submit a new payment</a>.</p>
            {{-- Otherwise show whether it is confirmed, waiting for cash collection, or waiting for review. --}}
            @else
            <p class="mb-0 mt-4 text-xs font-bold uppercase tracking-wider {{ $payment->status === 'Paid' ? 'text-emerald-700' : 'text-amber-700' }}">{{ $payment->status === 'Paid' ? 'Payment verified' : ($payment->payment_method === 'Cash' ? 'Awaiting cash collection' : 'Pending verification') }}</p>
            <h1 class="mb-0 mt-2 text-2xl font-bold text-slate-900">{{ $payment->status === 'Paid' ? 'Payment confirmed' : 'Payment submitted for review' }}</h1>
            <p class="mb-0 mt-3 text-sm leading-6 text-slate-600">{{ $payment->status === 'Paid' ? 'Market Administration verified this payment and applied it to your bill.' : ($payment->payment_method === 'Cash' ? 'Your cash payment request has been sent to Market Administration. It will not be marked as collected until a collector confirms it.' : 'Your payment is waiting for administrator verification. Your outstanding balance will not change until Market Administration approves it.') }}</p>
            @endif
            {{-- Payment details. --}}
            <dl class="vendor-mobile-detail-list mx-auto mt-6 grid max-w-md grid-cols-[1fr_auto] gap-x-6 gap-y-3 rounded-lg bg-slate-50 p-4 text-left text-sm">
                <dt class="text-slate-500">Submission record</dt><dd class="m-0 text-right font-semibold text-slate-900">#{{ $payment->id }}</dd>
                <dt class="text-slate-500">Bill</dt><dd class="m-0 text-right font-semibold text-slate-900">{{ $payment->submissionBill?->period_start?->format('F Y') ?: 'Billing period' }}</dd>
                <dt class="text-slate-500">Amount submitted</dt><dd class="m-0 text-right font-bold text-slate-900">₱{{ number_format((float) $payment->amount, 2) }}</dd>
                <dt class="text-slate-500">Method</dt><dd class="m-0 text-right font-semibold text-slate-900">{{ $payment->payment_method }}</dd>
                <dt class="text-slate-500">Transaction date</dt><dd class="m-0 text-right font-semibold text-slate-900">{{ $payment->paid_at->format('M d, Y') }}</dd>
                @if ($payment->payment_method === 'Cash')
                    <dt class="text-slate-500">Amount received</dt><dd class="m-0 text-right font-semibold text-slate-900">₱{{ number_format((float) $payment->amount_received, 2) }}</dd>
                    <dt class="text-slate-500">Change / remaining</dt><dd class="m-0 text-right font-semibold text-slate-900">₱{{ number_format((float) $payment->change_amount, 2) }} change · ₱{{ number_format((float) $payment->remaining_balance, 2) }} remaining</dd>
                @else
                    @if ($payment->reference_number)<dt class="text-slate-500">Transaction reference</dt><dd class="m-0 break-all text-right font-semibold text-slate-900">{{ $payment->reference_number }}</dd>@endif
                @endif
            </dl>
            {{-- Receipt and payment history links. --}}
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                @if ($payment->hasOfficialReceipt() || $payment->hasSubmissionReceipt())<a class="rounded-md bg-emerald-800 px-4 py-2.5 text-sm font-semibold text-white no-underline" href="{{ route('vendor.payment.receipt.download', $payment) }}">Download receipt</a>@endif
                <a class="rounded-md border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 no-underline" href="{{ route('vendor.payments') }}">View payment history</a>
            </div>
            <p class="mb-0 mt-6 text-xs text-slate-500">{{ $payment->status === 'Paid' ? 'This payment has been verified. Open the receipt page to print your official payment record.' : 'This page confirms receipt of your submission only. It is not an official payment receipt.' }}</p>
        </article>
    </div>
</x-layouts.vendor>
