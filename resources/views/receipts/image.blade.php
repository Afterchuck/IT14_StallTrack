@php
    $receiptBill = $payment->bill ?? $payment->submissionBill;
    $isCash = $payment->payment_method === 'Cash';
    $isOfficial = $payment->hasOfficialReceipt();
    $stallNumber = $receiptBill?->stall_number ?: $payment->vendor?->stall_number;
    $statusLabel = $payment->receiptStatusLabel();
    $summary = $payment->billSummary();
    $confirmedAt = $payment->confirmed_at ?? $payment->reviewed_at ?? $payment->updated_at;
    $rows = [
        ['StallTrack reference number', $payment->stalltrack_reference],
        ['Vendor name', $payment->vendor?->name ?: $payment->vendor_name],
        ['Bill number', $receiptBill ? '#'.$receiptBill->id : 'Not linked to a bill'],
        ['Stall number', $stallNumber ?: 'Not assigned'],
        ['Billing period', $receiptBill ? $receiptBill->period_start->format('M d, Y').' - '.$receiptBill->period_end->format('M d, Y') : 'Not linked to a bill'],
    ];

    if ($summary) {
        $rows[] = ['Total billing amount', 'PHP '.number_format((float) $summary['bill_total'], 2)];
    }

    $rows[] = [$isOfficial ? 'Amount paid (this transaction)' : 'Amount submitted', 'PHP '.number_format((float) $payment->amount, 2)];

    if ($summary) {
        $rows[] = [$isOfficial ? 'Total paid so far' : 'Total confirmed so far', 'PHP '.number_format((float) $summary['paid_to_date'], 2)];
        $rows[] = [$isOfficial ? 'Remaining balance' : 'Remaining balance (before confirmation)', 'PHP '.number_format((float) $summary['remaining'], 2)];
    }

    if ($isOfficial && $isCash && $payment->amount_received !== null) {
        $rows[] = ['Cash received', 'PHP '.number_format((float) $payment->amount_received, 2)];
        $rows[] = ['Change', 'PHP '.number_format((float) $payment->change_amount, 2)];
    }

    $rows[] = ['Payment method', $isCash ? 'CASH' : 'E-WALLET'];
    $rows[] = ['Transaction date', $payment->paid_at->format('M d, Y')];

    if (! $isCash && $payment->reference_number) {
        $rows[] = ['E-Wallet transaction reference', $payment->reference_number];
    }

    $rows[] = ['Payment status', $statusLabel];

    if ($isOfficial) {
        $rows[] = ['Date and time confirmed', $confirmedAt?->format('M d, Y g:i A') ?? 'Not recorded'];
        $rows[] = [$isCash ? 'Received and confirmed by' : 'Verified by', $payment->recorder?->name ?: 'Market Administration'];
    } else {
        $rows[] = ['Date and time submitted', $payment->created_at?->format('M d, Y g:i A') ?? 'Not recorded'];
    }

    $rowStart = 370;
    $rowHeight = 54;
    $footerY = $rowStart + count($rows) * $rowHeight + 34;
    $imageHeight = $footerY + 72;
