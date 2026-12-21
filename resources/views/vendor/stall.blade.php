<x-layouts.vendor title="Stall & Account Details" active="stall">
    {{-- Prepare the stall size, rate and contract details shown below. --}}
    @php
        $dimensions = $stall?->dimensions;
        if (! $dimensions && $stall?->length_m && $stall?->width_m) {
            $dimensions = number_format((float) $stall->length_m, 2).'m × '.number_format((float) $stall->width_m, 2).'m';
        }
        $area = $stall?->length_m && $stall?->width_m
            ? number_format((float) $stall->length_m * (float) $stall->width_m, 2).' sq.m'
            : 'Not recorded';
        $rentAmount = $rental?->rent_amount ?? $stall?->monthly_rate ?? $vendor?->monthly_rent;
        $billingCycle = $rental?->billing_cycle ?? $vendor?->billing_cycle;
        $contractStart = $rental?->start_date ?? $vendor?->contract_start_date;
        $contractEnd = $rental?->end_date ?? $vendor?->contract_end_date;
    @endphp

    <div class="mx-auto max-w-[1180px] px-4 py-6 sm:px-5 sm:py-8 md:px-8 md:py-10">
        <p class="m-0 text-[10px] font-semibold tracking-[.12em] text-slate-400">{{ $vendor?->stall_number ?: 'PENDING ASSIGNMENT' }} · MUNICIPAL MARKET</p>
        {{-- Page heading. --}}
        <section class="mt-2 flex flex-col items-start justify-between gap-3 sm:flex-row sm:gap-4">
            <div><h1 class="m-0 text-3xl font-bold tracking-tight text-slate-900">Stall &amp; Account Details</h1><p class="mb-0 mt-2 max-w-3xl text-sm text-slate-500">Contract, stall assignment, and vendor contact details currently stored by Market Administration.</p></div>
            <span class="inline-flex items-center gap-2 text-xs text-slate-500"><i class="size-2 rounded-full bg-slate-400"></i>Read-only system record</span>
        </section>

        {{-- Summary cards: stall, size, rate and contract status. --}}
        <section class="mt-7 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Stall summary">
            <article class="rounded-md border border-slate-200 bg-white p-5"><small class="font-semibold uppercase tracking-wide text-slate-400">Stall designation</small><strong class="mt-2 block text-xl text-slate-900">{{ $vendor?->stall_number ?: 'Pending assignment' }}</strong><p class="mb-0 mt-1 text-xs text-slate-500">{{ $stall?->stall_type ?: 'Stall type not recorded' }}</p></article>
            <article class="rounded-md border border-slate-200 bg-white p-5"><small class="font-semibold uppercase tracking-wide text-slate-400">Assigned size</small><strong class="mt-2 block text-xl text-slate-900">{{ $area }}</strong><p class="mb-0 mt-1 text-xs text-slate-500">{{ $dimensions ?: 'Dimensions not recorded' }}</p></article>
            <article class="rounded-md border border-slate-200 bg-white p-5"><small class="font-semibold uppercase tracking-wide text-slate-400">Rate per period</small><strong class="mt-2 block text-xl text-slate-900">{{ $rentAmount ? '₱'.number_format((float) $rentAmount, 2) : 'Not set' }}</strong><p class="mb-0 mt-1 text-xs text-slate-500">{{ $billingCycle ?: 'Billing cycle not set' }}</p></article>
            <article class="rounded-md border border-slate-200 bg-white p-5"><small class="font-semibold uppercase tracking-wide text-slate-400">Contract status</small><strong class="mt-2 block text-xl {{ $rental?->status === 'Active' || $vendor?->status === 'Active' ? 'text-emerald-700' : 'text-amber-700' }}">{{ $rental?->status ?: ($vendor?->status ?: 'Pending') }}</strong><p class="mb-0 mt-1 text-xs text-slate-500">{{ $contractStart?->format('M Y') ?: 'Start not set' }} – {{ $contractEnd?->format('M Y') ?: 'End not set' }}</p></article>
        </section>

        <div class="mt-6 grid gap-5 xl:grid-cols-[minmax(0,1fr)_320px]">
            <div class="grid content-start gap-5">
                {{-- Stall and contract details. --}}
                <section class="rounded-md border border-slate-200 bg-white">
                    <header class="border-b border-slate-200 px-5 py-4"><h2 class="m-0 text-base font-bold text-slate-900">Stall &amp; Contract Specifications</h2><p class="mb-0 mt-1 text-xs text-slate-500">Physical assignment and registered lease details.</p></header>
                    <dl class="m-0 grid gap-x-8 px-5 sm:grid-cols-2">
                        @foreach ([
                            ['Stall identification', $vendor?->stall_number ?: 'Pending assignment', $stall?->location ?: ($vendor?->market_section ?: 'Market location not recorded')],
                            ['Classification & zone', $stall?->stall_type ?: 'Not recorded', $stall?->market_section ?: 'Market section not recorded'],
                            ['Stall dimensions & footprint', $dimensions ?: 'Not recorded', 'Total usable area: '.$area],
                            ['Monthly stall rental fee', $rentAmount ? '₱'.number_format((float) $rentAmount, 2).' / period' : 'Not set', $billingCycle ?: 'Billing cycle not recorded'],
                            ['Lease agreement reference ID', $rental?->contract_number ?: 'Not recorded', 'Market Administration rental record'],
                            ['Rate per square meter', $stall?->rate_per_sqm ? '₱'.number_format((float) $stall->rate_per_sqm, 2).' / sq.m' : 'Not recorded', 'Rate stored on stall record'],
                            ['Security deposit', 'Not recorded', 'Contact Market Administration for deposit records'],
                        ] as [$label, $value, $detail])
                            <div class="border-b border-slate-100 py-4"><dt class="text-xs text-slate-400">{{ $label }}</dt><dd class="mb-0 mt-1.5 break-words text-sm font-semibold text-slate-800">{{ $value }}</dd><small class="mt-1 block text-[10px] text-slate-500">{{ $detail }}</small></div>
                        @endforeach
                    </dl>
                </section>

                {{-- Contact details on file. --}}
                <section class="rounded-md border border-slate-200 bg-white">
                    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4"><div><h2 class="m-0 text-base font-bold text-slate-900">Contact Information on File</h2><p class="mb-0 mt-1 text-xs text-slate-500">Registered vendor contact details.</p></div><span class="text-xs text-slate-400">Read-only record</span></header>
                    <dl class="m-0 grid gap-x-8 px-5 sm:grid-cols-2">
                        @foreach ([['Registered vendor full name', $vendor?->name ?: auth()->user()->name], ['Registered primary mobile', $vendor?->contact_number ?: auth()->user()->mobile_number ?: 'Not provided'], ['Email address', $vendor?->email ?: auth()->user()->email], ['Residential address', $vendor?->residential_address ?: 'Not provided'], ['Emergency / alternate contact', 'Not recorded'], ['Official permanent address', $vendor?->residential_address ?: 'Not provided']] as [$label, $value])
                            <div class="border-b border-slate-100 py-4"><dt class="text-xs text-slate-400">{{ $label }}</dt><dd class="mb-0 mt-1.5 break-words text-sm font-semibold text-slate-800">{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                    <p class="mb-0 border-t border-amber-100 bg-amber-50 px-5 py-4 text-xs leading-5 text-amber-900">To update contact details or provide missing documents, contact Market Administration through <a class="font-semibold text-emerald-800" href="{{ route('vendor.support') }}">Help &amp; support</a>.</p>
                </section>
            </div>

            {{-- Side panel: contract documents, market officials and how to request changes. --}}
            <aside class="grid content-start gap-5">
                <section class="rounded-md border border-slate-200 bg-white p-5"><h2 class="m-0 text-xs font-semibold uppercase tracking-wide text-slate-400">Contract documents</h2><p class="mb-0 mt-3 text-sm text-slate-600">No contract files are stored in the vendor record yet. Contact Market Administration for official copies.</p></section>
                <section class="rounded-md border border-slate-200 bg-white p-5"><h2 class="m-0 text-xs font-semibold uppercase tracking-wide text-slate-400">Assigned market officials</h2><p class="mb-0 mt-3 text-sm text-slate-600">Official names and assignments are not stored in the current system.</p></section>
                <section class="rounded-md border border-slate-200 bg-white p-5"><h2 class="m-0 text-xs font-semibold uppercase tracking-wide text-slate-400">Market Administration</h2><p class="mb-3 mt-3 text-sm text-slate-600">Send a support request for contract changes or official copies.</p><a class="text-xs font-semibold text-emerald-700 no-underline hover:underline" href="{{ route('vendor.support') }}">Contact market support →</a></section>
            </aside>
        </div>
    </div>
</x-layouts.vendor>
