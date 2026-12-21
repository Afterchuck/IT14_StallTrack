<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A rental contract that assigns one stall to one vendor, billed month to month.
 */
class Rental extends Model
{
    use HasFactory;

    // Contract details the admin enters on the Rentals page.
    protected $fillable = ['vendor_id', 'stall_id', 'contract_number', 'start_date', 'end_date', 'rent_amount', 'billing_cycle', 'status'];

    /**
     * Model events for rental contracts.
     */
    protected static function booted(): void
    {
        // Give every new contract a unique number like CTR-AB12CD34 unless one was provided.
        static::creating(function (Rental $rental): void {
            if (filled($rental->contract_number)) {
                return;
            }

            do {
                $contractNumber = 'CTR-'.Str::upper(Str::random(8));
            } while (static::where('contract_number', $contractNumber)->exists());

            $rental->contract_number = $contractNumber;
        });
    }

    // Read dates as dates, rent as money and the due-day offset as a whole number.
    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'rent_amount' => 'decimal:2', 'billing_due_days' => 'integer'];
    }

    /**
     * Find the start-date-anchored monthly period containing the billing date; an ended rental may have a shortened final period.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable, partial: bool}
     */
    public function billingPeriod(string $billingDate): array
    {
        $date = CarbonImmutable::parse($billingDate)->startOfDay();
        $anchor = CarbonImmutable::instance($this->start_date);
        $rentalEnd = $this->end_date ? CarbonImmutable::instance($this->end_date) : null;
        // The billing date must fall inside the contract dates.
        if ($date->lt($anchor) || ($rentalEnd && $date->gt($rentalEnd))) {
            throw ValidationException::withMessages(['billing_date' => 'Choose a date within this rental.']);
        }
        // Weekly and bi-weekly cycles count whole days from the start date.
        if (in_array($this->billing_cycle, ['Weekly', 'Bi-weekly'], true)) {
            $days = $this->billing_cycle === 'Weekly' ? 7 : 14;
            $index = intdiv((int) $anchor->diffInDays($date), $days);
            $start = $anchor->addDays($index * $days);
            $end = $start->addDays($days - 1);
        } elseif (in_array($this->billing_cycle, ['Monthly', 'Quarterly'], true)) {
            // Monthly and quarterly cycles step whole months from the start date.
            $months = $this->billing_cycle === 'Monthly' ? 1 : 3;
            $difference = ($date->year - $anchor->year) * 12 + $date->month - $anchor->month;
            $index = intdiv($difference, $months);
            if ($anchor->addMonthsNoOverflow($index * $months)->gt($date)) {
                $index--;
            }
            $start = $anchor->addMonthsNoOverflow($index * $months);
            $end = $anchor->addMonthsNoOverflow(($index + 1) * $months)->subDay();
        } else {
            throw ValidationException::withMessages(['billing_date' => 'This rental has an unsupported billing cycle. Update the rental first.']);
        }
        // A contract that ends mid-period gets a shortened final period.
        $periodEnd = $rentalEnd ? $end->min($rentalEnd) : $end;

        return ['start' => $start, 'end' => $periodEnd, 'partial' => $rentalEnd !== null && $end->gt($rentalEnd)];
    }

    /**
     * The vendor renting the stall.
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * The stall being rented.
     */
    public function stall(): BelongsTo
    {
        return $this->belongsTo(Stall::class);
    }

    /**
     * Bills issued under this contract.
     */
    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    /**
     * Only contracts that are currently active.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'Active');
    }

    /**
     * Search contracts by contract number, vendor name, stall number or market section.
     */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (! filled($search)) {
            return $query;
        }
        // Escape wildcard characters so the search text is matched literally.
        $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search)).'%';

        return $query->where(fn (Builder $rentals) => $rentals->whereRaw("contract_number LIKE ? ESCAPE '!'", [$term])
            ->orWhereHas('vendor', fn (Builder $vendors) => $vendors->whereRaw("first_name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("last_name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("email LIKE ? ESCAPE '!'", [$term]))
            ->orWhereHas('stall', fn (Builder $stalls) => $stalls->whereRaw("stall_number LIKE ? ESCAPE '!'", [$term])->orWhereRaw("market_section LIKE ? ESCAPE '!'", [$term])));
    }

    /**
     * Active contracts that end within the given number of days.
     */
    public function scopeExpiringSoon(Builder $query, int $days = 30): Builder
    {
        return $query->active()
            ->whereNotNull('end_date')->whereBetween('end_date', [today(), today()->addDays($days)]);
    }
}
