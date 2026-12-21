{{-- Money formatter used across this page. --}}
@php
    $currency = fn ($amount): string => '₱'.number_format((float) $amount, 2);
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
    {{-- Top bar: logo and Log out. --}}
    <header class="border-b border-slate-200 bg-white"><div class="mx-auto flex max-w-[1400px] items-center gap-4 px-5 py-4 lg:px-8"><a class="mr-auto text-lg font-bold tracking-tight text-[#10233f] no-underline" href="{{ route('collector.dashboard') }}">Stall<span class="text-emerald-600">Track</span></a><span class="text-xs text-slate-500">Collector workspace</span><form method="POST" action="{{ route('logout') }}">@csrf<button class="rounded-md bg-[#087e69] px-3 py-2 text-xs font-semibold text-white" type="submit">Log out</button></form></div></header>

    {{-- Main content; data-pending-cash tells the script to start in Cash mode. --}}
    <main class="mx-auto max-w-[1400px] px-5 py-6 lg:px-8" data-pending-cash="{{ $cashSubmission ? 'true' : 'false' }}">
        <x-page-back-link :href="route('collector.dashboard')" label="Back to roster" />
        {{-- Success, error and validation messages. --}}
        @if (session('success'))
            <div class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="mb-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="alert">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
                <ul class="m-0 list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        {{-- Vendor header: name, contact details and stall. --}}
        <section class="mb-5 flex flex-wrap items-center gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><div class="grid size-12 place-items-center rounded-lg bg-emerald-50 text-xl text-emerald-700">▣</div><div class="mr-auto"><h1 class="text-xl font-bold text-[#10233f]">{{ $vendor->name }}</h1><p class="mt-1 text-xs text-slate-500">{{ $vendor->email ?? 'No email recorded' }} · {{ $vendor->contact_number ?? 'No phone recorded' }}</p><p class="mt-1 text-xs font-semibold text-emerald-700">{{ $stall?->stall_number ?? $rental->contract_number }} · {{ $stall?->market_section ?? 'Unassigned section' }}</p></div><span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">Active rental</span></section>

        <div class="grid gap-5 xl:grid-cols-[1.15fr_.85fr]">
            {{-- Scan to Pay: the payment QR set by the admin in Payment Methods. --}}
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="mb-4 flex items-center justify-between">
                    <div>
                        <h2 class="font-bold text-[#10233f]">Scan to Pay</h2>
                        <p class="mt-1 text-xs text-slate-500">Official market payment QR</p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-[10px] font-bold text-slate-700">QR PAY</span>
                </div>
                <div class="flex justify-center rounded-lg bg-slate-50 p-5">
                    {{-- The admin's QR with the account name and number; it turns gray when Cash Hand is selected. --}}
                    @if ($paymentChannel)
                        <div class="relative">
                            <div class="text-center transition" data-collection-qr>
                                <img class="mx-auto size-64 bg-white object-contain p-3" src="{{ $paymentChannel->qrUrl() }}" alt="{{ $paymentChannel->provider }} payment QR code">
                                <strong class="mt-3 block text-sm text-[#10233f]">{{ $paymentChannel->account_name ?: 'Market Administration' }}</strong>
                                @if ($paymentChannel->receiving_number)
                                    <p class="mt-1 text-xs text-slate-600">{{ $paymentChannel->receiving_number }}</p>
                                @endif
                            </div>
                            {{-- Label shown over the grayed QR in Cash Hand mode. --}}
                            <div class="absolute inset-x-0 top-0 hidden h-64 place-items-center" data-collection-qr-notice>
                                <span class="rounded-full bg-slate-900 px-4 py-2 text-xs font-semibold text-white">Not needed for Cash Hand</span>
                            </div>
                        </div>
                    {{-- No enabled QR has been published by the admin. --}}
                    @else
                        <p class="py-10 text-center text-sm text-slate-500">No payment QR code has been published by Market Administration.</p>
                    @endif
                </div>
                <p class="mt-3 text-center font-mono text-[10px] text-slate-500">Ref: {{ $qrReference }}</p>
                <strong class="mt-2 block text-center text-3xl text-[#10233f]">{{ $currency($bill?->balance ?? '0.00') }}</strong>
                <p class="mt-1 text-center text-xs text-slate-500">{{ $bill ? 'Outstanding bill balance' : 'No outstanding balance' }}</p>
            </section>

            <div class="grid gap-5">
                {{-- Fee breakdown: rent, billing cycle, period, due date and balance. --}}
                <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="font-bold text-[#10233f]">Fee assessment breakdown</h2>
                    <div class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between gap-4"><span class="text-slate-500">Rental amount</span><strong>{{ $currency($rental->rent_amount) }}</strong></div>
                        <div class="flex justify-between gap-4"><span class="text-slate-500">Billing cycle</span><strong>{{ $rental->billing_cycle }}</strong></div>
                        @if ($bill)
                            <div class="flex justify-between gap-4"><span class="text-slate-500">Bill for</span><strong class="text-right">{{ $bill->stall_number ? 'Stall '.$bill->stall_number.' · ' : '' }}{{ $bill->period_start->format('M d, Y') }} – {{ $bill->period_end->format('M d, Y') }}</strong></div>
                        @endif
                        <div class="flex justify-between gap-4"><span class="text-slate-500">Due date</span><strong>{{ $bill?->due_date?->format('M d, Y') ?? 'No bill issued' }}</strong></div>
                        <div class="mt-4 flex justify-between rounded-lg bg-emerald-50 p-3 text-emerald-800"><span class="font-semibold">Outstanding balance</span><strong>{{ $bill ? $currency($bill->balance) : $currency('0.00') }}</strong></div>
                    </div>
                </section>
                {{-- Choose QR Pay or Cash Hand and enter the amount received. --}}
                <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="font-bold text-[#10233f]">Collection modes &amp; amount</h2>
                    <div class="mt-4 grid grid-cols-2 gap-2 text-center text-[11px]">
                        <button class="collection-mode-option rounded bg-slate-900 p-3 font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50" data-collection-mode="QR Pay" type="button" @disabled($cashSubmission || ! $bill)>QR Pay</button>
                        <button class="collection-mode-option rounded bg-slate-100 p-3 text-slate-600 disabled:cursor-not-allowed disabled:opacity-50" data-collection-mode="Cash" type="button" @disabled(! $bill)>Cash Hand</button>
                    </div>
                    @if ($bill)
                        <label class="mt-5 block text-xs font-semibold text-slate-700" for="collection-amount">Amount received today</label>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <input id="collection-amount" type="number" min="0.01" max="{{ number_format((float) $maximumCollectionAmount, 2, '.', '') }}" step="0.01" value="{{ old('amount') }}" placeholder="Enter the amount received" class="h-11 min-w-0 flex-1 rounded-md border border-slate-300 px-3 text-sm" required>
                            <button id="pay-in-full" class="rounded-md border border-emerald-700 px-4 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-50" type="button" data-full-amount="{{ number_format((float) $maximumCollectionAmount, 2, '.', '') }}">{{ $cashSubmission ? 'Confirm full cash submission' : 'Pay in full' }}</button>
                        </div>
                        <p class="mt-2 text-xs text-slate-500">Enter a smaller amount for a partial payment, or use the button to collect the full available amount.</p>
                    @else
                        <p class="mt-4 text-xs text-slate-500">There is no outstanding bill to collect.</p>
                    @endif
                    <p class="mt-4 text-xs text-slate-500">{{ $cashSubmission ? 'A vendor cash submission is waiting. Confirm Cash only after receiving the payment.' : 'Select QR Pay or Cash Hand before confirming the collection.' }}</p>
                </section>
            </div>
        </div>

        {{-- Cash the vendor said they would pay, waiting for the collector. --}}
        @if ($cashSubmission)
            <section class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-5" aria-labelledby="cash-submission-heading">
                <h2 class="m-0 text-sm font-bold text-amber-900" id="cash-submission-heading">Vendor cash payment awaiting collection</h2>
                <p class="mb-0 mt-1 text-xs text-amber-800">{{ $cashSubmission->submissionBill?->period_start?->format('F Y') }} · Confirm only after the cash has been received.</p>
                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-3">
                    <div class="rounded-md bg-white p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Amount to pay</dt><dd class="mt-1 font-bold text-slate-900">{{ $currency($cashSubmission->amount) }}</dd></div>
                    <div class="rounded-md bg-white p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Cash tendered</dt><dd class="mt-1 font-bold text-slate-900">{{ $currency($cashSubmission->amount_received) }}</dd></div>
                    <div class="rounded-md bg-white p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Expected change / remaining</dt><dd class="mt-1 font-bold text-slate-900">{{ $currency($cashSubmission->change_amount) }} change · {{ $currency($cashSubmission->remaining_balance) }} remaining</dd></div>
                </dl>
            </section>
        @endif
        {{-- Last three confirmed payments, with receipt links. --}}
        <section class="mt-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><div class="mb-4 flex items-center justify-between"><div><h2 class="font-bold text-[#10233f]">Recent field collections</h2><p class="mt-1 text-xs text-slate-500">Recorded payments for this vendor</p></div><span class="text-xs text-slate-500">{{ $payments->count() }} records</span></div><div class="grid gap-3 md:grid-cols-3">@forelse ($payments as $payment)<article class="rounded-lg bg-slate-50 p-4"><p class="text-[10px] text-slate-500">{{ $payment->paid_at?->format('M d, Y') }}</p><strong class="mt-2 block text-lg text-[#10233f]">{{ $currency($payment->amount) }}</strong><span class="mt-1 block text-xs text-emerald-700">{{ $payment->payment_method ?? 'Payment recorded' }}</span><span class="mt-2 flex gap-3 text-xs font-semibold"><a class="text-emerald-700" href="{{ route('payments.receipt.show', $payment) }}">View receipt</a><a class="text-slate-600" href="{{ route('payments.receipt.download', $payment) }}">Download image</a></span></article>@empty<div class="rounded-lg bg-slate-50 p-5 text-sm text-slate-500 md:col-span-3">No payments have been recorded for this vendor.</div>@endforelse</div></section>
        {{-- Button that opens the confirmation pop-up. --}}
        <section class="mt-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><h2 class="text-sm font-bold text-[#10233f]">Confirm collection</h2><p class="mt-1 text-xs text-slate-500">Choose how this payment was received before confirming it.</p><div class="mt-4"><button class="w-full rounded-md bg-emerald-700 px-4 py-3 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50" id="verify-collection" type="button" @disabled(! $bill)>◎ Verify &amp; Confirm Payment Received</button></div><p class="mt-3 text-xs text-slate-500" id="active-collection-mode">Active payment mode: QR Pay</p></section>
    </main>

    {{-- Confirmation pop-up: vendor, amount, method and collector. --}}
    <div class="fixed inset-0 z-50 hidden items-center justify-center bg-[#10233f]/80 p-5" id="collection-confirmation-modal" role="dialog" aria-modal="true" aria-labelledby="collection-confirmation-title">
        <div class="w-full max-w-md rounded-xl bg-white p-5 shadow-2xl">
            <div class="mx-auto grid size-11 place-items-center rounded-lg bg-emerald-50 text-xl text-emerald-700">✓</div>
            <h2 class="mt-3 text-center text-lg font-bold text-[#10233f]" id="collection-confirmation-title">Confirm Payment Collection</h2>
            <p class="mt-1 text-center text-xs text-slate-500">Are you sure you want to confirm and record this cashless settlement?</p>
            <dl class="mt-4 divide-y divide-white rounded-lg bg-[#edf3ff] px-3 text-xs">
                <div class="flex justify-between gap-4 py-2"><dt>Vendor</dt><dd class="text-right font-semibold text-[#10233f]">{{ $vendor->name }}<span class="block text-[10px] font-normal text-emerald-700">{{ $stall?->stall_number ?? $rental->contract_number }}</span></dd></div>
                <div class="flex justify-between gap-4 py-2"><dt>Amount paid</dt><dd class="font-bold text-emerald-700" id="confirmation-amount">Enter an amount</dd></div>
                <div class="flex justify-between gap-4 py-2"><dt>Method</dt><dd class="font-semibold text-[#10233f]" id="confirmation-method">QR Pay</dd></div>
                <div class="flex justify-between gap-4 py-2"><dt>Collector</dt><dd class="font-semibold text-[#10233f]">{{ auth()->user()->name }}</dd></div>
            </dl>
            <p class="mt-3 rounded-md bg-slate-50 p-3 text-[11px] text-slate-600" id="confirmation-note">▣ Send an official payment notification to the vendor dashboard.</p>
            {{-- Form that records the collection. --}}
            <form id="confirm-collection-form" method="POST" action="{{ route('collector.collection.confirm', $vendor) }}">@csrf<input id="confirmation-payment-method" name="payment_method" type="hidden" value="QR Pay"><input id="confirmation-payment-amount" name="amount" type="hidden" value="{{ old('amount') }}"><div class="mt-4 grid grid-cols-2 gap-2"><button class="rounded-md bg-[#e6efff] px-4 py-3 text-sm font-semibold text-slate-700" id="cancel-collection-confirmation" type="button">Cancel</button><button class="rounded-md bg-emerald-700 px-4 py-3 text-sm font-semibold text-white" id="confirm-collection" type="submit">✓ Yes, Confirm</button></div></form>
        </div>
    </div>
    {{-- Page behaviour: switching modes, filling the amount and confirming. --}}
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const modal = document.getElementById('collection-confirmation-modal');
            const method = document.getElementById('confirmation-method');
            const note = document.getElementById('confirmation-note');
            const modeLabel = document.getElementById('active-collection-mode');
            const confirmationPaymentMethod = document.getElementById('confirmation-payment-method');
            const collectionAmountInput = document.getElementById('collection-amount');
            const confirmationPaymentAmount = document.getElementById('confirmation-payment-amount');
            const confirmationAmount = document.getElementById('confirmation-amount');
            const payInFullButton = document.getElementById('pay-in-full');
            const titleDescription = modal?.querySelector('p');

            {{-- Close the confirmation pop-up. --}}
            const closeModal = () => modal?.classList.add('hidden');

            {{-- Start in Cash mode when the vendor already chose cash, otherwise QR Pay. --}}
            let activeMode = document.querySelector('main').dataset.pendingCash === 'true' ? 'Cash' : 'QR Pay';
            const verifyButton = document.getElementById('verify-collection');

            {{-- Copy the typed amount into the confirmation form and pop-up. --}}
            const synchronizeCollectionAmount = () => {
                if (! collectionAmountInput || ! confirmationPaymentAmount || ! confirmationAmount) {
                    return;
                }

                const amount = Number(collectionAmountInput.value);
                confirmationPaymentAmount.value = collectionAmountInput.value;
                confirmationAmount.textContent = amount > 0
                    ? 'PHP ' + amount.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                    : 'Enter an amount';
            };

            {{-- Switch between QR Pay and Cash Hand: update labels, gray out the QR in Cash mode and highlight the chosen button. --}}
            const updateMode = (mode) => {
                activeMode = mode;
                method.textContent = mode;
                confirmationPaymentMethod.value = mode;
                modeLabel.textContent = `Active payment mode: ${mode}`;
                verifyButton.textContent = mode === 'Cash' ? '◎ Verify & Confirm Cash Received' : '◎ Verify & Confirm Payment Received';
                const isCash = mode === 'Cash';
                const collectionQr = document.querySelector('[data-collection-qr]');
                const collectionQrNotice = document.querySelector('[data-collection-qr-notice]');
                collectionQr?.classList.toggle('grayscale', isCash);
                collectionQr?.classList.toggle('opacity-25', isCash);
                collectionQrNotice?.classList.toggle('hidden', !isCash);
                collectionQrNotice?.classList.toggle('grid', isCash);
                document.querySelectorAll('[data-collection-mode]').forEach((option) => {
                    const selected = option.dataset.collectionMode === mode;
                    option.classList.toggle('bg-slate-900', selected);
                    option.classList.toggle('text-white', selected);
                    option.classList.toggle('bg-slate-100', !selected);
                    option.classList.toggle('text-slate-600', !selected);
                });
            };

            {{-- Mode buttons, amount typing and the "Pay in full" button. --}}
            document.querySelectorAll('[data-collection-mode]').forEach((option) => {
                option.addEventListener('click', () => updateMode(option.dataset.collectionMode));
            });
            collectionAmountInput?.addEventListener('input', synchronizeCollectionAmount);
            payInFullButton?.addEventListener('click', () => {
                collectionAmountInput.value = payInFullButton.dataset.fullAmount;
                synchronizeCollectionAmount();
            });
            updateMode(activeMode);

            {{-- Check the amount, then open the confirmation pop-up. --}}
            verifyButton?.addEventListener('click', () => {
                    if (collectionAmountInput && ! collectionAmountInput.reportValidity()) {
                        return;
                    }

                    synchronizeCollectionAmount();
                    titleDescription.textContent = activeMode === 'Cash'
                        ? 'Are you sure you want to confirm and record this cash settlement?'
                        : 'Are you sure you want to confirm and record this cashless settlement?';
                    note.classList.remove('hidden');
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
            });

            {{-- Cancel, or click outside the pop-up, to close it. --}}
            document.getElementById('cancel-collection-confirmation')?.addEventListener('click', closeModal);
            modal?.addEventListener('click', (event) => {
                if (event.target === modal) {
                    closeModal();
                }
            });
        });
    </script>
</body>
</html>
