<?php

namespace App\Providers;

use App\Models\Payment;
use App\Models\Vendor;
use App\Notifications\SupportMessageReceived;
use App\Notifications\SupportRequestSubmitted;
use App\Notifications\VendorPaymentSubmitted;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('components.layouts.admin', function (\Illuminate\View\View $view): void {
            $admin = auth()->user();
            $notificationTypes = [SupportRequestSubmitted::class, SupportMessageReceived::class, VendorPaymentSubmitted::class];

            $view->with([
                'unreadSupportCount' => $admin?->unreadNotifications()->whereIn('type', $notificationTypes)->count() ?? 0,
                'latestAdminNotifications' => $admin?->notifications()->whereIn('type', $notificationTypes)->latest()->limit(5)->get() ?? collect(),
            ]);
        });
        RateLimiter::for('login', function (Request $request): array {
            $email = is_string($request->input('email')) ? mb_strtolower(trim($request->input('email'))) : '';

            return [
                Limit::perMinute(30)->by('login-ip:'.$request->ip()),
                Limit::perMinute(5)->by('login-account:'.hash('sha256', $email.'|'.$request->ip())),
            ];
        });
        RateLimiter::for('password-reset-request', fn (Request $request): array => [
            Limit::perMinute(3)->by('password-reset-minute:'.$request->ip()),
            Limit::perHour(10)->by('password-reset-hour:'.$request->ip()),
        ]);
        RateLimiter::for('password-reset-submit', fn (Request $request): array => [
            Limit::perMinute(5)->by('password-reset-submit-minute:'.$request->ip()),
            Limit::perHour(15)->by('password-reset-submit-hour:'.$request->ip()),
        ]);
        View::composer('components.layouts.vendor', function (\Illuminate\View\View $view): void {
            $vendor = auth()->check() ? Vendor::forUser(auth()->user()) : null;
            $view->with([
                'unreadNotificationCount' => $vendor?->unreadNotifications()->count() ?? 0,
                'latestVendorNotifications' => $vendor?->notifications()->latest()->limit(5)->get() ?? collect(),
            ]);
            $receiptRelations = ['bill', 'submissionBill', 'vendor', 'recorder'];
            $view->with('submittedPaymentReceipt', $vendor && session()->has('submitted_payment_id')
                ? Payment::where('vendor_id', $vendor->id)->with($receiptRelations)->find(session('submitted_payment_id'))
                : null);
            $view->with('unseenReceiptPayment', $vendor
                ? Payment::withUnseenReceipt($vendor->id)->with($receiptRelations)->first()
                : null);
        });
    }
}
