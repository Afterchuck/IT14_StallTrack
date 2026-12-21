<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Vendor;
use App\Notifications\SupportMessageReceived;
use App\Notifications\SupportRequestSubmitted;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Creates vendor support conversations and keeps vendor/admin replies in one notified thread.
 */
class VendorSupportController extends Controller
{
    /**
     * Vendor's Help & Support page with their conversations, 10 per page.
     */
    public function index(Request $request): View
    {
        $vendor = Vendor::forUser($request->user());

        return view('vendor.support', [
            'supportRequests' => $vendor
                ? $vendor->supportRequests()->with('messages.sender')->latest()->paginate(10)
                : collect(),
        ]);
    }

    /**
     * Create the support request and its first vendor message atomically, then notify all admins.
     */
    public function store(Request $request): RedirectResponse
    {
        $vendor = Vendor::forUser($request->user());
        abort_unless($vendor, 404);

        // Check the topic, subject and message.
        $validated = $request->validate([
            'topic' => ['required', 'string', 'max:100'],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        // Save the request with its first message and notify every admin, all or nothing.
        DB::transaction(function () use ($request, $vendor, $validated): void {
            $supportRequest = $vendor->supportRequests()->create($validated);
            $supportRequest->setRelation('vendor', $vendor);
            $supportRequest->messages()->create([
                'user_id' => $request->user()->id,
                'sender_name' => $request->user()->name,
                'sender_role' => 'vendor',
                'body' => $validated['message'],
            ]);

            foreach (User::where('role', 'admin')->lazyById() as $admin) {
                $admin->notify(new SupportRequestSubmitted($supportRequest));
            }
        });

        // Back to Help & Support with a confirmation.
        return redirect()->route('vendor.support')->with('success', 'Your support request has been sent to Market Administration.');
    }

    /**
     * Add a vendor reply only to that vendor's conversation, reopen it, and notify admins.
     */
    public function reply(Request $request, int $supportRequest): RedirectResponse
    {
        $vendor = Vendor::forUser($request->user());
        abort_unless($vendor, 404);

        // A vendor can reply only in their own conversation.
        $conversation = $vendor->supportRequests()->findOrFail($supportRequest);
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
        ]);

        // Save the reply, mark the conversation Open again and notify every admin.
        DB::transaction(function () use ($conversation, $request, $validated): void {
            $message = $conversation->messages()->create([
                'user_id' => $request->user()->id,
                'sender_name' => $request->user()->name,
                'sender_role' => 'vendor',
                'body' => $validated['message'],
            ]);

            $conversation->update(['status' => 'Open']);
            $conversation->load('vendor');

            foreach (User::where('role', 'admin')->lazyById() as $admin) {
                $admin->notify(new SupportMessageReceived($conversation, $message));
            }
        });

        return redirect()->route('vendor.support')->with('success', 'Your message has been sent to Market Administration.');
    }
}
