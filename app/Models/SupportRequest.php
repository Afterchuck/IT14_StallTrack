<?php

namespace App\Models;

use Database\Factories\SupportRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A help request a vendor sends to market administration.
 */
class SupportRequest extends Model
{
    /** @use HasFactory<SupportRequestFactory> */
    use HasFactory;

    // Columns filled when the vendor submits or staff reply.
    protected $fillable = [
        'vendor_id', 'topic', 'subject', 'message', 'status', 'admin_reply', 'replied_at',
    ];

    // Read the reply time as a date.
    protected function casts(): array
    {
        return ['replied_at' => 'datetime'];
    }

    /**
     * The vendor who asked for help.
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * All messages exchanged in this request.
     */
    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class);
    }
}
