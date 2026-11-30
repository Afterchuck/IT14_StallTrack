@php
    $currency = fn ($amount): string => '₱'.number_format((float) $amount, 2);
    $qrSize = 25;
    $qrSeed = md5($qrReference);
    $qrModules = [];
    for ($row = 0; $row < $qrSize; $row++) {
        for ($column = 0; $column < $qrSize; $column++) {
            $finder = static function (int $startRow, int $startColumn) use ($row, $column): bool {
                if ($row < $startRow || $row >= $startRow + 7 || $column < $startColumn || $column >= $startColumn + 7) {
                    return false;
                }

                return $row === $startRow || $row === $startRow + 6 || $column === $startColumn || $column === $startColumn + 6
                    || ($row >= $startRow + 2 && $row <= $startRow + 4 && $column >= $startColumn + 2 && $column <= $startColumn + 4);
            };
            $enabled = $finder(0, 0) || $finder(0, $qrSize - 7) || $finder($qrSize - 7, 0);
            $hashIndex = ($row * $qrSize + $column) % strlen($qrSeed);

            if (! $enabled && hexdec($qrSeed[$hashIndex]) % 2 === 0) {
                $enabled = true;
            }

            if ($enabled) {
                $qrModules[] = [$row, $column];
            }
        }
    }
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $vendor->name }} · Collector · StallTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#f5f7fb] font-[Arial,Helvetica,sans-serif] text-slate-800">
    <header class="border-b border-slate-200 bg-white"><div class="mx-auto flex max-w-[1400px] items-center gap-4 px-5 py-4 lg:px-8"><a class="mr-auto text-lg font-bold tracking-tight text-[#10233f] no-underline" href="{{ route('collector.dashboard') }}">Stall<span class="text-emerald-600">Track</span></a><span class="text-xs text-slate-500">Collector workspace</span><form method="POST" action="{{ route('logout') }}">@csrf<button class="rounded-md bg-[#087e69] px-3 py-2 text-xs font-semibold text-white" type="submit">Log out</button></form></div></header>

    <main class="mx-auto max-w-[1400px] px-5 py-6 lg:px-8">
        <div class="mb-5 flex flex-wrap items-center gap-3"><a class="text-sm font-semibold text-emerald-700 no-underline" href="{{ route('collector.dashboard') }}">← Back to roster</a><span class="text-slate-300">/</span><span class="text-sm text-slate-500">Vendor collection</span></div>
        <section class="mb-5 flex flex-wrap items-center gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><div class="grid size-12 place-items-center rounded-lg bg-emerald-50 text-xl text-emerald-700">▣</div><div class="mr-auto"><h1 class="text-xl font-bold text-[#10233f]">{{ $vendor->name }}</h1><p class="mt-1 text-xs text-slate-500">{{ $vendor->email ?? 'No email recorded' }} · {{ $vendor->contact_number ?? 'No phone recorded' }}</p><p class="mt-1 text-xs font-semibold text-emerald-700">{{ $stall?->stall_number ?? $rental->contract_number }} · {{ $stall?->market_section ?? 'Unassigned section' }}</p></div><span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">Active rental</span></section>

        <div class="grid gap-5 xl:grid-cols-[1.15fr_.85fr]">
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><div class="mb-4 flex items-center justify-between"><div><h2 class="font-bold text-[#10233f]">Scan to Pay</h2><p class="mt-1 text-xs text-slate-500">Black and white payment reference</p></div><span class="rounded-full bg-slate-100 px-3 py-1 text-[10px] font-bold text-slate-700">QR PAY</span></div><div class="flex justify-center rounded-lg bg-slate-50 p-5"><svg class="h-64 w-64 bg-white p-3" viewBox="0 0 {{ $qrSize }} {{ $qrSize }}" role="img" aria-label="Black and white payment reference QR"><rect width="{{ $qrSize }}" height="{{ $qrSize }}" fill="white"/>@foreach ($qrModules as [$row, $column])<rect x="{{ $column }}" y="{{ $row }}" width="1" height="1" fill="black"/>@endforeach</svg></div><p class="mt-3 text-center font-mono text-[10px] text-slate-500">Ref: {{ $qrReference }}</p><strong class="mt-2 block text-center text-3xl text-[#10233f]">{{ $bill ? $currency($bill->balance) : $currency($rental->rent_amount) }}</strong><p class="mt-1 text-center text-xs text-slate-500">{{ $bill ? 'Outstanding bill balance' : 'Current rental amount' }}</p></section>

            <div class="grid gap-5"><section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><h2 class="font-bold text-[#10233f]">Fee assessment breakdown</h2><div class="mt-4 space-y-3 text-sm"><div class="flex justify-between gap-4"><span class="text-slate-500">Rental amount</span><strong>{{ $currency($rental->rent_amount) }}</strong></div><div class="flex justify-between gap-4"><span class="text-slate-500">Billing cycle</span><strong>{{ $rental->billing_cycle }}</strong></div><div class="flex justify-between gap-4"><span class="text-slate-500">Due date</span><strong>{{ $bill?->due_date?->format('M d, Y') ?? 'No bill issued' }}</strong></div><div class="mt-4 flex justify-between rounded-lg bg-emerald-50 p-3 text-emerald-800"><span class="font-semibold">Total payable today</span><strong>{{ $bill ? $currency($bill->balance) : $currency($rental->rent_amount) }}</strong></div></div></section><section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><h2 class="font-bold text-[#10233f]">Collection modes & dispatch</h2><div class="mt-4 grid grid-cols-3 gap-2 text-center text-[11px]"><div class="rounded bg-slate-900 p-3 font-semibold text-white">QR Pay</div><div class="rounded bg-slate-100 p-3 text-slate-600">Cash Hand</div><div class="rounded bg-slate-100 p-3 text-slate-600">Cheque</div></div><p class="mt-4 text-xs text-slate-500">Use the selected payment method when recording the collection in StallTrack.</p></section></div>
        </div>

        <section class="mt-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><div class="mb-4 flex items-center justify-between"><div><h2 class="font-bold text-[#10233f]">Recent field collections</h2><p class="mt-1 text-xs text-slate-500">Recorded payments for this vendor</p></div><span class="text-xs text-slate-500">{{ $payments->count() }} records</span></div><div class="grid gap-3 md:grid-cols-3">@forelse ($payments as $payment)<article class="rounded-lg bg-slate-50 p-4"><p class="text-[10px] text-slate-500">{{ $payment->paid_at?->format('M d, Y') }}</p><strong class="mt-2 block text-lg text-[#10233f]">{{ $currency($payment->amount) }}</strong><span class="mt-1 block text-xs text-emerald-700">{{ $payment->payment_method ?? 'Payment recorded' }}</span></article>@empty<div class="rounded-lg bg-slate-50 p-5 text-sm text-slate-500 md:col-span-3">No payments have been recorded for this vendor.</div>@endforelse</div></section>
    </main>
</body>
</html>
