<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A payment for a bill: cash or e-wallet, from submission through approval, rejection or reversal.
 */
class Payment extends Model
{
    use HasFactory;

    /**
     * Model events for payments.
     */
    protected static function booted(): void
    {
        // Give every new payment a receipt number and a StallTrack reference.
        static::creating(function (Payment $payment): void {
            if (blank($payment->receipt_number)) {
                $payment->receipt_number = 'RCT-'.Str::ulid();
            }
            if (blank($payment->stalltrack_reference)) {
                $payment->stalltrack_reference = self::generateStallTrackReference();
            }
        });

        // Record when a payment became approved, if not already set.
        static::saving(function (Payment $payment): void {
            if ($payment->status === self::STATUS_APPROVED && $payment->confirmed_at === null) {
                $payment->confirmed_at = now();
            }
        });
    }

    // Columns filled when a payment is submitted, reviewed, confirmed or reversed.
    protected $fillable = [
        'vendor_id', 'vendor_name', 'amount', 'amount_received', 'change_amount', 'remaining_balance', 'paid_at', 'receipt_number', 'status',
        'bill_id', 'submission_bill_id', 'payment_method', 'reference_number', 'account_name', 'account_number', 'proof_path', 'notes',
        'recorded_by', 'reversed_by', 'reversed_at', 'reversal_reason',
        'reviewed_by', 'reviewed_at', 'rejection_reason', 'confirmed_at', 'receipt_viewed_at',
    ];

    // Payment status names shared across the system.
    public const STATUS_PENDING_VERIFICATION = 'Pending Verification';

    /**
     * Approved e-wallet payments and confirmed cash payments share this stored status.
     * Only payments in this status count toward a vendor's paid amount.
     */
    public const STATUS_APPROVED = 'Paid';

    public const STATUS_REJECTED = 'Rejected';

