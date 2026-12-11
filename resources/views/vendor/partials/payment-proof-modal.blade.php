@php($reopenProofModal = old('proof_form') !== null)

<button type="button" class="inline-flex cursor-pointer items-center justify-center gap-2 self-center justify-self-start rounded-md border border-emerald-800 bg-emerald-700 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700" data-open-payment-proof aria-haspopup="dialog" aria-controls="payment-proof-modal">
    <svg class="size-4 shrink-0 fill-none stroke-current stroke-[1.8]" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V4m0 0-4 4m4-4 4 4M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3" /></svg>
    Payment Proof
</button>

<div id="payment-proof-modal" class="fixed inset-0 z-50 {{ $reopenProofModal ? 'flex' : 'hidden' }} items-center justify-center overflow-y-auto bg-slate-950/70 p-5" role="dialog" aria-modal="true" aria-labelledby="payment-proof-title" data-payment-proof-modal>
    <div class="relative my-auto w-full max-w-lg rounded-lg border border-slate-200 bg-white p-4 shadow-2xl sm:p-5">
        <button class="absolute right-4 top-3 text-2xl leading-none text-slate-500 hover:text-slate-800" type="button" data-close-payment-proof aria-label="Close payment proof form">&times;</button>
        <h2 id="payment-proof-title" class="m-0 text-base font-bold text-slate-900">Payment Proof</h2>
        <p class="mb-0 mt-2 text-sm leading-6 text-slate-600">After you receive your e-wallet receipt, upload it here with the account name and transaction reference shown on it.</p>

        <form method="POST" action="{{ route('vendor.payment.proof.store') }}" enctype="multipart/form-data" class="mt-4 grid gap-4">
            @csrf
            <input type="hidden" name="proof_form" value="1">
            <label class="block text-xs font-semibold text-slate-600" for="proof-account-name">Account name
                <input id="proof-account-name" name="account_name" type="text" maxlength="120" value="{{ old('proof_form') ? old('account_name') : '' }}" autocomplete="name" placeholder="Name shown on your receipt" class="mt-2 h-11 w-full rounded-md border border-slate-300 px-3 text-sm" required>
            </label>
            <label class="block text-xs font-semibold text-slate-600" for="proof-account-number">Account number
                <input id="proof-account-number" name="account_number" type="text" maxlength="40" value="{{ old('proof_form') ? old('account_number') : '' }}" inputmode="tel" autocomplete="tel" placeholder="Mobile or account number used" class="mt-2 h-11 w-full rounded-md border border-slate-300 px-3 text-sm" required>
            </label>
            <label class="block text-xs font-semibold text-slate-600" for="proof-reference-number">Reference Number
                <input id="proof-reference-number" name="reference_number" type="text" maxlength="100" value="{{ old('proof_form') ? old('reference_number') : '' }}" placeholder="Reference shown on your receipt" class="mt-2 h-11 w-full rounded-md border border-slate-300 px-3 text-sm" required>
            </label>
            @if ($proofTargetPayment)
                <p class="m-0 rounded-md bg-emerald-50 p-3 text-sm leading-6 text-emerald-800">This proof will be added to your E-Wallet payment of PHP {{ number_format((float) $proofTargetPayment->amount, 2) }} submitted on {{ $proofTargetPayment->created_at?->format('M d, Y') ?? $proofTargetPayment->paid_at->format('M d, Y') }}.</p>
            @else
                <label class="block text-xs font-semibold text-slate-600" for="proof-amount">Amount paid
                    <input id="proof-amount" name="amount" type="number" min="0.01" max="99999999.99" step="0.01" value="{{ old('proof_form') ? old('amount') : '' }}" placeholder="Amount shown on your receipt" class="mt-2 h-11 w-full rounded-md border border-slate-300 px-3 text-sm" required>
                </label>
            @endif
            <div>
                <span class="block text-xs font-semibold text-slate-600">Receipt</span>
                <div class="mt-2 flex flex-wrap items-center gap-3">
                    <input id="proof-receipt" name="proof" type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="sr-only" @required(! $proofTargetPayment?->proof_path) data-payment-proof-input>
                    <label class="inline-flex cursor-pointer rounded-md border border-emerald-700 bg-white px-4 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-50" for="proof-receipt">Choose receipt</label>
                    <span class="text-xs text-slate-500" data-payment-proof-filename>{{ $proofTargetPayment?->proof_path ? 'Optional: receipt already uploaded. JPG or PNG, up to 5 MB' : 'JPG or PNG, up to 5 MB' }}</span>
                </div>
                <img class="mt-3 hidden max-h-56 w-full rounded-md border border-slate-200 bg-slate-50 object-contain" alt="Selected receipt preview" data-payment-proof-preview>
            </div>
            <button class="w-full rounded-md bg-emerald-800 px-4 py-3 text-sm font-bold text-white hover:bg-emerald-900" type="submit">Upload payment proof</button>
        </form>
    </div>
</div>

<script>
    (() => {
        const proofModal = document.querySelector('[data-payment-proof-modal]');
        const proofInput = proofModal.querySelector('[data-payment-proof-input]');
        const proofPreview = proofModal.querySelector('[data-payment-proof-preview]');
        const proofFilename = proofModal.querySelector('[data-payment-proof-filename]');
        const toggleProofModal = (isOpen) => {
            proofModal.classList.toggle('hidden', !isOpen);
            proofModal.classList.toggle('flex', isOpen);
        };
        document.querySelectorAll('[data-open-payment-proof]').forEach((button) => button.addEventListener('click', () => toggleProofModal(true)));
        proofModal.querySelector('[data-close-payment-proof]').addEventListener('click', () => toggleProofModal(false));
        proofModal.addEventListener('click', (event) => {
            if (event.target === proofModal) {
                toggleProofModal(false);
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                toggleProofModal(false);
            }
        });

        proofInput?.addEventListener('change', () => {
            const file = proofInput.files[0];

            proofInput.setCustomValidity('');
            proofPreview.classList.add('hidden');
            proofPreview.removeAttribute('src');
            proofFilename.textContent = 'JPG or PNG, up to 5 MB';
            if (! file) {
                return;
            }
            if (! ['image/jpeg', 'image/png'].includes(file.type) || file.size > 5 * 1024 * 1024) {
                proofInput.value = '';
                proofInput.setCustomValidity('Choose a JPG or PNG image smaller than 5 MB.');
                proofInput.reportValidity();

                return;
            }

            proofFilename.textContent = file.name;
            proofPreview.src = URL.createObjectURL(file);
            proofPreview.classList.remove('hidden');
        });
    })();
</script>
