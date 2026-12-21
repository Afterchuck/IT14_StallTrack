<?php

namespace App\Notifications;

use App\Models\Payment;
use Illuminate\Notifications\Notification;

/**
 * Tells collectors that a vendor chose to pay in cash and is waiting for collection.
 */
class CashPaymentSelected extends Notification
{
    public function __construct(public Payment $payment) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{kind: string, payment_id: int, title: string, stall_number: ?string, period: string, balance: string, payment_method: string} */
    public function toArray(object $notifiable): array
    {
        $bill = $this->payment->submissionBill;

        return [
            'kind' => 'cash_payment_selected',
            'payment_id' => $this->payment->id,
            'title' => $this->payment->vendor_name.' selected cash payment',
            'stall_number' => $bill?->stall_number,
            'period' => $bill
                ? $bill->period_start->format('M d, Y').' - '.$bill->period_end->format('M d, Y')
                : 'Cash payment awaiting collection',
            'balance' => $this->payment->amount,
            'payment_method' => $this->payment->payment_method,
        ];
    }
}
