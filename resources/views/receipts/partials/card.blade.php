{{-- Work out what kind of receipt this is and which totals to print. --}}
@php
    $receiptBill = $payment->bill ?? $payment->submissionBill;
    $isCash = $payment->payment_method === 'Cash';
    $isOfficial = $payment->hasOfficialReceipt();
    $stallNumber = $receiptBill?->stall_number ?: $payment->vendor?->stall_number;
    $statusLabel = $payment->receiptStatusLabel();
    $summary = $payment->billSummary();
    $confirmedAt = $payment->confirmed_at ?? $payment->reviewed_at ?? $payment->updated_at;
    $logo = 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 48 48"><rect width="48" height="48" rx="11" fill="#065f46"/><g transform="translate(12 12)" fill="none" stroke="#ffffff" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"><path d="M3 10.5 12 4l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1zM8 10h8"/></g></svg>');
@endphp
{{-- The receipt layout, shared by the page, pop-up, PDF and image. --}}
<article class="receipt-card" aria-labelledby="receipt-heading-{{ $payment->id }}">
    {{-- Header: market name, receipt title and status. --}}
    <table class="receipt-header">
        <tr>
            <td class="receipt-header-brand">
                <img class="receipt-logo" src="{{ $logo }}" alt="StallTrack logo" width="44" height="44">
                <span class="receipt-brand-text">
                    <span class="receipt-brand">StallTrack</span>
                    <span class="receipt-subtitle">Public Market · Market Administration</span>
                </span>
            </td>
            <td class="receipt-header-title">
                <h2 id="receipt-heading-{{ $payment->id }}" class="receipt-title">{{ $isOfficial ? 'Official Payment Receipt' : 'Payment Submission Receipt' }}</h2>
                <p class="receipt-number">Ref. {{ $payment->stalltrack_reference }}</p>
            </td>
        </tr>
    </table>

    {{-- Amount paid. --}}
    <div class="receipt-amount">
        <small>{{ $isOfficial ? 'Amount paid (this transaction)' : 'Amount submitted' }}</small>
        <strong>PHP {{ number_format((float) $payment->amount, 2) }}</strong>
        <span @class(['receipt-status', 'receipt-status-pending' => ! $isOfficial])>{{ $statusLabel }}</span>
    </div>

    {{-- Receipt details. --}}
    <table class="receipt-details">
        <tbody>
            {{-- Pending receipts say they are not official yet. --}}
            @unless ($isOfficial)
                <tr><th scope="row">Submission number</th><td>#{{ $payment->id }}</td></tr>
            @endunless
            <tr><th scope="row">StallTrack reference number</th><td>{{ $payment->stalltrack_reference }}</td></tr>
            <tr><th scope="row">Vendor name</th><td>{{ $payment->vendor?->name ?: $payment->vendor_name }}</td></tr>
            <tr><th scope="row">Stall number</th><td>{{ $stallNumber ?: 'Not assigned' }}</td></tr>
            <tr><th scope="row">Billing period</th><td>{{ $receiptBill ? $receiptBill->period_start->format('M d, Y').' - '.$receiptBill->period_end->format('M d, Y') : 'Not linked to a bill' }}</td></tr>
            {{-- Bill totals: amount, paid to date and remaining balance. --}}
            @if ($summary)
                <tr><th scope="row">Total billing amount</th><td>PHP {{ number_format((float) $summary['bill_total'], 2) }}</td></tr>
            @endif
            <tr><th scope="row">{{ $isOfficial ? 'Amount paid (this transaction)' : 'Amount submitted' }}</th><td>PHP {{ number_format((float) $payment->amount, 2) }}</td></tr>
            @if ($summary)
                <tr><th scope="row">{{ $isOfficial ? 'Total paid so far' : 'Total confirmed so far' }}</th><td>PHP {{ number_format((float) $summary['paid_to_date'], 2) }}</td></tr>
                <tr><th scope="row">{{ $isOfficial ? 'Remaining balance' : 'Remaining balance (before confirmation)' }}</th><td>PHP {{ number_format((float) $summary['remaining'], 2) }}</td></tr>
            @endif
            {{-- Cash handed over and change, for confirmed cash payments. --}}
            @if ($isOfficial && $isCash && $payment->amount_received !== null)
                <tr><th scope="row">Cash received</th><td>PHP {{ number_format((float) $payment->amount_received, 2) }}</td></tr>
                <tr><th scope="row">Change</th><td>PHP {{ number_format((float) $payment->change_amount, 2) }}</td></tr>
            @endif
            <tr><th scope="row">Payment method</th><td>{{ $isCash ? 'CASH' : 'E-WALLET' }}</td></tr>
            <tr><th scope="row">Transaction date</th><td>{{ $payment->paid_at->format('M d, Y') }}</td></tr>
            {{-- E-wallet details: reference number and account used. --}}
            @unless ($isCash)
                @if ($payment->reference_number)
                    <tr><th scope="row">E-Wallet transaction reference number</th><td>{{ $payment->reference_number }}</td></tr>
                @endif
            @endunless
            <tr><th scope="row">Payment status</th><td class="receipt-status-text">{{ $statusLabel }}</td></tr>
            {{-- Who confirmed it, or that it is still waiting for review. --}}
            @if ($isOfficial)
            <tr><th scope="row">Date and time of confirmation</th><td>{{ $confirmedAt?->format('M d, Y g:i A') ?? 'Not recorded' }}</td></tr>
            <tr><th scope="row">{{ $isCash ? 'Received and confirmed by' : 'Verified by' }}</th><td>{{ $payment->recorder?->name ?: 'Market Administration' }}</td></tr>
            @else
            <tr><th scope="row">Date and time submitted</th><td>{{ $payment->created_at?->format('M d, Y g:i A') ?? 'Not recorded' }}</td></tr>
            @endif
        </tbody>
    </table>

    <p class="receipt-footer">{{ $isOfficial
        ? 'This is an official StallTrack payment receipt. Keep it with your records and contact Market Administration if any detail is incorrect.'
        : 'This confirms that your payment was submitted. It is not an official receipt and your balance does not change yet. Your official receipt will appear once Market Administration confirms the payment.' }}</p>
</article>
