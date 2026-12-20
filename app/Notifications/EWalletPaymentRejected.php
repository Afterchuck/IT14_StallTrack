<?php

namespace App\Notifications;

use App\Models\Payment;
use Illuminate\Notifications\Notification;

/**
 * Tells a vendor that their e-wallet submission or cash payment request was rejected, and why.
 */
class EWalletPaymentRejected extends Notification
{
    public function __construct(public Payment $payment, public string $reason) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{kind: string, payment_id: int, title: string, reason: string, reference_number: ?string, amount: string, payment_method: ?string} */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'e_wallet_payment_rejected',
            'payment_id' => $this->payment->id,
            'title' => $this->payment->payment_method === 'Cash' ? 'Cash payment request rejected' : 'E-wallet payment needs attention',
            'reason' => $this->reason,
            'reference_number' => $this->payment->reference_number,
            'amount' => $this->payment->amount,
            'payment_method' => $this->payment->payment_method,
        ];
    }
}
