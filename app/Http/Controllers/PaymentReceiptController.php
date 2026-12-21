<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Vendor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Shows and downloads payment receipts for staff and vendors.
 */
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
     * Download an SVG image of the official receipt for market staff.
     */
    public function download(Payment $payment): Response
    {
        $this->ensureReceiptIsIssued($payment);

        return $this->receiptImage($payment);
    }

    /**
     * Image receipt for the vendor who made the payment: the official receipt once confirmed,
     * or a clearly marked submission receipt while the payment is still pending.
     */
    public function downloadForVendor(Request $request, Payment $payment): Response
    {
        $this->ensureVendorOwnsPayment($request, $payment);
        abort_unless($payment->hasOfficialReceipt() || $payment->hasSubmissionReceipt(), 404);

        return $this->receiptImage($payment);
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

    /**
     * Build the receipt as a downloadable SVG image file.
     */
    private function receiptImage(Payment $payment): Response
    {
        $filename = $payment->hasOfficialReceipt()
            ? 'receipt-'.$payment->id.'.svg'
            : 'payment-submission-'.$payment->id.'.svg';

        return response()->make(
            view('receipts.image', ['payment' => $this->loadReceiptDetails($payment)])->render(),
            Response::HTTP_OK,
            [
                'Content-Type' => 'image/svg+xml; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    /**
     * Stop with "not found" unless the payment belongs to the signed-in vendor.
     */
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

    /**
     * Load the bill, vendor and recorder details printed on the receipt.
     */
    private function loadReceiptDetails(Payment $payment): Payment
    {
        return $payment->load(['bill', 'submissionBill', 'vendor', 'recorder']);
    }
}
