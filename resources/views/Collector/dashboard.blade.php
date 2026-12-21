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
    {{-- Top bar: logo, notifications menu and Log out. --}}
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-[1400px] flex-wrap items-center gap-4 px-5 py-4 lg:px-8">
            <a class="mr-auto text-lg font-bold tracking-tight text-[#10233f] no-underline" href="{{ route('collector.dashboard') }}">Stall<span class="text-emerald-600">Track</span></a>
            <span class="hidden text-xs text-slate-500 sm:inline">Collector workspace</span>
            {{-- Notification bell with the unread count. --}}
            <div class="relative" id="collector-notification-menu">
            <button class="relative grid size-9 cursor-pointer place-items-center rounded-md border border-slate-200 bg-white text-slate-600 hover:bg-slate-50" id="collector-notification-toggle" type="button" aria-label="Notifications, {{ $unreadNotificationCount }} unread" aria-expanded="false" aria-controls="collector-notification-dropdown">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-3-3-9M10 21h4" stroke-linecap="round" stroke-linejoin="round" /></svg>
                @if ($unreadNotificationCount > 0)<span class="absolute -top-1 -right-1 min-w-4 rounded-full bg-emerald-700 px-1 text-center text-[9px] font-bold leading-4 text-white">{{ $unreadNotificationCount }}</span>@endif
            </button>
            {{-- Notification drop-down with the latest five. --}}
            <div class="absolute top-[calc(100%+10px)] right-0 z-50 hidden w-80 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl" id="collector-notification-dropdown">
                <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3"><strong class="text-sm text-[#10233f]">Notifications</strong><span class="text-[10px] text-slate-500">{{ $unreadNotificationCount }} unread</span></div>
                <div class="max-h-80 overflow-y-auto">@forelse ($notifications as $notification)<article class="border-b border-slate-100 px-4 py-3 {{ $notification->read_at ? '' : 'bg-emerald-50/60' }}"><div class="flex items-start justify-between gap-3"><strong class="text-xs text-[#10233f]">{{ $notification->data['title'] ?? 'New notification' }}</strong><span class="shrink-0 text-[9px] text-slate-400">{{ $notification->created_at->format('M d') }}</span></div><p class="mt-1 text-[11px] text-slate-500">Stall {{ $notification->data['stall_number'] ?? '—' }} · {{ $notification->data['period'] ?? 'Collection update' }}</p></article>@empty<p class="px-4 py-6 text-center text-xs text-slate-500">No notifications yet.</p>@endforelse</div>
                <a class="block border-t border-slate-200 px-4 py-3 text-center text-xs font-semibold text-emerald-700 no-underline hover:bg-emerald-50" href="{{ route('collector.notifications') }}">View all notifications</a>
            </div>
            </div>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="rounded-md bg-[#087e69] px-3 py-2 text-xs font-semibold text-white" type="submit">Log out</button></form>
        </div>
    </header>

    {{-- Main dashboard content. --}}
    <main class="mx-auto max-w-[1400px] px-5 py-7 lg:px-8">
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div><p class="mb-1 text-[11px] font-bold uppercase tracking-[.14em] text-emerald-700">Field collections</p><h1 class="text-3xl font-bold tracking-tight text-[#10233f]">Collector · Collections Dashboard</h1><p class="mt-1 text-sm text-slate-500">Live collection data from assigned rentals and recorded payments.</p></div>
            <p class="text-xs text-slate-500">{{ today()->format('M d, Y') }}</p>
        </div>

        {{-- Summary cards: vendors, stalls and today's collections. --}}
        <section class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([['Approved vendors', $totalVendors, 'Vendors assigned', 'text-[#10233f]'], ['Assigned stalls', $totalStalls, 'All registered stalls', 'text-[#10233f]'], ['Collected today', $currency($collectedToday), 'Cash + digital payments', 'text-emerald-700'], ['Expected today', $currency($expectedToday), 'Outstanding bills due today', 'text-amber-600']] as [$label, $value, $caption, $color])
                <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-[10px] font-bold uppercase tracking-wide text-slate-500">{{ $label }}</p><strong class="mt-3 block text-2xl font-bold {{ $color }}">{{ $value }}</strong><span class="mt-2 block text-xs text-slate-500">{{ $caption }}</span></article>
            @endforeach
        </section>

        {{-- Today's cash and digital totals. --}}
        <section class="mb-5 grid gap-4 md:grid-cols-2"><div class="rounded-xl border border-emerald-100 bg-emerald-50 p-4"><p class="text-xs font-semibold text-emerald-800">Cash collected today</p><strong class="mt-1 block text-xl text-emerald-700">{{ $currency($cashToday) }}</strong></div><div class="rounded-xl border border-indigo-100 bg-indigo-50 p-4"><p class="text-xs font-semibold text-indigo-800">Digital collected today</p><strong class="mt-1 block text-xl text-indigo-700">{{ $currency($digitalToday) }}</strong></div></section>

        {{-- Search by vendor or stall. --}}
        <form method="GET" class="mb-4 flex gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"><label class="flex min-w-[220px] flex-1 items-center rounded-md border border-slate-200 px-3 py-2 text-sm text-slate-400"><span class="mr-2">⌕</span><input class="w-full border-0 bg-transparent text-slate-700 outline-none" name="search" value="{{ request('search') }}" placeholder="Search vendor or stall number"></label><button class="rounded-md bg-[#10233f] px-4 py-2 text-sm font-semibold text-white" type="submit">Search</button><a class="rounded-md border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 no-underline" href="{{ route('collector.dashboard') }}">Clear</a></form>

        {{-- Roster of active rentals with each vendor's balance; click a row to open the vendor. --}}
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"><div class="flex items-center justify-between border-b border-slate-200 px-5 py-4"><div><h2 class="font-bold text-[#10233f]">Assigned stalls roster</h2><p class="mt-1 text-xs text-slate-500">Live records only; no temporary collection data is shown.</p></div><span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">{{ $rentals->count() }} shown</span></div><div class="overflow-x-auto"><table class="w-full min-w-[940px] text-left text-sm"><thead class="bg-slate-50 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Vendor & stall</th><th class="px-4 py-3">Payment method</th><th class="px-4 py-3">Amount due</th><th class="px-4 py-3">Due date</th><th class="px-4 py-3">Status</th><th class="px-5 py-3 text-right">Action</th></tr></thead><tbody class="divide-y divide-slate-100">
            @forelse ($rentals as $rental)
                @php
                    $bill = $rental->vendor->bills->first();
                    $status = $bill?->is_overdue
                        ? 'Overdue'
                        : ($bill?->status ?? ($rental->vendor->bills_count > 0 ? 'Paid' : 'Pending'));
                    $statusClasses = match ($status) {
                        'Paid' => 'bg-emerald-100 text-emerald-700',
                        'Overdue' => 'bg-rose-100 text-rose-700',
                        default => 'bg-amber-100 text-amber-700',
                    };
                @endphp
                <tr class="hover:bg-slate-50"><td class="px-5 py-4"><a class="block rounded-md no-underline outline-none focus:ring-2 focus:ring-emerald-600" href="{{ route('collector.vendor', $rental->vendor) }}"><strong class="block text-slate-800 hover:text-emerald-700">{{ $rental->vendor->name }}</strong><span class="text-xs text-slate-500">{{ $rental->stall?->stall_number ?? $rental->contract_number }} · {{ $rental->stall?->market_section ?? 'Unassigned section' }}</span></a></td><td class="px-4 py-4 text-xs">{{ $bill?->payments()->latest('paid_at')->first()?->payment_method ?? 'Not recorded' }}</td><td class="px-4 py-4 font-semibold">{{ $bill ? $currency($bill->balance) : '—' }}</td><td class="px-4 py-4 text-xs">{{ $bill?->due_date?->format('M d, Y') ?? ($status === 'Paid' ? 'All cycles paid' : 'No bill') }}</td><td class="px-4 py-4"><span class="rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $statusClasses }}">{{ $status }}</span></td><td class="px-5 py-4 text-right"><a class="inline-flex rounded-md bg-emerald-700 px-3 py-2 text-xs font-semibold text-white no-underline hover:bg-emerald-800" href="{{ route('collector.vendor', $rental->vendor) }}">Open collection</a></td></tr>
            {{-- Message when no rentals match. --}}
            @empty
                <tr><td class="px-5 py-12 text-center text-sm text-slate-500" colspan="6">No live assigned rentals match the search.</td></tr>
            @endforelse
        </tbody></table></div></section>
    </main>
    {{-- Open and close the notification drop-down. --}}
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const menu = document.getElementById('collector-notification-menu');
            const toggle = document.getElementById('collector-notification-toggle');
            const dropdown = document.getElementById('collector-notification-dropdown');

            toggle?.addEventListener('click', () => {
                const isOpen = !dropdown.classList.contains('hidden');
                dropdown.classList.toggle('hidden', isOpen);
                toggle.setAttribute('aria-expanded', String(!isOpen));
            });

            document.addEventListener('click', (event) => {
                if (menu && !menu.contains(event.target)) {
                    dropdown?.classList.add('hidden');
                    toggle?.setAttribute('aria-expanded', 'false');
                }
            });
        });
    </script>
</body>
</html>
