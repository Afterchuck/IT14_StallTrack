<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Payment extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Payment $payment): void {
            if (blank($payment->receipt_number)) {
                $payment->receipt_number = 'RCT-'.Str::ulid();
            }
            if (blank($payment->stalltrack_reference)) {
                $payment->stalltrack_reference = self::generateStallTrackReference();
            }
        });

        static::saving(function (Payment $payment): void {
            if ($payment->status === self::STATUS_APPROVED && $payment->confirmed_at === null) {
                $payment->confirmed_at = now();
            }
        });
    }

    protected $fillable = [
        'vendor_id', 'vendor_name', 'amount', 'amount_received', 'change_amount', 'remaining_balance', 'paid_at', 'receipt_number', 'status',
        'bill_id', 'submission_bill_id', 'payment_method', 'reference_number', 'account_name', 'account_number', 'proof_path', 'notes',
        'recorded_by', 'reversed_by', 'reversed_at', 'reversal_reason',
        'reviewed_by', 'reviewed_at', 'rejection_reason', 'confirmed_at', 'receipt_viewed_at',
    ];

    public const STATUS_PENDING_VERIFICATION = 'Pending Verification';

    /**
     * Approved e-wallet payments and confirmed cash payments share this stored status.
     * Only payments in this status count toward a vendor's paid amount.
     */
    public const STATUS_APPROVED = 'Paid';

    public const STATUS_REJECTED = 'Rejected';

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

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function submissionBill(): BelongsTo
    {
        return $this->belongsTo(Bill::class, 'submission_bill_id');
    }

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

    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
