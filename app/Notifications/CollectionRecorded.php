<?php

namespace App\Notifications;

use App\Models\Payment;
use Illuminate\Notifications\Notification;

/**
 * Tells the vendor that a collector recorded their payment.
 */
class CollectionRecorded extends Notification
{
    public function __construct(public Payment $payment, public string $collectionMethod) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{kind: string, bill_id: int, title: string, stall_number: ?string, period: string, amount_paid: string, method: string, balance: string, due_date: string} */
    public function toArray(object $notifiable): array
    {
        $bill = $this->payment->bill;

        return [
            'kind' => 'collection_recorded',
            'bill_id' => $bill->id,
            'title' => 'Payment received',
            'stall_number' => $bill->stall_number,
            'period' => $bill->period_start->format('M d, Y').' – '.$bill->period_end->format('M d, Y'),
            'amount_paid' => (string) $this->payment->amount,
            'method' => $this->collectionMethod,
            'balance' => (string) $bill->balance,
            'due_date' => $bill->due_date->toDateString(),
        ];
    }
}