@endphp
<svg xmlns="http://www.w3.org/2000/svg" width="800" height="{{ $imageHeight }}" viewBox="0 0 800 {{ $imageHeight }}" role="img" aria-labelledby="receipt-title receipt-description">
    <title id="receipt-title">{{ $isOfficial ? 'Official Payment Receipt' : 'Payment Submission Receipt' }} {{ $payment->stalltrack_reference }}</title>
    <desc id="receipt-description">StallTrack {{ strtolower($isOfficial ? 'official payment receipt' : 'payment submission receipt') }} for {{ $payment->vendor?->name ?: $payment->vendor_name }}.</desc>
    <rect width="800" height="{{ $imageHeight }}" fill="#f1f5f9"/>
    <rect x="24" y="24" width="752" height="{{ $imageHeight - 48 }}" rx="20" fill="#ffffff" stroke="#e2e8f0" stroke-width="2"/>

    <rect x="54" y="54" width="54" height="54" rx="12" fill="#065f46"/>
    <path d="M66 82 81 70l15 12v18H86V88h-10v12H66z" fill="none" stroke="#fff" stroke-width="2.4" stroke-linejoin="round" stroke-linecap="round"/>
    <text x="124" y="80" fill="#08295e" font-family="Arial, Helvetica, sans-serif" font-size="25" font-weight="800">StallTrack</text>
    <text x="125" y="101" fill="#64748b" font-family="Arial, Helvetica, sans-serif" font-size="11" font-weight="700" letter-spacing="1.4">PUBLIC MARKET · MARKET ADMINISTRATION</text>
    <text x="746" y="74" text-anchor="end" fill="#0f172a" font-family="Arial, Helvetica, sans-serif" font-size="19" font-weight="800">{{ $isOfficial ? 'Official Payment Receipt' : 'Payment Submission Receipt' }}</text>
    <text x="746" y="99" text-anchor="end" fill="#475569" font-family="Arial, Helvetica, sans-serif" font-size="13">Ref. {{ $payment->stalltrack_reference }}</text>
    <line x1="54" y1="132" x2="746" y2="132" stroke="#065f46" stroke-width="3"/>

    <rect x="54" y="150" width="692" height="166" rx="14" fill="#ecfdf5"/>
    <text x="400" y="192" text-anchor="middle" fill="#64748b" font-family="Arial, Helvetica, sans-serif" font-size="13" font-weight="700" letter-spacing="2">{{ $isOfficial ? 'AMOUNT PAID (THIS TRANSACTION)' : 'AMOUNT SUBMITTED' }}</text>
    <text x="400" y="240" text-anchor="middle" fill="#064e3b" font-family="Arial, Helvetica, sans-serif" font-size="38" font-weight="800">PHP {{ number_format((float) $payment->amount, 2) }}</text>
    <rect x="{{ $isOfficial ? 293 : 267 }}" y="260" width="{{ $isOfficial ? 214 : 266 }}" height="34" rx="17" fill="{{ $isOfficial ? '#d1fae5' : '#fef3c7' }}"/>
    <text x="400" y="282" text-anchor="middle" fill="{{ $isOfficial ? '#065f46' : '#92400e' }}" font-family="Arial, Helvetica, sans-serif" font-size="12" font-weight="800" letter-spacing="1">{{ $statusLabel }}</text>

    {{-- One shaded row per receipt detail. --}}
    @foreach ($rows as $index => [$label, $value])
        <g transform="translate(0 {{ $rowStart + ($index * $rowHeight) }})">
            <rect x="54" y="-28" width="692" height="48" rx="6" fill="{{ $index % 2 === 0 ? '#f8fafc' : '#ffffff' }}"/>
            <text x="72" y="2" fill="#475569" font-family="Arial, Helvetica, sans-serif" font-size="13">{{ $label }}</text>
            <text x="728" y="2" text-anchor="end" fill="#0f172a" font-family="Arial, Helvetica, sans-serif" font-size="13" font-weight="700">{{ $value }}</text>
        </g>
    @endforeach

    <line x1="80" y1="{{ $footerY - 14 }}" x2="720" y2="{{ $footerY - 14 }}" stroke="#e2e8f0"/>
    <text x="400" y="{{ $footerY + 8 }}" text-anchor="middle" fill="#64748b" font-family="Arial, Helvetica, sans-serif" font-size="12">
        {{ $isOfficial ? 'This is an official StallTrack payment receipt. Keep it with your records.' : 'This confirms payment submission only; it is not an official receipt.' }}
    </text>
    <text x="400" y="{{ $footerY + 30 }}" text-anchor="middle" fill="#64748b" font-family="Arial, Helvetica, sans-serif" font-size="12">Contact Market Administration if any detail is incorrect.</text>
</svg>
