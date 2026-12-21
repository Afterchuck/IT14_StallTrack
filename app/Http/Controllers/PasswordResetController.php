<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * Uses Laravel's password broker to issue one-time reset links and update account credentials.
 */
class PasswordResetController extends Controller
{
    /**
     * Show the "forgot password" form.
     */
    public function showLinkRequestForm(): View
    {
        return view('auth.passwords.email');
    }

    /**
     * Ask the password broker to send a reset link without revealing whether the email belongs to an account.
     */
    public function sendResetLinkEmail(Request $request): RedirectResponse
    {
        // Check that a valid email was entered.
        $request->validate(['email' => ['required', 'email', 'max:255']]);

        Password::sendResetLink($request->only('email'));

        return back()->with('status', 'If an account exists for that email, a password reset link has been sent.');
    }

    /**
     * Show the "choose a new password" form opened from the email link.
     */
    public function showResetForm(Request $request, string $token): View
    {
        return view('auth.passwords.reset', [
            'email' => $request->query('email', ''),
            'token' => $token,
        ]);
    }

    /**
     * Validate the broker token, hash the new password, and emit the password-reset event on success.
     */
    public function reset(Request $request): RedirectResponse
    {
        // Require the link token, the email and a strong new password (at least 12 characters, at most 72 bytes).
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::min(12), function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('The password must be no more than 72 bytes.');
                }
            }],
        ]);

        // If the token is valid, save the new hashed password and sign out other sessions.
        $status = Password::reset(
            $validated,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            },
        );

        // Success goes to login; a bad or expired link shows an error.
        if ($status === Password::PasswordReset) {
            return redirect()->route('login')->with('status', 'Your password has been reset. You can now sign in with your new password.');
        }

        return back()->withErrors(['email' => __($status)]);
    }
}
