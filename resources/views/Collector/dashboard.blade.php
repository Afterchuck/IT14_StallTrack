@php
    $currency = fn ($amount): string => '₱'.number_format((float) $amount, 2);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Collector Dashboard · StallTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#f5f7fb] font-[Arial,Helvetica,sans-serif] text-slate-800">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-[1400px] flex-wrap items-center gap-4 px-5 py-4 lg:px-8">
            <a class="mr-auto text-lg font-bold tracking-tight text-[#10233f] no-underline" href="{{ route('collector.dashboard') }}">Stall<span class="text-emerald-600">Track</span></a>
            <span class="hidden text-xs text-slate-500 sm:inline">Collector workspace</span>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="rounded-md bg-[#087e69] px-3 py-2 text-xs font-semibold text-white" type="submit">Log out</button></form>
        </div>
    </header>

    <main class="mx-auto max-w-[1400px] px-5 py-7 lg:px-8">
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div><p class="mb-1 text-[11px] font-bold uppercase tracking-[.14em] text-emerald-700">Field collections</p><h1 class="text-3xl font-bold tracking-tight text-[#10233f]">Collector · Collections Dashboard</h1><p class="mt-1 text-sm text-slate-500">Live collection data from assigned rentals and recorded payments.</p></div>
            <p class="text-xs text-slate-500">{{ today()->format('M d, Y') }}</p>
        </div>

        @if ($notifications->isNotEmpty())
            <section class="mb-5 rounded-xl border border-emerald-100 bg-emerald-50 p-5" aria-labelledby="collector-notifications-heading">
                <div class="mb-3 flex items-center justify-between gap-3"><h2 class="font-bold text-emerald-900" id="collector-notifications-heading">Collector notifications</h2><span class="text-xs text-emerald-700">{{ $notifications->count() }} recent</span></div>
                <div class="grid gap-3 md:grid-cols-2">
                    @foreach ($notifications as $notification)
                        <article class="rounded-lg border border-emerald-100 bg-white p-4"><div class="flex items-center justify-between gap-3"><strong class="text-sm text-[#10233f]">{{ $notification->data['title'] ?? 'New notification' }}</strong><span class="text-[10px] text-slate-500">{{ $notification->created_at->format('M d, Y H:i') }}</span></div><p class="mt-2 text-xs text-slate-600">Stall {{ $notification->data['stall_number'] ?? 'Not assigned' }} · {{ $notification->data['period'] ?? 'New collection update' }}</p>@if (isset($notification->data['balance']))<p class="mt-1 text-xs font-semibold text-emerald-700">Amount: ₱{{ number_format((float) $notification->data['balance'], 2) }}</p>@endif</article>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([['Approved vendors', $totalVendors, 'Vendors assigned', 'text-[#10233f]'], ['Assigned stalls', $totalStalls, 'All registered stalls', 'text-[#10233f]'], ['Collected today', $currency($collectedToday), 'Cash + digital payments', 'text-emerald-700'], ['Expected today', $currency($expectedToday), 'Outstanding bills due today', 'text-amber-600']] as [$label, $value, $caption, $color])
                <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-[10px] font-bold uppercase tracking-wide text-slate-500">{{ $label }}</p><strong class="mt-3 block text-2xl font-bold {{ $color }}">{{ $value }}</strong><span class="mt-2 block text-xs text-slate-500">{{ $caption }}</span></article>
            @endforeach
        </section>

        <section class="mb-5 grid gap-4 md:grid-cols-2"><div class="rounded-xl border border-emerald-100 bg-emerald-50 p-4"><p class="text-xs font-semibold text-emerald-800">Cash collected today</p><strong class="mt-1 block text-xl text-emerald-700">{{ $currency($cashToday) }}</strong></div><div class="rounded-xl border border-indigo-100 bg-indigo-50 p-4"><p class="text-xs font-semibold text-indigo-800">Digital collected today</p><strong class="mt-1 block text-xl text-indigo-700">{{ $currency($digitalToday) }}</strong></div></section>

        <form method="GET" class="mb-4 flex gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"><label class="flex min-w-[220px] flex-1 items-center rounded-md border border-slate-200 px-3 py-2 text-sm text-slate-400"><span class="mr-2">⌕</span><input class="w-full border-0 bg-transparent text-slate-700 outline-none" name="search" value="{{ request('search') }}" placeholder="Search vendor or stall number"></label><button class="rounded-md bg-[#10233f] px-4 py-2 text-sm font-semibold text-white" type="submit">Search</button><a class="rounded-md border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 no-underline" href="{{ route('collector.dashboard') }}">Clear</a></form>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"><div class="flex items-center justify-between border-b border-slate-200 px-5 py-4"><div><h2 class="font-bold text-[#10233f]">Assigned stalls roster</h2><p class="mt-1 text-xs text-slate-500">Live records only; no temporary collection data is shown.</p></div><span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">{{ $rentals->count() }} shown</span></div><div class="overflow-x-auto"><table class="w-full min-w-[940px] text-left text-sm"><thead class="bg-slate-50 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Vendor & stall</th><th class="px-4 py-3">Payment method</th><th class="px-4 py-3">Amount due</th><th class="px-4 py-3">Due date</th><th class="px-4 py-3">Status</th><th class="px-5 py-3 text-right">Action</th></tr></thead><tbody class="divide-y divide-slate-100">
            @forelse ($rentals as $rental)
                @php $bill = $rental->bills->first(); @endphp
                <tr class="hover:bg-slate-50"><td class="px-5 py-4"><a class="block rounded-md no-underline outline-none focus:ring-2 focus:ring-emerald-600" href="{{ route('collector.vendor', $rental->vendor) }}"><strong class="block text-slate-800 hover:text-emerald-700">{{ $rental->vendor->name }}</strong><span class="text-xs text-slate-500">{{ $rental->stall?->stall_number ?? $rental->contract_number }} · {{ $rental->stall?->market_section ?? 'Unassigned section' }}</span></a></td><td class="px-4 py-4 text-xs">{{ $bill?->payments()->latest('paid_at')->first()?->payment_method ?? 'Not recorded' }}</td><td class="px-4 py-4 font-semibold">{{ $bill ? $currency($bill->balance) : '—' }}</td><td class="px-4 py-4 text-xs">{{ $bill?->due_date?->format('M d, Y') ?? 'No bill' }}</td><td class="px-4 py-4"><span class="rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $bill?->is_overdue ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-700' }}">{{ $bill?->is_overdue ? 'Overdue' : ($bill?->status ?? 'Pending') }}</span></td><td class="px-5 py-4 text-right"><a class="inline-flex rounded-md bg-emerald-700 px-3 py-2 text-xs font-semibold text-white no-underline hover:bg-emerald-800" href="{{ route('collector.vendor', $rental->vendor) }}">Open collection</a></td></tr>
            @empty
                <tr><td class="px-5 py-12 text-center text-sm text-slate-500" colspan="6">No live assigned rentals match the search.</td></tr>
            @endforelse
        </tbody></table></div></section>
    </main>
</body>
</html>
