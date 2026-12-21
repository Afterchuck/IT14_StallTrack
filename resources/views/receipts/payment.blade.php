<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt {{ $payment->stalltrack_reference }} · StallTrack</title>
    {{-- Shared receipt styles plus print-only adjustments. --}}
    @include('receipts.partials.styles')
    @vite(['resources/js/app.js'])
    <style>
        body { background: #f1f5f9; margin: 0; padding: 32px 16px; }
    </style>
</head>
<body>
    {{-- Back link and download button for staff. --}}
    <div class="receipt-back-row no-print"><a class="receipt-back" href="{{ $backUrl }}"><span aria-hidden="true">&larr;</span> Back</a></div>
    <nav class="receipt-toolbar" aria-label="Receipt actions">
        <div class="receipt-actions">
            <a class="receipt-button primary" href="{{ $downloadUrl }}">Download receipt image</a>
        </div>
    </nav>

    {{-- The receipt itself. --}}
    @include('receipts.partials.card', ['payment' => $payment])
</body>
</html>
