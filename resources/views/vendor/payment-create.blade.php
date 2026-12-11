<x-layouts.vendor title="Submit Stall Rent Payment" active="payments">
    @php($selectedBill = $bills->firstWhere('id', old('bill_id')) ?? $bills->first())
    @php($defaultPaymentMethod = old('payment_method', $paymentChannels->first()?->provider ?? 'Cash'))
    @if ($bills->isEmpty() && $defaultPaymentMethod === 'Cash' && $paymentChannels->isNotEmpty())
        @php($defaultPaymentMethod = $paymentChannels->first()->provider)
    @endif

    <div class="mx-auto max-w-[1120px] px-4 py-6 sm:px-5 sm:py-8 md:px-8 md:py-10">
        <p class="m-0 text-xs text-slate-500"><a class="text-emerald-700" href="{{ route('vendor.payments') }}">Payments</a> &rsaquo; Submit payment</p>
        <section class="mb-6 mt-3 flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="m-0 text-[10px] font-semibold uppercase tracking-[.12em] text-emerald-700">{{ $vendor?->stall_number ?: 'STALL NOT ASSIGNED' }} &middot; MUNICIPAL MARKET</p>
                <h1 class="mb-0 mt-2 text-2xl font-bold text-slate-900">Submit Stall Rent Payment</h1>
                <p class="mb-0 mt-2 text-sm text-slate-500">Choose cash or an official e-wallet QR code provided by Market Administration.</p>
            </div>
            @if ($bills->isNotEmpty())
                <div class="w-full rounded-lg border border-emerald-100 bg-emerald-50 px-5 py-3 text-left sm:w-auto sm:text-right">
                    <small class="block text-[10px] font-semibold uppercase tracking-wide text-slate-500">Outstanding balance</small>
                    <strong class="text-xl text-emerald-900">PHP {{ number_format((float) $bills->sum(fn ($bill) => (float) $bill->balance), 2) }}</strong>
                </div>
            @endif
        </section>

        @if ($errors->any())
            <div class="mb-5 rounded-md border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800" role="alert">
                <ul class="m-0 list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        @if ($bills->isEmpty())
            <section class="w-full max-w-6xl rounded-lg border border-slate-200 bg-white p-6 md:p-8">
                <div class="mb-5 flex justify-start">
                    <a class="inline-flex rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white no-underline" href="{{ route('vendor.payments') }}">Back to payments</a>
                </div>
                <h2 class="m-0 text-lg font-bold text-slate-900">Choose a payment method</h2>
                <p class="mb-0 mt-2 text-sm text-slate-600">Market Administration has not issued a bill for your account yet. You can submit an e-wallet payment with your transaction details and receipt for admin verification.</p>

                <div class="mt-5 grid gap-2 sm:grid-cols-3">
                    <div class="rounded-md border border-slate-200 p-3 text-sm text-slate-500">
                        <strong class="block text-slate-700">Cash payment</strong>
                        Cash submission will be available after a bill is issued.
                    </div>
                    @foreach ($paymentChannels as $paymentChannel)
                        <label class="flex cursor-pointer items-center gap-3 rounded-md border border-slate-200 p-3 text-sm font-semibold text-slate-700 has-[:checked]:border-emerald-700 has-[:checked]:bg-emerald-50">
                            <input type="radio" name="payment-method-preview" value="{{ $paymentChannel->provider }}" data-payment-method-preview @checked($defaultPaymentMethod === $paymentChannel->provider)>
                            E-Wallet payment
                        </label>
                    @endforeach
                    @include('vendor.partials.payment-proof-modal')
                </div>

                <div class="mt-5 rounded-lg border border-slate-200 bg-slate-50 p-4">
                    @foreach ($paymentChannels as $paymentChannel)
                        <div data-payment-method-preview-panel="{{ $paymentChannel->provider }}" @if ($defaultPaymentMethod !== $paymentChannel->provider) hidden @endif>
                            <h3 class="m-0 text-sm font-bold text-slate-900">{{ $paymentChannel->provider }} payment</h3>
                            <p class="mb-0 mt-2 rounded-md bg-emerald-50 p-3 text-sm text-emerald-800" role="status">E-Wallet selected. Scan the QR code and pay, then add your receipt, account details and reference number using Payment Proof.</p>
                            <div class="mt-4 grid gap-4 sm:grid-cols-[140px_1fr_auto]">
                                <img class="aspect-square w-36 rounded-md bg-white object-contain p-2" src="{{ $paymentChannel->qrUrl() }}" alt="E-Wallet payment QR code">
                                <div class="self-center">
                                    <strong class="block text-sm text-slate-900">{{ $paymentChannel->account_name ?: 'Market Administration' }}</strong>
                                    @if ($paymentChannel->receiving_number)
                                        <p class="mt-1 text-sm text-slate-700">{{ $paymentChannel->receiving_number }}</p>
                                    @endif
                                    @if ($paymentChannel->instructions)
                                        <p class="mt-3 whitespace-pre-wrap text-xs leading-5 text-slate-600">{{ $paymentChannel->instructions }}</p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($paymentChannels->isEmpty())
                    <p class="mb-0 mt-4 rounded-md bg-amber-50 p-3 text-xs leading-5 text-amber-800">No e-wallet QR code or bill is available yet. Contact Market Administration to arrange payment.</p>
                @endif

                <form id="e-wallet-proof-form" method="POST" action="{{ route('vendor.payment.store') }}" enctype="multipart/form-data" class="mt-6 rounded-lg border border-emerald-200 bg-emerald-50 p-5" @if ($paymentChannels->isEmpty()) hidden @endif>
                    @csrf
                    <input id="e-wallet-proof-method" type="hidden" name="payment_method" value="{{ $defaultPaymentMethod }}">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h3 class="m-0 text-base font-bold text-slate-900" data-wallet-form-title>Submit {{ $defaultPaymentMethod }} payment</h3>
                            <p class="mb-0 mt-1 text-sm text-slate-600">After paying, add your receipt, account details and reference number using Payment Proof. Market Administration will verify them before marking the payment as paid.</p>
                        </div>
                        <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-emerald-800">Not linked to a bill</span>
                    </div>
                    <div class="mt-5 grid gap-4 md:grid-cols-2">
                        <label class="block text-xs font-semibold text-slate-700" for="e-wallet-amount">Amount to pay<input id="e-wallet-amount" name="amount" type="number" min="0.01" max="99999999.99" step="0.01" value="{{ old('amount') }}" class="mt-2 h-11 w-full rounded-md border border-slate-300 bg-white px-3 text-sm" required></label>
                        <label class="block text-xs font-semibold text-slate-700" for="e-wallet-paid-at">Transaction date<input id="e-wallet-paid-at" name="paid_at" type="date" max="{{ today()->toDateString() }}" value="{{ old('paid_at', today()->toDateString()) }}" class="mt-2 h-11 w-full rounded-md border border-slate-300 bg-white px-3 text-sm" required></label>
                    </div>
                    <label class="mt-4 flex items-start gap-2 text-sm text-slate-700"><input class="mt-1" type="checkbox" name="confirmed" value="1" @checked(old('confirmed')) required><span>I confirm that the payment amount is correct.</span></label>
                    <button class="mt-5 rounded-md bg-emerald-800 px-5 py-3 text-sm font-bold text-white hover:bg-emerald-900 disabled:cursor-not-allowed disabled:opacity-60" type="submit" data-submit-button>Submit for admin verification</button>
                    <p class="mt-3 hidden text-center text-sm font-semibold text-emerald-700" data-submit-loading>Submitting payment…</p>
                </form>

            </section>
            <script>
                const paymentMethodPreviews = document.querySelectorAll('[data-payment-method-preview]');
                const paymentMethodPreviewPanels = document.querySelectorAll('[data-payment-method-preview-panel]');
                const eWalletProofForm = document.getElementById('e-wallet-proof-form');
                const eWalletProofMethod = document.getElementById('e-wallet-proof-method');
                let previousPaymentMethod = document.querySelector('[data-payment-method-preview]:checked')?.value;

                paymentMethodPreviews.forEach((method) => method.addEventListener('change', () => {
                    if (method.value !== previousPaymentMethod) {
                        eWalletProofForm.querySelector('[name="confirmed"]').checked = false;
                    }

                    previousPaymentMethod = method.value;
                    paymentMethodPreviewPanels.forEach((panel) => {
                        panel.hidden = panel.dataset.paymentMethodPreviewPanel !== method.value;
                    });
                    eWalletProofMethod.value = method.value;
                    eWalletProofForm.querySelector('[data-wallet-form-title]').textContent = `Submit ${method.value} payment`;
                    eWalletProofForm.hidden = false;
                }));
                eWalletProofForm.addEventListener('submit', (event) => {
                    if (! eWalletProofForm.reportValidity()) {
                        event.preventDefault();

                        return;
                    }

                    eWalletProofForm.querySelector('[data-submit-button]').disabled = true;
                    eWalletProofForm.querySelector('[data-submit-loading]').classList.remove('hidden');
                });
            </script>
        @else
            <div class="grid gap-5 xl:grid-cols-[minmax(0,.9fr)_minmax(0,1.1fr)]">
                <section class="grid content-start gap-5">
                    <article class="rounded-lg border border-slate-200 bg-white p-5">
                        <div class="mb-4 flex items-center justify-between"><h2 class="m-0 text-base font-bold text-slate-900">1. Select payment method</h2><span class="text-xs text-emerald-700">Cash or e-wallet</span></div>
                        <div class="grid gap-2 sm:grid-cols-3">
                            <label class="flex cursor-pointer items-center gap-3 rounded-md border border-slate-200 p-3 text-sm font-semibold text-slate-700 has-[:checked]:border-emerald-700 has-[:checked]:bg-emerald-50">
                                <input type="radio" name="payment_method" value="Cash" data-payment-method @checked($defaultPaymentMethod === 'Cash') required>
                                Cash payment
                            </label>
                            @foreach ($paymentChannels as $paymentChannel)
                                <label class="flex cursor-pointer items-center gap-3 rounded-md border border-slate-200 p-3 text-sm font-semibold text-slate-700 has-[:checked]:border-emerald-700 has-[:checked]:bg-emerald-50">
                                    <input type="radio" name="payment_method" value="{{ $paymentChannel->provider }}" data-payment-method @checked($defaultPaymentMethod === $paymentChannel->provider) required>
                                    {{ $paymentChannel->provider === 'E-Wallet' ? 'E-Wallet' : $paymentChannel->provider.' e-wallet' }}
                                </label>
                            @endforeach
                            @include('vendor.partials.payment-proof-modal')
                        </div>
                        @if ($paymentChannels->isEmpty())
                            <p class="mb-0 mt-4 rounded-md bg-amber-50 p-3 text-xs leading-5 text-amber-800">No e-wallet QR code has been published by Market Administration yet. Cash payment is currently available.</p>
                        @else
                            <p class="mb-0 mt-4 rounded-md bg-indigo-50 p-3 text-xs leading-5 text-slate-700">E-wallet options appear only after Market Administration has uploaded their official QR code.</p>
                        @endif
                    </article>
                </section>

                <section class="grid content-start gap-5">
                    <div class="fixed inset-0 z-50 hidden items-center justify-center overflow-y-auto bg-slate-950/70 p-5" data-payment-panel="Cash" data-payment-modal role="dialog" aria-modal="true" aria-labelledby="cash-payment-form-title">
                    <form method="POST" action="{{ route('vendor.payment.store') }}" class="relative my-auto w-full max-w-2xl rounded-lg border border-slate-200 bg-white p-4 shadow-2xl sm:p-5" data-payment-form>
                        @csrf
                        <input name="payment_method" type="hidden" value="Cash">
                        <button class="absolute right-4 top-3 text-2xl leading-none text-slate-500 hover:text-slate-800" type="button" data-close-payment-form aria-label="Close cash payment form">&times;</button>
                        <h2 id="cash-payment-form-title" class="m-0 text-base font-bold text-slate-900">2. Cash payment form</h2>
                        <p class="mb-0 mt-2 rounded-md bg-emerald-50 p-3 text-sm leading-6 text-emerald-800" role="status">Selected payment method: Cash. Bring the selected amount to Market Administration. Your balance will update only after the payment is received and confirmed.</p>
                        @include('vendor.partials.payment-bill-fields', ['bills' => $bills, 'selectedBill' => $selectedBill, 'suffix' => 'cash'])
                        <label class="mt-4 flex items-start gap-2 text-sm text-slate-700"><input class="mt-1" type="checkbox" name="confirmed" value="1" @checked(old('confirmed')) required><span>I confirm that I will pay the selected amount in cash.</span></label>
                        <button class="mt-5 w-full rounded-md bg-emerald-800 px-4 py-3 text-sm font-bold text-white hover:bg-emerald-900 disabled:cursor-not-allowed disabled:opacity-60" type="submit" data-submit-button>Submit cash payment request</button>
                        <p class="mt-3 hidden text-center text-sm font-semibold text-emerald-700" data-submit-loading>Submitting payment…</p>
                        <a class="mt-3 block text-center text-sm font-semibold text-slate-600" href="{{ route('vendor.payments') }}">Cancel and return</a>
                    </form>
                    </div>

                    @foreach ($paymentChannels as $paymentChannel)
                        <div class="fixed inset-0 z-50 hidden items-center justify-center overflow-y-auto bg-slate-950/70 p-5" data-payment-panel="{{ $paymentChannel->provider }}" data-payment-modal role="dialog" aria-modal="true" aria-labelledby="e-wallet-payment-form-title-{{ $paymentChannel->id }}">
                        <div class="my-auto w-full max-w-2xl">
                        <form id="e-wallet-payment-form-{{ $paymentChannel->id }}" method="POST" action="{{ route('vendor.payment.store') }}" enctype="multipart/form-data" class="relative rounded-lg border border-slate-200 bg-white p-4 shadow-2xl sm:p-5" data-payment-form>
                            @csrf
                            <input name="payment_method" type="hidden" value="{{ $paymentChannel->provider }}">
                            <button class="absolute right-4 top-3 text-2xl leading-none text-slate-500 hover:text-slate-800" type="button" data-close-payment-form aria-label="Close {{ $paymentChannel->provider }} payment form">&times;</button>
                            <h2 id="e-wallet-payment-form-title-{{ $paymentChannel->id }}" class="m-0 text-base font-bold text-slate-900">2. E-Wallet payment form</h2>
                            <p class="mb-0 mt-2 rounded-md bg-emerald-50 p-3 text-sm leading-6 text-emerald-800" role="status">Selected payment method: {{ $paymentChannel->provider }}. Scan the QR code and pay, then add your receipt, account details and reference number using Payment Proof. Your balance will update after the payment is confirmed.</p>
                            @include('vendor.partials.payment-bill-fields', ['bills' => $bills, 'selectedBill' => $selectedBill, 'suffix' => 'e-wallet-'.$paymentChannel->id])
                            <div class="mt-4 grid gap-4 rounded-lg border border-indigo-200 bg-indigo-50 p-4 sm:grid-cols-[160px_1fr]">
                                <img class="mx-auto aspect-square w-40 rounded-md bg-white object-contain p-2" src="{{ $paymentChannel->qrUrl() }}" alt="{{ $paymentChannel->provider }} payment QR code">
                                <div class="self-center">
                                    <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $paymentChannel->provider }} account</span>
                                    <strong class="mt-1 block text-sm text-slate-900">{{ $paymentChannel->account_name ?: 'Market Administration' }}</strong>
                                    @if ($paymentChannel->receiving_number)
                                        <p class="mt-1 text-sm text-slate-700">{{ $paymentChannel->receiving_number }}</p>
                                    @endif
                                    @if ($paymentChannel->instructions)
                                        <p class="mt-3 whitespace-pre-wrap text-xs leading-5 text-slate-600">{{ $paymentChannel->instructions }}</p>
                                    @endif
                                </div>
                            </div>
                            <label class="mt-4 flex items-start gap-2 text-sm text-slate-700"><input class="mt-1" type="checkbox" name="confirmed" value="1" @checked(old('confirmed')) required><span>I confirm that the payment amount is correct.</span></label>
                            <button class="mt-5 w-full rounded-md bg-emerald-800 px-4 py-3 text-sm font-bold text-white hover:bg-emerald-900 disabled:cursor-not-allowed disabled:opacity-60" type="submit" data-submit-button>Submit {{ $paymentChannel->provider }} payment for verification</button>
                            <p class="mt-3 hidden text-center text-sm font-semibold text-emerald-700" data-submit-loading>Submitting payment…</p>
                            <a class="mt-3 block text-center text-sm font-semibold text-slate-600" href="{{ route('vendor.payments') }}">Cancel and return</a>
                        </form>
                        </div>
                        </div>
                    @endforeach
                </section>
            </div>
            <div id="payment-confirmation-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/70 p-5" role="dialog" aria-modal="true" aria-labelledby="payment-confirmation-title">
                <div class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-2xl">
                    <div class="mx-auto grid size-14 place-items-center rounded-full bg-emerald-100 text-2xl text-emerald-800" aria-hidden="true">✓</div>
                    <h2 id="payment-confirmation-title" class="mb-0 mt-4 text-center text-xl font-bold text-slate-900">Have you finished paying?</h2>
                    <p class="mb-0 mt-2 text-center text-sm leading-6 text-slate-600">Confirm that the payment details below are correct before submitting them for verification.</p>
                    <dl class="vendor-mobile-detail-list mt-5 grid grid-cols-[1fr_auto] gap-x-4 gap-y-3 rounded-lg bg-slate-50 p-4 text-sm">
                        <dt class="text-slate-500">Billing period</dt>
                        <dd id="confirmation-bill" class="m-0 text-right font-semibold text-slate-900"></dd>
                        <dt class="text-slate-500">Amount</dt>
                        <dd id="confirmation-amount" class="m-0 text-right font-bold text-emerald-800"></dd>
                        <dt class="text-slate-500">Method</dt>
                        <dd id="confirmation-method" class="m-0 text-right font-semibold text-slate-900"></dd>
                    </dl>
                    <div class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <button id="cancel-payment-confirmation" type="button" class="rounded-md border border-slate-300 px-4 py-3 text-sm font-semibold text-slate-700">Not yet</button>
                        <button id="confirm-payment-submission" type="button" class="rounded-md bg-emerald-800 px-4 py-3 text-sm font-bold text-white">Yes, submit payment</button>
                    </div>
                </div>
            </div>
            <script>
                const paymentMethods = document.querySelectorAll('[data-payment-method]');
                const paymentForms = document.querySelectorAll('[data-payment-form]');
                const paymentModals = document.querySelectorAll('[data-payment-modal]');
                const closePaymentFormButtons = document.querySelectorAll('[data-close-payment-form]');
                const confirmationModal = document.getElementById('payment-confirmation-modal');
                const cancelPaymentConfirmation = document.getElementById('cancel-payment-confirmation');
                const confirmPaymentSubmission = document.getElementById('confirm-payment-submission');
                let activePaymentForm = null;

                function closePaymentConfirmation() {
                    confirmationModal.classList.add('hidden');
                    confirmationModal.classList.remove('flex');
                }

                paymentForms.forEach((paymentForm) => paymentForm.addEventListener('submit', (event) => {
                    event.preventDefault();

                    activePaymentForm = paymentForm;
                    const billSelect = paymentForm.querySelector('[data-bill-select]');
                    const paymentAmount = paymentForm.querySelector('[data-payment-amount]');
                    const selectedBill = billSelect.options[billSelect.selectedIndex];
                    const selectedMethod = paymentForm.querySelector('[name="payment_method"]');

                    document.getElementById('confirmation-bill').textContent = selectedBill.textContent.split(' · ')[0];
                    document.getElementById('confirmation-amount').textContent = '₱' + Number(paymentAmount.value).toLocaleString('en-PH', {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2,
                    });
                    document.getElementById('confirmation-method').textContent = selectedMethod.value;

                    confirmationModal.classList.remove('hidden');
                    confirmationModal.classList.add('flex');
                    confirmPaymentSubmission.focus();
                }));

                cancelPaymentConfirmation.addEventListener('click', closePaymentConfirmation);
                confirmPaymentSubmission.addEventListener('click', () => {
                    if (! activePaymentForm) {
                        return;
                    }

                    activePaymentForm.querySelector('[data-submit-button]').disabled = true;
                    activePaymentForm.querySelector('[data-submit-loading]').classList.remove('hidden');
                    activePaymentForm.submit();
                });
                confirmationModal.addEventListener('click', (event) => {
                    if (event.target === confirmationModal) {
                        closePaymentConfirmation();
                    }
                });
                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && !confirmationModal.classList.contains('hidden')) {
                        closePaymentConfirmation();
                    }
                    if (event.key === 'Escape') {
                        paymentModals.forEach((paymentModal) => {
                            paymentModal.classList.add('hidden');
                            paymentModal.classList.remove('flex');
                        });
                    }
                });

                function updatePaymentLimit(paymentForm) {
                    const billSelect = paymentForm.querySelector('[data-bill-select]');
                    const paymentAmount = paymentForm.querySelector('[data-payment-amount]');
                    const adminPaymentAmount = paymentForm.querySelector('[data-admin-payment-amount]');
                    const selectedBill = billSelect.options[billSelect.selectedIndex];

                    paymentAmount.max = selectedBill.dataset.balance;
                    paymentAmount.value = selectedBill.dataset.balance;
                    adminPaymentAmount.textContent =
                        'PHP ' + Number(selectedBill.dataset.balance).toLocaleString('en-PH', {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2,
                        });
                    updateCashSummary(paymentForm);
                }

                function updateCashSummary(paymentForm) {
                    const amountReceived = paymentForm.querySelector('[data-cash-amount-received]');

                    if (! amountReceived) {
                        return;
                    }

                    const amount = Number(paymentForm.querySelector('[data-payment-amount]').value) || 0;
                    const received = Number(amountReceived.value) || 0;
                    paymentForm.querySelector('[data-cash-remaining]').textContent = 'PHP ' + Math.max(amount - received, 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    paymentForm.querySelector('[data-cash-change]').textContent = 'PHP ' + Math.max(received - amount, 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                }

                function syncCheckoutFields(paymentForm) {
                    const billId = paymentForm.querySelector('[data-bill-select]').value;
                    const paidAt = paymentForm.querySelector('[name="paid_at"]').value;

                    paymentForms.forEach((otherForm) => {
                        if (otherForm === paymentForm) {
                            return;
                        }

                        otherForm.querySelector('[data-bill-select]').value = billId;
                        otherForm.querySelector('[name="paid_at"]').value = paidAt;
                        updatePaymentLimit(otherForm);
                    });
                }

                function clearPaymentSpecificFields(paymentForm) {
                    const confirmation = paymentForm.querySelector('[name="confirmed"]')
                        ?? document.querySelector(`[name="confirmed"][form="${paymentForm.id}"]`);
                    if (confirmation) {
                        confirmation.checked = false;
                    }
                    const amountReceived = paymentForm.querySelector('[data-cash-amount-received]');
                    if (amountReceived) {
                        amountReceived.value = '';
                        updateCashSummary(paymentForm);
                    }
                }

                function updatePaymentMethod() {
                    const selectedMethod = document.querySelector('[data-payment-method]:checked').value;

                    paymentModals.forEach((paymentModal) => {
                        const isSelected = paymentModal.dataset.paymentPanel === selectedMethod;

                        paymentModal.classList.toggle('hidden', !isSelected);
                        paymentModal.classList.toggle('flex', isSelected);
                        if (! isSelected) {
                            clearPaymentSpecificFields(paymentModal.querySelector('[data-payment-form]'));
                        }
                    });
                }

                paymentMethods.forEach((method) => method.addEventListener('click', () => {
                    updatePaymentMethod();
                }));
                closePaymentFormButtons.forEach((button) => button.addEventListener('click', () => {
                    const paymentModal = button.closest('[data-payment-modal]');

                    paymentModal.classList.add('hidden');
                    paymentModal.classList.remove('flex');
                }));
                paymentModals.forEach((paymentModal) => paymentModal.addEventListener('click', (event) => {
                    if (event.target === paymentModal) {
                        paymentModal.classList.add('hidden');
                        paymentModal.classList.remove('flex');
                    }
                }));
                paymentForms.forEach((paymentForm) => {
                    paymentForm.querySelector('[data-bill-select]').addEventListener('change', () => {
                        updatePaymentLimit(paymentForm);
                        syncCheckoutFields(paymentForm);
                    });
                    paymentForm.querySelector('[name="paid_at"]').addEventListener('change', () => syncCheckoutFields(paymentForm));
                    paymentForm.querySelector('[data-payment-amount]').addEventListener('input', () => updateCashSummary(paymentForm));
                    paymentForm.querySelector('[data-cash-amount-received]')?.addEventListener('input', () => updateCashSummary(paymentForm));
                    updateCashSummary(paymentForm);
                });
            </script>
        @endif
    </div>
</x-layouts.vendor>
