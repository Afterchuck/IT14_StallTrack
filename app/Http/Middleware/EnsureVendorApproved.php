<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route guard that keeps unapproved vendors out of the vendor portal.
 */
class EnsureVendorApproved
{
    /**
     * Prevent pending or rejected vendor accounts from entering the approved vendor portal.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $vendor = $user?->vendor;

        // A vendor whose account is still pending or was rejected is signed out completely.
        if ($user?->role === 'vendor' && $vendor !== null && $vendor->approval_status !== 'Approved') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            // Send them back to the login page with an explanation.
            return redirect()->route('login')->withErrors([
                'email' => 'Your vendor account has not been approved yet.',
            ]);
        }

        return $next($request);
    }
}
