<?php

namespace App\Notifications;

use App\Models\Payment;
use Illuminate\Notifications\Notification;

/**
 * Notice that a vendor submitted an e-wallet payment for review.
 */
class EWalletPaymentSubmitted extends Notification
{
    public function __construct(public Payment $payment) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{kind: string, payment_id: int, title: string, reference_number: ?string, amount: string, payment_method: ?string} */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'e_wallet_payment_submitted',
            'payment_id' => $this->payment->id,
            'title' => 'E-wallet payment under verification',
            'reference_number' => $this->payment->reference_number,
            'amount' => $this->payment->amount,
            'payment_method' => $this->payment->payment_method,
        ];
    }
}
