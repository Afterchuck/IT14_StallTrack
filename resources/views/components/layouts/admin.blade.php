<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <title>{{ $title ?? 'StallTrack' }} · StallTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-[#f7f9fc] font-[Arial,Helvetica,sans-serif] text-[#192235]">
    {{-- Top bar: logo, main menu, notifications and account menu. --}}
    <header class="sticky top-0 z-40 flex min-h-16 flex-wrap items-center gap-x-4 gap-y-2 bg-[#0d1a31] px-4 py-2 text-white shadow-md md:px-8 xl:flex-nowrap xl:gap-7">
        <a class="flex items-center gap-2.5 text-lg font-bold text-white no-underline" href="{{ route('dashboard') }}">
            <span class="grid size-5 place-items-center rounded bg-[#08b98a] text-[11px]">▥</span>
            <strong>Stall<span class="text-[#08d29c]">Track</span></strong>
        </a>

        {{-- Main menu; the current page is highlighted. --}}
        <nav class="order-3 flex w-full min-w-0 items-center gap-2 overflow-x-auto [&>a]:shrink-0 [&>a]:min-h-11 xl:order-none xl:w-auto" aria-label="Main navigation">
            @foreach (['dashboard' => ['Dashboard', route('dashboard')], 'vendors' => ['Vendors', route('vendors.index')], 'stalls' => ['Stalls', route('stalls')], 'rentals' => ['Rentals', route('rentals')], 'payments' => ['Collections', route('payments')], 'reports' => ['Reports', route('reports')]] as $key => [$label, $url])
                <a @class(['rounded-md px-4 py-2.5 text-sm font-medium text-slate-300 no-underline transition hover:bg-white/10 hover:text-white', 'bg-[#087e69] text-white' => ($active ?? 'dashboard') === $key]) href="{{ $url }}">
                    {{ $label }}
                </a>
            @endforeach
            <a @class(['rounded-md px-4 py-2.5 text-sm font-medium text-slate-300 no-underline transition hover:bg-white/10 hover:text-white', 'bg-[#087e69] text-white' => ($active ?? '') === 'announcements']) href="{{ route('announcements') }}">Announcements</a>
        </nav>

        {{-- Notifications bell with the latest five and a Clear all button. --}}
        <details class="relative ml-auto" id="admin-notification-menu">
            <summary id="admin-notification-toggle" class="flex min-h-10 cursor-pointer list-none items-center gap-2 rounded-md px-3 py-2 text-sm text-white hover:bg-white/10" aria-label="Notifications, {{ $unreadSupportCount }} unread">
                Notifications
                <span class="min-w-6 rounded-full bg-[#087e69] px-2 py-0.5 text-center text-xs">{{ $unreadSupportCount }}</span>
            </summary>
            <section class="absolute top-[calc(100%+10px)] right-0 z-50 w-[min(24rem,calc(100vw-2rem))] overflow-hidden rounded-xl border border-slate-200 bg-white text-[#192235] shadow-xl" aria-label="Recent notifications">
                <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                    <strong class="text-sm">Notifications</strong>
                    <div class="flex items-center gap-3">
                        <span class="text-xs text-slate-500">{{ $unreadSupportCount }} unread</span>
                        @if ($latestAdminNotifications->isNotEmpty())
                            <form method="POST" action="{{ route('admin.notifications.clear') }}" onsubmit="return confirm('Clear all admin notifications? Related payments and support requests will remain unchanged.')">
                                @csrf
                                <button type="submit" class="cursor-pointer border-0 bg-transparent p-0 text-xs font-semibold text-emerald-700 hover:text-emerald-900">Clear all</button>
                            </form>
                        @endif
                    </div>
                </div>
                <div class="max-h-96 overflow-y-auto">
                    {{-- Each notification opens its related page. --}}
                    @forelse ($latestAdminNotifications as $notification)
                        <form method="POST" action="{{ route('admin.notifications.read', $notification->id) }}" class="border-b border-slate-100 last:border-b-0">
                            @csrf
                            <button type="submit" class="block w-full cursor-pointer border-0 px-4 py-3 text-left transition hover:bg-emerald-50 {{ $notification->read_at ? 'bg-white' : 'bg-emerald-50/50' }}">
                                <span class="flex items-start justify-between gap-3">
                                    <strong class="text-xs leading-5">{{ $notification->data['title'] ?? 'New notification' }}</strong>
                                    <time class="shrink-0 pt-0.5 text-[10px] text-slate-400" datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->diffForHumans() }}</time>
                                </span>
                                @if (($notification->data['kind'] ?? null) === 'vendor_payment_submitted')
                                    <span class="mt-1 block text-[11px] text-slate-500">
                                        PHP {{ number_format((float) ($notification->data['amount'] ?? 0), 2) }} · {{ $notification->data['payment_method'] ?? 'Payment' }}
                                        @if (! empty($notification->data['stall_number'])) · Stall {{ $notification->data['stall_number'] }} @endif
                                    </span>
                                @else
                                    <span class="mt-1 block truncate text-[11px] text-slate-500">{{ $notification->data['vendor_name'] ?? 'Vendor' }} · {{ $notification->data['subject'] ?? 'Support request' }}</span>
                                @endif
                            </button>
                        </form>
                    @empty
                        <p class="px-4 py-8 text-center text-xs text-slate-500">No notifications yet.</p>
                    @endforelse
                </div>
                <a class="block border-t border-slate-200 px-4 py-3 text-center text-xs font-semibold text-emerald-700 no-underline hover:bg-emerald-50" href="{{ route('admin.notifications') }}">View all notifications</a>
            </section>
        </details>
        {{-- Account menu with Log out. --}}
        <details class="relative">
            <summary class="flex cursor-pointer list-none items-center gap-2">
                <div class="min-w-0 max-w-28 text-right sm:max-w-48">
                    <strong class="block truncate text-xs">{{ auth()->user()->name ?? 'Eleanor Vance' }}</strong>
                    <small class="block text-[10px] text-[#08d29c]">Market Admin</small>
                </div>
                <span class="grid size-8 place-items-center rounded-full bg-[#087e69] text-xs font-bold">
                    {{ strtoupper(substr(auth()->user()->name ?? 'E', 0, 1)) }}
                </span>
            </summary>

            <div class="absolute top-[calc(100%+8px)] right-0 z-30 w-36 rounded border border-slate-200 bg-white p-1 shadow-lg">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="w-full cursor-pointer rounded border-0 bg-transparent px-3 py-2 text-left text-xs text-slate-700 hover:bg-emerald-50" type="submit">
                        ↪ Log out
                    </button>
                </form>
            </div>
        </details>
    </header>

    {{-- Page content, with an automatic Back link on sub-pages. --}}
    <main class="mx-auto w-full max-w-[1280px] flex-1 px-4 py-6 md:px-8 md:py-8">
        @php
            $currentRouteName = request()->route()?->getName();
            $backLink = match ($currentRouteName) {
                'vendors.create', 'vendors.show' => ['href' => route('vendors.index'), 'label' => 'Back to vendors'],
                'vendors.edit' => ['href' => route('vendors.show', request()->route('vendor')), 'label' => 'Back to vendor account'],
                'announcements.edit' => ['href' => route('announcements'), 'label' => 'Back to announcements'],
                'admin.support.show' => ['href' => route('admin.notifications'), 'label' => 'Back to notifications'],
                'payments.verifications', 'payment-methods.index', 'rental-billing' => ['href' => route('payments'), 'label' => 'Back to collections'],
                'rental-billing.preview' => ['href' => route('rental-billing', ['billing_date' => request()->query('billing_date', today()->toDateString())]), 'label' => 'Back to rental billing'],
                'bills.show' => ['href' => route('payments', ['vendor_id' => request()->route('bill')->vendor_id]), 'label' => 'Back to collections'],
                'due-dates', 'admin.notifications' => ['href' => route('dashboard'), 'label' => 'Back to dashboard'],
                default => null,
            };
        @endphp
        @if ($backLink)
            <x-page-back-link :href="$backLink['href']" :label="$backLink['label']" />
        @endif
        {{ $slot }}
    </main>

    {{-- Footer. --}}
    <footer class="border-t border-slate-200 bg-white px-4 py-4 text-[10px] text-slate-400 md:px-8">
        Version {{ config('app.commit') }}
    </footer>
    {{-- Close the open drop-down menus when clicking elsewhere. --}}
    <script>
        document.addEventListener('click', (event) => {
            const menu = document.getElementById('admin-notification-menu');

            if (menu && !menu.contains(event.target)) {
                menu.removeAttribute('open');
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                document.getElementById('admin-notification-menu')?.removeAttribute('open');
            }
        });
    </script>
</body>
</html>
