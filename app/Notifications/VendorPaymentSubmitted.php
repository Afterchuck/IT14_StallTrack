<?php

namespace App\Notifications;

use App\Models\Payment;
use Illuminate\Notifications\Notification;

/**
 * Tells admins that a vendor submitted a payment to review.
 */
class VendorPaymentSubmitted extends Notification
{
    public function __construct(public Payment $payment) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array{kind: string, payment_id: int, title: string, vendor_name: string, stall_number: ?string, amount: string, payment_method: ?string, reference_number: ?string}
     */
    public function toArray(object $notifiable): array
    {
        $bill = $this->payment->submissionBill;

        return [
            'kind' => 'vendor_payment_submitted',
            'payment_id' => $this->payment->id,
            'title' => $this->payment->vendor_name.' submitted a '.$this->payment->payment_method.' payment',
            'vendor_name' => $this->payment->vendor_name,
            'stall_number' => $bill?->stall_number,
            'amount' => $this->payment->amount,
            'payment_method' => $this->payment->payment_method,
            'reference_number' => $this->payment->reference_number,
        ];
    }
}
