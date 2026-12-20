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
    public function showCollectorLogin(): View
    {
        return view('auth.collector-login');
    }

    public function collectorLogin(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        if (! Auth::attempt([...$credentials, 'role' => 'collector'], $request->boolean('remember'))) {
            return back()->withErrors([
                'email' => 'These credentials do not belong to an active collector account.',
            ])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->route('collector.dashboard');
    }

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function showVendorPasswordSetup(Request $request): View|RedirectResponse
    {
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
        $validated = $request->validate([
            'password' => ['required', 'string', 'confirmed', Password::min(12), function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('The password must be no more than 72 bytes.');
                }
            }],
        ]);

        $user = User::query()->find($request->session()->get('vendor_password_setup_user_id'));
        if (! $user?->must_set_password || $user->role !== 'vendor' || ! $user->vendor()->exists()) {
            $request->session()->forget('vendor_password_setup_user_id');

            return redirect()->route('login')->withErrors(['email' => 'Your account setup session expired. Enter your email to try again.']);
        }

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
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['nullable', 'string', 'max:1024'],
        ]);

        $user = User::query()->where('email', strtolower($credentials['email']))->first();
        if ($user?->must_set_password && $user->role === 'vendor' && $user->vendor()->exists()) {
            $request->session()->put('vendor_password_setup_user_id', $user->id);
            $request->session()->regenerate();

            return redirect()->route('vendor.password.setup');
        }

        if (blank($credentials['password'] ?? null)) {
            return back()->withErrors(['password' => 'Enter your password to sign in.'])->onlyInput('email');
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors([
                'email' => 'Those credentials do not match our records.',
            ])->onlyInput('email');
        }

        $user = $request->user();

        if ($user->role === 'vendor' && $user->vendor?->approval_status !== 'Approved') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'email' => 'Your vendor account has not been approved yet. Please wait at least 24 hours for admin approval.',
            ])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->route(match ($user->role) {
            'vendor' => 'vendor.dashboard',
            'collector' => 'collector.dashboard',
            default => 'dashboard',
        });
    }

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
        abort_unless(config('security.registration_enabled'), 404);

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email', 'unique:vendors,email'],
            'mobile_number' => ['required', 'string', 'digits:10'],
            'password' => ['required', 'string', 'confirmed', Password::min(12), function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('The password must be no more than 72 bytes.');
                }
            }],
            'password_confirmation' => ['required', 'string'],
            'terms' => ['accepted'],
        ], [
            'mobile_number.digits' => 'Enter the 10 digits after +63.',
        ]);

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

        return redirect()->route('login')->with('status', 'Your account has been created and is awaiting admin approval.');
    }

    /**
     * Build the admin overview from current stall, bill, and confirmed payment records.
     */
    public function dashboard(Request $request): View
    {
        $request->validate(['search' => ['nullable', 'string', 'max:100']]);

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
        $vendor = $this->currentVendor();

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

    public function announcements(Request $request): View
    {
        return view('admin.announcements', [
            'announcements' => $this->announcementListing($request),
            'announcement' => new Announcement,
        ]);
    }

    public function editAnnouncement(Request $request, Announcement $announcement): View
    {
        return view('admin.announcements', [
            'announcements' => $this->announcementListing($request),
            'announcement' => $announcement,
        ]);
    }

    public function storeAnnouncement(Request $request): RedirectResponse
    {
        Announcement::create([...$this->announcementData($request), 'user_id' => $request->user()->id]);

        return redirect()->route('announcements')->with('success', 'Announcement saved.');
    }

    public function updateAnnouncement(Request $request, Announcement $announcement): RedirectResponse
    {
        $announcement->update($this->announcementData($request, $announcement));

        return redirect()->route('announcements')->with('success', 'Announcement updated.');
    }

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

    public function vendorStall(): View
    {
        $vendor = $this->currentVendor();
        $rental = $vendor?->rentals()->with('stall')->where('status', 'Active')->orderByDesc('start_date')->first();
        $stall = $rental?->stall ?? Stall::where('stall_number', $vendor?->stall_number)->first();

        return view('vendor.stall', compact('vendor', 'rental', 'stall'));
    }

    public function createVendorPayment(): View
    {
        $vendor = $this->currentVendor();
        $bills = Bill::where('vendor_id', $vendor?->id ?? 0)->outstanding()->orderBy('due_date')->get();
        $paymentChannels = PaymentChannel::query()
            ->where('is_enabled', true)
            ->whereNotNull('qr_path')
            ->orderByDesc('is_default')
            ->orderBy('provider')
            ->get();
        $proofTargetPayment = $this->paymentAwaitingProof($vendor?->id ?? 0)->first();

        return view('vendor.payment-create', compact('vendor', 'bills', 'paymentChannels', 'proofTargetPayment'));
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
        $vendor = $this->currentVendor();
        abort_unless($vendor, 403);

        $chosenPaymentId = $request->integer('payment_id') ?: null;
        $targetPayment = $chosenPaymentId
            ? $this->paymentAcceptingProof($vendor->id)->find($chosenPaymentId)
            : $this->paymentAwaitingProof($vendor->id)->first();
        if ($chosenPaymentId && ! $targetPayment) {
            throw ValidationException::withMessages(['payment_id' => 'Receipts can only be uploaded for your e-wallet payments that are still pending verification.']);
        }
        $isNewSubmission = $targetPayment === null;
        if ($isNewSubmission && ! Bill::where('vendor_id', $vendor->id)->outstanding()->exists()) {
            throw ValidationException::withMessages([
                'amount' => 'All your bills have been paid. There are no outstanding bills to submit a payment for.',
            ]);
        }

        $validated = $request->validate([
            'amount' => [Rule::requiredIf($isNewSubmission), 'nullable', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'numeric', 'min:0.01', 'max:99999999.99'],
            'account_name' => ['required', 'string', 'max:120'],
            'reference_number' => ['required', 'string', 'max:100'],
            'proof' => [Rule::requiredIf($isNewSubmission || blank($targetPayment?->proof_path)), 'nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);

        $proofPath = null;
        if (isset($validated['proof'])) {
            $proofPath = $validated['proof']->store('vendor-payment-proofs/'.$vendor->id, ['disk' => config('filesystems.payment_proof_disk')]);
            if (! is_string($proofPath)) {
                throw ValidationException::withMessages(['proof' => 'The payment proof could not be stored. Please try again.']);
            }
        }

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
            if ($proofPath) {
                Payment::proofDisk()->delete($proofPath);
            }

            throw $exception;
        }

        if ($replacedProofPath) {
            Payment::proofDisk()->delete($replacedProofPath);
        }
        $payment->load('submissionBill');
        foreach (User::where('role', 'admin')->lazyById() as $admin) {
            $admin->notify(new VendorPaymentSubmitted($payment));
        }
        if ($payment->wasRecentlyCreated) {
            $vendor->notify(new EWalletPaymentSubmitted($payment));
        }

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
        $awaitingReviewCents = $bill->awaitingReviewCents();
        $payableCents = max(0, Bill::cents($bill->balance) - $awaitingReviewCents);

        if (Bill::cents($amount) <= $payableCents) {
            return;
        }

        throw ValidationException::withMessages(['amount' => $awaitingReviewCents > 0
            ? 'You can pay up to PHP '.number_format($payableCents / 100, 2).' right now. Your remaining balance is PHP '.number_format((float) $bill->balance, 2).', and PHP '.number_format($awaitingReviewCents / 100, 2).' of it is already waiting for Market Administration to confirm.'
            : 'The amount cannot be more than your remaining balance of PHP '.number_format((float) $bill->balance, 2).'.']);
    }

    public function showVendorPaymentSubmission(Payment $payment): View
    {
        abort_unless($payment->vendor_id === $this->currentVendor()?->id, 404);

        return view('vendor.payment-submitted', compact('payment'));
    }

    public function showVendorPaymentReceipt(Payment $payment): View
    {
        abort_unless($payment->vendor_id === $this->currentVendor()?->id && $payment->hasOfficialReceipt(), 404);

        if ($payment->receipt_viewed_at === null) {
            $payment->update(['receipt_viewed_at' => now()]);
        }

        return view('vendor.payment-receipt', ['payment' => $payment->load(['bill', 'recorder', 'submissionBill', 'vendor'])]);
    }

    public function vendorPayments(Request $request): View
    {
        $vendor = $this->currentVendor();
        $vendorId = $vendor?->id ?? 0;
        $nextDueBill = Bill::where('vendor_id', $vendorId)->outstanding()->orderBy('due_date')->first();
        $latestReceipt = Payment::where('vendor_id', $vendorId)->where('status', 'Paid')->latest('paid_at')->latest('id')->first();
        $paymentYearExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%Y', paid_at) AS INTEGER)"
            : 'YEAR(paid_at)';
        $years = Payment::where('vendor_id', $vendorId)->selectRaw($paymentYearExpression.' as payment_year')
            ->distinct()->orderByDesc('payment_year')->pluck('payment_year')->filter()->values();

        if (! $years->contains((int) now()->format('Y'))) {
            $years->prepend((int) now()->format('Y'));
        }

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

    public function exportVendorPayments(Request $request): StreamedResponse
    {
        $vendor = $this->currentVendor();
        $payments = $this->vendorPaymentQuery($request, $vendor)->with(['bill', 'submissionBill'])->orderBy('paid_at')->orderBy('id');

        return response()->streamDownload(function () use ($payments): void {
            $stream = fopen('php://output', 'w');

            fputcsv($stream, ['Receipt', 'Date received', 'Period covered', 'Amount', 'Status']);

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
        $paymentChannels = PaymentChannel::query()
            ->where('is_enabled', true)
            ->whereNotNull('qr_path')
            ->get();
        $eWalletProviders = $paymentChannels->pluck('provider')->all();

        $validated = $request->validate([
            'bill_id' => [Rule::requiredIf($request->input('payment_method') === 'Cash'), 'nullable', 'integer'],
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'numeric', 'min:0.01', 'max:99999999.99'],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'payment_method' => ['required', 'string', Rule::in(['Cash', ...$eWalletProviders])],
            'proof' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'confirmed' => ['accepted'],
        ]);

        $vendor = $this->currentVendor();
        abort_unless($vendor, 403);

        $proofPath = null;
        try {
            if (isset($validated['proof'])) {
                $proofPath = $validated['proof']->store('vendor-payment-proofs/'.$vendor->id, ['disk' => config('filesystems.payment_proof_disk')]);

                if (! is_string($proofPath)) {
                    throw new \RuntimeException('The payment proof could not be stored.');
                }
            }

            $payment = DB::transaction(function () use ($validated, $vendor, $proofPath): Payment {
                $bill = null;

                if ($validated['bill_id'] ?? null) {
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
                    'submission_bill_id' => $bill?->id,
                    'status' => $validated['payment_method'] === 'Cash' ? 'Recorded' : 'Pending Verification',
                    'notes' => $validated['payment_method'] === 'Cash'
                        ? 'Vendor will pay cash to Market Administration for confirmation.'
                        : 'Vendor submitted this e-wallet payment for Market Administration review.',
                ]);
            });
        } catch (\Throwable $exception) {
            if ($proofPath) {
                Payment::proofDisk()->delete($proofPath);
            }

            throw $exception;
        }

        $payment->load('submissionBill');

        foreach (User::where('role', 'admin')->lazyById() as $admin) {
            $admin->notify(new VendorPaymentSubmitted($payment));
        }

        if ($payment->payment_method === 'Cash') {
            foreach (User::where('role', 'collector')->lazyById() as $collector) {
                $collector->notify(new CashPaymentSelected($payment));
            }
        } else {
            $vendor->notify(new EWalletPaymentSubmitted($payment));
        }

        return redirect()->route('vendor.payment.submitted', $payment)->with('submitted_payment_id', $payment->id);
    }

    public function createVendor(): View
    {
        $stalls = Stall::where('status', 'Available')
            ->orderBy('stall_number')
            ->get();

        return view('admin.vendors.create', [
            'stalls' => $stalls,
        ]);
    }

    public function showVendor(Vendor $vendor): View
    {
        return view('admin.vendors.show', [
            'vendor' => $vendor,
            'payments' => $vendor->payments()->latest('paid_at')->get(),
            'hasLinkedStall' => filled($vendor->stall_number) || $vendor->rentals()->active()->exists(),
            'hasDeletionHistory' => $vendor->bills()->exists() || $vendor->payments()->exists() || $vendor->rentals()->exists(),
        ]);
    }

    public function editVendor(Vendor $vendor): View
    {
        $stalls = Stall::where('status', 'Available')
            ->when($vendor->stall_number, function ($query) use ($vendor): void {
                $query->orWhere('stall_number', $vendor->stall_number);
            })
            ->orderBy('stall_number')
            ->get();

        return view('admin.vendors.edit', [
            'vendor' => $vendor,
            'stalls' => $stalls,
        ]);
    }

    public function updateVendor(Request $request, Vendor $vendor): RedirectResponse
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'stall_number' => ['nullable', 'string', 'max:20', 'exists:stalls,stall_number'],
            'contact_number' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255', 'unique:vendors,email,'.$vendor->id],
            'residential_address' => ['nullable', 'string', 'max:1000'],
            'market_section' => ['nullable', 'string', 'max:100'],
            'monthly_rent' => ['nullable', 'numeric', 'min:0'],
            'billing_cycle' => ['required', 'in:Monthly'],
            'contract_start_date' => ['required', 'date'],
            'contract_end_date' => ['nullable', 'date', 'after_or_equal:contract_start_date'],
            'status' => ['required', 'in:Active,Inactive'],
        ]);
        $validated['stall_number'] = $validated['stall_number'] ?? null;
        $validated['market_section'] = $validated['market_section'] ?? null;
        $validated['monthly_rent'] = $validated['monthly_rent'] ?? null;

        DB::transaction(function () use ($validated, $vendor): void {
            $oldStallNumber = $vendor->stall_number;
            $oldStall = $oldStallNumber
                ? Stall::query()->lockForUpdate()->where('stall_number', $oldStallNumber)->first()
                : null;
            $newStall = filled($validated['stall_number'])
                ? Stall::query()->lockForUpdate()->where('stall_number', $validated['stall_number'])->firstOrFail()
                : null;
            if ($newStall?->monthly_rate !== null) {
                $validated['monthly_rent'] = $newStall->monthly_rate;
            } elseif ($newStall && $validated['status'] === 'Active') {
                throw ValidationException::withMessages(['stall_number' => 'Set a rental rate for the selected stall before assigning it.']);
            }
            $existingRentalId = $newStall
                ? Rental::query()
                    ->where('vendor_id', $vendor->id)
                    ->where('stall_id', $newStall->id)
                    ->where('status', 'Active')
                    ->value('id')
                : null;

            if ($newStall && $validated['status'] === 'Active') {
                $this->ensureStallAvailable($newStall, $existingRentalId);
            }

            $vendor->update([...$validated, 'contract_end_date' => null, 'contract_until' => null]);
            Payment::where('vendor_id', $vendor->id)->update(['vendor_name' => $vendor->name]);

            $vendorUser = $vendor->user()->where('role', 'vendor')->first();
            $vendorUser?->update(['first_name' => $vendor->first_name, 'last_name' => $vendor->last_name]);

            if ($oldStallNumber && $oldStallNumber !== $vendor->stall_number) {
                if (! Vendor::where('stall_number', $oldStallNumber)->where('id', '!=', $vendor->id)->where('status', 'Active')->exists()) {
                    $oldStall?->update(['status' => 'Available']);
                }
                Rental::where('vendor_id', $vendor->id)
                    ->whereHas('stall', fn ($q) => $q->where('stall_number', $oldStallNumber))
                    ->update(['status' => 'Terminated', 'end_date' => today()]);
            }

            if (! $newStall) {
                Rental::where('vendor_id', $vendor->id)->where('status', 'Active')->update(['status' => 'Terminated', 'end_date' => today()]);
                $this->clearVendorAssignmentIfUnoccupied($vendor);

                return;
            }

            $newStall->update(['status' => $vendor->status === 'Active' ? 'Occupied' : 'Available']);

            if ($vendor->status === 'Active') {
                Rental::updateOrCreate(
                    [
                        'vendor_id' => $vendor->id,
                        'stall_id' => $newStall->id,
                    ],
                    [
                        'start_date' => $vendor->contract_start_date,
                        'end_date' => null,
                        'rent_amount' => $vendor->monthly_rent,
                        'billing_cycle' => $vendor->billing_cycle,
                        'status' => 'Active',
                    ]
                );
            } else {
                Rental::where('vendor_id', $vendor->id)->where('status', 'Active')->update(['status' => 'Terminated', 'end_date' => today()]);
                $this->clearVendorAssignmentIfUnoccupied($vendor);
            }
        });

        $this->recordActivity('updated', $vendor, "Updated vendor {$vendor->name}.");

        if ($request->input('_form') === 'edit_vendor_modal') {
            return redirect()->route('vendors.index')->with('success', 'Vendor details and linked payment records updated.');
        }

        return redirect()->route('vendors.show', $vendor)->with('success', 'Vendor details and linked payment records updated.');
    }

    public function updateVendorApproval(Request $request, Vendor $vendor): RedirectResponse
    {
        $validated = $request->validate([
            'approval_status' => ['required', 'in:Pending,Approved,Not approved'],
        ]);

        if ($vendor->user_id === null || $vendor->user?->role !== 'vendor') {
            throw ValidationException::withMessages([
                'approval_status' => 'This vendor does not have a registered vendor account.',
            ]);
        }

        $vendor->update(['approval_status' => $validated['approval_status']]);
        $this->recordActivity('updated', $vendor, "Changed {$vendor->name}'s account approval to {$validated['approval_status']}.");

        return redirect()->route('vendors.index')
            ->with('success', "{$vendor->name}'s account status is now {$validated['approval_status']}.");
    }

    public function destroyVendor(Vendor $vendor): RedirectResponse
    {
        $vendorName = $vendor->name;
        $vendorId = $vendor->id;
        DB::transaction(function () use ($vendor): void {
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($vendor->id);

            if ($vendor->stall_number !== null || $vendor->rentals()->active()->exists()) {
                throw ValidationException::withMessages([
                    'vendor' => 'This vendor is still linked to a stall. Unassign the vendor from the stall before deleting the account.',
                ]);
            }

            if ($vendor->rentals()->exists() || $vendor->payments()->exists() || $vendor->bills()->exists()) {
                throw ValidationException::withMessages([
                    'vendor' => 'This vendor has rental or payment history and cannot be deleted. Set the vendor to inactive instead.',
                ]);
            }

            $vendor->user()->where('role', 'vendor')->delete();
            $vendor->delete();
        });

        $this->recordActivity('deleted', null, "Deleted vendor {$vendorName}.", ['vendor_id' => $vendorId]);

        return redirect()->route('vendors.index')->with('success', 'Vendor account deleted.');
    }

    public function storeVendorPaymentForAdmin(Request $request, Vendor $vendor): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'numeric', 'min:0.01', 'max:99999999.99'],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $payment = Payment::create([...$validated, 'vendor_id' => $vendor->id, 'vendor_name' => $vendor->name]);
        $this->recordActivity('created', $vendor, "Recorded payment for {$vendor->name}.", ['receipt_number' => $payment->receipt_number]);

        return redirect()->route('vendors.show', $vendor)->with('success', 'Payment recorded and reflected in the vendor portal. Receipt '.$payment->receipt_number.' was generated automatically.');
    }

    public function markVendorPaymentAsPaid(Request $request, Vendor $vendor, Payment $payment): RedirectResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        abort_unless($payment->vendor_id === $vendor->id, 404);

        $bill = DB::transaction(function () use ($payment, $vendor): Bill {
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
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

        $payment->refresh()->load(['bill', 'vendor']);
        $payment->vendor?->notify(new CollectionRecorded($payment, $payment->payment_method ?: 'Payment'));

        return redirect()->route('vendors.show', $vendor)->with('success', 'Payment marked as paid. Remaining balance on bill #'.$bill->id.': PHP '.number_format((float) $bill->balance, 2).'.');
    }

    public function vendors(Request $request): View|JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'stall_type' => ['nullable', 'string', 'max:100'],
            'contract_status' => ['nullable', 'in:Active,Pending,Inactive'],
        ]);
        $query = Vendor::with('user')->latest()->latest('id');
        $search = trim((string) $request->input('search', ''));

        if ($search !== '') {
            $query->where(function ($vendorQuery) use ($search): void {
                $vendorQuery->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('market_section', 'like', "%{$search}%")
                    ->orWhere('stall_number', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('stall_type')) {
            $query->where('market_section', $request->input('stall_type'));
        }

        if ($request->filled('contract_status')) {
            $query->where('status', $request->input('contract_status'));
        }

        $vendors = $query->paginate(10)->withQueryString();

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

        $vendors->getCollection()->loadCount([
            'bills',
            'payments',
            'rentals',
            'rentals as active_rentals_count' => fn ($rentals) => $rentals->active(),
        ]);

        return view('admin.vendors.index', [
            'vendors' => $vendors,
            'pendingApplications' => Vendor::where('approval_status', 'Pending')->count(),
            'sections' => Vendor::whereNotNull('market_section')->distinct()->orderBy('market_section')->pluck('market_section'),
            'editableStalls' => Stall::orderBy('stall_number')->get(),
        ]);
    }

    public function stalls(Request $request): View
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:Available,Occupied,Inactive'],
            'section' => ['nullable', 'string', 'max:100'],
        ]);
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

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($stallQuery) use ($search): void {
                $stallQuery->where('stall_number', 'like', "%{$search}%")
                    ->orWhere('market_section', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $stallCounts = Stall::query()
            ->selectRaw('count(*) as total')
            ->selectRaw("sum(status = 'Occupied') as occupied")
            ->selectRaw("sum(status = 'Available') as available")
            ->selectRaw("sum(status = 'Inactive') as inactive")
            ->first();

        return view('admin.stalls.index', [
            'stalls' => $query->when($request->filled('section'), fn ($stalls) => $stalls->where('market_section', $request->input('section')))->paginate(10)->withQueryString(),
            'sections' => Stall::distinct()->orderBy('market_section')->pluck('market_section'),
            'stallCounts' => $stallCounts,
            'availableStalls' => Stall::where('status', 'Available')->orderBy('stall_number')->get(),
        ]);
    }

    public function storeStall(Request $request): RedirectResponse
    {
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

        $validated = $this->calculateStallRate($validated);
        $stall = $this->createStallWithUniqueNumber($validated);
        $this->recordActivity('created', $stall, "Created stall {$stall->stall_number}.");

        return redirect()->route('stalls')->with('success', "Stall {$stall->stall_number} registered successfully.");
    }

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
        $request->validate(['stall_file' => ['required', 'file', 'mimes:csv,txt', 'max:10240']]);
        $handle = fopen($request->file('stall_file')->getRealPath(), 'r');
        $headers = fgetcsv($handle);
        $expectedHeaders = ['market section', 'location/building', 'stall type', 'length', 'width', 'rate per square meter', 'initial status'];
        $fieldNames = ['market_section', 'location', 'stall_type', 'length_m', 'width_m', 'rate_per_sqm', 'status'];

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

        if ($rows === []) {
            throw ValidationException::withMessages(['stall_file' => 'The CSV has no stall rows to import.']);
        }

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

        if ($validRows === []) {
            return redirect()->route('stalls')->with('error', 'No rows could be imported.');
        }

        DB::transaction(function () use ($validRows): void {
            foreach ($validRows as $row) {
                $stall = $this->createStallWithUniqueNumber($row);
                $this->recordActivity('created', $stall, "Imported stall {$stall->stall_number}.");
            }
        });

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

    public function updateStall(Request $request, Stall $stall): RedirectResponse
    {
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

        $validated = $this->calculateStallRate($validated);
        DB::transaction(function () use ($stall, $validated): void {
            $lockedStall = Stall::query()->lockForUpdate()->findOrFail($stall->id);
            $isAssignedToVendor = Vendor::query()
                ->where('stall_number', $lockedStall->stall_number)
                ->exists();
            $hasActiveRental = $lockedStall->rentals()->active()->exists();

            if ($validated['status'] === 'Available' && ($isAssignedToVendor || $hasActiveRental)) {
                throw ValidationException::withMessages([
                    'status' => 'Unassign the vendor from this stall before setting it to available.',
                ]);
            }

            $lockedStall->update($validated);
        });
        $this->recordActivity('updated', $stall, "Updated stall {$stall->stall_number}.");

        return redirect()->route('stalls')->with('success', "Stall {$stall->stall_number} updated successfully.");
    }

    public function destroyStall(Stall $stall): RedirectResponse
    {
        $stallNumber = $stall->stall_number;
        $stallId = $stall->id;
        DB::transaction(function () use ($stall): void {
            $stall = Stall::query()->lockForUpdate()->findOrFail($stall->id);
            if ($stall->rentals()->exists()) {
                throw ValidationException::withMessages([
                    'stall' => 'This stall has rental history and cannot be deleted. Set it to inactive instead.',
                ]);
            }

            $stall->delete();
        });
        $this->recordActivity('deleted', null, "Deleted stall {$stallNumber}.", ['stall_id' => $stallId]);

        return redirect()->route('stalls')->with('success', "Stall {$stallNumber} deleted successfully.");
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function calculateStallRate(array $validated): array
    {
        $monthlyRate = round(
            (float) $validated['length_m'] * (float) $validated['width_m'] * (float) $validated['rate_per_sqm'],
            2
        );

        if ($monthlyRate > 99999999.99) {
            throw ValidationException::withMessages([
                'rate_per_sqm' => 'The calculated monthly rate cannot exceed ₱99,999,999.99.',
            ]);
        }

        $validated['dimensions'] = $validated['length_m'].'m x '.$validated['width_m'].'m';
        $validated['monthly_rate'] = $monthlyRate;

        return $validated;
    }

    public function rentals(Request $request): View
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:Active,Pending,Expired,Terminated,Inactive'],
        ]);
        $query = Rental::with(['vendor', 'stall'])->withCount('bills')->latest('start_date')->latest('id');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($rentalQuery) use ($search): void {
                $rentalQuery->where('contract_number', 'like', "%{$search}%")
                    ->orWhereHas('vendor', fn ($vendorQuery) => $vendorQuery->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%"))
                    ->orWhereHas('stall', fn ($stallQuery) => $stallQuery->where('stall_number', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $rentalCounts = Rental::query()
            ->selectRaw('count(*) as total')
            ->selectRaw("sum(status = 'Active') as active")
            ->selectRaw("sum(status = 'Expired') as expired")
            ->first();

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
        $validated = $request->validate([
            'vendor_id' => ['required', 'exists:vendors,id'],
            'stall_id' => ['required', 'exists:stalls,id'],
            'start_date' => ['required', 'date'],
            'billing_cycle' => ['required', 'in:Monthly'],
            'status' => ['required', 'in:Active,Inactive,Pending'],
            'send_initial_bill' => ['nullable', 'boolean'],
            'initial_bill_due_date' => ['nullable', 'required_if:send_initial_bill,1', 'date', 'after_or_equal:start_date'],
        ]);

        $sendInitialBill = $request->boolean('send_initial_bill');
        $rentalData = collect($validated)->only([
            'vendor_id', 'stall_id', 'start_date', 'billing_cycle', 'status',
        ])->all();

        [$rental, $initialBill] = DB::transaction(function () use ($rentalData, $validated, $sendInitialBill, $request): array {
            if ($sendInitialBill && $rentalData['status'] !== 'Active') {
                throw ValidationException::withMessages([
                    'send_initial_bill' => 'Only active rental contracts can send a bill to the vendor.',
                ]);
            }

            $stall = Stall::query()->lockForUpdate()->findOrFail($rentalData['stall_id']);
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($rentalData['vendor_id']);

            $this->ensureStallAvailable($stall);
            $this->ensureVendorHasNoActiveRental($vendor);

            if ($stall->monthly_rate === null) {
                throw ValidationException::withMessages([
                    'stall_id' => 'Set a rental rate for the selected stall before assigning it.',
                ]);
            }

            $rentalData['rent_amount'] = $stall->monthly_rate;

            if ($sendInitialBill && (float) $rentalData['rent_amount'] <= 0) {
                throw ValidationException::withMessages([
                    'rent_amount' => 'Set a positive rental rate before sending the first bill.',
                ]);
            }

            $rental = Rental::create($rentalData);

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

            if (! $sendInitialBill) {
                return [$rental, null];
            }

            $period = $rental->billingPeriod($rentalData['start_date']);
            if ($period['partial']) {
                throw ValidationException::withMessages([
                    'start_date' => 'Choose a date that starts a complete monthly billing period before sending the first bill.',
                ]);
            }

            if (Bill::overlappingPeriod($vendor->id, $rental->id, $stall->stall_number, $period['start']->toDateString(), $period['end']->toDateString())->exists()) {
                throw ValidationException::withMessages([
                    'start_date' => 'A bill already covers this stall for the first billing period. Leave "send first bill" unchecked or adjust the start date.',
                ]);
            }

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

        $this->recordActivity('created', $rental, "Created rental contract {$rental->contract_number}.");

        if ($initialBill) {
            $this->recordActivity('bill_sent', $initialBill, "Sent initial bill #{$initialBill->id} for rental contract {$rental->contract_number}.");
        }

        $message = "Rental contract {$rental->contract_number} executed successfully.";
        if ($initialBill) {
            $message .= ' The first bill was sent to the vendor portal.';
        }

        return redirect()->route('rentals')->with('success', $message);
    }

    public function updateRental(Request $request, Rental $rental): RedirectResponse
    {
        $validated = $request->validate([
            'vendor_id' => ['required', 'exists:vendors,id'],
            'stall_id' => ['required', 'exists:stalls,id'],
            'start_date' => ['required', 'date'],
            'billing_cycle' => ['required', 'in:Monthly'],
            'status' => ['required', 'in:Active,Expired,Terminated,Pending,Inactive'],
        ]);

        DB::transaction(function () use ($validated, $rental): void {
            $oldStall = Stall::query()->lockForUpdate()->findOrFail($rental->stall_id);
            $newStall = Stall::query()->lockForUpdate()->findOrFail($validated['stall_id']);
            $validated['rent_amount'] = $newStall->monthly_rate ?? ($newStall->id === $rental->stall_id ? $rental->rent_amount : null);
            if ($validated['rent_amount'] === null) {
                throw ValidationException::withMessages(['stall_id' => 'Set a rental rate for the selected stall before assigning it.']);
            }
            $validated['end_date'] = $validated['status'] === 'Active'
                ? null
                : ($rental->status === 'Active' ? today() : $rental->end_date);
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($validated['vendor_id']);

            if ($newStall->id !== $oldStall->id || $validated['status'] === 'Active') {
                $this->ensureStallAvailable($newStall, $rental->id);
            }

            if ($vendor->id !== $rental->vendor_id || $validated['status'] === 'Active') {
                $this->ensureVendorHasNoActiveRental($vendor, $rental->id);
            }

            $rental->update($validated);

            if ($oldStall->id !== $newStall->id && ! Rental::where('stall_id', $oldStall->id)->active()->exists()) {
                $oldStall->update(['status' => 'Available']);
            }

            if ($validated['status'] === 'Active') {
                $newStall->update(['status' => 'Occupied']);
                $this->syncVendorFromRental($vendor, $newStall, $validated);
            } elseif (! Rental::where('stall_id', $newStall->id)->active()->exists()) {
                $newStall->update(['status' => 'Available']);
                $this->clearVendorAssignmentIfUnoccupied($vendor);
            }
        });

        $this->recordActivity('updated', $rental, "Updated rental contract {$rental->contract_number}.");

        return redirect()->route('rentals')->with('success', "Rental contract {$rental->contract_number} updated successfully.");
    }

    public function endRental(Rental $rental): RedirectResponse
    {
        $stall = DB::transaction(function () use ($rental): Stall {
            $lockedRental = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($lockedRental->vendor_id);
            $stall = Stall::query()->lockForUpdate()->findOrFail($lockedRental->stall_id);

            if ($lockedRental->status !== 'Active') {
                throw ValidationException::withMessages(['rental' => 'Only an active rental can be ended.']);
            }

            $lockedRental->update([
                'end_date' => today(),
                'status' => 'Terminated',
            ]);

            if (! Rental::query()->active()->where('stall_id', $stall->id)->exists()) {
                $stall->update(['status' => 'Available']);
            }

            $this->clearVendorAssignmentIfUnoccupied($vendor);

            return $stall;
        });

        $this->recordActivity('updated', $rental, "Ended rental contract {$rental->contract_number}; vendor left stall {$stall->stall_number}.");

        return redirect()->route('rentals')->with('success', "Rental contract {$rental->contract_number} ended and stall {$stall->stall_number} released.");
    }

    public function destroyRental(Rental $rental): RedirectResponse
    {
        $contractNumber = $rental->contract_number;
        $rentalId = $rental->id;

        $deleted = DB::transaction(function () use ($rental): bool {
            $rental = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            $stall = Stall::query()->lockForUpdate()->findOrFail($rental->stall_id);
            $vendor = Vendor::query()->lockForUpdate()->findOrFail($rental->vendor_id);
            $wasActive = $rental->status === 'Active';

            if ($rental->bills()->exists()) {
                return false;
            }

            $rental->delete();

            if ($wasActive) {
                if (! Rental::query()->active()->where('stall_id', $stall->id)->exists()) {
                    $stall->update(['status' => 'Available']);
                }

                $this->clearVendorAssignmentIfUnoccupied($vendor);
            }

            return true;
        });

        if (! $deleted) {
            return back()->with('error', 'This rental has billing history and cannot be deleted. Update its status to Terminated instead.');
        }

        $this->recordActivity('deleted', null, "Deleted rental contract {$contractNumber}.", ['rental_id' => $rentalId]);

        return redirect()->route('rentals')->with('success', "Rental contract {$contractNumber} deleted successfully.");
    }

    public function storeVendor(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'residential_address' => ['nullable', 'string', 'max:1000'],
            'market_section' => ['required', 'string', 'max:100'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4096,max_height=4096'],
        ]);

        if ($request->hasFile('photo')) {
            $validated['photo_path'] = $request->file('photo')->store('vendor-photos', 'local');
            if ($validated['photo_path'] === false) {
                throw ValidationException::withMessages(['photo' => 'The ID photo could not be stored securely. Please try again.']);
            }
        }

        unset($validated['photo']);
        $validated['status'] = 'Pending';
        $vendor = Vendor::create($validated);

        $this->recordActivity('created', $vendor, "Created vendor {$vendor->name}.");

        return redirect()->route('vendors.index')->with('success', "Vendor {$vendor->name} added successfully.");
    }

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
        $request->validate([
            'vendor_file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        $handle = fopen($request->file('vendor_file')->getRealPath(), 'r');
        $headers = fgetcsv($handle);
        $expectedHeaders = ['first_name', 'last_name', 'email', 'mobile_number'];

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

        if ($rows === []) {
            throw ValidationException::withMessages(['vendor_file' => 'The CSV has no vendor rows to import.']);
        }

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

        if ($validRows === []) {
            return redirect()->route('vendors.index')->with('error', 'No rows could be imported.');
        }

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

        $message = count($validRows).' vendors imported successfully.';
        if ($importErrors !== []) {
            $message .= ' '.count($importErrors).' row(s) skipped.';
        }

        return redirect()->route('vendors.index')->with('success', $message)->with('import_errors', $importErrors);
    }

    public function payments(): View
    {
        return view('admin.payments.index', ['payments' => Payment::latest('paid_at')->get(), 'active' => 'payments']);
    }

    public function createPayment(): View
    {
        return view('admin.payments.create', ['vendors' => Vendor::orderBy('last_name')->orderBy('first_name')->get()]);
    }

    public function storePayment(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'vendor_id' => ['required', 'exists:vendors,id'],
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'numeric', 'min:0.01', 'max:99999999.99'],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $vendor = Vendor::findOrFail($validated['vendor_id']);
        $payment = Payment::create([
            ...$validated,
            'vendor_id' => $vendor->id,
            'vendor_name' => $vendor->name,
        ]);
        $this->recordActivity('created', $vendor, "Recorded payment for {$vendor->name}.", ['receipt_number' => $payment->receipt_number]);

        return redirect()->route('payments')->with('success', 'Payment recorded successfully. Receipt '.$payment->receipt_number.' was generated automatically.');
    }

    public function dueDates(Request $request): View
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'days' => ['nullable', 'in:30,60,90'],
            'due_status' => ['nullable', 'in:today,overdue'],
        ]);
        $expiringRentals = Rental::with(['vendor', 'stall'])
            ->search($request->input('search'))->expiringSoon($request->integer('days') ?: 90)
            ->orderBy('end_date')
            ->orderBy('id')->paginate(10, ['*'], 'rentals_page')->withQueryString();
        $overdueBills = Bill::outstanding()->search($request->input('search'))
            ->whereDate('due_date', '<=', today())
            ->when($request->input('due_status') === 'today', fn ($bills) => $bills->whereDate('due_date', today()))
            ->when($request->input('due_status') === 'overdue', fn ($bills) => $bills->whereDate('due_date', '<', today()))
            ->orderBy('due_date')->orderBy('id')->paginate(10, ['*'], 'bills_page')->withQueryString();

        return view('admin.due-dates', [
            'expiringRentals' => $expiringRentals,
            'overdueBills' => $overdueBills,
        ]);
    }

    public function reports(Request $request): View
    {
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
        $stalls = Stall::query()->when($request->filled('section'), fn ($query) => $query->where('market_section', $request->input('section')))->get(['market_section', 'status']);
        $vendors = Vendor::query()->when($request->filled('section'), fn ($query) => $query->where('market_section', $request->input('section')));
        $bills = Bill::query()->when($request->filled('section'), fn ($query) => $query->whereHas('vendor', fn ($vendors) => $vendors->where('market_section', $request->input('section'))));
        $payments = Payment::query()->where('status', 'Paid')->whereNull('reversed_at')
            ->when($request->filled('section'), fn ($query) => $query->whereHas('vendor', fn ($vendors) => $vendors->where('market_section', $request->input('section'))))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('paid_at', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('paid_at', '<=', $request->input('to')))
            ->orderBy('paid_at')->get(['amount', 'paid_at', 'payment_method']);
        $dailyCollections = Payment::query()->where('status', 'Paid')->whereNull('reversed_at')
            ->when($request->filled('section'), fn ($query) => $query->whereHas('vendor', fn ($vendors) => $vendors->where('market_section', $request->input('section'))))
            ->orderBy('paid_at')->get(['amount', 'paid_at', 'payment_method'])
            ->groupBy(fn (Payment $payment): string => $payment->paid_at->format('Y-m-d'))
            ->map(fn ($dayPayments): array => [
                'cash' => (float) $dayPayments->where('payment_method', 'Cash')->sum('amount'),
                'digital' => (float) $dayPayments->whereIn('payment_method', ['Bank transfer', 'E-Wallet', 'Maya'])->sum('amount'),
                'other' => (float) $dayPayments->reject(fn (Payment $payment): bool => in_array($payment->payment_method, ['Cash', 'Bank transfer', 'E-Wallet', 'Maya'], true))->sum('amount'),
            ]);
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

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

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

    private function currentVendor(): ?Vendor
    {
        return Vendor::forUser(auth()->user());
    }
}
