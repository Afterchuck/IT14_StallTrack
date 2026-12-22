<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Models\Bill;
use App\Models\Payment;
use App\Models\PaymentChannel;
use App\Models\Rental;
use App\Models\Stall;
use App\Models\User;
use App\Models\Vendor;
use App\Notifications\CashPaymentSelected;
use App\Notifications\CollectionRecorded;
use App\Notifications\EWalletPaymentSubmitted;
use App\Notifications\RentalBillSent;
use App\Notifications\VendorPaymentSubmitted;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Handles sign-in and the admin/vendor portal actions not split into dedicated controllers.
 * Role access is enforced by the route middleware in routes/web.php.
 */
class AuthController extends Controller
{
    /**
     * Show the collector sign-in page.
     */
    public function showCollectorLogin(): View
    {
        return view('auth.collector-login');
    }

    /**
     * Sign in a collector. Only accounts with the collector role can sign in here.
     */
    public function collectorLogin(Request $request): RedirectResponse
    {
        // Check that an email and password were entered.
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        // Wrong details or not a collector: show an error.
        if (! Auth::attempt([...$credentials, 'role' => 'collector'], $request->boolean('remember'))) {
            return back()->withErrors([
                'email' => 'These credentials do not belong to an active collector account.',
            ])->onlyInput('email');
        }

        // New session ID after signing in, to prevent session hijacking.
        $request->session()->regenerate();

        return redirect()->route('collector.dashboard');
    }

    /**
     * Show the main sign-in page for admins and vendors.
     */
    public function showLogin(): View
    {
        return view('auth.login');
    }

    /**
     * Show the first-time password page for an imported vendor.
     */
    public function showVendorPasswordSetup(Request $request): View|RedirectResponse
    {
        // The vendor was identified on the login page and remembered in the session.
        $user = User::query()->find($request->session()->get('vendor_password_setup_user_id'));
        if (! $user?->must_set_password || $user->role !== 'vendor' || ! $user->vendor()->exists()) {
            return redirect()->route('login')->withErrors(['email' => 'Enter the email address provided by market administration to begin account setup.']);
        }

        return view('auth.vendor-password-setup', ['email' => $user->email]);
    }

