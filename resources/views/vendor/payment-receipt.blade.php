<x-layouts.vendor title="Official Payment Receipt" active="payments">
    @include('receipts.partials.styles')
    <div class="mx-auto max-w-3xl px-4 py-6 sm:px-5 sm:py-8 md:px-8">
        <nav class="receipt-toolbar" aria-label="Receipt actions">
            <a class="receipt-back" href="{{ route('vendor.payments') }}">← Back to payments</a>
            <div class="receipt-actions">
                <a class="receipt-button primary" href="{{ route('vendor.payment.receipt.download', $payment) }}">Download receipt (PDF)</a>
            </div>
        </nav>
        @include('receipts.partials.card', ['payment' => $payment])
    </div>
</x-layouts.vendor>
