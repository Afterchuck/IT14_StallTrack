<?php

namespace App\Notifications;

use App\Models\Payment;
use Illuminate\Notifications\Notification;

/**
 * Tells the vendor that a recorded payment was reversed.
 */
class PaymentReversed extends Notification
{
    public function __construct(public Payment $payment) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{kind: string, payment_id: int, bill_id: int, title: string, receipt_number: string, stalltrack_reference: ?string, amount: string, reason: ?string, balance: string, period: string} */
    public function toArray(object $notifiable): array
    {
        $bill = $this->payment->bill;

        return [
            'kind' => 'payment_reversed',
            'payment_id' => $this->payment->id,
            'bill_id' => $bill->id,
            'title' => 'Payment reversed',
            'receipt_number' => $this->payment->receipt_number,
            'stalltrack_reference' => $this->payment->stalltrack_reference,
            'amount' => (string) $this->payment->amount,
            'reason' => $this->payment->reversal_reason,
            'balance' => (string) $bill->balance,
            'period' => $bill->period_start->format('M d, Y').' – '.$bill->period_end->format('M d, Y'),
        ];
    }
}
