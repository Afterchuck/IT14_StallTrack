{{-- Pick which receipt to pop up: one just submitted, or a confirmed one the vendor has not seen. --}}
@php
    $submittedPayment = $submittedPaymentReceipt ?? null;
    $popupPayment = $submittedPayment ?? ($unseenReceiptPayment ?? null);
    $isOfficialPopup = $popupPayment && $submittedPayment === null;
@endphp

{{-- Receipt pop-up shown automatically on vendor pages. --}}
@if ($popupPayment)
    @include('receipts.partials.styles')
    <dialog id="payment-receipt-popup" class="receipt-dialog" aria-labelledby="receipt-heading-{{ $popupPayment->id }}" open>
        <div class="receipt-dialog-body">
            {{-- Message explaining the payment's current stage. --}}
            <p class="receipt-dialog-notice" role="status">
                @if ($isOfficialPopup)
                    {{ $popupPayment->payment_method === 'Cash'
                        ? 'Your cash payment was received and confirmed by Market Administration. Here is your official receipt.'
                        : 'Your E-Wallet payment was verified and approved by Market Administration. Here is your official receipt.' }}
                @elseif ($popupPayment->payment_method === 'Cash')
                    Your cash payment request was submitted. Bring the amount to Market Administration; your official receipt appears once the cash is received and confirmed.
                @elseif (! $popupPayment->reference_number)
                    Your E-Wallet payment was submitted. Next, go to your Payments page and click Upload receipt to add your receipt and transaction reference number.
                @else
                    Your E-Wallet payment details were submitted and are waiting for verification. Your official receipt appears once Market Administration approves the payment.
                @endif
            </p>
            {{-- Official receipts: download, view, and a Close button that marks it seen. Pending ones: download and Close. --}}
            <nav class="receipt-toolbar" aria-label="Receipt actions">
                <div class="receipt-actions">
                    @if ($isOfficialPopup)
                        <a class="receipt-button primary" href="{{ route('vendor.payment.receipt.download', $popupPayment) }}">Download receipt image</a>
                        <a class="receipt-button" href="{{ route('vendor.payment.receipt', $popupPayment) }}">View receipt</a>
                        <form method="POST" action="{{ route('vendor.payment.receipt.acknowledge', $popupPayment) }}" style="margin: 0;">
                            @csrf
                            <button class="receipt-button" type="submit">Close</button>
                        </form>
                    @else
                        <a class="receipt-button primary" href="{{ route('vendor.payment.receipt.download', $popupPayment) }}">Download receipt image</a>
                        <button class="receipt-button" type="button" data-close-receipt-popup>Close</button>
                    @endif
                </div>
            </nav>
            {{-- The receipt itself. --}}
            @include('receipts.partials.card', ['payment' => $popupPayment])
        </div>
    </dialog>
    {{-- Close button for pending receipts. --}}
    <script>
        (() => {
            const receiptPopup = document.getElementById('payment-receipt-popup');

            if (receiptPopup && typeof receiptPopup.showModal === 'function') {
                receiptPopup.removeAttribute('open');
                receiptPopup.showModal();
            }
            receiptPopup?.querySelector('[data-close-receipt-popup]')?.addEventListener('click', () => receiptPopup.close());
        })();
    </script>
@endif
