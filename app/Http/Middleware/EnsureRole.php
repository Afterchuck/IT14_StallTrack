<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route guard that limits a page to the roles listed on the route (admin, vendor or collector).
 */
class EnsureRole
{
    /**
     * Allow the request through only when the signed-in user's role is one of the route's allowed roles.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // Stop with "403 Forbidden" when no one is signed in or the role is not allowed.
        abort_unless($request->user() !== null && in_array($request->user()->role, $roles, true), 403);

        return $next($request);
    }
}