    // Read money as two-decimal amounts and review times as dates.
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'amount_received' => 'decimal:2',
            'change_amount' => 'decimal:2',
            'remaining_balance' => 'decimal:2',
            'paid_at' => 'date',
            'reversed_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'receipt_viewed_at' => 'datetime',
        ];
    }

    /**
     * An official receipt exists only for confirmed cash and approved e-wallet payments.
     */
    /**
     * StallTrack's own reference for a payment (e.g. STR-20261211-7K3QX9). It is separate from, and never replaces,
     * the transaction reference the vendor copies from their e-wallet receipt.
     */
    public static function generateStallTrackReference(): string
    {
        do {
            $reference = 'STR-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
        } while (self::where('stalltrack_reference', $reference)->exists());

        return $reference;
    }

    // Only approved or confirmed payments get an official receipt.
    public function hasOfficialReceipt(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /**
     * A pending cash request or e-wallet submission gets a non-official submission receipt.
     */
    public function hasSubmissionReceipt(): bool
    {
        return in_array($this->status, ['Recorded', self::STATUS_PENDING_VERIFICATION], true);
    }

    /**
     * Confirmed payments whose receipt the vendor has not been shown yet.
     *
     * @param  Builder<Payment>  $query
     * @return Builder<Payment>
     */
    public function scopeWithUnseenReceipt(Builder $query, int $vendorId): Builder
    {
        return $query->where('vendor_id', $vendorId)
            ->where('status', self::STATUS_APPROVED)
            ->whereNull('receipt_viewed_at')
            ->oldest('confirmed_at')
            ->oldest('id');
    }

    /**
     * Billing totals to print on this payment's receipt.
     *
     * For an approved payment, "paid to date" counts only the approved payments on the same bill confirmed
     * up to and including this one, so an older receipt keeps showing the balance as it was after that payment.
     * For a pending submission it shows the bill as it stands now, before this payment is confirmed.
     *
     * @return array{bill_total: string, this_payment: string, paid_to_date: string, remaining: string, status: string}|null
     */
    public function billSummary(): ?array
    {
        // Use the bill the payment was applied to, or the bill it was submitted for.
        $bill = $this->bill ?? $this->submissionBill;
        if (! $bill) {
            return null;
        }

        // Add up the approved payments on this bill.
        $approvedPayments = self::query()
            ->where('bill_id', $bill->id)
            ->where('status', self::STATUS_APPROVED);

        // For an official receipt, count only payments confirmed up to this one so older receipts stay accurate.
        $countsThisPayment = $this->hasOfficialReceipt() && (int) $this->bill_id === $bill->id;
        if ($countsThisPayment) {
            $approvedPayments->where(fn (Builder $earlier) => $this->confirmed_at === null
                ? $earlier->where('id', '<=', $this->id)
                : $earlier->where('confirmed_at', '<', $this->confirmed_at)
                    ->orWhere(fn (Builder $sameTime) => $sameTime->where('confirmed_at', $this->confirmed_at)->where('id', '<=', $this->id))
                    ->orWhere(fn (Builder $legacy) => $legacy->whereNull('confirmed_at')->where('id', '<=', $this->id)));
        }

        $paidToDateCents = $approvedPayments->pluck('amount')->sum(fn (string $amount): int => Bill::cents($amount));
        $remainingCents = max(0, Bill::cents($bill->amount) - $paidToDateCents);

        // Values printed on the receipt.
        return [
            'bill_total' => Bill::decimal(Bill::cents($bill->amount)),
            'this_payment' => Bill::decimal(Bill::cents($this->amount)),
            'paid_to_date' => Bill::decimal($paidToDateCents),
            'remaining' => Bill::decimal($remainingCents),
            'status' => match (true) {
                $remainingCents === 0 => 'PAID / CONFIRMED',
                $paidToDateCents > 0 => 'PARTIALLY PAID',
                default => 'UNPAID',
            },
        ];
    }

    /**
     * The status shown on this payment's receipt: the bill's standing after an approved payment, or the review stage while pending.
     */
    public function receiptStatusLabel(): string
    {
        // An approved payment shows how the bill stands; a pending one shows its review stage.
        if ($this->hasOfficialReceipt()) {
            return $this->billSummary()['status'] ?? 'PAID / CONFIRMED';
        }

        return match ($this->status) {
            'Recorded' => 'AWAITING CASH COLLECTION',
            self::STATUS_PENDING_VERIFICATION => 'PENDING VERIFICATION',
            default => strtoupper((string) $this->status),
        };
    }

    /**
     * The bill this payment was applied to.
     */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    /**
     * The bill the vendor chose when submitting, before staff applied it.
     */
    public function submissionBill(): BelongsTo
    {
        return $this->belongsTo(Bill::class, 'submission_bill_id');
    }

    /**
     * The staff member who recorded the payment.
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * The private disk that stores vendor e-wallet receipts (configurable for Docker-backed storage).
     */
    public static function proofDisk(): FilesystemAdapter
    {
        return Storage::disk(config('filesystems.payment_proof_disk'));
    }

    /**
     * The admin who approved or rejected the payment.
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Whether another e-wallet submission already holds this transaction reference.
     * Pending and approved submissions hold a reference; rejected ones release it so the vendor can resubmit.
     */
    public static function eWalletReferenceIsTaken(string $referenceNumber, ?int $exceptPaymentId = null, bool $approvedOnly = false): bool
    {
        return self::query()
            ->where('payment_method', '!=', 'Cash')
            ->whereRaw('LOWER(TRIM(reference_number)) = ?', [mb_strtolower(trim($referenceNumber))])
            ->whereIn('status', $approvedOnly
                ? [self::STATUS_APPROVED]
                : [self::STATUS_PENDING_VERIFICATION, self::STATUS_APPROVED])
            ->when($exceptPaymentId, fn (Builder $payments) => $payments->whereKeyNot($exceptPaymentId))
            ->lockForUpdate()
            ->exists();
    }

    /**
     * The admin who reversed the payment.
     */
    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    /**
     * The vendor who made the payment.
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
