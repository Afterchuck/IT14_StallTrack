@props(['title' => 'Vendor Dashboard', 'active' => 'overview'])

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <title>{{ $title }} · Public Market</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="vendor-portal min-h-screen bg-[#f7f9fc] font-[Arial,Helvetica,sans-serif] text-slate-800">
    <div class="flex min-h-screen flex-col md:flex-row">
        {{-- Side menu for larger screens. --}}
        <aside class="sticky top-0 hidden h-screen w-60 shrink-0 flex-col border-r border-slate-200 bg-white md:flex">
            <a class="flex items-center gap-3 border-b border-slate-100 px-5 py-5 text-slate-900 no-underline" href="{{ route('vendor.dashboard') }}">
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-emerald-800 text-white"><svg class="size-5 fill-none stroke-current stroke-[1.8]" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10.5 12 4l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1zM8 10h8" /></svg></span>
                <span><strong class="block text-base font-bold tracking-tight">StallTrack</strong><small class="mt-0.5 block text-[9px] font-medium uppercase tracking-[.12em] text-slate-400">Vendor Portal</small></span>
            </a>

            {{-- Vendor menu; the current page is highlighted. --}}
            <nav class="grid gap-1 px-4 py-5" aria-label="Vendor navigation">
                @foreach ([
                    ['overview', 'Overview', route('vendor.dashboard'), 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z'],
                    ['stall', 'My stall', route('vendor.stall'), 'M6 3h9l3 3v15H6zM15 3v4h4M9 12h6M9 16h6'],
                    ['payments', 'Payments', route('vendor.payments'), 'M5 4h14v16H5zM8 8h8M8 12h8M8 16h4'],
                    ['notifications', 'Notices', route('vendor.notifications'), 'M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4'],
                    ['support', 'Help & Support', route('vendor.support'), 'M8 10h8M8 14h5m7 5-4.5-3H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v11a2 2 0 0 1-1 2Z'],
                ] as [$key, $label, $url, $icon])
                    <a @class([
                        'flex items-center gap-3 rounded-md px-3 py-3 text-sm font-medium text-slate-600 no-underline transition',
                        'bg-[#087e69] font-semibold text-white shadow-[inset_-3px_0_0_#08d29c]' => $active === $key,
                        'hover:bg-slate-50 hover:text-slate-900' => $active !== $key,
                    ]) href="{{ $url }}">
                        <svg @class([
                            'size-4 shrink-0 fill-none stroke-current stroke-[1.7]',
                            'text-slate-500' => $active !== $key,
                            'text-emerald-200' => $active === $key,
                        ]) viewBox="0 0 24 24" aria-hidden="true">
                            <path d="{{ $icon }}" />
                        </svg>
                        {{ $label }}
                    </a>
                @endforeach
            </nav>

            <div class="mt-auto border-t border-slate-100 px-4 py-4">
                {{-- Log out button. --}}
                <form class="m-0" method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="flex w-full cursor-pointer items-center gap-3 rounded-md border-0 bg-transparent px-3 py-3 text-left text-sm font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900" type="submit">
                        <svg class="size-4 shrink-0 fill-none stroke-current stroke-[1.7]" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M10 5H5v14h5M14 8l4 4-4 4M8 12h10" />
                        </svg>
                        Sign out
                    </button>
                </form>

                <div class="mt-4 flex items-center gap-2 border-t border-slate-100 pt-4">
                    <span class="grid size-8 place-items-center rounded-full bg-slate-950 text-[11px] font-bold text-white">
                        {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                    </span>
                    <div>
                            <strong class="block text-[11px] text-slate-900">
                            {{ auth()->user()->name }}
                        </strong>
                        <small class="mt-0.5 block text-[9px] text-slate-400">
                            Verified vendor
                        </small>
                    </div>
                </div>
            </div>
        </aside>

        {{-- Main area. --}}
        <main class="min-w-0 flex-1 overflow-x-hidden">
            {{-- Top bar with the notifications bell. --}}
            <header class="flex min-h-16 flex-wrap items-start justify-between gap-3 border-b border-slate-200 bg-white px-4 py-3 sm:items-center sm:px-5 md:px-8">
                <strong class="w-full text-base font-bold text-slate-900 sm:w-auto">
                    {{ $title }}
                </strong>
                <div class="flex w-full flex-wrap items-center justify-between gap-2 sm:w-auto sm:justify-end sm:gap-3">
                    @php
                        $hasActiveRental = auth()->user()->vendor?->rentals()->active()->exists() ?? false;
                    @endphp
                    <span class="flex items-center gap-2 text-xs font-medium text-slate-600">
                        <span class="size-2 rounded-full {{ $hasActiveRental ? 'bg-emerald-500' : 'bg-amber-400' }}"></span>
                        {{ $hasActiveRental ? 'Monthly rental active' : 'No active rental' }}
                    </span>
                    <details class="relative" id="vendor-notification-menu">
                        <summary id="vendor-notification-toggle" class="flex min-h-11 cursor-pointer list-none items-center gap-2 rounded-md px-2 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50" aria-label="Notifications, {{ $unreadNotificationCount }} unread">
                            Notifications
                            <span class="min-w-6 rounded-full bg-[#087e69] px-2 py-0.5 text-center text-xs text-white">{{ $unreadNotificationCount }}</span>
                        </summary>
                        <section class="absolute top-[calc(100%+8px)] right-0 z-50 w-[min(24rem,calc(100vw-2rem))] overflow-hidden rounded-xl border border-slate-200 bg-white text-slate-800 shadow-xl" aria-label="Recent notifications">
                            <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                                <strong class="text-sm">Notifications</strong>
                                <span class="text-xs text-slate-500">{{ $unreadNotificationCount }} unread</span>
                            </div>
                            <div class="max-h-96 overflow-y-auto">
                                {{-- Each notification opens its related page. --}}
                                @forelse ($latestVendorNotifications as $notification)
                                    <form method="POST" action="{{ route('vendor.notifications.read', $notification->id) }}" class="border-b border-slate-100 last:border-b-0">
                                        @csrf
                                        <button type="submit" class="block w-full cursor-pointer border-0 px-4 py-3 text-left transition hover:bg-emerald-50 {{ $notification->read_at ? 'bg-white' : 'bg-emerald-50/50' }}">
                                            <span class="flex items-start justify-between gap-3">
                                                <strong class="text-xs leading-5">{{ $notification->data['title'] ?? 'New notification' }}</strong>
                                                <time class="shrink-0 pt-0.5 text-[10px] text-slate-400" datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->diffForHumans() }}</time>
                                            </span>
                                            <span class="mt-1 block text-[11px] text-slate-500">
                                                @if (isset($notification->data['subject']))
                                                    {{ $notification->data['subject'] }}
                                                @elseif (isset($notification->data['amount']))
                                                    PHP {{ number_format((float) $notification->data['amount'], 2) }}{{ isset($notification->data['payment_method']) ? ' · '.$notification->data['payment_method'] : '' }}
                                                @elseif (isset($notification->data['amount_paid']))
                                                    PHP {{ number_format((float) $notification->data['amount_paid'], 2) }} paid · {{ $notification->data['period'] ?? 'Bill update' }}
                                                @else
                                                    {{ $notification->data['period'] ?? 'Tap to view this notification' }}
                                                @endif
                                            </span>
                                        </button>
                                    </form>
                                @empty
                                    <p class="px-4 py-8 text-center text-xs text-slate-500">No notifications yet.</p>
                                @endforelse
                            </div>
                            <a class="block border-t border-slate-200 px-4 py-3 text-center text-xs font-semibold text-emerald-700 no-underline hover:bg-emerald-50" href="{{ route('vendor.notifications') }}">View all notifications</a>
                        </section>
                    </details>
                </div>
            </header>

            <form class="flex justify-end border-b border-slate-200 bg-white px-4 py-1 md:hidden" method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="min-h-11 cursor-pointer rounded-md px-3 py-2 text-sm font-semibold text-[#087e69] hover:bg-emerald-50 focus-visible:outline-2 focus-visible:outline-emerald-700" type="submit">Sign out</button>
            </form>

            {{-- Menu shown on phones. --}}
            <nav class="flex gap-2 overflow-x-auto border-b border-slate-200 bg-white px-4 py-2 [scrollbar-width:thin] md:hidden" aria-label="Mobile vendor navigation">
                @foreach ([['overview', 'Overview', route('vendor.dashboard')], ['stall', 'My stall', route('vendor.stall')], ['payments', 'Payments', route('vendor.payments')], ['notifications', 'Notices', route('vendor.notifications')], ['support', 'Help & Support', route('vendor.support')]] as [$key, $label, $url])
                    <a @class([
                        'flex min-h-11 shrink-0 items-center rounded-md px-3 py-2 text-xs font-semibold text-slate-600 no-underline transition',
                        'bg-[#087e69] text-white' => $active === $key,
                        'hover:bg-slate-50 hover:text-slate-900' => $active !== $key,
                    ]) href="{{ $url }}">{{ $label }}</a>
                @endforeach
            </nav>

            {{-- Automatic Back link on sub-pages. --}}
            @php
                $vendorBackLink = match (request()->route()?->getName()) {
                    'vendor.payment.create', 'vendor.payment.submitted', 'vendor.payment.receipt', 'vendor.bills.show' => ['href' => route('vendor.payments'), 'label' => 'Back to payments'],
                    default => null,
                };
            @endphp
            @if ($vendorBackLink)
                <div class="relative z-10 mx-auto -mb-4 max-w-6xl px-4 pt-5 sm:px-5 md:-mb-8 md:px-8">
                    <x-page-back-link :href="$vendorBackLink['href']" :label="$vendorBackLink['label']" />
                </div>
            @endif

            {{ $slot }}

            {{-- Footer. --}}
            <footer class="border-t border-slate-200 bg-white px-4 py-4 text-[10px] text-slate-400 md:px-8">
                Version {{ config('app.commit') }}
            </footer>
        </main>
    </div>

    {{-- Receipt pop-up after a payment. --}}
    @include('receipts.partials.vendor-popup')
    {{-- Close the open drop-down menus when clicking elsewhere. --}}
    <script>
        document.addEventListener('click', (event) => {
            const menu = document.getElementById('vendor-notification-menu');

            if (menu && !menu.contains(event.target)) {
                menu.removeAttribute('open');
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                document.getElementById('vendor-notification-menu')?.removeAttribute('open');
            }
        });
    </script>
</body>
</html>
