<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Collector Notifications · StallTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#f5f7fb] font-[Arial,Helvetica,sans-serif] text-slate-800">
    <header class="border-b border-slate-200 bg-white"><div class="mx-auto flex max-w-[1400px] items-center gap-4 px-5 py-4 lg:px-8"><a class="mr-auto text-lg font-bold tracking-tight text-[#10233f] no-underline" href="{{ route('collector.dashboard') }}">Stall<span class="text-emerald-600">Track</span></a><span class="text-xs text-slate-500">Collector notifications</span><form method="POST" action="{{ route('logout') }}">@csrf<button class="rounded-md bg-[#087e69] px-3 py-2 text-xs font-semibold text-white" type="submit">Log out</button></form></div></header>
    <main class="mx-auto max-w-4xl px-5 py-7 lg:px-8"><div class="mb-5 flex items-center gap-3"><a class="text-sm font-semibold text-emerald-700 no-underline" href="{{ route('collector.dashboard') }}">← Back to dashboard</a><span class="text-slate-300">/</span><h1 class="text-2xl font-bold text-[#10233f]">Notifications</h1></div><div class="grid gap-3">@forelse ($notifications as $notification)<article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><div class="flex flex-wrap items-center justify-between gap-3"><h2 class="font-bold text-[#10233f]">{{ $notification->data['title'] ?? 'New notification' }}</h2><span class="text-xs {{ $notification->read_at ? 'text-slate-500' : 'font-semibold text-emerald-700' }}">{{ $notification->read_at ? 'Read' : 'Unread' }} · {{ $notification->created_at->format('M d, Y H:i') }}</span></div><p class="mt-2 text-sm text-slate-600">Stall {{ $notification->data['stall_number'] ?? 'Not assigned' }} · {{ $notification->data['period'] ?? 'Collection update' }}</p>@if (isset($notification->data['balance']))<p class="mt-2 text-sm font-semibold text-emerald-700">Amount: ₱{{ number_format((float) $notification->data['balance'], 2) }}</p>@endif</article>@empty<p class="rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-500">No notifications yet.</p>@endforelse</div><div class="mt-5">{{ $notifications->links() }}</div></main>
</body>
</html>
