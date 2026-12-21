<?php

use App\Http\Controllers\AdminPaymentMethodController;
use App\Http\Controllers\AdminSupportController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\CollectorController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PaymentReceiptController;
use App\Http\Controllers\RentalBillingController;
use App\Http\Controllers\VendorNotificationController;
use App\Http\Controllers\VendorSupportController;
use App\Http\Middleware\EnsureVendorApproved;
use Illuminate\Support\Facades\Route;

// Send signed-in users straight to the dashboard for their role; guests start at login.
Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route(match (auth()->user()->role) {
            'vendor' => 'vendor.dashboard',
            'collector' => 'collector.dashboard',
            default => 'dashboard',
        });
    }

    return app(AuthController::class)->showLogin();
});

// Guest-only account flows: sign in, first-time vendor setup, password reset, and registration.
Route::middleware('guest')->group(function () {
    // Main sign-in page for admins and vendors.
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.store');
    // Imported vendors set their first password here after entering their email.
    Route::get('/complete-account-setup', [AuthController::class, 'showVendorPasswordSetup'])->name('vendor.password.setup');
    Route::post('/complete-account-setup', [AuthController::class, 'completeVendorPasswordSetup'])->middleware('throttle:login')->name('vendor.password.setup.store');
    // Separate sign-in page for market collectors.
    Route::get('/collector-login', [AuthController::class, 'showCollectorLogin'])->name('collector.login');
    Route::post('/collector-login', [AuthController::class, 'collectorLogin'])->middleware('throttle:login')->name('collector.login.store');
    // Forgot-password flow: request a reset link, then choose a new password.
    Route::get('/forgot-password', [PasswordResetController::class, 'showLinkRequestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLinkEmail'])->middleware('throttle:password-reset-request')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password-reset-submit')->name('password.update');
    // Self-registration for new vendors; their account waits for admin approval.
    Route::get('/register', [AuthController::class, 'showRegistration'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store');
});

// Admin routes own market records, contracts, bills, payment review, and reports.
Route::middleware(['auth', 'role:admin'])->group(function () {
    // Admin notifications and vendor support requests.
    Route::get('/admin-notifications', [AdminSupportController::class, 'index'])->name('admin.notifications');
    Route::post('/admin-notifications/clear', [AdminSupportController::class, 'clear'])->name('admin.notifications.clear');
    Route::post('/admin-notifications/{notification}/read', [AdminSupportController::class, 'read'])->name('admin.notifications.read');
    Route::get('/support-requests/{supportRequest}', [AdminSupportController::class, 'show'])->name('admin.support.show');
    Route::patch('/support-requests/{supportRequest}', [AdminSupportController::class, 'update'])->name('admin.support.update');
    // Announcements shown to vendors (create, edit, unpublish).
    Route::get('/announcements', [AuthController::class, 'announcements'])->name('announcements');
    Route::post('/announcements', [AuthController::class, 'storeAnnouncement'])->name('announcements.store');
    Route::get('/announcements/{announcement}/edit', [AuthController::class, 'editAnnouncement'])->name('announcements.edit');
    Route::put('/announcements/{announcement}', [AuthController::class, 'updateAnnouncement'])->name('announcements.update');
    Route::patch('/announcements/{announcement}/unpublish', [AuthController::class, 'unpublishAnnouncement'])->name('announcements.unpublish');
    // Admin home page with market totals.
    Route::get('/dashboard', [AuthController::class, 'dashboard'])->name('dashboard');
    // Vendor records: list, CSV import, view, edit, and account approval.
    Route::get('/vendors', [AuthController::class, 'vendors'])->name('vendors.index');
    Route::post('/vendors/import', [AuthController::class, 'importVendors'])->name('vendors.import');
    Route::get('/vendors/import-template', [AuthController::class, 'vendorImportTemplate'])->name('vendors.import-template');
    Route::get('/vendors/create', [AuthController::class, 'createVendor'])->name('vendors.create');
    Route::get('/vendors/{vendor}', [AuthController::class, 'showVendor'])->name('vendors.show');
    Route::get('/vendors/{vendor}/edit', [AuthController::class, 'editVendor'])->name('vendors.edit');
    Route::patch('/vendors/{vendor}/approval', [AuthController::class, 'updateVendorApproval'])->name('vendors.approval.update');
    // Stalls: list, CSV import, add, update, and delete.
    Route::get('/stalls', [AuthController::class, 'stalls'])->name('stalls');
    Route::post('/stalls/import', [AuthController::class, 'importStalls'])->name('stalls.import');
    Route::get('/stalls/import-template', [AuthController::class, 'stallImportTemplate'])->name('stalls.import-template');
    Route::post('/stalls', [AuthController::class, 'storeStall'])->name('stalls.store');
    Route::put('/stalls/{stall}', [AuthController::class, 'updateStall'])->name('stalls.update');
    Route::delete('/stalls/{stall}', [AuthController::class, 'destroyStall'])->name('stalls.destroy');
    // Rental contracts that assign a stall to a vendor.
    Route::get('/rentals', [AuthController::class, 'rentals'])->name('rentals');
    Route::post('/rentals', [AuthController::class, 'storeRental'])->name('rentals.store');
    Route::put('/rentals/{rental}', [AuthController::class, 'updateRental'])->name('rentals.update');
    Route::post('/rentals/{rental}/end', [AuthController::class, 'endRental'])->name('rentals.end');
    Route::delete('/rentals/{rental}', [AuthController::class, 'destroyRental'])->name('rentals.destroy');
    // Saving, updating and deleting vendor records.
    Route::post('/vendors', [AuthController::class, 'storeVendor'])->name('vendors.store');
    Route::put('/vendors/{vendor}', [AuthController::class, 'updateVendor'])->name('vendors.update');
    Route::delete('/vendors/{vendor}', [AuthController::class, 'destroyVendor'])->name('vendors.destroy');
    // Payments the admin records directly from a vendor's profile.
    Route::post('/vendors/{vendor}/payments', [AuthController::class, 'storeVendorPaymentForAdmin'])->name('vendors.payments.store');
    Route::patch('/vendors/{vendor}/payments/{payment}/paid', [AuthController::class, 'markVendorPaymentAsPaid'])->name('vendors.payments.paid');
    // Collections page, bill CSV export, and the vendor payment review queue.
    Route::get('/payments', [BillingController::class, 'index'])->name('payments');
    Route::get('/payments/export', [BillingController::class, 'export'])->name('payments.export');
    Route::get('/payment-verifications', [BillingController::class, 'verifications'])->name('payments.verifications');
    Route::patch('/payment-verifications/{payment}', [BillingController::class, 'verify'])->name('payments.verifications.verify');
    Route::patch('/payment-verifications/{payment}/reject', [BillingController::class, 'reject'])->name('payments.verifications.reject');
    Route::patch('/payment-verifications/{payment}/confirm-cash', [BillingController::class, 'confirmCash'])->name('payments.verifications.confirm-cash');
    // Opens a vendor's uploaded receipt image for review.
    Route::get('/payments/{payment}/proof', [BillingController::class, 'showProof'])->name('payments.proof');
    // E-Wallet receiving account and QR code shown to vendors.
    Route::get('/payment-methods', [AdminPaymentMethodController::class, 'index'])->name('payment-methods.index');
    Route::put('/payment-methods', [AdminPaymentMethodController::class, 'update'])->name('payment-methods.update');
    // Rental billing: preview a period, send the bill, or send a reminder.
    Route::get('/rental-billing', [RentalBillingController::class, 'index'])->name('rental-billing');
    Route::get('/rental-billing/{rental}/preview', [RentalBillingController::class, 'preview'])->name('rental-billing.preview');
    Route::post('/rental-billing/{rental}/send', [RentalBillingController::class, 'send'])->name('rental-billing.send');
    Route::post('/bills/{bill}/notify', [RentalBillingController::class, 'notify'])->name('bills.notify');
    // Single bills: create, view, record payments, apply receipts, and reverse payments.
    Route::get('/payments/create', [BillingController::class, 'index'])->name('payments.create');
    Route::post('/bills', [BillingController::class, 'store'])->name('bills.store');
    Route::get('/bills/{bill}', [BillingController::class, 'show'])->name('bills.show');
    Route::post('/bills/{bill}/payments', [BillingController::class, 'record'])->name('bills.payments.store');
    Route::post('/bills/{bill}/receipts', [BillingController::class, 'allocate'])->name('bills.receipts.allocate');
    Route::patch('/bills/{bill}/payments/{payment}/reverse', [BillingController::class, 'reverse'])->name('bills.payments.reverse');
    // Older payment form, due-date list, and reports.
    Route::post('/payments', [AuthController::class, 'storePayment'])->name('payments.store');
    Route::get('/due-dates', [AuthController::class, 'dueDates'])->name('due-dates');
    Route::get('/reports', [AuthController::class, 'reports'])->name('reports');
});

// Vendors can use the portal only after account approval; payment submissions remain pending until staff review.
Route::middleware(['auth', 'role:vendor', EnsureVendorApproved::class])->group(function () {
    // Vendor home and stall details.
    Route::get('/vendor-dashboard', [AuthController::class, 'vendorDashboard'])->name('vendor.dashboard');
    Route::get('/my-stall', [AuthController::class, 'vendorStall'])->name('vendor.stall');
    // Submit a cash or e-wallet payment and upload its receipt.
    Route::get('/vendor-payments/submit', [AuthController::class, 'createVendorPayment'])->name('vendor.payment.create');
    Route::post('/vendor-payments/submit', [AuthController::class, 'storeVendorPayment'])->name('vendor.payment.store');
    Route::post('/vendor-payments/proof', [AuthController::class, 'storeVendorPaymentProof'])->name('vendor.payment.proof.store');
    // Payment confirmation and digital receipts.
    Route::get('/vendor-payments/{payment}/submitted', [AuthController::class, 'showVendorPaymentSubmission'])->name('vendor.payment.submitted');
    Route::get('/vendor-payments/{payment}/receipt', [AuthController::class, 'showVendorPaymentReceipt'])->name('vendor.payment.receipt');
    Route::get('/vendor-payments/{payment}/receipt/download', [PaymentReceiptController::class, 'downloadForVendor'])->name('vendor.payment.receipt.download');
    Route::post('/vendor-payments/{payment}/receipt/seen', [PaymentReceiptController::class, 'acknowledge'])->name('vendor.payment.receipt.acknowledge');
    // Payment history and its CSV export.
    Route::get('/vendor-payments/export', [AuthController::class, 'exportVendorPayments'])->name('vendor.payments.export');
    Route::get('/vendor-payments', [AuthController::class, 'vendorPayments'])->name('vendor.payments');
    // Help & Support conversations with market administration.
    Route::get('/vendor-support', [VendorSupportController::class, 'index'])->name('vendor.support');
    Route::post('/vendor-support', [VendorSupportController::class, 'store'])->name('vendor.support.store');
    Route::post('/vendor-support/{supportRequest}/messages', [VendorSupportController::class, 'reply'])->name('vendor.support.reply');
    // Notices, bill alerts and single bill details.
    Route::get('/vendor-notifications', [VendorNotificationController::class, 'index'])->name('vendor.notifications');
    Route::post('/vendor-notifications/{notification}/read', [VendorNotificationController::class, 'read'])->name('vendor.notifications.read');
    Route::get('/vendor-bills/{bill}', [VendorNotificationController::class, 'showBill'])->name('vendor.bills.show');
});

// Collectors confirm payments received in the field and notify vendors about collections.
Route::middleware(['auth', 'role:collector'])->group(function () {
    // Collector roster and notifications.
    Route::get('/collector-dashboard', [CollectorController::class, 'dashboard'])->name('collector.dashboard');
    Route::get('/collector-notifications', [CollectorController::class, 'notifications'])->name('collector.notifications');
    // Collector's vendor page and confirming a collection.
    Route::get('/collector/vendors/{vendor}', [CollectorController::class, 'vendor'])->name('collector.vendor');
    Route::post('/collector/vendors/{vendor}/collection', [CollectorController::class, 'confirmCollection'])->name('collector.collection.confirm');
});

// Admins and collectors share access to issued receipts; vendors use their ownership-checked routes above.
Route::middleware(['auth', 'role:admin,collector'])->group(function () {
    Route::get('/payment-receipts/{payment}', [PaymentReceiptController::class, 'show'])->name('payments.receipt.show');
    Route::get('/payment-receipts/{payment}/download', [PaymentReceiptController::class, 'download'])->name('payments.receipt.download');
});

// Sign out, available to every signed-in user.
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});