    /**
     * Finish first-time setup for an invited vendor, then start an authenticated session.
     */
    public function completeVendorPasswordSetup(Request $request): RedirectResponse
    {
        // Check the new password.
        $validated = $request->validate([
            'password' => ['required', 'string', 'confirmed', Password::min(12), function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('The password must be no more than 72 bytes.');
                }
            }],
        ]);

        // The setup session must still belong to an imported vendor.
        $user = User::query()->find($request->session()->get('vendor_password_setup_user_id'));
        if (! $user?->must_set_password || $user->role !== 'vendor' || ! $user->vendor()->exists()) {
            $request->session()->forget('vendor_password_setup_user_id');

            return redirect()->route('login')->withErrors(['email' => 'Your account setup session expired. Enter your email to try again.']);
        }

        // Save the password, then sign the vendor in.
        $user->update([
            'password' => Hash::make($validated['password']),
            'must_set_password' => false,
        ]);
        $request->session()->forget('vendor_password_setup_user_id');
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('vendor.dashboard')->with('success', 'Your password is ready. Welcome to StallTrack.');
    }

    /**
     * Authenticate the user, route invited vendors through password setup, and send approved users to their role dashboard.
     */
    public function login(Request $request): RedirectResponse
    {
        // Check the email and the optional password.
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['nullable', 'string', 'max:1024'],
        ]);

        // Imported vendors with no password yet go to the password setup page.
        $user = User::query()->where('email', strtolower($credentials['email']))->first();
        if ($user?->must_set_password && $user->role === 'vendor' && $user->vendor()->exists()) {
            $request->session()->put('vendor_password_setup_user_id', $user->id);
            $request->session()->regenerate();

            return redirect()->route('vendor.password.setup');
        }

        // Everyone else must enter a password.
        if (blank($credentials['password'] ?? null)) {
            return back()->withErrors(['password' => 'Enter your password to sign in.'])->onlyInput('email');
        }

        // Wrong email or password: show an error.
        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors([
                'email' => 'Those credentials do not match our records.',
            ])->onlyInput('email');
        }

        $user = $request->user();

        // Vendors cannot sign in until the admin approves their account.
        if ($user->role === 'vendor' && $user->vendor?->approval_status !== 'Approved') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'email' => 'Your vendor account has not been approved yet. Please wait at least 24 hours for admin approval.',
            ])->onlyInput('email');
        }

        // New session ID after signing in, to prevent session hijacking.
        $request->session()->regenerate();

        // Open the right dashboard for the user's role.
        return redirect()->route(match ($user->role) {
            'vendor' => 'vendor.dashboard',
            'collector' => 'collector.dashboard',
            default => 'dashboard',
        });
    }

    /**
     * Show the vendor registration form, if registration is switched on.
     */
    public function showRegistration(): View
    {
        abort_unless(config('security.registration_enabled'), 404);

        return view('auth.register');
    }

    /**
     * Create a vendor login and matching pending vendor record together so neither can be left without the other.
     */
    public function register(Request $request): RedirectResponse
    {
        // Registration can be switched off on the server.
        abort_unless(config('security.registration_enabled'), 404);

        // Check the registration details.
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email', 'unique:vendors,email'],
            'mobile_number' => ['required', 'string', 'digits:10'],
            'password' => ['required', 'string', 'max:12', 'confirmed', Password::min(12), function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('The password must be no more than 72 bytes.');
                }
            }],
            'password_confirmation' => ['required', 'string'],
            'terms' => ['accepted'],
        ], [
            'mobile_number.digits' => 'Enter the 10 digits after +63.',
        ]);

        // Create the login account and its vendor record together, marked Pending.
        $user = DB::transaction(function () use ($validated): User {
            $user = User::create([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'email' => $validated['email'],
                'mobile_number' => '+63'.$validated['mobile_number'],
                'password' => Hash::make($validated['password']),
                'role' => 'vendor',
            ]);

            Vendor::create([
                'user_id' => $user->id,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'contact_number' => $user->mobile_number,
                'status' => 'Pending',
                'approval_status' => 'Pending',
            ]);

            return $user;
        });

        // Back to login with a "waiting for approval" message.
        return redirect()->route('login')->with('status', 'Your account has been created and is awaiting admin approval.');
    }

    /**
     * Build the admin overview from current stall, bill, and confirmed payment records.
     */
    public function dashboard(Request $request): View
    {
        // Optional search text.
        $request->validate(['search' => ['nullable', 'string', 'max:100']]);

        // Show the admin dashboard with market totals and recent activity.
        return view('admin.dashboard', [
            'vendors' => Vendor::latest()->get(),
            'totalStalls' => Stall::count(),
            'occupiedStalls' => Stall::where('status', 'Occupied')->count(),
            'availableStalls' => Stall::where('status', 'Available')->count(),
            'collectedMonthly' => Payment::where('status', 'Paid')->whereBetween('paid_at', [today()->startOfMonth(), today()->endOfMonth()])->sum('amount'),
            'outstandingTotal' => Bill::sum('amount') - Bill::sum('paid_amount'),
            'dueToday' => Bill::outstanding()->whereDate('due_date', today())->count(),
            'overdueCount' => Bill::outstanding()->whereDate('due_date', '<', today())->count(),
            'outstandingBills' => Bill::with('vendor')->search($request->input('search'))->outstanding()->orderBy('due_date')->orderBy('id')->limit(8)->get(),
            'overdueBills' => Bill::with('vendor')->search($request->input('search'))->outstanding()->whereDate('due_date', '<', today())->orderBy('due_date')->limit(8)->get(),
        ]);
    }

    /**
     * Show a vendor their assigned stall, outstanding balance, and recent payment activity.
     */
    public function vendorDashboard(): View
    {
        // The signed-in vendor.
        $vendor = $this->currentVendor();

        // Show the vendor dashboard with bills, payments and announcements.
        return view('vendor.dashboard', [
            'announcements' => Announcement::published()->orderByDesc('is_pinned')
                ->orderByDesc('published_at')->orderByDesc('id')->paginate(5, ['*'], 'announcements_page'),
            'vendor' => $vendor,
            'bills' => Bill::where('vendor_id', $vendor?->id ?? 0)
                ->with(['payments' => fn ($query) => $query->where('status', 'Paid')->orderBy('paid_at')->orderBy('id')])
                ->outstanding()->orderBy('due_date')->get(),
            'payments' => Payment::where('vendor_id', $vendor?->id ?? 0)
                ->latest('paid_at')->get(),
        ]);
    }

    /**
     * Announcements page with the list and an empty form.
     */
    public function announcements(Request $request): View
    {
        return view('admin.announcements', [
            'announcements' => $this->announcementListing($request),
            'announcement' => new Announcement,
        ]);
    }

    /**
     * Announcements page with the chosen announcement loaded for editing.
     */
    public function editAnnouncement(Request $request, Announcement $announcement): View
    {
        return view('admin.announcements', [
            'announcements' => $this->announcementListing($request),
            'announcement' => $announcement,
        ]);
    }

    /**
     * Save a new announcement written by the signed-in admin.
     */
    public function storeAnnouncement(Request $request): RedirectResponse
    {
        Announcement::create([...$this->announcementData($request), 'user_id' => $request->user()->id]);

        return redirect()->route('announcements')->with('success', 'Announcement saved.');
    }

    /**
     * Save changes to an announcement.
     */
    public function updateAnnouncement(Request $request, Announcement $announcement): RedirectResponse
    {
        $announcement->update($this->announcementData($request, $announcement));

        return redirect()->route('announcements')->with('success', 'Announcement updated.');
    }

    /**
     * Turn an announcement back into a draft so vendors no longer see it.
     */
    public function unpublishAnnouncement(Announcement $announcement): RedirectResponse
    {
        $announcement->update(['published_at' => null]);

        return redirect()->route('announcements')->with('success', 'Announcement unpublished. It is now a draft.');
    }

    /**
     * @return array{title: string, message: string, is_pinned: bool, expires_at: ?Carbon, published_at: ?Carbon}
     */
    private function announcementData(Request $request, ?Announcement $announcement = null): array
    {
        // Check the title, message and dates.
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:10000'],
            'status' => ['required', 'in:Draft,Published'],
            'expires_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'is_pinned' => ['sometimes', 'boolean'],
        ]);

        return [
            'title' => $validated['title'],
            'message' => $validated['message'],
            'is_pinned' => $request->boolean('is_pinned'),
            'expires_at' => empty($validated['expires_at']) ? null : Carbon::parse($validated['expires_at'])->endOfDay(),
            'published_at' => $validated['status'] === 'Published' ? ($announcement?->published_at ?? now()) : null,
        ];
    }

    /**
     * Vendor's "My stall" page: their active rental and stall details.
     */
    public function vendorStall(): View
    {
        $vendor = $this->currentVendor();
        // Use the active rental's stall, or fall back to the stall number on the vendor record.
        $rental = $vendor?->rentals()->with('stall')->where('status', 'Active')->orderByDesc('start_date')->first();
        $stall = $rental?->stall ?? Stall::where('stall_number', $vendor?->stall_number)->first();

        return view('vendor.stall', compact('vendor', 'rental', 'stall'));
    }

    /**
     * Vendor's "Record payment" page.
     */
    public function createVendorPayment(): View
    {
        $vendor = $this->currentVendor();
        // Bills that still have money owed, earliest due first.
        $bills = Bill::where('vendor_id', $vendor?->id ?? 0)->outstanding()->orderBy('due_date')->get();
        // E-Wallet channels that are switched on and have a QR code.
        $paymentChannels = PaymentChannel::query()
            ->where('is_enabled', true)
            ->whereNotNull('qr_path')
            ->orderByDesc('is_default')
            ->orderBy('provider')
            ->get();
        // An earlier e-wallet payment that still needs its receipt, if any.
        $proofTargetPayment = $this->paymentAwaitingProof($vendor?->id ?? 0)->first();

        // Used to show the right message when there is nothing to pay.
        $hasBeenBilled = $bills->isNotEmpty() || ($vendor?->bills()->exists() ?? false);
        $hasActiveRental = $vendor?->rentals()->active()->exists() ?? false;

        return view('vendor.payment-create', compact('vendor', 'bills', 'paymentChannels', 'proofTargetPayment', 'hasBeenBilled', 'hasActiveRental'));
    }

    /**
     * The vendor's latest pending e-wallet submission that still needs its account details and transaction reference.
     *
     * @return Builder<Payment>
     */
    private function paymentAwaitingProof(int $vendorId): Builder
    {
        return Payment::query()
            ->where('vendor_id', $vendorId)
            ->where('status', Payment::STATUS_PENDING_VERIFICATION)
            ->where('payment_method', '!=', 'Cash')
            ->whereNull('reference_number')
            ->latest('id');
    }

    /**
     * The vendor's e-wallet payments still pending verification, whose receipt and reference can still be uploaded or replaced.
     *
     * @return Builder<Payment>
     */
    private function paymentAcceptingProof(int $vendorId): Builder
    {
        return Payment::query()
            ->where('vendor_id', $vendorId)
            ->where('status', Payment::STATUS_PENDING_VERIFICATION)
            ->where('payment_method', '!=', 'Cash');
    }

    /**
     * Save the e-wallet account details, transaction reference and (if needed) receipt.
     * When the vendor picks a payment (payment_id), they go to that pending e-wallet payment.
     * They are attached to the vendor's latest e-wallet submission still missing a reference; if there is none,
     * they become a new pending e-wallet submission for the oldest outstanding bill.
     */
    public function storeVendorPaymentProof(Request $request): RedirectResponse
    {
        // Only signed-in vendors can upload receipts.
        $vendor = $this->currentVendor();
        abort_unless($vendor, 403);

        // The vendor may pick which pending e-wallet payment the receipt is for.
        $chosenPaymentId = $request->integer('payment_id') ?: null;
        $targetPayment = $chosenPaymentId
            ? $this->paymentAcceptingProof($vendor->id)->find($chosenPaymentId)
            : $this->paymentAwaitingProof($vendor->id)->first();
        if ($chosenPaymentId && ! $targetPayment) {
            throw ValidationException::withMessages(['payment_id' => 'Receipts can only be uploaded for your e-wallet payments that are still pending verification.']);
        }
        // With no matching payment, this upload becomes a new e-wallet submission, which needs an unpaid bill.
        $isNewSubmission = $targetPayment === null;
        if ($isNewSubmission && ! Bill::where('vendor_id', $vendor->id)->outstanding()->exists()) {
            throw ValidationException::withMessages([
                'amount' => 'All your bills have been paid. There are no outstanding bills to submit a payment for.',
            ]);
        }

        // Check the receipt image, reference number and amount.
        $validated = $request->validate([
            'amount' => [Rule::requiredIf($isNewSubmission), 'nullable', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'numeric', 'min:0.01', 'max:99999999.99'],
            'account_name' => ['required', 'string', 'max:120'],
            'reference_number' => ['required', 'string', 'max:100'],
            'proof' => [Rule::requiredIf($isNewSubmission || blank($targetPayment?->proof_path)), 'nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);

        // Save the image in private storage.
        $proofPath = null;
        if (isset($validated['proof'])) {
            $proofPath = $validated['proof']->store('vendor-payment-proofs/'.$vendor->id, ['disk' => config('filesystems.payment_proof_disk')]);
            if (! is_string($proofPath)) {
                throw ValidationException::withMessages(['proof' => 'The payment proof could not be stored. Please try again.']);
            }
        }

        // Attach the receipt to the payment, or create a new submission, all or nothing.
        try {
            [$payment, $replacedProofPath] = DB::transaction(function () use ($validated, $vendor, $proofPath, $isNewSubmission, $chosenPaymentId): array {
                $referenceNumber = trim($validated['reference_number']);
                $payment = $chosenPaymentId
                    ? $this->paymentAcceptingProof($vendor->id)->lockForUpdate()->find($chosenPaymentId)
                    : $this->paymentAwaitingProof($vendor->id)->lockForUpdate()->first();

                if (! $payment && ! $isNewSubmission) {
                    throw ValidationException::withMessages(['reference_number' => 'Your e-wallet payment was already updated. Please use Upload receipt on your Payments page again.']);
                }

                if (Payment::eWalletReferenceIsTaken($referenceNumber, $payment?->id)) {
                    throw ValidationException::withMessages(['reference_number' => 'This transaction reference number has already been submitted. Check the reference on your e-wallet receipt.']);
                }

                if ($payment) {
                    $replacedProofPath = $proofPath ? $payment->proof_path : null;
                    $payment->update([
                        'account_name' => $validated['account_name'],
                        'reference_number' => $referenceNumber,
                        'proof_path' => $proofPath ?? $payment->proof_path,
                    ]);

                    return [$payment, $replacedProofPath];
                }

                $bill = Bill::where('vendor_id', $vendor->id)->outstanding()->orderBy('due_date')->orderBy('id')->lockForUpdate()->first();
                if (! $bill) {
                    throw ValidationException::withMessages([
                        'amount' => 'All your bills have been paid. There are no outstanding bills to submit a payment for.',
                    ]);
                }
                $this->ensureAmountFitsUnreservedBalance($bill, (string) $validated['amount']);

                $payment = Payment::create([
                    'vendor_id' => $vendor->id,
                    'vendor_name' => $vendor->name,
                    'amount' => Bill::decimal(Bill::cents((string) $validated['amount'])),
                    'paid_at' => today(),
                    'payment_method' => PaymentChannel::where('is_enabled', true)->orderByDesc('is_default')->value('provider') ?? 'E-Wallet',
                    'reference_number' => $referenceNumber,
                    'account_name' => $validated['account_name'],
                    'proof_path' => $proofPath,
                    'submission_bill_id' => $bill?->id,
                    'status' => Payment::STATUS_PENDING_VERIFICATION,
                    'notes' => 'Vendor uploaded e-wallet payment proof for Market Administration review.',
                ]);

                return [$payment, null];
            });
        } catch (\Throwable $exception) {
            // If saving failed, delete the uploaded image.
            if ($proofPath) {
                Payment::proofDisk()->delete($proofPath);
            }

            throw $exception;
        }

        // Delete the old image when a receipt was replaced.
        if ($replacedProofPath) {
            Payment::proofDisk()->delete($replacedProofPath);
        }
        // Tell every admin there is a payment to review.
        $payment->load('submissionBill');
        foreach (User::where('role', 'admin')->lazyById() as $admin) {
            $admin->notify(new VendorPaymentSubmitted($payment));
        }
        if ($payment->wasRecentlyCreated) {
            $vendor->notify(new EWalletPaymentSubmitted($payment));
        }

        // Back to Payments with a confirmation.
        return redirect()->route('vendor.payments')
            ->with('success', 'Payment proof uploaded. Market Administration will check it before approving your payment.')
            ->with('submitted_payment_id', $payment->id);
    }

    /**
     * Reject a vendor payment larger than what is still unpaid on the bill once the vendor's other
     * submissions awaiting review are set aside. Call inside the transaction that locked the bill.
     */
    private function ensureAmountFitsUnreservedBalance(Bill $bill, string $amount): void
    {
        // Money already waiting in other pending submissions is set aside.
        $awaitingReviewCents = $bill->awaitingReviewCents();
        $payableCents = max(0, Bill::cents($bill->balance) - $awaitingReviewCents);

        // The amount must fit what is left after those pending submissions.
        if (Bill::cents($amount) <= $payableCents) {
            return;
        }

        throw ValidationException::withMessages(['amount' => $awaitingReviewCents > 0
            ? 'You can pay up to PHP '.number_format($payableCents / 100, 2).' right now. Your remaining balance is PHP '.number_format((float) $bill->balance, 2).', and PHP '.number_format($awaitingReviewCents / 100, 2).' of it is already waiting for Market Administration to confirm.'
            : 'The amount cannot be more than your remaining balance of PHP '.number_format((float) $bill->balance, 2).'.']);
    }

    /**
     * Confirmation page after a vendor submits a payment (own payments only).
     */
    public function showVendorPaymentSubmission(Payment $payment): View
    {
        abort_unless($payment->vendor_id === $this->currentVendor()?->id, 404);

        return view('vendor.payment-submitted', compact('payment'));
    }

    /**
     * Vendor's official receipt page, available only after the payment is confirmed.
     */
    public function showVendorPaymentReceipt(Payment $payment): View
    {
        abort_unless($payment->vendor_id === $this->currentVendor()?->id && $payment->hasOfficialReceipt(), 404);

        // Remember that the vendor has seen this receipt.
        if ($payment->receipt_viewed_at === null) {
            $payment->update(['receipt_viewed_at' => now()]);
        }

        return view('vendor.payment-receipt', ['payment' => $payment->load(['bill', 'recorder', 'submissionBill', 'vendor'])]);
    }

    /**
     * Vendor's Payments page: billing periods, payment history and filters.
     */
    public function vendorPayments(Request $request): View
    {
        $vendor = $this->currentVendor();
        $vendorId = $vendor?->id ?? 0;
        // The next bill due and the latest confirmed receipt.
        $nextDueBill = Bill::where('vendor_id', $vendorId)->outstanding()->orderBy('due_date')->first();
        $latestReceipt = Payment::where('vendor_id', $vendorId)->where('status', 'Paid')->latest('paid_at')->latest('id')->first();
        // Years that have payments, for the year filter (SQLite and MySQL use different date functions).
        $paymentYearExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%Y', paid_at) AS INTEGER)"
            : 'YEAR(paid_at)';
        $years = Payment::where('vendor_id', $vendorId)->selectRaw($paymentYearExpression.' as payment_year')
            ->distinct()->orderByDesc('payment_year')->pluck('payment_year')->filter()->values();

        // Always include the current year.
        if (! $years->contains((int) now()->format('Y'))) {
            $years->prepend((int) now()->format('Y'));
        }

        // Show the page with the filtered payments.
        return view('vendor.payments', [
            'vendor' => $vendor,
            'currentBalance' => Bill::where('vendor_id', $vendorId)->outstanding()->get()
                ->sum(fn (Bill $bill): float => (float) $bill->balance),
            'totalPaid' => Payment::where('vendor_id', $vendorId)->where('status', 'Paid')->sum('amount'),
            'latestReceipt' => $latestReceipt,
            'nextDueBill' => $nextDueBill,
            'years' => $years,
            'filters' => $request->only(['search', 'year', 'month', 'status']),
            'bills' => Bill::where('vendor_id', $vendorId)
                ->with(['payments' => fn ($query) => $query->where('status', 'Paid')->orderBy('paid_at')->orderBy('id')])
                ->orderByDesc('period_start')->paginate(10, ['*'], 'bills_page'),
            'payments' => $this->vendorPaymentQuery($request, $vendor)
                ->latest('paid_at')->latest('id')->paginate(10)->withQueryString(),
        ]);
    }

    /**
     * Download the vendor's filtered payment history as a CSV file.
     */
    public function exportVendorPayments(Request $request): StreamedResponse
    {
        $vendor = $this->currentVendor();
        $payments = $this->vendorPaymentQuery($request, $vendor)->with(['bill', 'submissionBill'])->orderBy('paid_at')->orderBy('id');

        // Write the CSV straight to the browser.
        return response()->streamDownload(function () use ($payments): void {
            $stream = fopen('php://output', 'w');

            fputcsv($stream, ['Receipt', 'Date received', 'Period covered', 'Amount', 'Status']);

            // One row per payment.
            foreach ($payments->cursor() as $payment) {
                $bill = $payment->bill ?? $payment->submissionBill;
                $period = $bill
                    ? $bill->period_start->format('M d, Y').' - '.$bill->period_end->format('M d, Y')
                    : 'Not assigned to a bill';
                fputcsv($stream, [
                    $payment->receipt_number,
                    $payment->paid_at->format('Y-m-d'),
                    $period,
                    number_format((float) $payment->amount, 2, '.', ''),
                    $payment->status,
                ]);
            }

            fclose($stream);
        }, 'stalltrack-payment-statement.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Record a vendor's payment submission without treating it as money received.
     * Cash waits for collection confirmation; e-wallet payments wait for staff verification.
     */
    public function storeVendorPayment(Request $request): RedirectResponse
    {
        // E-Wallet channels currently accepting payments.
        $paymentChannels = PaymentChannel::query()
            ->where('is_enabled', true)
            ->whereNotNull('qr_path')
            ->get();
        $eWalletProviders = $paymentChannels->pluck('provider')->all();

        // Check the bill, amount, date, payment method, optional receipt and confirmation.
        $validated = $request->validate([
            'bill_id' => ['required', 'integer'],
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'numeric', 'min:0.01', 'max:99999999.99'],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'payment_method' => ['required', 'string', Rule::in(['Cash', ...$eWalletProviders])],
            'proof' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'confirmed' => ['accepted'],
        ], [
            'bill_id.required' => 'You can submit a payment once a bill has been issued.',
        ]);

        // Only signed-in vendors can submit payments.
        $vendor = $this->currentVendor();
        abort_unless($vendor, 403);

        // Save any uploaded receipt, then record the submission, all or nothing.
        $proofPath = null;
        try {
            if (isset($validated['proof'])) {
                $proofPath = $validated['proof']->store('vendor-payment-proofs/'.$vendor->id, ['disk' => config('filesystems.payment_proof_disk')]);

                if (! is_string($proofPath)) {
                    throw new \RuntimeException('The payment proof could not be stored.');
                }
            }

            $payment = DB::transaction(function () use ($validated, $vendor, $proofPath): Payment {
                $bill = Bill::where('vendor_id', $vendor->id)->lockForUpdate()->findOrFail($validated['bill_id']);

                if (Bill::cents($bill->balance) <= 0) {
                    throw ValidationException::withMessages(['bill_id' => 'This billing period is already fully paid. No further payment is needed.']);
                }

                $this->ensureAmountFitsUnreservedBalance($bill, (string) $validated['amount']);

                if ($validated['payment_method'] === 'Cash'
                    && Payment::where('vendor_id', $vendor->id)
                        ->where('submission_bill_id', $bill->id)
                        ->where('payment_method', 'Cash')
                        ->where('status', 'Recorded')
                        ->exists()) {
                    throw ValidationException::withMessages(['bill_id' => 'A cash payment for this bill is already awaiting collection.']);
                }

                $amountCents = Bill::cents((string) $validated['amount']);
                $amountReceivedCents = $validated['payment_method'] === 'Cash' ? $amountCents : null;

                return Payment::create([
                    'vendor_id' => $vendor->id,
                    'vendor_name' => $vendor->name,
                    'amount' => Bill::decimal($amountCents),
                    'amount_received' => $amountReceivedCents === null ? null : Bill::decimal($amountReceivedCents),
                    'change_amount' => $amountReceivedCents === null ? null : Bill::decimal(max(0, $amountReceivedCents - $amountCents)),
                    'remaining_balance' => $amountReceivedCents === null ? null : Bill::decimal(max(0, $amountCents - $amountReceivedCents)),
                    'paid_at' => $validated['paid_at'],
                    'payment_method' => $validated['payment_method'],
                    'proof_path' => $proofPath,
                    'submission_bill_id' => $bill->id,
                    'status' => $validated['payment_method'] === 'Cash' ? 'Recorded' : 'Pending Verification',
                    'notes' => $validated['payment_method'] === 'Cash'
                        ? 'Vendor will pay cash to Market Administration for confirmation.'
                        : 'Vendor submitted this e-wallet payment for Market Administration review.',
                ]);
            });
        } catch (\Throwable $exception) {
            // If saving failed, delete the uploaded image.
            if ($proofPath) {
                Payment::proofDisk()->delete($proofPath);
            }

            throw $exception;
        }

        // Tell every admin there is a payment to review.
        $payment->load('submissionBill');

        foreach (User::where('role', 'admin')->lazyById() as $admin) {
            $admin->notify(new VendorPaymentSubmitted($payment));
        }

        // For cash, also tell every collector to expect a collection.
        if ($payment->payment_method === 'Cash') {
            foreach (User::where('role', 'collector')->lazyById() as $collector) {
                $collector->notify(new CashPaymentSelected($payment));
            }
        } else {
            $vendor->notify(new EWalletPaymentSubmitted($payment));
        }

        // Show the submission confirmation page.
        return redirect()->route('vendor.payment.submitted', $payment)->with('submitted_payment_id', $payment->id);
    }

    /**
     * Page for adding a new vendor.
     */
    public function createVendor(): View
    {
        return view('admin.vendors.create');
    }

    /**
     * One vendor's profile with rentals, bills and payments.
     */
    public function showVendor(Vendor $vendor): View
    {
        return view('admin.vendors.show', [
            'vendor' => $vendor,
            'payments' => $vendor->payments()->latest('paid_at')->get(),
            'hasLinkedStall' => filled($vendor->stall_number) || $vendor->rentals()->active()->exists(),
            'hasDeletionHistory' => $vendor->bills()->exists() || $vendor->payments()->exists() || $vendor->rentals()->exists(),
        ]);
    }

    /**
     * Edit form for a vendor.
     */
    public function editVendor(Vendor $vendor): View
    {
        return view('admin.vendors.edit', ['vendor' => $vendor]);
    }

    /**
     * Update a vendor's contact details and status. Rentals and stalls are changed only from the Rentals page.
     */
    public function updateVendor(Request $request, Vendor $vendor): RedirectResponse
    {
        // Check the edited vendor details.
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255', 'unique:vendors,email,'.$vendor->id],
            'residential_address' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', 'in:Active,Inactive'],
        ]);

        // Save the vendor and its login account together.
        DB::transaction(function () use ($validated, $vendor): void {
            Vendor::query()->lockForUpdate()->findOrFail($vendor->id);

            // A vendor with an active rental cannot be set to Inactive.
            if ($validated['status'] === 'Inactive' && $vendor->rentals()->active()->exists()) {
                throw ValidationException::withMessages(['status' => "End this vendor's rental on the Rentals page first."]);
            }

            $vendor->update($validated);
            Payment::where('vendor_id', $vendor->id)->update(['vendor_name' => $vendor->name]);

            // Keep the login account's name and email in step with the vendor record.
            $vendorUser = $vendor->user()->where('role', 'vendor')->first();
            $vendorUser?->update(['first_name' => $vendor->first_name, 'last_name' => $vendor->last_name]);
        });

        // Log the change.
        $this->recordActivity('updated', $vendor, "Updated vendor {$vendor->name}.");

        // Return to the page the edit came from.
        if ($request->input('_form') === 'edit_vendor_modal') {
            return redirect()->route('vendors.index')->with('success', 'Vendor details and linked payment records updated.');
        }

        return redirect()->route('vendors.show', $vendor)->with('success', 'Vendor details and linked payment records updated.');
    }

    /**
     * Change a vendor's account approval and keep their status in step. A vendor who is renting stays Active until the rental is ended.
     */
    public function updateVendorApproval(Request $request, Vendor $vendor): RedirectResponse
    {
        // Accepted values: Pending, Approved or Not approved.
        $validated = $request->validate([
            'approval_status' => ['required', 'in:Pending,Approved,Not approved'],
        ]);

        // Only vendors who registered a login account can be approved.
        if ($vendor->user_id === null || $vendor->user?->role !== 'vendor') {
            throw ValidationException::withMessages([
                'approval_status' => 'This vendor does not have a registered vendor account.',
            ]);
        }

        // Save the approval and the matching vendor status.
        DB::transaction(function () use ($validated, $vendor): void {
            Vendor::query()->lockForUpdate()->findOrFail($vendor->id);

            $vendor->update([
                'approval_status' => $validated['approval_status'],
                'status' => $vendor->rentals()->active()->exists() ? 'Active' : match ($validated['approval_status']) {
                    'Approved' => 'Active',
                    'Pending' => 'Pending',
                    'Not approved' => 'Inactive',
                },
            ]);
        });
        // Log the change and go back to the same list page and filters.
        $this->recordActivity('updated', $vendor, "Changed {$vendor->name}'s account approval to {$validated['approval_status']}.");

        $statusLabel = $validated['approval_status'] === 'Approved' ? 'Active' : $validated['approval_status'];

        return redirect()->route('vendors.index', array_filter($request->query(), fn ($value, $key): bool => in_array($key, ['search', 'contract_status', 'page'], true) && is_string($value) && $value !== '', ARRAY_FILTER_USE_BOTH))
            ->with('success', "{$vendor->name}'s account status is now {$statusLabel}.");
    }

    /**
     * Delete a vendor with no stall, rentals, bills or payments.
     */
    public function destroyVendor(Vendor $vendor): RedirectResponse
    {
        $vendorName = $vendor->name;
        $vendorId = $vendor->id;
        // Lock the vendor while it is checked and deleted.
        DB::transaction(function () use ($vendor): void {
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($vendor->id);

            // Not allowed while the vendor still has a stall or active rental.
            if ($vendor->stall_number !== null || $vendor->rentals()->active()->exists()) {
                throw ValidationException::withMessages([
                    'vendor' => 'This vendor is still linked to a stall. Unassign the vendor from the stall before deleting the account.',
                ]);
            }

            // Not allowed once there is any rental, bill or payment history.
            if ($vendor->rentals()->exists() || $vendor->payments()->exists() || $vendor->bills()->exists()) {
                throw ValidationException::withMessages([
                    'vendor' => 'This vendor has rental or payment history and cannot be deleted. Set the vendor to inactive instead.',
                ]);
            }

            $vendor->user()->where('role', 'vendor')->delete();
            $vendor->delete();
        });

        // Log the deletion.
        $this->recordActivity('deleted', null, "Deleted vendor {$vendorName}.", ['vendor_id' => $vendorId]);

        return redirect()->route('vendors.index')->with('success', 'Vendor account deleted.');
    }

    /**
     * Admin records a payment directly from a vendor's profile.
     */
    public function storeVendorPaymentForAdmin(Request $request, Vendor $vendor): RedirectResponse
    {
        // Check the payment details.
        $validated = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'numeric', 'min:0.01', 'max:99999999.99'],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        // Save it and log it.
        $payment = Payment::create([...$validated, 'vendor_id' => $vendor->id, 'vendor_name' => $vendor->name]);
        $this->recordActivity('created', $vendor, "Recorded payment for {$vendor->name}.", ['receipt_number' => $payment->receipt_number]);

        return redirect()->route('vendors.show', $vendor)->with('success', 'Payment recorded and reflected in the vendor portal. Receipt '.$payment->receipt_number.' was generated automatically.');
    }

    /**
     * Apply a recorded payment to the vendor's oldest unpaid bill and mark it paid.
     */
    public function markVendorPaymentAsPaid(Request $request, Vendor $vendor, Payment $payment): RedirectResponse
    {
        // Admins only, and the payment must belong to this vendor.
        abort_unless($request->user()->role === 'admin', 403);
        abort_unless($payment->vendor_id === $vendor->id, 404);

        // Lock the payment and find a bill it fits into.
        $bill = DB::transaction(function () use ($payment, $vendor): Bill {
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            // Only unassigned payments that were recorded but not yet applied qualify.
            if ($payment->bill_id || $payment->status !== 'Recorded') {
                throw ValidationException::withMessages(['payment' => $payment->status === Payment::STATUS_PENDING_VERIFICATION
                    ? 'Review e-wallet payments on the E-Wallet payment review page.'
                    : 'Use the bill payment history to manage this receipt. Only unconfirmed payments can be marked paid.']);
            }

            $bill = Bill::where('vendor_id', $vendor->id)->outstanding()
                ->when($payment->submission_bill_id, fn ($bills) => $bills->whereKey($payment->submission_bill_id))
                ->orderBy('due_date')->orderBy('id')
                ->lockForUpdate()
                ->first();
            // There must be an unpaid bill, and the payment cannot be larger than its balance.
            if (! $bill) {
                throw ValidationException::withMessages(['payment' => 'There is no outstanding bill for this payment. Create or send the bill first, then mark the payment as paid.']);
            }
            if (Bill::cents((string) $payment->amount) > Bill::cents($bill->balance)) {
                throw ValidationException::withMessages(['payment' => 'This payment is larger than the remaining balance of PHP '.number_format((float) $bill->balance, 2).' on bill #'.$bill->id.'.']);
            }

            $payment->update(['status' => Payment::STATUS_APPROVED, 'bill_id' => $bill->id, 'recorded_by' => auth()->id()]);
            $bill->syncPaidAmount();
            $this->recordActivity('updated', $vendor, "Marked payment {$payment->receipt_number} as paid and applied it to bill #{$bill->id}.");

            return $bill;
        });

        // Tell the vendor and go back to their profile.
        $payment->refresh()->load(['bill', 'vendor']);
        $payment->vendor?->notify(new CollectionRecorded($payment, $payment->payment_method ?: 'Payment'));

        return redirect()->route('vendors.show', $vendor)->with('success', 'Payment marked as paid. Remaining balance on bill #'.$bill->id.': PHP '.number_format((float) $bill->balance, 2).'.');
    }

    /**
     * List vendors matching the search and status. The page's live search requests this same view; the summary always covers every vendor.
     */
    public function vendors(Request $request): View|JsonResponse
    {
        // Check the search and filter values.
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'contract_status' => ['nullable', 'in:Active,Pending,Inactive'],
        ]);
        // Newest vendors first.
        $query = Vendor::with('user')->latest()->latest('id');
        $search = trim((string) $request->input('search', ''));

        // Search by name, email, phone or stall, matching the text literally.
        if ($search !== '') {
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(fn ($vendors) => $vendors->whereRaw("CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("market_section LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("stall_number LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("email LIKE ? ESCAPE '!'", [$term]));
        }

        // Optional contract status filter.
        if ($request->filled('contract_status')) {
            $query->where('status', $request->input('contract_status'));
        }

        // 10 vendors per page.
        $vendors = $query->paginate(10)->withQueryString();

        // Live search on the page asks for JSON instead of HTML.
        if ($request->expectsJson()) {
            return response()->json([
                'data' => $vendors->getCollection()->map(fn (Vendor $vendor): array => [
                    'id' => $vendor->id,
                    'name' => $vendor->name,
                    'market_section' => $vendor->market_section ?: 'Market Vendor',
                    'contact_number' => $vendor->contact_number ?: '+63 917 555 0192',
                    'stall_number' => $vendor->stall_number,
                    'monthly_rent' => number_format((float) ($vendor->monthly_rent ?: 3500), 0),
                    'status' => $vendor->status === 'Active' ? 'Active' : 'Pending Review',
                    'approval_status' => $vendor->approval_status,
                ])->values(),
                'current_page' => $vendors->currentPage(),
                'last_page' => $vendors->lastPage(),
                'total' => $vendors->total(),
                'from' => $vendors->firstItem(),
                'to' => $vendors->lastItem(),
            ]);
        }

        // Count each vendor's rentals, bills and payments, used to decide whether they can be deleted.
        $vendors->getCollection()->loadCount([
            'bills',
            'payments',
            'rentals',
            'rentals as active_rentals_count' => fn ($rentals) => $rentals->active(),
        ]);

        // Show the Vendors page with summary numbers.
        return view('admin.vendors.index', [
            'vendors' => $vendors,
            'registeredVendors' => Vendor::count(),
            'activeVendors' => Vendor::where('status', 'Active')->count(),
            'pendingApplications' => Vendor::where('approval_status', 'Pending')->count(),
            'monthlyRentVolume' => Vendor::sum('monthly_rent'),
        ]);
    }

    /**
     * Stalls page with search, status filter and status counts.
     */
    public function stalls(Request $request): View
    {
        // Check the search and filter values.
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:Available,Occupied,Inactive'],
            'section' => ['nullable', 'string', 'max:100'],
        ]);
        // Stalls ordered by number, with rental counts.
        $query = Stall::query()
            ->addSelect(['assigned_vendor_name' => Vendor::query()
                ->selectRaw(match (DB::connection()->getDriverName()) {
                    'sqlite' => "TRIM(first_name || ' ' || last_name)",
                    default => "TRIM(CONCAT(first_name, ' ', last_name))",
                })
                ->whereColumn('vendors.stall_number', 'stalls.stall_number')
                ->latest('id')
                ->limit(1)])
            ->with(['rentals' => fn ($rentalQuery) => $rentalQuery->active()->with('vendor')])
            ->withCount('rentals')
            ->orderBy('stall_number');

        // Optional search by stall number, section, location or type.
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($stallQuery) use ($search): void {
                $stallQuery->where('stall_number', 'like', "%{$search}%")
                    ->orWhere('market_section', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%");
            });
        }

        // Optional status filter.
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        // How many stalls have each status.
        $stallCounts = Stall::query()
            ->selectRaw('count(*) as total')
            ->selectRaw("sum(status = 'Occupied') as occupied")
            ->selectRaw("sum(status = 'Available') as available")
            ->selectRaw("sum(status = 'Inactive') as inactive")
            ->first();

        // Show the Stalls page.
        return view('admin.stalls.index', [
            'stalls' => $query->when($request->filled('section'), fn ($stalls) => $stalls->where('market_section', $request->input('section')))->paginate(10)->withQueryString(),
            'sections' => Stall::distinct()->orderBy('market_section')->pluck('market_section'),
            'stallCounts' => $stallCounts,
            'availableStalls' => Stall::where('status', 'Available')->orderBy('stall_number')->get(),
        ]);
    }

    /**
     * Add one stall from the Stalls page.
     */
    public function storeStall(Request $request): RedirectResponse
    {
        // Check the stall details.
        $validated = $request->validate([
            'stall_number' => ['nullable', 'string', 'max:20', 'unique:stalls,stall_number'],
            'market_section' => ['required', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'stall_type' => ['nullable', 'string', 'max:50'],
            'length_m' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'width_m' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'rate_per_sqm' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'status' => ['required', 'in:Available,Occupied,Inactive'],
        ]);

        // Work out the monthly rate, give the stall a unique number, save it and log it.
        $validated = $this->calculateStallRate($validated);
        $stall = $this->createStallWithUniqueNumber($validated);
        $this->recordActivity('created', $stall, "Created stall {$stall->stall_number}.");

        return redirect()->route('stalls')->with('success', "Stall {$stall->stall_number} registered successfully.");
    }

    /**
     * Download an empty CSV with the columns the stall import expects.
     */
    public function stallImportTemplate(): StreamedResponse
    {
        $headers = ['Market Section', 'Location/Building', 'Stall Type', 'Length', 'Width', 'Rate per square meter', 'Initial Status'];

        return response()->streamDownload(function () use ($headers): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, $headers);
            fclose($output);
        }, 'stall-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Validate each CSV row, skip invalid rows with feedback, and create valid stalls in one transaction.
     */
    public function importStalls(Request $request): RedirectResponse
    {
        // Only CSV files up to 10 MB.
        $request->validate(['stall_file' => ['required', 'file', 'mimes:csv,txt', 'max:10240']]);
        // Read the header row.
        $handle = fopen($request->file('stall_file')->getRealPath(), 'r');
        $headers = fgetcsv($handle);
        $expectedHeaders = ['market section', 'location/building', 'stall type', 'length', 'width', 'rate per square meter', 'initial status'];
        $fieldNames = ['market_section', 'location', 'stall_type', 'length_m', 'width_m', 'rate_per_sqm', 'status'];

        // The columns must match the template exactly (a BOM at the start is ignored).
        if (! is_array($headers)) {
            fclose($handle);
            throw ValidationException::withMessages(['stall_file' => 'The CSV file is empty or invalid.']);
        }

        $headers = array_map(fn ($header): string => strtolower(trim((string) $header)), $headers);
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
        if ($headers !== $expectedHeaders) {
            fclose($handle);
            throw ValidationException::withMessages(['stall_file' => 'The CSV columns must be exactly: '.implode(', ', $expectedHeaders).'. Download the template for the correct format.']);
        }

        // Read every row, skipping blank rows and rows with extra columns.
        $rows = [];
        $importErrors = [];
        $lineNumber = 1;
        while (($values = fgetcsv($handle)) !== false) {
            $lineNumber++;
            if (count(array_filter($values, fn ($value): bool => trim((string) $value) !== '')) === 0) {
                continue;
            }
            if (count($values) > count($headers)) {
                $importErrors[] = ['row' => $lineNumber, 'reason' => 'more columns than the header'];

                continue;
            }
            $rows[] = ['line' => $lineNumber, 'data' => array_combine($fieldNames, array_pad(array_slice($values, 0, count($fieldNames)), count($fieldNames), ''))];
        }
        fclose($handle);

        // Stop if the file has no data rows.
        if ($rows === []) {
            throw ValidationException::withMessages(['stall_file' => 'The CSV has no stall rows to import.']);
        }

        // Check each row and collect the errors with their line numbers.
        $validRows = [];
        foreach ($rows as $entry) {
            $row = $entry['data'];
            $row = array_map(fn ($value) => trim((string) $value) === '' ? null : trim((string) $value), $row);
            $validator = Validator::make($row, [
                'market_section' => ['required', 'string', 'max:100'],
                'location' => ['nullable', 'string', 'max:255'],
                'stall_type' => ['nullable', 'string', 'max:50'],
                'length_m' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
                'width_m' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
                'rate_per_sqm' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
                'status' => ['required', 'in:Available,Occupied,Inactive'],
            ]);

            if ($validator->fails()) {
                $importErrors[] = ['row' => $entry['line'], 'reason' => $validator->errors()->first()];

                continue;
            }
            $row['stall_number'] = null;
            $validRows[] = $this->calculateStallRate($row);
        }

        // Stop if no row is valid.
        if ($validRows === []) {
            return redirect()->route('stalls')->with('error', 'No rows could be imported.');
        }

        // Save all valid rows together.
        DB::transaction(function () use ($validRows): void {
            foreach ($validRows as $row) {
                $stall = $this->createStallWithUniqueNumber($row);
                $this->recordActivity('created', $stall, "Imported stall {$stall->stall_number}.");
            }
        });

        // Report how many were imported and list the rows that were skipped.
        $message = count($validRows).' stalls imported successfully.';
        if ($importErrors !== []) {
            $message .= ' '.count($importErrors).' row(s) skipped.';
        }

        return redirect()->route('stalls')->with('success', $message)->with('import_errors', $importErrors);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createStallWithUniqueNumber(array $attributes): Stall
    {
        $generateNumber = empty($attributes['stall_number']);
        $nextNumber = (int) Stall::query()
            ->pluck('stall_number')
            ->map(static function (?string $stallNumber): int {
                if (preg_match('/^ST-(\d+)$/', $stallNumber ?? '', $matches) !== 1) {
                    return 0;
                }

                return (int) $matches[1];
            })
            ->max() + 1;

        for ($attempt = 0; $attempt < 5; $attempt++) {
            if ($generateNumber) {
                do {
                    $attributes['stall_number'] = 'ST-'.str_pad((string) $nextNumber++, 6, '0', STR_PAD_LEFT);
                } while (Stall::where('stall_number', $attributes['stall_number'])->exists());
            }

            try {
                return DB::transaction(fn (): Stall => Stall::create($attributes));
            } catch (UniqueConstraintViolationException) {
                if (! $generateNumber) {
                    throw ValidationException::withMessages([
                        'stall_number' => 'This stall number is already in use. Please choose another number.',
                    ]);
                }
            }
        }

        throw ValidationException::withMessages([
            'stall_number' => 'A unique stall number could not be assigned. Please try saving again.',
        ]);
    }

    /**
     * Save changes to a stall.
     */
    public function updateStall(Request $request, Stall $stall): RedirectResponse
    {
        // Check the stall details.
        $validated = $request->validate([
            'stall_number' => ['required', 'string', 'max:20', 'unique:stalls,stall_number,'.$stall->id],
            'market_section' => ['required', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'stall_type' => ['nullable', 'string', 'max:50'],
            'length_m' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'width_m' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'rate_per_sqm' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'status' => ['required', 'in:Available,Occupied,Inactive'],
        ]);

        // Recalculate the monthly rate.
        $validated = $this->calculateStallRate($validated);
        // Lock the stall while it is updated.
        DB::transaction(function () use ($stall, $validated): void {
            $lockedStall = Stall::query()->lockForUpdate()->findOrFail($stall->id);
            $isAssignedToVendor = Vendor::query()
                ->where('stall_number', $lockedStall->stall_number)
                ->exists();
            $hasActiveRental = $lockedStall->rentals()->active()->exists();

            // A stall in use cannot be marked Available.
            if ($validated['status'] === 'Available' && ($isAssignedToVendor || $hasActiveRental)) {
                throw ValidationException::withMessages([
                    'status' => 'Unassign the vendor from this stall before setting it to available.',
                ]);
            }

            $lockedStall->update($validated);
        });
        // Log the change.
        $this->recordActivity('updated', $stall, "Updated stall {$stall->stall_number}.");

        return redirect()->route('stalls')->with('success', "Stall {$stall->stall_number} updated successfully.");
    }

    /**
     * Delete a stall that has never been rented.
     */
    public function destroyStall(Stall $stall): RedirectResponse
    {
        $stallNumber = $stall->stall_number;
        $stallId = $stall->id;
        // Lock the stall and refuse if it has any rental history.
        DB::transaction(function () use ($stall): void {
            $stall = Stall::query()->lockForUpdate()->findOrFail($stall->id);
            if ($stall->rentals()->exists()) {
                throw ValidationException::withMessages([
                    'stall' => 'This stall has rental history and cannot be deleted. Set it to inactive instead.',
                ]);
            }

            $stall->delete();
        });
        // Log the deletion.
        $this->recordActivity('deleted', null, "Deleted stall {$stallNumber}.", ['stall_id' => $stallId]);

        return redirect()->route('stalls')->with('success', "Stall {$stallNumber} deleted successfully.");
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function calculateStallRate(array $validated): array
    {
        // Monthly rate = length × width × rate per square meter.
        $monthlyRate = round(
            (float) $validated['length_m'] * (float) $validated['width_m'] * (float) $validated['rate_per_sqm'],
            2
        );

        // Refuse amounts too large to store.
        if ($monthlyRate > 99999999.99) {
            throw ValidationException::withMessages([
                'rate_per_sqm' => 'The calculated monthly rate cannot exceed ₱99,999,999.99.',
            ]);
        }

        // Save the size as text, such as 3m x 2m, along with the rate.
        $validated['dimensions'] = $validated['length_m'].'m x '.$validated['width_m'].'m';
        $validated['monthly_rate'] = $monthlyRate;

        return $validated;
    }

    /**
     * Rentals page with search, status filter and status counts.
     */
    public function rentals(Request $request): View
    {
        // Check the search and filter values.
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:Active,Pending,Expired,Terminated,Inactive'],
        ]);
        // Contracts newest first, with bill counts.
        $query = Rental::with(['vendor', 'stall'])->withCount('bills')->latest('start_date')->latest('id');

        // Optional search by contract, vendor or stall.
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($rentalQuery) use ($search): void {
                $rentalQuery->where('contract_number', 'like', "%{$search}%")
                    ->orWhereHas('vendor', fn ($vendorQuery) => $vendorQuery->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%"))
                    ->orWhereHas('stall', fn ($stallQuery) => $stallQuery->where('stall_number', 'like', "%{$search}%"));
            });
        }

        // Optional status filter.
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        // How many contracts have each status.
        $rentalCounts = Rental::query()
            ->selectRaw('count(*) as total')
            ->selectRaw("sum(status = 'Active') as active")
            ->selectRaw("sum(status = 'Expired') as expired")
            ->first();

        // Show the Rentals page.
        return view('admin.rentals.index', [
            'rentals' => $query->paginate(10)->withQueryString(),
            'rentalCounts' => $rentalCounts,
            'expiringSoonCount' => Rental::expiringSoon()->count(),
            'vendors' => Vendor::whereDoesntHave('rentals', fn ($query) => $query->active())->orderBy('last_name')->orderBy('first_name')->get(),
            'allVendors' => Vendor::orderBy('last_name')->orderBy('first_name')->get(),
            'stalls' => Stall::orderBy('stall_number')->get(),
            'availableStalls' => Stall::where('status', 'Available')
                ->whereDoesntHave('rentals', fn ($query) => $query->active())
                ->orderBy('stall_number')->get(),
        ]);
    }

    /**
     * Create a rental only when both the vendor and stall are available, then synchronize the vendor's stall assignment.
     */
    public function storeRental(Request $request): RedirectResponse
    {
        // Check the vendor, stall, dates, status and first-bill options.
        $validated = $request->validate([
            'vendor_id' => ['required', 'exists:vendors,id'],
            'stall_id' => ['required', 'exists:stalls,id'],
            'start_date' => ['required', 'date'],
            'billing_cycle' => ['required', 'in:Monthly'],
            'status' => ['required', 'in:Active,Inactive,Pending'],
            'send_initial_bill' => ['nullable', 'boolean'],
            'initial_bill_due_date' => ['nullable', 'required_if:send_initial_bill,1', 'date', 'after_or_equal:start_date'],
        ]);

        // Whether the admin ticked "send the first bill".
        $sendInitialBill = $request->boolean('send_initial_bill');
        $rentalData = collect($validated)->only([
            'vendor_id', 'stall_id', 'start_date', 'billing_cycle', 'status',
        ])->all();

        [$rental, $initialBill] = DB::transaction(function () use ($rentalData, $validated, $sendInitialBill, $request): array {
            // A first bill can only be sent for an active contract.
            if ($sendInitialBill && $rentalData['status'] !== 'Active') {
                throw ValidationException::withMessages([
                    'send_initial_bill' => 'Only active rental contracts can send a bill to the vendor.',
                ]);
            }

            // Lock the stall and vendor so they are not double-booked.
            $stall = Stall::query()->lockForUpdate()->findOrFail($rentalData['stall_id']);
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($rentalData['vendor_id']);

            $this->ensureStallAvailable($stall);
            $this->ensureVendorHasNoActiveRental($vendor);

            // The stall must have a monthly rate, which becomes the contract's rent.
            if ($stall->monthly_rate === null) {
                throw ValidationException::withMessages([
                    'stall_id' => 'Set a rental rate for the selected stall before assigning it.',
                ]);
            }

            $rentalData['rent_amount'] = $stall->monthly_rate;

            // The rent must be above zero to send a bill.
            if ($sendInitialBill && (float) $rentalData['rent_amount'] <= 0) {
                throw ValidationException::withMessages([
                    'rent_amount' => 'Set a positive rental rate before sending the first bill.',
                ]);
            }

            // Create the contract.
            $rental = Rental::create($rentalData);

            // An active contract marks the stall Occupied and copies the stall details onto the vendor.
            if ($rentalData['status'] === 'Active') {
                $stall->update([
                    'status' => 'Occupied',
                ]);

                $vendor->update([
                    'stall_number' => $stall->stall_number,
                    'market_section' => $stall->market_section,
                    'monthly_rent' => $rentalData['rent_amount'],
                    'billing_cycle' => $rentalData['billing_cycle'],
                    'contract_start_date' => $rentalData['start_date'],
                    'contract_end_date' => null,
                    'contract_until' => null,
                    'status' => 'Active',
                ]);
            }

            // Stop here unless the first bill should be sent.
            if (! $sendInitialBill) {
                return [$rental, null];
            }

            // The first bill must cover a full monthly period.
            $period = $rental->billingPeriod($rentalData['start_date']);
            if ($period['partial']) {
                throw ValidationException::withMessages([
                    'start_date' => 'Choose a date that starts a complete monthly billing period before sending the first bill.',
                ]);
            }

            // Refuse if a bill already covers this period.
            if (Bill::overlappingPeriod($vendor->id, $rental->id, $stall->stall_number, $period['start']->toDateString(), $period['end']->toDateString())->exists()) {
                throw ValidationException::withMessages([
                    'start_date' => 'A bill already covers this stall for the first billing period. Leave "send first bill" unchecked or adjust the start date.',
                ]);
            }

            // Save the chosen due date as an offset for future bills, then create the first bill.
            $dueDate = Carbon::parse($validated['initial_bill_due_date'])->startOfDay();
            $rental->billing_due_days = $period['start']->diffInDays($dueDate);
            $rental->save();

            $bill = Bill::create([
                'vendor_id' => $vendor->id,
                'rental_id' => $rental->id,
                'vendor_name' => $vendor->name,
                'stall_number' => $stall->stall_number,
                'contract_number' => $rental->contract_number,
                'period_start' => $period['start'],
                'period_end' => $period['end'],
                'due_date' => $dueDate,
                'amount' => $rental->rent_amount,
                'paid_amount' => '0.00',
                'created_by' => $request->user()->id,
                'sent_at' => now(),
            ]);

            $vendor->notify(new RentalBillSent($bill));

            return [$rental, $bill];
        });

        // Log the contract, and the first bill if one was sent.
        $this->recordActivity('created', $rental, "Created rental contract {$rental->contract_number}.");

        if ($initialBill) {
            $this->recordActivity('bill_sent', $initialBill, "Sent initial bill #{$initialBill->id} for rental contract {$rental->contract_number}.");
        }

        // Back to Rentals with a confirmation.
        $message = "Rental contract {$rental->contract_number} executed successfully.";
        if ($initialBill) {
            $message .= ' The first bill was sent to the vendor portal.';
        }

        return redirect()->route('rentals')->with('success', $message);
    }

    /**
     * Save changes to a rental contract.
     */
    public function updateRental(Request $request, Rental $rental): RedirectResponse
    {
        // Check the edited contract details.
        $validated = $request->validate([
            'vendor_id' => ['required', 'exists:vendors,id'],
            'stall_id' => ['required', 'exists:stalls,id'],
            'start_date' => ['required', 'date'],
            'billing_cycle' => ['required', 'in:Monthly'],
            'status' => ['required', 'in:Active,Expired,Terminated,Pending,Inactive'],
        ]);

        // Lock both stalls and the vendor while the contract changes.
        DB::transaction(function () use ($validated, $rental): void {
            $oldStall = Stall::query()->lockForUpdate()->findOrFail($rental->stall_id);
            $newStall = Stall::query()->lockForUpdate()->findOrFail($validated['stall_id']);
            $validated['rent_amount'] = $newStall->monthly_rate ?? ($newStall->id === $rental->stall_id ? $rental->rent_amount : null);
            // Without a typed rent, use the stall's monthly rate.
            if ($validated['rent_amount'] === null) {
                throw ValidationException::withMessages(['stall_id' => 'Set a rental rate for the selected stall before assigning it.']);
            }
            $validated['end_date'] = $validated['status'] === 'Active'
                ? null
                : ($rental->status === 'Active' ? today() : $rental->end_date);
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($validated['vendor_id']);

            // The new stall and vendor must not already be in another active contract.
            if ($newStall->id !== $oldStall->id || $validated['status'] === 'Active') {
                $this->ensureStallAvailable($newStall, $rental->id);
            }

            if ($vendor->id !== $rental->vendor_id || $validated['status'] === 'Active') {
                $this->ensureVendorHasNoActiveRental($vendor, $rental->id);
            }

            $rental->update($validated);

            // Free the old stall when the contract moves to another stall.
            if ($oldStall->id !== $newStall->id && ! Rental::where('stall_id', $oldStall->id)->active()->exists()) {
                $oldStall->update(['status' => 'Available']);
            }

            // An active contract marks the stall Occupied and updates the vendor's stall details.
            if ($validated['status'] === 'Active') {
                $newStall->update(['status' => 'Occupied']);
                $this->syncVendorFromRental($vendor, $newStall, $validated);
            } elseif (! Rental::where('stall_id', $newStall->id)->active()->exists()) {
                $newStall->update(['status' => 'Available']);
                $this->clearVendorAssignmentIfUnoccupied($vendor);
            }
        });

        // Log the change.
        $this->recordActivity('updated', $rental, "Updated rental contract {$rental->contract_number}.");

        return redirect()->route('rentals')->with('success', "Rental contract {$rental->contract_number} updated successfully.");
    }

    /**
     * End a month-to-month contract today: the vendor leaves and the stall becomes Available.
     */
    public function endRental(Rental $rental): RedirectResponse
    {
        // Lock the contract, vendor and stall while ending it.
        $stall = DB::transaction(function () use ($rental): Stall {
            $lockedRental = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($lockedRental->vendor_id);
            $stall = Stall::query()->lockForUpdate()->findOrFail($lockedRental->stall_id);

            // Only active contracts can be ended.
            if ($lockedRental->status !== 'Active') {
                throw ValidationException::withMessages(['rental' => 'Only an active rental can be ended.']);
            }

            $lockedRental->update([
                'end_date' => today(),
                'status' => 'Terminated',
            ]);

            // Free the stall if no other active contract uses it.
            if (! Rental::query()->active()->where('stall_id', $stall->id)->exists()) {
                $stall->update(['status' => 'Available']);
            }

            $this->clearVendorAssignmentIfUnoccupied($vendor);

            return $stall;
        });

        // Log it and return to Rentals.
        $this->recordActivity('updated', $rental, "Ended rental contract {$rental->contract_number}; vendor left stall {$stall->stall_number}.");

        return redirect()->route('rentals')->with('success', "Rental contract {$rental->contract_number} ended and stall {$stall->stall_number} released.");
    }

    /**
     * Delete a rental. A billed rental must be terminated first; its bills and payments stay with the vendor, only unlinked from it.
     */
    public function destroyRental(Rental $rental): RedirectResponse
    {
        $contractNumber = $rental->contract_number;
        $rentalId = $rental->id;

        // Lock the contract, stall and vendor while deleting.
        $deleted = DB::transaction(function () use ($rental): bool {
            $rental = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            $stall = Stall::query()->lockForUpdate()->findOrFail($rental->stall_id);
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($rental->vendor_id);
            $wasActive = $rental->status === 'Active';

            // Contracts with bills cannot be deleted unless terminated, so billing history is kept.
            if ($rental->bills()->exists()) {
                if ($rental->status !== 'Terminated') {
                    return false;
                }

                $rental->bills()->update(['rental_id' => null, 'contract_number' => $rental->contract_number]);
            }

            $rental->delete();

            // Deleting an active contract frees the stall and clears the vendor's assignment.
            if ($wasActive) {
                if (! Rental::query()->active()->where('stall_id', $stall->id)->exists()) {
                    $stall->update(['status' => 'Available']);
                }

                $this->clearVendorAssignmentIfUnoccupied($vendor);
            }

            return true;
        });

        // Explain why the contract could not be deleted.
        if (! $deleted) {
            return back()->with('error', 'This rental has billing history and cannot be deleted while it is not terminated. End the rental first.');
        }

        // Log the deletion.
        $this->recordActivity('deleted', null, "Deleted rental contract {$contractNumber}.", ['rental_id' => $rentalId]);

        return redirect()->route('rentals')->with('success', "Rental contract {$contractNumber} deleted successfully.");
    }

    /**
     * Add a vendor record. When an email is given, an approved login is created with it and the vendor sets a password at first sign-in.
     */
    public function storeVendor(Request $request): RedirectResponse
    {
        // Store emails in lowercase so the same address cannot be used twice.
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }

        // Check the vendor details and optional ID photo.
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email', 'unique:vendors,email'],
            'residential_address' => ['nullable', 'string', 'max:1000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4096,max_height=4096'],
        ]);

        // Save the photo in private storage.
        if ($request->hasFile('photo')) {
            $validated['photo_path'] = $request->file('photo')->store('vendor-photos', 'local');
            if ($validated['photo_path'] === false) {
                throw ValidationException::withMessages(['photo' => 'The ID photo could not be stored securely. Please try again.']);
            }
        }

        unset($validated['photo']);
        // New vendors start as Pending.
        $validated['status'] = 'Pending';

        // Create the vendor, and a login account when an email was given.
        $vendor = DB::transaction(function () use ($validated): Vendor {
            if (filled($validated['email'] ?? null)) {
                $mobileNumber = preg_replace('/[\s()-]+/', '', (string) ($validated['contact_number'] ?? ''));
                $user = User::create([
                    'first_name' => $validated['first_name'],
                    'last_name' => $validated['last_name'],
                    'email' => $validated['email'],
                    'mobile_number' => preg_match('/^\+63\d{10}$/D', $mobileNumber) === 1 ? $mobileNumber : null,
                    'password' => bin2hex(random_bytes(32)),
                    'must_set_password' => true,
                    'role' => 'vendor',
                ]);
                $validated['user_id'] = $user->id;
                $validated['approval_status'] = 'Approved';
                $validated['status'] = 'Active';
            }

            $vendor = Vendor::create($validated);
            $this->recordActivity('created', $vendor, "Created vendor {$vendor->name}.");

            return $vendor;
        });

        // Back to Vendors with a confirmation.
        return redirect()->route('vendors.index')->with('success', "Vendor {$vendor->name} added successfully. ".($vendor->user_id
            ? "They can sign in with {$vendor->email} and set a password the first time."
            : 'No login was created because no email was entered.'));
    }

    /**
     * Download an empty CSV with the columns the vendor import expects.
     */
    public function vendorImportTemplate(): StreamedResponse
    {
        $headers = ['first_name', 'last_name', 'email', 'mobile_number'];

        return response()->streamDownload(function () use ($headers): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, $headers);
            fclose($output);
        }, 'vendor-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Import valid vendors and linked first-login accounts together; invalid CSV rows are reported and skipped.
     */
    public function importVendors(Request $request): RedirectResponse
    {
        // Only CSV files.
        $request->validate([
            'vendor_file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        // Read the header row.
        $handle = fopen($request->file('vendor_file')->getRealPath(), 'r');
        $headers = fgetcsv($handle);
        $expectedHeaders = ['first_name', 'last_name', 'email', 'mobile_number'];

        // The columns must match the template exactly (a BOM at the start is ignored).
        if (! is_array($headers)) {
            fclose($handle);
            throw ValidationException::withMessages(['vendor_file' => 'The CSV file is empty or invalid.']);
        }

        $headers = array_map(fn ($header): string => strtolower(trim((string) $header)), $headers);
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
        if ($headers !== $expectedHeaders) {
            fclose($handle);
            throw ValidationException::withMessages(['vendor_file' => 'The CSV columns must be exactly: '.implode(', ', $expectedHeaders).'. Download the template for the correct format.']);
        }

        // Read every row, skipping blank rows and rows with extra columns.
        $rows = [];
        $importErrors = [];
        $lineNumber = 1;
        while (($values = fgetcsv($handle)) !== false) {
            $lineNumber++;
            if (count(array_filter($values, fn ($value): bool => trim((string) $value) !== '')) === 0) {
                continue;
            }
            if (count($values) > count($headers)) {
                $importErrors[] = ['row' => $lineNumber, 'reason' => 'more columns than the header'];

                continue;
            }
            $rows[] = ['line' => $lineNumber, 'data' => array_combine($headers, array_pad(array_slice($values, 0, count($headers)), count($headers), ''))];
        }
        fclose($handle);

        // Stop if the file has no data rows.
        if ($rows === []) {
            throw ValidationException::withMessages(['vendor_file' => 'The CSV has no vendor rows to import.']);
        }

        // Check each row: valid details, no duplicate email in the file or in the system.
        $emails = [];
        $validRows = [];
        foreach ($rows as $entry) {
            $row = $entry['data'];
            $row = array_map(fn ($value) => trim((string) $value) === '' ? null : trim((string) $value), $row);
            $row['email'] = strtolower((string) $row['email']);
            $validator = Validator::make($row, [
                'first_name' => ['required', 'string', 'max:255'],
                'last_name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'mobile_number' => ['required', 'regex:/^[0-9]{10}$/'],
            ]);

            if ($validator->fails()) {
                $importErrors[] = ['row' => $entry['line'], 'reason' => $validator->errors()->first()];

                continue;
            }
            if (in_array($row['email'], $emails, true)) {
                $importErrors[] = ['row' => $entry['line'], 'reason' => 'duplicate email in this file'];

                continue;
            }
            if (User::query()->whereRaw('LOWER(email) = ?', [$row['email']])->exists()
                || Vendor::query()->whereRaw('LOWER(email) = ?', [$row['email']])->exists()) {
                $importErrors[] = ['row' => $entry['line'], 'reason' => 'email is already assigned to an account or vendor'];

                continue;
            }
            $emails[] = $row['email'];
            $validRows[] = $row;
        }

        // Stop if no row is valid.
        if ($validRows === []) {
            return redirect()->route('vendors.index')->with('error', 'No rows could be imported.');
        }

        // Create all valid vendors with logins that set their password on first sign-in.
        DB::transaction(function () use ($validRows): void {
            foreach ($validRows as $row) {
                $user = User::create([
                    'first_name' => $row['first_name'],
                    'last_name' => $row['last_name'],
                    'email' => $row['email'],
                    'mobile_number' => '+63'.$row['mobile_number'],
                    'password' => bin2hex(random_bytes(32)),
                    'must_set_password' => true,
                    'role' => 'vendor',
                ]);

                Vendor::create([
                    'user_id' => $user->id,
                    'first_name' => $row['first_name'],
                    'last_name' => $row['last_name'],
                    'email' => $row['email'],
                    'contact_number' => '+63'.$row['mobile_number'],
                    'status' => 'Active',
                    'approval_status' => 'Approved',
                ]);
            }
        });

        // Report how many were imported and list the rows that were skipped.
        $message = count($validRows).' vendors imported successfully.';
        if ($importErrors !== []) {
            $message .= ' '.count($importErrors).' row(s) skipped.';
        }

        return redirect()->route('vendors.index')->with('success', $message)->with('import_errors', $importErrors);
    }

    /**
     * Older payments list page.
     */
    public function payments(): View
    {
        return view('admin.payments.index', ['payments' => Payment::latest('paid_at')->get(), 'active' => 'payments']);
    }

    /**
     * Older payment entry form.
     */
    public function createPayment(): View
    {
        return view('admin.payments.create', ['vendors' => Vendor::orderBy('last_name')->orderBy('first_name')->get()]);
    }

    /**
     * Save a payment from the older payment form.
     */
    public function storePayment(Request $request): RedirectResponse
    {
        // Check the payment details.
        $validated = $request->validate([
            'vendor_id' => ['required', 'exists:vendors,id'],
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'numeric', 'min:0.01', 'max:99999999.99'],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        // Save it and log it.
        $vendor = Vendor::findOrFail($validated['vendor_id']);
        $payment = Payment::create([
            ...$validated,
            'vendor_id' => $vendor->id,
            'vendor_name' => $vendor->name,
        ]);
        $this->recordActivity('created', $vendor, "Recorded payment for {$vendor->name}.", ['receipt_number' => $payment->receipt_number]);

        return redirect()->route('payments')->with('success', 'Payment recorded successfully. Receipt '.$payment->receipt_number.' was generated automatically.');
    }

    /**
     * Due Dates page: contracts ending soon and overdue bills.
     */
    public function dueDates(Request $request): View
    {
        // Check the search value.
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'days' => ['nullable', 'in:30,60,90'],
            'due_status' => ['nullable', 'in:today,overdue'],
        ]);
        // Active contracts ending within 30 days.
        $expiringRentals = Rental::with(['vendor', 'stall'])
            ->search($request->input('search'))->expiringSoon($request->integer('days') ?: 90)
            ->orderBy('end_date')
            ->orderBy('id')->paginate(10, ['*'], 'rentals_page')->withQueryString();
        // Overdue unpaid bills, matching the search.
        $overdueBills = Bill::outstanding()->search($request->input('search'))
            ->whereDate('due_date', '<=', today())
            ->when($request->input('due_status') === 'today', fn ($bills) => $bills->whereDate('due_date', today()))
            ->when($request->input('due_status') === 'overdue', fn ($bills) => $bills->whereDate('due_date', '<', today()))
            ->orderBy('due_date')->orderBy('id')->paginate(10, ['*'], 'bills_page')->withQueryString();

        // Show the page.
        return view('admin.due-dates', [
            'expiringRentals' => $expiringRentals,
            'overdueBills' => $overdueBills,
        ]);
    }

    /**
     * Reports page: stalls, vendors, bills, collections and activity, with section and date filters.
     */
    public function reports(Request $request): View
    {
        // Check the filters; the date range must run forwards.
        $request->validate([
            'section' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', 'string', 'max:100'],
        ]);
        if ($request->filled('from') && $request->filled('to') && $request->input('from') > $request->input('to')) {
            throw ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        }
        // Records limited to the chosen market section.
        $stalls = Stall::query()->when($request->filled('section'), fn ($query) => $query->where('market_section', $request->input('section')))->get(['market_section', 'status']);
        $vendors = Vendor::query()->when($request->filled('section'), fn ($query) => $query->where('market_section', $request->input('section')));
        $bills = Bill::query()->when($request->filled('section'), fn ($query) => $query->whereHas('vendor', fn ($vendors) => $vendors->where('market_section', $request->input('section'))));
        // Confirmed payments in the date range.
        $payments = Payment::query()->where('status', 'Paid')->whereNull('reversed_at')
            ->when($request->filled('section'), fn ($query) => $query->whereHas('vendor', fn ($vendors) => $vendors->where('market_section', $request->input('section'))))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('paid_at', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('paid_at', '<=', $request->input('to')))
            ->orderBy('paid_at')->get(['amount', 'paid_at', 'payment_method']);
        // Daily collection totals for the chart.
        $dailyCollections = Payment::query()->where('status', 'Paid')->whereNull('reversed_at')
            ->when($request->filled('section'), fn ($query) => $query->whereHas('vendor', fn ($vendors) => $vendors->where('market_section', $request->input('section'))))
            ->orderBy('paid_at')->get(['amount', 'paid_at', 'payment_method'])
            ->groupBy(fn (Payment $payment): string => $payment->paid_at->format('Y-m-d'))
            ->map(fn ($dayPayments): array => [
                'cash' => (float) $dayPayments->where('payment_method', 'Cash')->sum('amount'),
                'digital' => (float) $dayPayments->whereIn('payment_method', ['Bank transfer', 'E-Wallet', 'Maya'])->sum('amount'),
                'other' => (float) $dayPayments->reject(fn (Payment $payment): bool => in_array($payment->payment_method, ['Cash', 'Bank transfer', 'E-Wallet', 'Maya'], true))->sum('amount'),
            ]);
        // Recent staff activity.
        $activity = ActivityLog::with('user')
            ->when($request->filled('search'), fn ($query) => $query->where(function ($logs) use ($request): void {
                $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($request->input('search'))).'%';
                $logs->whereRaw("description LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("action LIKE ? ESCAPE '!'", [$term])
                    ->orWhereHas('user', fn ($users) => $users->whereRaw("first_name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("last_name LIKE ? ESCAPE '!'", [$term]));
            }))
            ->when($request->filled('action'), fn ($query) => $query->where('action', $request->input('action')))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('created_at', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('created_at', '<=', $request->input('to')));

        // Show the Reports page.
        return view('admin.reports', [
            'vendorCounts' => [
                'total' => (clone $vendors)->count(),
                'active' => (clone $vendors)->where('status', 'Active')->count(),
                'pending' => (clone $vendors)->where('status', 'Pending')->count(),
            ],
            'stallCounts' => [
                'total' => $stalls->count(),
                'occupied' => $stalls->where('status', 'Occupied')->count(),
                'available' => $stalls->where('status', 'Available')->count(),
                'inactive' => $stalls->where('status', 'Inactive')->count(),
            ],
            'paidIncome' => $payments->sum('amount'),
            'cashCollected' => $payments->where('payment_method', 'Cash')->sum('amount'),
            'digitalCollected' => $payments->whereIn('payment_method', ['Bank transfer', 'E-Wallet', 'Maya'])->sum('amount'),
            'otherCollected' => $payments->reject(fn (Payment $payment): bool => in_array($payment->payment_method, ['Cash', 'Bank transfer', 'E-Wallet', 'Maya'], true))->sum('amount'),
            'outstandingBalance' => (clone $bills)->sum('amount') - (clone $bills)->sum('paid_amount'),
            'sections' => Stall::distinct()->orderBy('market_section')->pluck('market_section'),
            'actions' => ActivityLog::distinct()->orderBy('action')->pluck('action'),
            'sectionStats' => $stalls->groupBy('market_section')->map(fn ($sectionStalls, $section): array => [
                'section' => $section ?: 'Unassigned',
                'total' => $sectionStalls->count(),
                'occupied' => $sectionStalls->where('status', 'Occupied')->count(),
                'available' => $sectionStalls->where('status', 'Available')->count(),
            ])->values(),
            'monthlyIncome' => $payments->groupBy(fn (Payment $payment): string => $payment->paid_at->format('M Y'))
                ->map(fn ($monthPayments): float => (float) $monthPayments->sum('amount')),
            'dailyCollections' => $dailyCollections,
            'recentActivity' => $activity->latest()->latest('id')->paginate(10)->withQueryString(),
        ]);
    }

    /**
     * Sign out and clear the session completely.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Stop if the stall is inactive or already in another active contract.
     */
    private function ensureStallAvailable(Stall $stall, ?int $ignoreRentalId = null): void
    {
        if ($stall->status === 'Inactive') {
            throw ValidationException::withMessages([
                'stall_id' => 'The selected stall is inactive and cannot be rented.',
            ]);
        }

        $activeRentalExists = Rental::query()
            ->active()
            ->where('stall_id', $stall->id)
            ->when($ignoreRentalId, fn ($query) => $query->where('id', '!=', $ignoreRentalId))
            ->exists();

        if ($activeRentalExists) {
            throw ValidationException::withMessages([
                'stall_id' => 'The selected stall already has an active rental.',
            ]);
        }
    }

    /**
     * Stop if the vendor already has another active contract.
     */
    private function ensureVendorHasNoActiveRental(Vendor $vendor, ?int $ignoreRentalId = null): void
    {
        $activeRentalExists = Rental::query()
            ->active()
            ->where('vendor_id', $vendor->id)
            ->when($ignoreRentalId, fn ($query) => $query->where('id', '!=', $ignoreRentalId))
            ->exists();

        if ($activeRentalExists) {
            throw ValidationException::withMessages([
                'vendor_id' => 'The selected vendor already has an active rental.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $rentalData
     */
    private function syncVendorFromRental(Vendor $vendor, Stall $stall, array $rentalData): void
    {
        $vendor->update([
            'stall_number' => $stall->stall_number,
            'market_section' => $stall->market_section,
            'monthly_rent' => $rentalData['rent_amount'],
            'billing_cycle' => $rentalData['billing_cycle'],
            'contract_start_date' => $rentalData['start_date'],
            'contract_end_date' => null,
            'contract_until' => null,
            'status' => 'Active',
        ]);
    }

    /**
     * After a contract ends or is deleted, point the vendor at any remaining active stall, or clear their stall details.
     */
    private function clearVendorAssignmentIfUnoccupied(Vendor $vendor): void
    {
        $activeRental = Rental::query()
            ->active()
            ->where('vendor_id', $vendor->id)
            ->with('stall')
            ->latest('start_date')
            ->first();

        if ($activeRental?->stall) {
            $this->syncVendorFromRental($vendor, $activeRental->stall, [
                'rent_amount' => $activeRental->rent_amount,
                'billing_cycle' => $activeRental->billing_cycle,
                'start_date' => $activeRental->start_date,
            ]);

            return;
        }

        $latestEndedRental = Rental::query()
            ->where('vendor_id', $vendor->id)
            ->whereNotNull('end_date')
            ->latest('end_date')
            ->first();

        $vendor->update([
            'stall_number' => null,
            'market_section' => null,
            'contract_end_date' => $latestEndedRental?->end_date,
            'contract_until' => $latestEndedRental?->end_date,
            'status' => 'Inactive',
        ]);
    }

    /**
     * Save an audit log entry for an admin action.
     */
    private function recordActivity(string $action, ?object $subject, string $description, array $metadata = []): void
    {
        ActivityLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'metadata' => $metadata ?: null,
        ]);
    }

    /**
     * Announcements filtered by search text, visibility and pinned status, 10 per page.
     */
    private function announcementListing(Request $request): LengthAwarePaginator
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'visibility' => ['nullable', 'in:Published,Draft,Expired,Scheduled'],
            'pinned' => ['nullable', 'in:1,0'],
        ]);
        $query = Announcement::with('user');
        if ($request->filled('search')) {
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($request->input('search'))).'%';
            $query->where(fn ($posts) => $posts->whereRaw("title LIKE ? ESCAPE '!'", [$term])->orWhereRaw("message LIKE ? ESCAPE '!'", [$term]));
        }
        match ($request->input('visibility')) {
            'Published' => $query->published(),
            'Draft' => $query->whereNull('published_at'),
            'Expired' => $query->whereNotNull('published_at')->where('expires_at', '<=', now()),
            'Scheduled' => $query->where('published_at', '>', now())->where(fn ($posts) => $posts->whereNull('expires_at')->orWhere('expires_at', '>', now())),
            default => null,
        };

        return $query->when($request->filled('pinned'), fn ($posts) => $posts->where('is_pinned', $request->boolean('pinned')))
            ->latest()->latest('id')->paginate(10)->withQueryString();
    }

    /**
     * The signed-in vendor's payments, filtered by search, year, month and status.
     */
    private function vendorPaymentQuery(Request $request, ?Vendor $vendor): Builder
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'status' => ['nullable', 'in:Paid,Recorded,Reversed'],
        ]);

        return Payment::with(['bill', 'submissionBill'])->where('vendor_id', $vendor?->id ?? 0)
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $payments) use ($search): void {
                    $payments->where('receipt_number', 'like', '%'.$search.'%')
                        ->orWhere('reference_number', 'like', '%'.$search.'%')
                        ->orWhere('stalltrack_reference', 'like', '%'.$search.'%')
                        ->orWhereHas('bill', fn (Builder $bills): Builder => $bills->where('period_start', 'like', '%'.$search.'%')
                            ->orWhere('period_end', 'like', '%'.$search.'%'));
                });
            })
            ->when($filters['year'] ?? null, fn (Builder $query, int|string $year): Builder => $query->whereYear('paid_at', (int) $year))
            ->when($filters['month'] ?? null, fn (Builder $query, int|string $month): Builder => $query->whereMonth('paid_at', (int) $month))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status): Builder => $query->where('status', $status));
    }

    /**
     * The vendor record of the signed-in user.
     */
    private function currentVendor(): ?Vendor
    {
        return Vendor::forUser(auth()->user());
    }
}
