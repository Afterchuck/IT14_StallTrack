<x-layouts.vendor title="Vendor Dashboard">
    @php
        $vendorPayments = $payments ?? collect();
        $firstName = auth()->user()->first_name;
        $currentBalance = $bills->sum(fn ($bill) => (float) $bill->balance);
        $nextDueBill = $bills->first();
    @endphp

    <div class="mx-auto max-w-[1180px] px-4 py-6 sm:px-5 sm:py-8 md:px-8 md:py-10">
        <p class="m-0 text-[10px] font-semibold tracking-[.12em] text-emerald-700">
            {{ $vendor?->stall_number ?: 'STALL PENDING ASSIGNMENT' }} · MUNICIPAL MARKET
        </p>

        <section class="mb-8 mt-2 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end sm:gap-5">
            <div>
                <h1 class="m-0 text-[28px] font-bold tracking-[-.03em] text-slate-900">Good day, {{ $firstName }}</h1>
                <p class="mb-0 mt-2 text-sm text-slate-500">Here is a quick view of your stall lease and payment records.</p>
            </div>
            <a class="hidden shrink-0 text-xs font-semibold text-emerald-700 no-underline hover:underline sm:block" href="{{ route('vendor.stall') }}">View lease details →</a>
        </section>

        @if (session('success'))
            <div class="mb-5 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('success') }}</div>
        @endif

        <section class="mb-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Account summary">
            <article class="border border-slate-200 bg-white px-5 py-4">
                <span class="block text-[10px] font-semibold uppercase tracking-[.1em] text-slate-500">Current balance</span>
                <strong class="mt-2 block text-xl font-bold tracking-tight text-slate-900">₱{{ number_format($currentBalance, 2) }}</strong>
                <small class="mt-2 block text-[10px] text-slate-500">Across outstanding bills</small>
            </article>
            <article class="border border-slate-200 bg-white px-5 py-4">
                <span class="block text-[10px] font-semibold uppercase tracking-[.1em] text-slate-500">Monthly stall rent</span>
                <strong class="mt-2 block text-xl font-bold tracking-tight text-slate-900">{{ $vendor?->monthly_rent ? '₱'.number_format((float) $vendor->monthly_rent, 2) : 'Not set' }}</strong>
                <small class="mt-2 block text-[10px] text-slate-500">{{ $vendor?->billing_cycle ?: 'Billing cycle not set' }}</small>
            </article>
            <article class="border border-slate-200 bg-white px-5 py-4">
                <span class="block text-[10px] font-semibold uppercase tracking-[.1em] text-slate-500">Lease status</span>
                <strong class="mt-2 block text-xl font-bold tracking-tight {{ $vendor?->status === 'Active' ? 'text-emerald-700' : 'text-amber-700' }}">{{ $vendor?->status ?: 'Pending' }}</strong>
                <small class="mt-2 block text-[10px] text-slate-500">Managed by Market Administration</small>
            </article>
            <article class="border border-slate-200 bg-white px-5 py-4">
                <span class="block text-[10px] font-semibold uppercase tracking-[.1em] text-slate-500">Payments on file</span>
                <strong class="mt-2 block text-xl font-bold tracking-tight text-slate-900">{{ $vendorPayments->count() }}</strong>
                <small class="mt-2 block text-[10px] text-slate-500">Most recent activity</small>
            </article>
        </section>

        @if ($nextDueBill)
            <section class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-md border border-amber-200 bg-amber-50 px-5 py-4" role="status">
                <div>
                    <h2 class="m-0 text-sm font-bold text-slate-900">{{ $nextDueBill->is_overdue ? 'Your stall rent is overdue' : 'Your next stall rent is due' }}</h2>
                    <p class="mb-0 mt-1 text-xs text-slate-600">
                        ₱{{ number_format((float) $nextDueBill->balance, 2) }} is due on {{ $nextDueBill->due_date->format('F j, Y') }}.
                        <span class="ml-1 inline-flex rounded-sm bg-white px-2 py-0.5 text-[10px] font-semibold text-amber-800">{{ $nextDueBill->status }}</span>
                    </p>
                </div>
                <div class="flex items-center gap-4"><a class="shrink-0 text-xs font-semibold text-emerald-800 no-underline hover:underline" href="{{ route('vendor.payment.create') }}">Pay now →</a><a class="shrink-0 text-xs font-semibold text-slate-700 no-underline hover:underline" href="{{ route('vendor.bills.show', $nextDueBill) }}">View bill</a></div>
            </section>
        @endif

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_280px]">
            <section class="border border-slate-200 bg-white p-5" id="payments">
                <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="m-0 text-base font-bold tracking-tight text-slate-900">Payment history</h2>
                        <p class="mb-0 mt-1.5 text-xs leading-5 text-slate-500">Payments recorded by Market Administration.</p>
                    </div>
                    <a class="shrink-0 rounded-md border border-slate-200 px-3 py-2 text-xs font-semibold text-emerald-700 no-underline hover:bg-emerald-50" href="{{ route('vendor.payment.create') }}">Submit payment</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[520px] border-collapse text-left">
                        <thead>
                            <tr>
                                @foreach (['Receipt', 'Date', 'Amount', 'Status'] as $heading)
                                    <th class="border-y border-slate-200 bg-slate-50 px-3 py-3 text-[10px] font-semibold uppercase tracking-[.08em] text-slate-500">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($vendorPayments->take(4) as $payment)
                                <tr>
                                    <td class="border-b border-slate-100 px-3 py-3 text-xs text-slate-600">{{ $payment->stalltrack_reference }}</td>
                                    <td class="border-b border-slate-100 px-3 py-3 text-xs text-slate-600">{{ $payment->paid_at->format('M d, Y') }}</td>
                                    <td class="border-b border-slate-100 px-3 py-3 text-xs font-semibold text-slate-900">₱{{ number_format((float) $payment->amount, 2) }}</td>
                                    <td class="border-b border-slate-100 px-3 py-3 text-xs">
                                        <span class="inline-flex rounded-sm px-2 py-1 text-[9px] font-semibold {{ $payment->status === 'Paid' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">{{ $payment->status === 'Paid' ? 'Confirmed' : $payment->status }}</span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="px-3 py-8 text-center text-xs text-slate-500" colspan="4">No payments have been recorded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <a class="mt-4 inline-block text-xs font-semibold text-emerald-700 no-underline hover:underline" href="{{ route('vendor.payments') }}">View all payments →</a>
            </section>

            <aside class="grid content-start gap-5">
                <section class="border border-slate-200 bg-white p-5" id="lease">
                    <span class="text-[10px] font-semibold uppercase tracking-[.1em] text-emerald-700">My stall</span>
                    <h2 class="mt-2 text-base font-bold tracking-tight text-slate-900">{{ $vendor?->stall_number ?: 'Pending assignment' }}</h2>
                    <p class="mb-0 mt-1.5 text-xs leading-5 text-slate-500">{{ $vendor?->market_section ?: 'Market section not assigned' }}</p>
                    <dl class="my-5 grid gap-3 border-y border-slate-200 py-4">
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-[10px] text-slate-500">Lease period</dt>
                            <dd class="m-0 text-right text-[11px] font-semibold text-slate-700">
                                {{ $vendor?->contract_start_date?->format('M Y') ?? 'Not set' }} – {{ $vendor?->contract_end_date?->format('M Y') ?? 'Not set' }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-[10px] text-slate-500">Monthly rent</dt>
                            <dd class="m-0 text-[11px] font-semibold text-slate-700">{{ $vendor?->monthly_rent ? '₱'.number_format((float) $vendor->monthly_rent, 2) : 'Not set' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-[10px] text-slate-500">Stall status</dt>
                            <dd class="m-0"><span class="inline-flex rounded-sm bg-emerald-100 px-2 py-1 text-[9px] font-semibold text-emerald-700">{{ $vendor?->status ?: 'Pending' }}</span></dd>
                        </div>
                    </dl>
                    <a class="text-xs font-semibold text-emerald-700 no-underline hover:underline" href="{{ route('vendor.stall') }}">View full lease →</a>
                </section>

                <section class="border border-slate-200 bg-white p-5">
                    <span class="text-[10px] font-semibold uppercase tracking-[.1em] text-emerald-700">Notice</span>
                    <h2 class="mt-2 text-base font-bold tracking-tight text-slate-900">Keep your permit visible</h2>
                    <p class="mb-0 mt-1.5 text-xs leading-5 text-slate-500">Display your current Mayor’s Permit on the front of your stall at all times.</p>
                </section>
            </aside>
        </div>

        <section class="mt-8 grid gap-3" aria-labelledby="announcements-heading">
            <h2 id="announcements-heading" class="m-0 text-lg font-bold text-slate-900">Market announcements</h2>
            @forelse ($announcements as $announcement)
                <article class="rounded-md border border-slate-200 bg-white p-5">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($announcement->is_pinned)
                            <span class="rounded bg-emerald-50 px-2 py-1 text-xs font-semibold text-emerald-700">Pinned</span>
                        @endif
                        <h3 class="m-0 break-words text-base font-bold text-slate-900">{{ $announcement->title }}</h3>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">Market Administration · {{ $announcement->published_at->format('M d, Y') }}</p>
                    <p class="mb-0 whitespace-pre-wrap break-words text-sm leading-6 text-slate-700">{{ $announcement->message }}</p>
                </article>
            @empty
                <p class="m-0 rounded-md border border-slate-200 bg-white p-5 text-sm text-slate-500">No announcements right now. Check back for market updates.</p>
            @endforelse
            {{ $announcements->links() }}
        </section>
    </div>
</x-layouts.vendor>
