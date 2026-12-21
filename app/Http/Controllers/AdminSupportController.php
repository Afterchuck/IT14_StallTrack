<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\SupportRequest;
use App\Notifications\SupportMessageReceived;
use App\Notifications\SupportRequestSubmitted;
use App\Notifications\VendorPaymentSubmitted;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Routes admin notifications to their related support conversation or payment review queue.
 */
class AdminSupportController extends Controller
{
    /**
     * Admin inbox: support and payment notifications plus all support requests.
     */
    public function index(Request $request): View
    {
        return view('admin.support-inbox', [
            'notifications' => $request->user()->notifications()->whereIn('type', [SupportRequestSubmitted::class, SupportMessageReceived::class, VendorPaymentSubmitted::class])->paginate(10, ['*'], 'notifications_page'),
            'supportRequests' => SupportRequest::with('vendor')->latest()->paginate(15, ['*'], 'requests_page'),
        ]);
    }

    /**
     * Remove admin inbox notifications without changing their related payments or support requests.
     */
    public function clear(Request $request): RedirectResponse
    {
        $request->user()->notifications()->whereIn('type', [SupportRequestSubmitted::class, SupportMessageReceived::class, VendorPaymentSubmitted::class])->delete();

        return redirect()->back()->with('success', 'Notifications cleared. Related payments and support requests were not changed.');
    }

    /**
     * Mark an owned admin notification as read, then send staff to the record that needs attention.
     */
    public function read(Request $request, string $notification): RedirectResponse
    {
        $notice = $request->user()->notifications()->whereIn('type', [SupportRequestSubmitted::class, SupportMessageReceived::class, VendorPaymentSubmitted::class])->findOrFail($notification);

        // Payment notices open the review queue, filtered to that payment.
        if ($notice->type === VendorPaymentSubmitted::class) {
            $payment = Payment::find($notice->data['payment_id']);
            $notice->markAsRead();

            if (! $payment) {
                return redirect()->route('admin.notifications')->with('success', 'This payment submission is no longer available.');
            }

            return $payment->payment_method === 'Cash'
                ? redirect()->route('payments.verifications', ['method' => 'cash', 'q' => $payment->vendor_name])
                : redirect()->route('payments.verifications', ['q' => $payment->reference_number ?: $payment->vendor_name]);
        }

        // Support notices open the conversation.
        $supportRequest = SupportRequest::find($notice->data['support_request_id']);
        $notice->markAsRead();

        return $supportRequest
            ? redirect()->route('admin.support.show', $supportRequest)
            : redirect()->route('admin.notifications')->with('success', 'This support request is no longer available.');
    }

    /**
     * One support conversation with all its messages.
     */
    public function show(SupportRequest $supportRequest): View
    {
        return view('admin.support-request', ['supportRequest' => $supportRequest->load(['vendor', 'messages.sender'])]);
    }

    /**
     * Add the admin's reply to the conversation, update its status, and notify the vendor.
     */
    public function update(Request $request, SupportRequest $supportRequest): RedirectResponse
    {
        // Check the reply and the new status.
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
            'status' => ['required', 'in:Open,In progress,Resolved'],
        ]);

        // Save the admin's message in the conversation.
        $message = $supportRequest->messages()->create([
            'user_id' => $request->user()->id,
            'sender_name' => $request->user()->name,
            'sender_role' => 'admin',
            'body' => $validated['message'],
        ]);
        // Update the status and record when it was answered.
        $supportRequest->update([
            'status' => $validated['status'],
            'admin_reply' => $validated['message'],
            'replied_at' => now(),
        ]);
        // Notify the vendor about the reply.
        $supportRequest->load('vendor');
        $supportRequest->vendor->notify(new SupportMessageReceived($supportRequest, $message));

        return redirect()->route('admin.support.show', $supportRequest)->with('success', 'Message sent to the vendor.');
    }
}
