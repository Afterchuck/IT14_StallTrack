<x-layouts.vendor title="Official Payment Receipt" active="payments">
    {{-- Shared receipt styles. --}}
    @include('receipts.partials.styles')
    <div class="mx-auto max-w-3xl px-4 py-6 sm:px-5 sm:py-8 md:px-8">
        {{-- Download button above the receipt. --}}
        <nav class="receipt-toolbar" aria-label="Receipt actions">
            <div class="receipt-actions">
                <a class="receipt-button primary" href="{{ route('vendor.payment.receipt.download', $payment) }}">Download receipt image</a>
            </div>
        </nav>
        {{-- The receipt itself. --}}
        @include('receipts.partials.card', ['payment' => $payment])
    </div>
</x-layouts.vendor>
