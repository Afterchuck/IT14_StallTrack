<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A login account. The role decides which portal it opens: admin, vendor or collector.
 */
#[Fillable(['name', 'first_name', 'last_name', 'email', 'mobile_number', 'password', 'role', 'must_set_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    // Always include the full name when the user is turned into an array or JSON.
    protected $appends = ['name'];

    /** @use HasFactory<UserFactory> */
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
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_set_password' => 'boolean',
        ];
    }

    /**
     * The vendor record linked to a vendor login.
     */
    public function vendor(): HasOne
    {
        return $this->hasOne(Vendor::class);
    }
}
