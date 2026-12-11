<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Vendor;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PaymentReceiptController extends Controller
{
    /**
     * Printable receipt for market staff (admins and collectors).
     */
    public function show(Payment $payment): View
    {
        $this->ensureReceiptIsIssued($payment);

        return view('receipts.payment', [
            'payment' => $this->loadReceiptDetails($payment),
            'backUrl' => url()->previous(),
            'downloadUrl' => route('payments.receipt.download', $payment),
        ]);
    }

    /**
     * PDF receipt for market staff.
     */
    public function download(Payment $payment): Response
    {
        $this->ensureReceiptIsIssued($payment);

        return $this->receiptPdf($payment);
    }

    /**
     * PDF receipt for the vendor who made the payment: the official receipt once confirmed,
     * or a clearly marked submission receipt while the payment is still pending.
     */
    public function downloadForVendor(Request $request, Payment $payment): Response
    {
        $this->ensureVendorOwnsPayment($request, $payment);
        abort_unless($payment->hasOfficialReceipt() || $payment->hasSubmissionReceipt(), 404);

        return $this->receiptPdf($payment);
    }

    /**
     * Record that the vendor has seen the automatic receipt pop-up so it is not shown again.
     */
    public function acknowledge(Request $request, Payment $payment): RedirectResponse
    {
        $this->ensureVendorOwnsPayment($request, $payment);
        $this->ensureReceiptIsIssued($payment);

        if ($payment->receipt_viewed_at === null) {
            $payment->update(['receipt_viewed_at' => now()]);
        }

        return redirect()->back();
    }

    private function receiptPdf(Payment $payment): Response
    {
        return Pdf::loadView('receipts.pdf', ['payment' => $this->loadReceiptDetails($payment)])
            ->setOption('isFontSubsettingEnabled', true)
            ->setPaper('a4')
            ->download($payment->hasOfficialReceipt() ? 'receipt-'.$payment->stalltrack_reference.'.pdf' : 'payment-submission-'.$payment->id.'.pdf');
    }

    private function ensureVendorOwnsPayment(Request $request, Payment $payment): void
    {
        abort_unless($payment->vendor_id === Vendor::forUser($request->user())?->id, 404);
    }

    /**
     * Receipts exist only for payments that were confirmed (cash) or approved (e-wallet).
     */
    private function ensureReceiptIsIssued(Payment $payment): void
    {
        abort_unless($payment->hasOfficialReceipt(), 404);
    }

    private function loadReceiptDetails(Payment $payment): Payment
    {
        return $payment->load(['bill', 'submissionBill', 'vendor', 'recorder']);
    }
}
