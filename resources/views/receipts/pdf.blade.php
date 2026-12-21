<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Receipt {{ $payment->stalltrack_reference }} · StallTrack</title>
    {{-- Shared receipt styles plus print-only adjustments. --}}
    @include('receipts.partials.styles')
    <style>
        @page { margin: 28px; }
        body { margin: 0; }
        .receipt-card { border: 0; padding: 0; max-width: none; }
    </style>
</head>
<body>
    {{-- The receipt itself. --}}
    @include('receipts.partials.card', ['payment' => $payment])
</body>
</html>
