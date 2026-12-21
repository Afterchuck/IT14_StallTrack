<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;

/**
 * A market vendor: personal details, stall assignment, account approval and billing links.
 */
class Vendor extends Model
{
    // Always include the full name when the vendor is turned into an array or JSON.
    protected $appends = ['name'];

    use HasFactory, Notifiable;

    /**
     * Full name built from the first and last name.
     */
    public function getNameAttribute(): string
    {
        return trim(($this->attributes['first_name'] ?? '').' '.($this->attributes['last_name'] ?? ''));
    }

    /**
     * Split a full name into first and last name when it is assigned.
     */
    public function setNameAttribute(?string $name): void
    {
        $parts = preg_split('/\s+/', trim((string) $name), 2) ?: [];
        $this->attributes['first_name'] = $parts[0] ?? '';
        $this->attributes['last_name'] = $parts[1] ?? '';
    }

    /**
     * The vendor record of a signed-in vendor user.
     */
    public static function forUser(User $user): ?self
    {
        return $user->vendor;
    }

    /**
     * All rent bills issued to this vendor.
     */
    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    // Columns the admin can fill in on the vendor forms or CSV import.
    protected $fillable = [
        'user_id', 'name', 'first_name', 'last_name', 'stall_number', 'contract_until', 'status', 'approval_status', 'contact_number',
        'email', 'residential_address', 'photo_path', 'market_section',
        'monthly_rent', 'billing_cycle', 'contract_start_date', 'contract_end_date',
    ];

    // Read contract dates as dates and rent as a two-decimal amount.
    protected function casts(): array
    {
        return [
            'contract_until' => 'date',
            'contract_start_date' => 'date',
            'contract_end_date' => 'date',
            'monthly_rent' => 'decimal:2',
        ];
    }

    /**
     * The login account linked to this vendor.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * All payments made by or recorded for this vendor.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * All rental contracts this vendor has had.
     */
    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class);
    }

    /**
     * Help requests this vendor has sent.
     */
    public function supportRequests(): HasMany
    {
        return $this->hasMany(SupportRequest::class);
    }
}
