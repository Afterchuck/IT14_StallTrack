<x-layouts.vendor title="Submit Stall Rent Payment" active="payments">
    @php($selectedBill = $bills->firstWhere('id', old('bill_id')) ?? $bills->first())
    <div class="mx-auto max-w-[1120px] px-5 py-8 md:px-8 md:py-10">
        <p class="m-0 text-xs text-slate-500"><a class="text-emerald-700" href="{{ route('vendor.payments') }}">Payments</a> › Submit payment</p>
        <section class="mb-6 mt-3 flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="m-0 text-[10px] font-semibold uppercase tracking-[.12em] text-emerald-700">{{ $vendor?->stall_number ?: 'STALL NOT ASSIGNED' }} · MUNICIPAL MARKET</p>
                <h1 class="mb-0 mt-2 text-2xl font-bold text-slate-900">Submit Stall Rent Payment</h1>
                <p class="mb-0 mt-2 text-sm text-slate-500">Send a payment record to Market Administration for review. Your bill stays outstanding until it is verified.</p>
            </div>
            @if ($bills->isNotEmpty())
                <div class="rounded-lg border border-emerald-100 bg-emerald-50 px-5 py-3 text-right">
                    <small class="block text-[10px] font-semibold uppercase tracking-wide text-slate-500">Outstanding balance</small>
                    <strong class="text-xl text-emerald-900">₱{{ number_format((float) $bills->sum(fn ($bill) => (float) $bill->balance), 2) }}</strong>
                </div>
            @endif
        </section>

        @if ($errors->any())
            <div class="mb-5 rounded-md border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800" role="alert">
                <ul class="m-0 list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        @if ($bills->isEmpty())
            <section class="rounded-lg border border-slate-200 bg-white p-6">
                <h2 class="m-0 text-lg font-bold text-slate-900">No outstanding bill to submit</h2>
                <p class="mb-0 mt-2 text-sm text-slate-600">When Market Administration issues a bill, it will appear here.</p>
                <a class="mt-4 inline-flex rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white no-underline" href="{{ route('vendor.payments') }}">Back to payments</a>
            </section>
        @else
            <form method="POST" action="{{ route('vendor.payment.store') }}" enctype="multipart/form-data" class="grid gap-5 xl:grid-cols-[minmax(0,.9fr)_minmax(0,1.1fr)]">
                @csrf
                <section class="grid content-start gap-5">
                    <article class="rounded-lg border border-slate-200 bg-white p-5">
                        <div class="mb-4 flex items-center justify-between"><h2 class="m-0 text-base font-bold text-slate-900">1. Choose bill and amount</h2><span class="text-xs text-slate-500">Partial payment allowed</span></div>
                        <label class="mb-4 block text-xs font-semibold text-slate-600" for="bill-id">Billing period</label>
                        <select id="bill-id" name="bill_id" class="mb-4 h-11 w-full rounded-md border border-slate-300 px-3 text-sm" required>
                            @foreach ($bills as $bill)
                                <option value="{{ $bill->id }}" data-balance="{{ $bill->balance }}" @selected((string) $selectedBill->id === (string) $bill->id)>
                                    {{ $bill->period_start->format('M Y') }} · Due {{ $bill->due_date->format('M d, Y') }} · ₱{{ number_format((float) $bill->balance, 2) }} remaining
                                </option>
                            @endforeach
                        </select>
                        <div class="mb-4 grid gap-2 sm:grid-cols-2">
                            <label class="flex cursor-pointer items-start gap-2 rounded-md border border-emerald-200 bg-emerald-50 p-3 text-xs"><input class="mt-0.5" type="radio" name="amount_mode" value="full" @checked(old('amount_mode', 'full') === 'full')><span><strong class="block text-slate-900">Full bill balance</strong><small class="text-slate-600">Pay the remaining amount</small></span></label>
                            <label class="flex cursor-pointer items-start gap-2 rounded-md border border-slate-200 p-3 text-xs"><input class="mt-0.5" type="radio" name="amount_mode" value="partial" @checked(old('amount_mode') === 'partial')><span><strong class="block text-slate-900">Custom / partial</strong><small class="text-slate-600">Enter an amount</small></span></label>
                        </div>
                        <label class="mb-2 block text-xs font-semibold text-slate-600" for="amount">Amount paid (PHP)</label>
                        <input id="amount" name="amount" type="number" min="0.01" max="{{ $selectedBill->balance }}" step="0.01" value="{{ old('amount', $selectedBill->balance) }}" class="h-11 w-full rounded-md border border-slate-300 px-3 text-lg font-bold" required>
                        <label class="mb-2 mt-4 block text-xs font-semibold text-slate-600" for="paid-at">Payment date</label>
                        <input id="paid-at" name="paid_at" type="date" max="{{ today()->toDateString() }}" value="{{ old('paid_at', today()->toDateString()) }}" class="h-11 w-full rounded-md border border-slate-300 px-3 text-sm" required>
                    </article>

                    <article class="rounded-lg border border-slate-200 bg-white p-5">
                        <div class="mb-4 flex items-center justify-between"><h2 class="m-0 text-base font-bold text-slate-900">2. Select payment method</h2><span class="text-xs text-emerald-700">For online payments</span></div>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach (['GCash', 'Maya'] as $method)
                                <label class="flex cursor-pointer items-center gap-3 rounded-md border border-slate-200 p-3 text-sm font-semibold text-slate-700 has-[:checked]:border-emerald-700 has-[:checked]:bg-emerald-50">
                                    <input type="radio" name="payment_method" value="{{ $method }}" @checked(old('payment_method', 'GCash') === $method) required>
                                    {{ $method }}
                                </label>
                            @endforeach
                        </div>
                        <div class="mt-4 rounded-md bg-indigo-50 p-3"><small class="block font-semibold text-slate-600">Supported:</small><div class="mt-2 flex flex-wrap gap-2">@foreach (['GCash', 'Maya'] as $method)<span class="rounded bg-white px-2 py-1 text-[11px] font-semibold text-slate-800">{{ $method }}</span>@endforeach</div></div>
                        <p class="mb-0 mt-4 rounded-md bg-indigo-50 p-3 text-xs leading-5 text-slate-700">Use only payment instructions or QR details provided by Market Administration. This app does not display or generate the market's merchant QR.</p>
                    </article>
                </section>

                <section class="grid content-start gap-5">
                    <article class="rounded-lg border border-slate-200 bg-white p-5">
                        <h2 class="m-0 text-base font-bold text-slate-900">3. E-Wallet QR Payment &amp; Verification</h2>
                        <p class="mb-0 mt-1 text-xs text-slate-500">Use the official market QR or account details given to you by Market Administration.</p>
                        <div class="mt-4 grid min-h-48 place-items-center rounded-lg border border-dashed border-indigo-200 bg-indigo-50 p-5 text-center">
                            <div><span class="mx-auto grid size-10 place-items-center rounded-full bg-white text-emerald-800" aria-hidden="true">▦</span><strong class="mt-2 block text-sm text-slate-800">Official market QR</strong><p class="mb-0 mt-1 max-w-xs text-xs leading-5 text-slate-600">No verified merchant QR is stored in this app yet. Request the current QR from Market Administration before transferring.</p></div>
                        </div>
                        <p class="mb-0 mt-3 text-xs text-slate-500">After payment, enter the transfer reference below and attach a screenshot if available.</p>
                        <h3 class="mb-0 mt-5 text-sm font-bold text-slate-900">Transfer details</h3>
                        <label class="mb-2 mt-4 block text-xs font-semibold text-slate-600" for="reference-number">Transaction reference number</label>
                        <input id="reference-number" name="reference_number" type="text" maxlength="100" value="{{ old('reference_number') }}" placeholder="Enter the reference from your payment app" class="h-11 w-full rounded-md border border-slate-300 px-3 text-sm" required>
                        <label class="mb-2 mt-4 block text-xs font-semibold text-slate-600" for="proof">Attach screenshot or receipt (optional)</label>
                        <input id="proof" name="proof" type="file" accept="image/jpeg,image/png,image/webp" class="block w-full rounded-md border border-slate-300 p-3 text-sm">
                        <small class="mt-2 block text-xs text-slate-500">JPG, PNG, or WebP; up to 10 MB. The file is visible to Market Administration for verification.</small>
                    </article>

                    <article class="rounded-lg border border-indigo-100 bg-indigo-50 p-5">
                        <h2 class="m-0 text-base font-bold text-slate-900">Before you submit</h2>
                        <p class="mb-0 mt-2 text-sm leading-6 text-slate-600">Only submit after sending the payment through your bank or wallet. The submission is not an official receipt. Administration must verify it and apply it to your bill before the balance changes.</p>
                        <label class="mt-4 flex items-start gap-2 text-sm text-slate-700"><input class="mt-1" type="checkbox" name="confirmed" value="1" @checked(old('confirmed')) required><span>I have sent this payment and the reference and amount above are correct.</span></label>
                        <button class="mt-5 w-full rounded-md bg-emerald-800 px-4 py-3 text-sm font-bold text-white hover:bg-emerald-900" type="submit">Submit payment for verification</button>
                        <a class="mt-3 block text-center text-sm font-semibold text-slate-600" href="{{ route('vendor.payments') }}">Cancel and return</a>
                    </article>
                </section>
            </form>
            <script>
                const billSelect = document.getElementById('bill-id');
                const paymentAmount = document.getElementById('amount');
                const amountModes = document.querySelectorAll('input[name="amount_mode"]');
                function updatePaymentLimit() {
                    const selectedBill = billSelect.options[billSelect.selectedIndex];
                    paymentAmount.max = selectedBill.dataset.balance;
                    if (document.querySelector('input[name="amount_mode"]:checked').value === 'full') {
                        paymentAmount.value = selectedBill.dataset.balance;
                    }
                }
                function updateAmountMode() {
                    const fullPayment = document.querySelector('input[name="amount_mode"]:checked').value === 'full';
                    paymentAmount.readOnly = fullPayment;
                    if (fullPayment) {
                        updatePaymentLimit();
                    }
                }
                billSelect.addEventListener('change', updatePaymentLimit);
                amountModes.forEach((mode) => mode.addEventListener('change', updateAmountMode));
                updateAmountMode();
            </script>
        @endif
    </div>
</x-layouts.vendor>
