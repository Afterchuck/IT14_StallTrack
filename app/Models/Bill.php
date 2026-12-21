<?php

namespace App\Models;

use Database\Factories\BillFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A rent bill for one billing period. Its balance only drops when a payment is approved or confirmed.
 */
class Bill extends Model
{
    /** @use HasFactory<BillFactory> */
    use HasFactory;

    // Columns filled when a bill is created or sent.
    protected $fillable = [
        'vendor_id', 'vendor_name', 'stall_number', 'period_start', 'period_end',
        'due_date', 'amount', 'paid_amount', 'created_by',
        'rental_id', 'contract_number', 'sent_at', 'last_reminded_at',
    ];

    // Read dates as dates, money as two-decimal amounts and send times as date-times.
    protected function casts(): array
    {
        return [
            'period_start' => 'date', 'period_end' => 'date', 'due_date' => 'date',
            'amount' => 'decimal:2', 'paid_amount' => 'decimal:2',
            'sent_at' => 'datetime', 'last_reminded_at' => 'datetime',
        ];
    }

    /**
     * The vendor who owes this bill.
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * The rental contract this bill was issued under.
     */
    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    /**
     * Payments that have been applied to this bill.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Every payment transaction for this billing period: the ones applied to it and the submissions still
     * waiting for review (or rejected) that were made for it. Each payment is its own row; none are merged.
     *
     * @return Builder<Payment>
     */
    public function transactions(): Builder
    {
        return Payment::query()
            ->where(fn (Builder $payments) => $payments->where('bill_id', $this->id)
                ->orWhere(fn (Builder $submissions) => $submissions->whereNull('bill_id')->where('submission_bill_id', $this->id)))
            ->oldest('paid_at')
            ->oldest('id');
    }

    /**
     * Total of this bill's submissions still waiting for review (pending e-wallet or cash awaiting collection), in centavos.
     */
    public function awaitingReviewCents(?int $exceptPaymentId = null): int
    {
        return Payment::query()
            ->where('submission_bill_id', $this->id)
            ->whereNull('bill_id')
            ->whereIn('status', ['Recorded', Payment::STATUS_PENDING_VERIFICATION])
            ->when($exceptPaymentId, fn (Builder $payments) => $payments->whereKeyNot($exceptPaymentId))
            ->pluck('amount')
            ->sum(fn (string $amount): int => self::cents($amount));
    }

    /**
     * Bills that still have money owed.
     */
    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->whereColumn('paid_amount', '<', 'amount');
    }

    /**
     * Search bills by vendor name, stall number or contract number.
     */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (! filled($search)) {
            return $query;
        }
        // Escape wildcard characters so the search text is matched literally.
        $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search)).'%';

        return $query->where(fn (Builder $bills) => $bills->whereRaw("vendor_name LIKE ? ESCAPE '!'", [$term])
            ->orWhereRaw("stall_number LIKE ? ESCAPE '!'", [$term])
            ->orWhereRaw("contract_number LIKE ? ESCAPE '!'", [$term]));
    }

    /**
     * Total of the verified (approved) payments linked to this bill, in centavos.
     * Pending, rejected and reversed payments never count.
     */
    public function verifiedPaidCents(): int
    {
        return $this->payments()
            ->where('status', Payment::STATUS_APPROVED)
            ->pluck('amount')
            ->sum(fn (string $amount): int => self::cents($amount));
    }

    /**
     * Store paid_amount as the sum of verified payments so the balance is always
     * total billed minus total verified, never a running counter that can drift.
     * Call inside the transaction that locked this bill.
     */
    public function syncPaidAmount(): void
    {
        $this->update(['paid_amount' => self::decimal($this->verifiedPaidCents())]);
    }

    /**
     * Bills that already cover part of a period for the same vendor and stall or rental.
     * Legacy bills with no contract cover every stall; bills kept from a deleted rental cover only their own stall.
     *
     * @param  Builder<Bill>  $query
     * @return Builder<Bill>
     */
    public function scopeOverlappingPeriod(Builder $query, int $vendorId, ?int $rentalId, ?string $stallNumber, string $start, string $end): Builder
    {
        return $query->where('vendor_id', $vendorId)
            ->where(fn (Builder $bills) => $bills->where(fn (Builder $legacy) => $legacy->whereNull('rental_id')->whereNull('contract_number'))
                ->when($rentalId, fn (Builder $sameRental) => $sameRental->orWhere('rental_id', $rentalId))
                ->when($stallNumber, fn (Builder $sameStall) => $sameStall->orWhere('stall_number', $stallNumber)))
            ->whereDate('period_start', '<=', $end)
            ->whereDate('period_end', '>=', $start);
    }

    /**
     * Remaining amount owed: bill amount minus verified payments.
     */
    public function getBalanceAttribute(): string
    {
        return self::decimal(self::cents($this->amount) - self::cents($this->paid_amount ?? '0'));
    }

    /**
     * Fully paid, Partially paid or Unpaid, based on the balance.
     */
    public function getStatusAttribute(): string
    {
        if (self::cents($this->balance) === 0) {
            return 'Fully paid';
        }

        return self::cents($this->paid_amount ?? '0') > 0 ? 'Partially paid' : 'Unpaid';
    }

    /**
     * True when money is still owed after the due date.
     */
    public function getIsOverdueAttribute(): bool
    {
        return self::cents($this->balance) > 0 && $this->due_date->lt(today());
    }

    /**
     * Convert validated nonnegative decimal money to integer centavos.
     */
    public static function cents(string $amount): int
    {
        // Split the amount into pesos and centavos without floating-point rounding errors.
        $sign = str_starts_with($amount, '-') ? -1 : 1;
        [$whole, $fraction] = array_pad(explode('.', ltrim($amount, '-'), 2), 2, '');

        return $sign * (((int) $whole * 100) + (int) str_pad($fraction, 2, '0'));
    }

    /**
     * Convert centavos back to a peso amount with two decimals, such as 1500.00.
     */
    public static function decimal(int $centavos): string
    {
        return ($centavos < 0 ? '-' : '').intdiv(abs($centavos), 100).'.'.str_pad((string) (abs($centavos) % 100), 2, '0', STR_PAD_LEFT);
    }
}
