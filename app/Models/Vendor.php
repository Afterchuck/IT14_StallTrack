<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;

class Vendor extends Model
{
    protected $appends = ['name'];

    use HasFactory, Notifiable;

    public function getNameAttribute(): string
    {
        return trim(($this->attributes['first_name'] ?? '').' '.($this->attributes['last_name'] ?? ''));
    }

    public function setNameAttribute(?string $name): void
    {
        $parts = preg_split('/\s+/', trim((string) $name), 2) ?: [];
        $this->attributes['first_name'] = $parts[0] ?? '';
        $this->attributes['last_name'] = $parts[1] ?? '';
    }

    public static function forUser(User $user): ?self
    {
        return $user->vendor;
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    protected $fillable = [
        'user_id', 'name', 'first_name', 'last_name', 'stall_number', 'contract_until', 'status', 'approval_status', 'contact_number',
        'email', 'residential_address', 'photo_path', 'market_section',
        'monthly_rent', 'billing_cycle', 'contract_start_date', 'contract_end_date',
    ];

    protected function casts(): array
    {
        return [
            'contract_until' => 'date',
            'contract_start_date' => 'date',
            'contract_end_date' => 'date',
            'monthly_rent' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class);
    }

    public function supportRequests(): HasMany
    {
        return $this->hasMany(SupportRequest::class);
    }
}
