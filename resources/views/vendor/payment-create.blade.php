<x-layouts.vendor title="Submit Stall Rent Payment" active="payments">
    @php($selectedBill = $bills->firstWhere('id', old('bill_id')) ?? $bills->first())
    @php($defaultPaymentMethod = old('payment_method', $paymentChannels->first()?->provider ?? 'Cash'))

    <div class="mx-auto max-w-[1120px] px-5 py-8 md:px-8 md:py-10">
        <p class="m-0 text-xs text-slate-500"><a class="text-emerald-700" href="{{ route('vendor.payments') }}">Payments</a> &rsaquo; Submit payment</p>
        <section class="mb-6 mt-3 flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="m-0 text-[10px] font-semibold uppercase tracking-[.12em] text-emerald-700">{{ $vendor?->stall_number ?: 'STALL NOT ASSIGNED' }} &middot; MUNICIPAL MARKET</p>
                <h1 class="mb-0 mt-2 text-2xl font-bold text-slate-900">Submit Stall Rent Payment</h1>
                <p class="mb-0 mt-2 text-sm text-slate-500">Choose cash or an official e-wallet QR code provided by Market Administration.</p>
            </div>
            @if ($bills->isNotEmpty())
                <div class="rounded-lg border border-emerald-100 bg-emerald-50 px-5 py-3 text-right">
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
                <p class="mb-0 mt-2 text-sm text-slate-600">Market Administration has not issued a bill for your account yet. You can still submit an e-wallet reference and optional proof photo for admin verification.</p>

                <div class="mt-5 grid gap-2 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-center gap-3 rounded-md border border-slate-200 p-3 text-sm font-semibold text-slate-700 has-[:checked]:border-emerald-700 has-[:checked]:bg-emerald-50">
                        <input type="radio" name="payment-method-preview" value="Cash" data-payment-method-preview @checked($defaultPaymentMethod === 'Cash')>
                        Cash payment
                    </label>
                    @foreach ($paymentChannels as $paymentChannel)
                        <label class="flex cursor-pointer items-center gap-3 rounded-md border border-slate-200 p-3 text-sm font-semibold text-slate-700 has-[:checked]:border-emerald-700 has-[:checked]:bg-emerald-50">
                            <input type="radio" name="payment-method-preview" value="{{ $paymentChannel->provider }}" data-payment-method-preview @checked($defaultPaymentMethod === $paymentChannel->provider)>
                            E-Wallet payment
                        </label>
                    @endforeach
                </div>

                <div class="mt-5 rounded-lg border border-slate-200 bg-slate-50 p-4">
                    <div data-payment-method-preview-panel="Cash" @if ($defaultPaymentMethod !== 'Cash') hidden @endif>
                        <h3 class="m-0 text-sm font-bold text-slate-900">Cash payment</h3>
                        <p class="mb-0 mt-2 rounded-md bg-emerald-50 p-3 text-sm text-emerald-800" role="status">Cash payment selected. Pay at Market Administration after your bill is issued.</p>
                    </div>

                    @foreach ($paymentChannels as $paymentChannel)
                        <div data-payment-method-preview-panel="{{ $paymentChannel->provider }}" @if ($defaultPaymentMethod !== $paymentChannel->provider) hidden @endif>
                            <h3 class="m-0 text-sm font-bold text-slate-900">E-Wallet payment</h3>
                            <p class="mb-0 mt-2 rounded-md bg-emerald-50 p-3 text-sm text-emerald-800" role="status">E-Wallet selected. Scan the QR code, then submit the transaction reference for verification.</p>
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
                                <button class="self-center rounded-md bg-emerald-800 px-5 py-3 text-sm font-bold text-white hover:bg-emerald-900" type="button" data-open-e-wallet-proof>Upload e-wallet proof</button>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($paymentChannels->isEmpty())
                    <p class="mb-0 mt-4 rounded-md bg-amber-50 p-3 text-xs leading-5 text-amber-800">No e-wallet QR code has been published by Market Administration yet. Cash payment is currently available.</p>
                @endif

                <form id="e-wallet-proof-form" method="POST" action="{{ route('vendor.payment.store') }}" enctype="multipart/form-data" class="mt-6 rounded-lg border border-emerald-200 bg-emerald-50 p-5" @if (! old('payment_method') || old('payment_method') === 'Cash') hidden @endif>
                    @csrf
                    <input id="e-wallet-proof-method" type="hidden" name="payment_method" value="{{ $defaultPaymentMethod }}">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h3 class="m-0 text-base font-bold text-slate-900">Submit e-wallet proof</h3>
                            <p class="mb-0 mt-1 text-sm text-slate-600">Submit your reference now. A screenshot is optional and is available to Market Administration for verification.</p>
                        </div>
                        <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-emerald-800">Not linked to a bill</span>
                    </div>
                    <div class="mt-5 grid gap-4 md:grid-cols-2">
                        <label class="block text-xs font-semibold text-slate-700" for="e-wallet-amount">Amount paid<input id="e-wallet-amount" name="amount" type="number" min="0.01" max="99999999.99" step="0.01" value="{{ old('amount') }}" class="mt-2 h-11 w-full rounded-md border border-slate-300 bg-white px-3 text-sm" required></label>
                        <label class="block text-xs font-semibold text-slate-700" for="e-wallet-paid-at">Payment date<input id="e-wallet-paid-at" name="paid_at" type="date" max="{{ today()->toDateString() }}" value="{{ old('paid_at', today()->toDateString()) }}" class="mt-2 h-11 w-full rounded-md border border-slate-300 bg-white px-3 text-sm" required></label>
                        <label class="block text-xs font-semibold text-slate-700 md:col-span-2" for="e-wallet-reference">Transaction reference number<input id="e-wallet-reference" name="reference_number" type="text" maxlength="100" value="{{ old('reference_number') }}" placeholder="Enter the reference from your payment app" class="mt-2 h-11 w-full rounded-md border border-slate-300 bg-white px-3 text-sm" required></label>
                    </div>
                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <input id="e-wallet-proof" name="proof" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only">
                        <label class="inline-flex cursor-pointer rounded-md border border-emerald-700 bg-white px-4 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-100" for="e-wallet-proof">Choose a proof photo (optional)</label>
                        <small class="text-xs text-slate-600">JPG, PNG, or WebP; up to 10 MB.</small>
                    </div>
                    <label class="mt-4 flex items-start gap-2 text-sm text-slate-700"><input class="mt-1" type="checkbox" name="confirmed" value="1" @checked(old('confirmed')) required><span>I confirm that the reference and amount are correct.</span></label>
                    <button class="mt-5 rounded-md bg-emerald-800 px-5 py-3 text-sm font-bold text-white hover:bg-emerald-900" type="submit">Submit for admin verification</button>
                </form>

            </section>
            <div id="payment-method-confirmation-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/70 p-5" role="dialog" aria-modal="true" aria-labelledby="payment-method-confirmation-title">
                <div class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-2xl">
                    <h2 id="payment-method-confirmation-title" class="mb-0 text-center text-xl font-bold text-slate-900">Confirm payment method</h2>
                    <p id="payment-method-confirmation-message" class="mb-0 mt-2 text-center text-sm leading-6 text-slate-600"></p>
                    <div class="mt-5 grid grid-cols-2 gap-3">
                        <button id="cancel-payment-method-confirmation" type="button" class="rounded-md border border-slate-300 px-4 py-3 text-sm font-semibold text-slate-700">Cancel</button>
                        <button id="confirm-payment-method" type="button" class="rounded-md bg-emerald-800 px-4 py-3 text-sm font-bold text-white">Yes, select</button>
                    </div>
                </div>
            </div>
            <script>
                const paymentMethodPreviews = document.querySelectorAll('[data-payment-method-preview]');
                const paymentMethodPreviewPanels = document.querySelectorAll('[data-payment-method-preview-panel]');
                const eWalletProofForm = document.getElementById('e-wallet-proof-form');
                const eWalletProofMethod = document.getElementById('e-wallet-proof-method');
                const openEWalletProofButtons = document.querySelectorAll('[data-open-e-wallet-proof]');
                const paymentMethodModal = document.getElementById('payment-method-confirmation-modal');
                const paymentMethodMessage = document.getElementById('payment-method-confirmation-message');
                let pendingPaymentMethod = null;
                let previousPaymentMethod = document.querySelector('[data-payment-method-preview]:checked')?.value;

                const closePaymentMethodModal = () => {
                    paymentMethodModal.classList.add('hidden');
                    paymentMethodModal.classList.remove('flex');
                };

                paymentMethodPreviews.forEach((method) => method.addEventListener('change', () => {
                    pendingPaymentMethod = method.value;
                    paymentMethodMessage.textContent = pendingPaymentMethod === 'Cash'
                        ? 'Do you want to select Cash payment?'
                        : 'Do you want to select E-Wallet payment?';

                    paymentMethodPreviews.forEach((option) => {
                        option.checked = option.value === previousPaymentMethod;
                    });
                    paymentMethodModal.classList.remove('hidden');
                    paymentMethodModal.classList.add('flex');
                }));

                document.getElementById('cancel-payment-method-confirmation').addEventListener('click', closePaymentMethodModal);
                document.getElementById('confirm-payment-method').addEventListener('click', () => {
                    previousPaymentMethod = pendingPaymentMethod;
                    paymentMethodPreviews.forEach((option) => {
                        option.checked = option.value === pendingPaymentMethod;
                    });
                    paymentMethodPreviewPanels.forEach((panel) => {
                        panel.hidden = panel.dataset.paymentMethodPreviewPanel !== pendingPaymentMethod;
                    });
                    eWalletProofForm.hidden = true;
                    eWalletProofMethod.value = pendingPaymentMethod;
                    closePaymentMethodModal();
                });
                paymentMethodModal.addEventListener('click', (event) => {
                    if (event.target === paymentMethodModal) {
                        closePaymentMethodModal();
                    }
                });
                openEWalletProofButtons.forEach((button) => button.addEventListener('click', () => {
                    eWalletProofForm.hidden = false;
                    eWalletProofMethod.value = previousPaymentMethod;
                    eWalletProofForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    document.getElementById('e-wallet-amount').focus({ preventScroll: true });
                }));
            </script>
        @else
            <form id="vendor-payment-form" method="POST" action="{{ route('vendor.payment.store') }}" enctype="multipart/form-data" class="grid gap-5 xl:grid-cols-[minmax(0,.9fr)_minmax(0,1.1fr)]">
                @csrf
                <section class="grid content-start gap-5">
                    <article class="rounded-lg border border-slate-200 bg-white p-5">
                        <div class="mb-4 flex items-center justify-between"><h2 class="m-0 text-base font-bold text-slate-900">1. Choose bill and amount</h2><span class="text-xs text-slate-500">Partial payment allowed</span></div>
                        <label class="mb-4 block text-xs font-semibold text-slate-600" for="bill-id">Billing period</label>
                        <select id="bill-id" name="bill_id" class="mb-4 h-11 w-full rounded-md border border-slate-300 px-3 text-sm" required>
                            @foreach ($bills as $bill)
                                <option value="{{ $bill->id }}" data-balance="{{ $bill->balance }}" @selected((string) $selectedBill->id === (string) $bill->id)>
                                    {{ $bill->period_start->format('M Y') }} &middot; Due {{ $bill->due_date->format('M d, Y') }} &middot; PHP {{ number_format((float) $bill->balance, 2) }} remaining
                                </option>
                            @endforeach
                        </select>
                        <div class="mb-4 rounded-md border border-emerald-200 bg-emerald-50 p-3">
                            <small class="block text-[10px] font-semibold uppercase tracking-wide text-slate-500">Amount set by administration</small>
                            <strong id="admin-payment-amount" class="mt-1 block text-lg text-emerald-900">PHP {{ number_format((float) $selectedBill->balance, 2) }}</strong>
                        </div>
                        <input id="amount" name="amount" type="hidden" value="{{ $selectedBill->balance }}">
                        <label class="mb-2 mt-4 block text-xs font-semibold text-slate-600" for="paid-at">Payment date</label>
                        <input id="paid-at" name="paid_at" type="date" max="{{ today()->toDateString() }}" value="{{ old('paid_at', today()->toDateString()) }}" class="h-11 w-full rounded-md border border-slate-300 px-3 text-sm" required>
                    </article>

                    <article class="rounded-lg border border-slate-200 bg-white p-5">
                        <div class="mb-4 flex items-center justify-between"><h2 class="m-0 text-base font-bold text-slate-900">2. Select payment method</h2><span class="text-xs text-emerald-700">Cash or e-wallet</span></div>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <label class="flex cursor-pointer items-center gap-3 rounded-md border border-slate-200 p-3 text-sm font-semibold text-slate-700 has-[:checked]:border-emerald-700 has-[:checked]:bg-emerald-50">
                                <input type="radio" name="payment_method" value="Cash" data-payment-method @checked($defaultPaymentMethod === 'Cash') required>
                                Cash payment
                            </label>
                            @foreach ($paymentChannels as $paymentChannel)
                                <label class="flex cursor-pointer items-center gap-3 rounded-md border border-slate-200 p-3 text-sm font-semibold text-slate-700 has-[:checked]:border-emerald-700 has-[:checked]:bg-emerald-50">
                                    <input type="radio" name="payment_method" value="{{ $paymentChannel->provider }}" data-payment-method @checked($defaultPaymentMethod === $paymentChannel->provider) required>
                                    E-Wallet payment
                                </label>
                            @endforeach
                        </div>
                        @if ($paymentChannels->isEmpty())
                            <p class="mb-0 mt-4 rounded-md bg-amber-50 p-3 text-xs leading-5 text-amber-800">No e-wallet QR code has been published by Market Administration yet. Cash payment is currently available.</p>
                        @else
                            <p class="mb-0 mt-4 rounded-md bg-indigo-50 p-3 text-xs leading-5 text-slate-700">E-wallet options appear only after Market Administration has uploaded their official QR code.</p>
                        @endif
                    </article>
                </section>

                <section class="grid content-start gap-5">
                    <article class="rounded-lg border border-slate-200 bg-white p-5">
                        <div data-payment-panel="Cash" @if ($defaultPaymentMethod !== 'Cash') hidden @endif>
                            <h2 class="m-0 text-base font-bold text-slate-900">3. Cash payment</h2>
                            <p class="mb-0 mt-2 rounded-md bg-emerald-50 p-3 text-sm leading-6 text-emerald-800" role="status">Cash payment selected. Bring the selected amount to Market Administration. Your balance will update only after the payment is received and confirmed.</p>
                        </div>

                        @foreach ($paymentChannels as $paymentChannel)
                            <div data-payment-panel="{{ $paymentChannel->provider }}" @if ($defaultPaymentMethod !== $paymentChannel->provider) hidden @endif>
                                <h2 class="m-0 text-base font-bold text-slate-900">3. E-Wallet QR payment</h2>
                                <p class="mb-0 mt-2 rounded-md bg-emerald-50 p-3 text-sm text-emerald-800" role="status">E-Wallet selected. Scan the QR code, then enter your transaction reference or optionally upload a proof photo below.</p>
                                <div class="mt-4 grid gap-4 rounded-lg border border-indigo-200 bg-indigo-50 p-4 sm:grid-cols-[160px_1fr]">
                                    <img class="mx-auto aspect-square w-40 rounded-md bg-white object-contain p-2" src="{{ $paymentChannel->qrUrl() }}" alt="E-Wallet payment QR code">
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

                        <div class="mt-5" data-e-wallet-fields @if ($defaultPaymentMethod === 'Cash') hidden @endif>
                            <p class="mb-0 text-xs text-slate-500">After paying with your e-wallet, provide the transfer reference. You may also upload a payment screenshot for admin verification.</p>
                            <label class="mb-2 mt-4 block text-xs font-semibold text-slate-600" for="reference-number">Transaction reference number</label>
                            <input id="reference-number" name="reference_number" type="text" maxlength="100" value="{{ old('reference_number') }}" placeholder="Enter the reference from your payment app" class="h-11 w-full rounded-md border border-slate-300 px-3 text-sm" data-e-wallet-field @if ($defaultPaymentMethod !== 'Cash') required @else disabled @endif>
                            <div class="mt-4 flex flex-wrap items-center gap-3">
                                <input id="proof" name="proof" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" data-e-wallet-field @if ($defaultPaymentMethod === 'Cash') disabled @endif>
                                <label class="inline-flex cursor-pointer rounded-md border border-emerald-700 px-4 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-50" for="proof">Upload payment proof (optional)</label>
                                <small class="text-xs text-slate-500">JPG, PNG, or WebP; up to 10 MB. Visible only to Market Administration.</small>
                            </div>
                        </div>
                    </article>

                    <article class="rounded-lg border border-indigo-100 bg-indigo-50 p-5">
                        <h2 class="m-0 text-base font-bold text-slate-900">Before you submit</h2>
                        <p class="mb-0 mt-2 text-sm leading-6 text-slate-600">This submission is not an official receipt. E-wallet submissions are kept separate from bill payments, even after Market Administration verifies the reference.</p>
                        <label class="mt-4 flex items-start gap-2 text-sm text-slate-700"><input class="mt-1" type="checkbox" name="confirmed" value="1" @checked(old('confirmed')) required><span>I have paid, or will pay, using the selected method and the amount above is correct.</span></label>
                        <button class="mt-5 w-full rounded-md bg-emerald-800 px-4 py-3 text-sm font-bold text-white hover:bg-emerald-900" type="submit">Submit payment for verification</button>
                        <a class="mt-3 block text-center text-sm font-semibold text-slate-600" href="{{ route('vendor.payments') }}">Cancel and return</a>
                    </article>
                </section>
            </form>
            <div id="payment-confirmation-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/70 p-5" role="dialog" aria-modal="true" aria-labelledby="payment-confirmation-title">
                <div class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-2xl">
                    <div class="mx-auto grid size-14 place-items-center rounded-full bg-emerald-100 text-2xl text-emerald-800" aria-hidden="true">✓</div>
                    <h2 id="payment-confirmation-title" class="mb-0 mt-4 text-center text-xl font-bold text-slate-900">Have you finished paying?</h2>
                    <p class="mb-0 mt-2 text-center text-sm leading-6 text-slate-600">Confirm that the payment details below are correct before submitting them for verification.</p>
                    <dl class="mt-5 grid grid-cols-[1fr_auto] gap-x-4 gap-y-3 rounded-lg bg-slate-50 p-4 text-sm">
                        <dt class="text-slate-500">Billing period</dt>
                        <dd id="confirmation-bill" class="m-0 text-right font-semibold text-slate-900"></dd>
                        <dt class="text-slate-500">Amount</dt>
                        <dd id="confirmation-amount" class="m-0 text-right font-bold text-emerald-800"></dd>
                        <dt class="text-slate-500">Method</dt>
                        <dd id="confirmation-method" class="m-0 text-right font-semibold text-slate-900"></dd>
                    </dl>
                    <div class="mt-5 grid grid-cols-2 gap-3">
                        <button id="cancel-payment-confirmation" type="button" class="rounded-md border border-slate-300 px-4 py-3 text-sm font-semibold text-slate-700">Not yet</button>
                        <button id="confirm-payment-submission" type="button" class="rounded-md bg-emerald-800 px-4 py-3 text-sm font-bold text-white">Yes, submit payment</button>
                    </div>
                </div>
            </div>
            <div id="payment-method-confirmation-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/70 p-5" role="dialog" aria-modal="true" aria-labelledby="payment-method-confirmation-title">
                <div class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-2xl">
                    <h2 id="payment-method-confirmation-title" class="mb-0 text-center text-xl font-bold text-slate-900">Confirm payment method</h2>
                    <p id="payment-method-confirmation-message" class="mb-0 mt-2 text-center text-sm leading-6 text-slate-600"></p>
                    <div class="mt-5 grid grid-cols-2 gap-3">
                        <button id="cancel-payment-method-confirmation" type="button" class="rounded-md border border-slate-300 px-4 py-3 text-sm font-semibold text-slate-700">Cancel</button>
                        <button id="confirm-payment-method" type="button" class="rounded-md bg-emerald-800 px-4 py-3 text-sm font-bold text-white">Yes, select</button>
                    </div>
                </div>
            </div>
            <script>
                const billSelect = document.getElementById('bill-id');
                const paymentAmount = document.getElementById('amount');
                const paymentMethods = document.querySelectorAll('[data-payment-method]');
                const paymentPanels = document.querySelectorAll('[data-payment-panel]');
                const eWalletFields = document.querySelectorAll('[data-e-wallet-field]');
                const eWalletFieldsPanel = document.querySelector('[data-e-wallet-fields]');
                const referenceNumber = document.getElementById('reference-number');
                const paymentForm = document.getElementById('vendor-payment-form');
                const confirmationModal = document.getElementById('payment-confirmation-modal');
                const cancelPaymentConfirmation = document.getElementById('cancel-payment-confirmation');
                const confirmPaymentSubmission = document.getElementById('confirm-payment-submission');
                const paymentMethodModal = document.getElementById('payment-method-confirmation-modal');
                const paymentMethodMessage = document.getElementById('payment-method-confirmation-message');
                const cancelPaymentMethodConfirmation = document.getElementById('cancel-payment-method-confirmation');
                const confirmPaymentMethod = document.getElementById('confirm-payment-method');
                let pendingPaymentMethod = null;
                let previousPaymentMethod = document.querySelector('[data-payment-method]:checked')?.value;

                function closePaymentConfirmation() {
                    confirmationModal.classList.add('hidden');
                    confirmationModal.classList.remove('flex');
                }

                paymentForm.addEventListener('submit', (event) => {
                    event.preventDefault();

                    const selectedBill = billSelect.options[billSelect.selectedIndex];
                    const selectedMethod = document.querySelector('[data-payment-method]:checked');

                    document.getElementById('confirmation-bill').textContent = selectedBill.textContent.split(' · ')[0];
                    document.getElementById('confirmation-amount').textContent = '₱' + Number(paymentAmount.value).toLocaleString('en-PH', {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2,
                    });
                    document.getElementById('confirmation-method').textContent = selectedMethod?.value || '';

                    confirmationModal.classList.remove('hidden');
                    confirmationModal.classList.add('flex');
                    confirmPaymentSubmission.focus();
                });

                cancelPaymentConfirmation.addEventListener('click', closePaymentConfirmation);
                confirmPaymentSubmission.addEventListener('click', () => paymentForm.submit());
                confirmationModal.addEventListener('click', (event) => {
                    if (event.target === confirmationModal) {
                        closePaymentConfirmation();
                    }
                });
                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && !confirmationModal.classList.contains('hidden')) {
                        closePaymentConfirmation();
                    }
                    if (event.key === 'Escape' && !paymentMethodModal.classList.contains('hidden')) {
                        closePaymentMethodConfirmation();
                    }
                });

                function updatePaymentLimit() {
                    const selectedBill = billSelect.options[billSelect.selectedIndex];
                    paymentAmount.value = selectedBill.dataset.balance;
                    document.getElementById('admin-payment-amount').textContent =
                        'PHP ' + Number(selectedBill.dataset.balance).toLocaleString('en-PH', {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2,
                        });
                }

                function updatePaymentMethod() {
                    const selectedMethod = document.querySelector('[data-payment-method]:checked').value;
                    const isEWallet = selectedMethod !== 'Cash';

                    paymentPanels.forEach((panel) => {
                        panel.hidden = panel.dataset.paymentPanel !== selectedMethod;
                    });
                    eWalletFieldsPanel.hidden = !isEWallet;
                    eWalletFields.forEach((field) => {
                        field.disabled = !isEWallet;
                    });
                    referenceNumber.required = isEWallet;
                }

                function closePaymentMethodConfirmation() {
                    paymentMethodModal.classList.add('hidden');
                    paymentMethodModal.classList.remove('flex');
                }

                paymentMethods.forEach((method) => method.addEventListener('change', () => {
                    pendingPaymentMethod = method.value;
                    paymentMethods.forEach((option) => {
                        option.checked = option.value === previousPaymentMethod;
                    });
                    paymentMethodMessage.textContent = pendingPaymentMethod === 'Cash'
                        ? 'Do you want to select Cash payment?'
                        : `Do you want to select ${pendingPaymentMethod} as your payment method?`;
                    paymentMethodModal.classList.remove('hidden');
                    paymentMethodModal.classList.add('flex');
                    confirmPaymentMethod.focus();
                }));

                cancelPaymentMethodConfirmation.addEventListener('click', closePaymentMethodConfirmation);
                confirmPaymentMethod.addEventListener('click', () => {
                    previousPaymentMethod = pendingPaymentMethod;
                    paymentMethods.forEach((option) => {
                        option.checked = option.value === pendingPaymentMethod;
                    });
                    updatePaymentMethod();
                    closePaymentMethodConfirmation();
                });
                paymentMethodModal.addEventListener('click', (event) => {
                    if (event.target === paymentMethodModal) {
                        closePaymentMethodConfirmation();
                    }
                });


                billSelect.addEventListener('change', updatePaymentLimit);
                updatePaymentMethod();
            </script>
        @endif
    </div>
</x-layouts.vendor>
