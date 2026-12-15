<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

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

        if ($user?->role === 'vendor' && $vendor !== null && $vendor->approval_status !== 'Approved') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Your vendor account has not been approved yet.',
            ]);
        }

        return $next($request);
    }
}
