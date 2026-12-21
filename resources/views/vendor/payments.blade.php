<x-layouts.vendor title="Billing & Payment History" active="payments">
    <div class="mx-auto max-w-[1180px] px-4 py-6 sm:px-5 sm:py-8 md:px-8 md:py-10">
        <p class="m-0 text-[10px] font-semibold tracking-[.12em] text-slate-400">{{ $vendor?->stall_number ?: 'PENDING ASSIGNMENT' }} · MUNICIPAL MARKET</p>
        {{-- Page heading with the Record payment button. --}}
        <section class="mb-6 mt-2 flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="m-0 text-3xl font-bold tracking-tight text-slate-900">Billing &amp; Payment History</h1>
                <p class="mb-0 mt-2 max-w-3xl text-sm text-slate-500">Official ledger of market treasury payments, receipts, and current bill balances.</p>
            </div>
            <a class="w-full rounded-md bg-emerald-800 px-4 py-2.5 text-center text-xs font-semibold text-white no-underline hover:bg-emerald-900 sm:w-auto" href="{{ route('vendor.payment.create') }}">Record payment</a>
        </section>

        {{-- Success message. --}}
        @if (session('success'))<div class="mb-5 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('success') }}</div>@endif

        {{-- Summary cards: balance, total paid, latest receipt and next billing cycle. --}}
        <section class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Billing summary">
            <article class="rounded-md border border-slate-200 bg-white p-5"><small class="font-semibold uppercase tracking-wide text-slate-400">Current balance</small><strong class="mt-2 block text-xl text-slate-900">₱{{ number_format((float) $currentBalance, 2) }}</strong><p class="mb-0 mt-1 text-[10px] {{ $currentBalance > 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ $nextDueBill ? 'Due '.$nextDueBill->due_date->format('M d, Y') : 'No outstanding bills' }}</p></article>
            <article class="rounded-md border border-slate-200 bg-white p-5"><small class="font-semibold uppercase tracking-wide text-slate-400">Total paid to date</small><strong class="mt-2 block text-xl text-slate-900">₱{{ number_format((float) $totalPaid, 2) }}</strong><p class="mb-0 mt-1 text-[10px] text-slate-500">Verified official payments</p></article>
            <article class="rounded-md border border-slate-200 bg-white p-5"><small class="font-semibold uppercase tracking-wide text-slate-400">Latest receipt</small><strong class="mt-2 block truncate text-xl text-slate-900">{{ $latestReceipt?->stalltrack_reference ?: 'None yet' }}</strong><p class="mb-0 mt-1 text-[10px] text-slate-500">{{ $latestReceipt?->paid_at?->format('M d, Y') ?: 'No verified payment yet' }}</p></article>
            <article class="rounded-md border border-slate-200 bg-white p-5"><small class="font-semibold uppercase tracking-wide text-slate-400">Next cycle</small><strong class="mt-2 block text-xl text-slate-900">{{ $nextDueBill?->period_start?->format('M d, Y') ?: 'Not scheduled' }}</strong><p class="mb-0 mt-1 text-[10px] text-slate-500">{{ $vendor?->billing_cycle ?: 'Billing cycle not set' }}</p></article>
        </section>

        {{-- Reminder banner when rent is due or overdue. --}}
        @if ($nextDueBill)
            <section class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-md border border-amber-200 bg-amber-50 px-5 py-4" role="status">
                <div><h2 class="m-0 text-sm font-bold text-slate-900">{{ $nextDueBill->is_overdue ? 'Your stall rent is overdue' : 'Your stall rent is due' }}</h2><p class="mb-0 mt-1 text-xs text-slate-600">Your remaining balance of ₱{{ number_format((float) $nextDueBill->balance, 2) }} is due on {{ $nextDueBill->due_date->format('F j, Y') }}.</p></div>
                <a class="shrink-0 text-xs font-semibold text-slate-900 no-underline hover:underline" href="{{ route('vendor.bills.show', $nextDueBill) }}">View bill →</a>
            </section>
        @endif

        {{-- The vendor's bills. --}}
        <section class="mb-6 rounded-md border border-slate-200 bg-white p-5">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3"><div><h2 class="m-0 text-base font-bold text-slate-900">Your billing periods</h2><p class="mb-0 mt-1 text-xs text-slate-500">Bills remain outstanding while a submitted payment is under review.</p></div></div>
            <x-bill-table :bills="$bills" />
            <div class="mt-4">{{ $bills->withQueryString()->links() }}</div>
        </section>

        {{-- Payment history with receipts. --}}
        <section class="overflow-hidden rounded-md border border-slate-200 bg-white" aria-labelledby="payment-records-heading">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                <div><h2 id="payment-records-heading" class="m-0 text-base font-bold text-slate-900">Payment records &amp; digital receipts</h2><p class="mb-0 mt-1 text-xs text-slate-500">Submitted payments appear as pending until Market Administration verifies them.</p></div>
                <a class="rounded-md border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 no-underline hover:bg-slate-50" href="{{ route('vendor.payments.export', request()->query()) }}">Export statement</a>
            </header>
            {{-- Filters: search, year, month and status. --}}
            <form class="grid gap-3 border-b border-slate-200 p-4 lg:grid-cols-[minmax(220px,1fr)_auto_auto_auto_auto] lg:items-end" method="GET" action="{{ route('vendor.payments') }}">
                <label class="grid gap-1 text-[10px] font-semibold text-slate-500">Search receipt or reference<input class="h-10 rounded border border-slate-200 px-3 text-xs font-normal text-slate-800" type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Receipt, reference, or billing period"></label>
                <label class="grid gap-1 text-[10px] font-semibold text-slate-500">Year<select class="h-10 rounded border border-slate-200 px-3 text-xs font-normal text-slate-800" name="year"><option value="">All years</option>@foreach ($years as $year)<option value="{{ $year }}" @selected((string) ($filters['year'] ?? '') === (string) $year)>{{ $year }}</option>@endforeach</select></label>
                <label class="grid gap-1 text-[10px] font-semibold text-slate-500">Month<select class="h-10 rounded border border-slate-200 px-3 text-xs font-normal text-slate-800" name="month"><option value="">All months</option>@foreach (range(1, 12) as $month)<option value="{{ $month }}" @selected((string) ($filters['month'] ?? '') === (string) $month)>{{ \Carbon\Carbon::create()->month($month)->format('F') }}</option>@endforeach</select></label>
                <label class="grid gap-1 text-[10px] font-semibold text-slate-500">Status<select class="h-10 rounded border border-slate-200 px-3 text-xs font-normal text-slate-800" name="status"><option value="">All statuses</option>@foreach (['Paid' => 'Verified', 'Pending Verification' => 'Pending verification', 'Recorded' => 'Cash awaiting collection', 'Rejected' => 'Rejected', 'Reversed' => 'Reversed'] as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></label>
                <button class="h-10 rounded-md bg-slate-900 px-4 text-xs font-semibold text-white" type="submit">Filter</button>
            </form>
            {{-- One row per payment, with its receipt and an upload button for e-wallet receipts. --}}
            <div class="overflow-x-auto"><table class="w-full min-w-[720px] border-collapse text-left">
                <thead><tr>@foreach (['Receipt / reference', 'Date', 'Period covered', 'Amount', 'Status', 'Receipt'] as $heading)<th class="border-b border-slate-200 bg-slate-50 px-3 py-3 text-[10px] font-semibold uppercase tracking-wide text-slate-500">{{ $heading }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse ($payments as $payment)
                        <tr>
                            <td class="border-b border-slate-100 px-3 py-3 text-xs font-medium text-slate-800">{{ $payment->stalltrack_reference ?: 'Submission #'.$payment->id }}@if ($payment->reference_number)<small class="mt-1 block text-slate-500">E-Wallet ref: {{ $payment->reference_number }}</small>@endif</td>
                            <td class="border-b border-slate-100 px-3 py-3 text-xs text-slate-600">{{ $payment->paid_at->format('M d, Y') }}</td>
                            <td class="border-b border-slate-100 px-3 py-3 text-xs text-slate-600">{{ $payment->bill ? $payment->bill->period_start->format('M Y') : ($payment->submissionBill?->period_start?->format('M Y') ?: 'Not assigned') }}</td>
                            <td class="border-b border-slate-100 px-3 py-3 text-xs font-semibold text-slate-900">₱{{ number_format((float) $payment->amount, 2) }}</td>
                            <td class="border-b border-slate-100 px-3 py-3 text-xs"><span class="rounded-sm px-2 py-1 text-[10px] font-semibold {{ $payment->status === 'Paid' ? 'bg-emerald-100 text-emerald-800' : (in_array($payment->status, ['Reversed', 'Rejected'], true) ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">{{ ['Paid' => 'Verified', 'Pending Verification' => 'Pending verification', 'Recorded' => 'Cash awaiting collection', 'Rejected' => 'Rejected', 'Reversed' => 'Reversed'][$payment->status] ?? $payment->status }}</span>@if ($payment->status === 'Rejected' && $payment->rejection_reason)<small class="mt-2 block max-w-xs text-rose-700">Reason: {{ $payment->rejection_reason }}</small>@endif</td>
                            <td class="border-b border-slate-100 px-3 py-3 text-xs">@if ($payment->status === 'Paid')<a class="font-semibold text-emerald-700" href="{{ route('vendor.payment.receipt', $payment) }}">View receipt</a> · <a class="font-semibold text-slate-600" href="{{ route('vendor.payment.receipt.download', $payment) }}">Download image</a>@elseif ($payment->status === 'Rejected')<a class="font-semibold text-emerald-700" href="{{ route('vendor.payment.create') }}">Submit a new payment</a>@elseif ($payment->hasSubmissionReceipt())<div class="flex flex-wrap items-center gap-3"><a class="font-semibold text-slate-600" href="{{ route('vendor.payment.receipt.download', $payment) }}">Download Receipt</a>@if ($payment->status === \App\Models\Payment::STATUS_PENDING_VERIFICATION && $payment->payment_method !== 'Cash')@include('vendor.partials.row-proof-upload', ['payment' => $payment])@endif</div>@else<span class="text-slate-400">Not available</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td class="px-3 py-9 text-center text-sm text-slate-500" colspan="6">No payments match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            {{-- Count and page links. --}}
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 text-xs text-slate-500"><span>Showing {{ $payments->firstItem() ?? 0 }}–{{ $payments->lastItem() ?? 0 }} of {{ $payments->total() }} records</span>{{ $payments->withQueryString()->links() }}</div>
        </section>
    </div>
</x-layouts.vendor>
