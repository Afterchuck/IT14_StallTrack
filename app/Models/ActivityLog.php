<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audit trail entry: who did what to which record, shown in reports and dashboards.
 */
class ActivityLog extends Model
{
    // Columns that may be filled when creating a log entry.
    protected $fillable = [
        'user_id',
        'action',
        'subject_type',
        'subject_id',
        'description',
        'metadata',
    ];

    // Store extra details as JSON and read them back as an array.
    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    /**
     * The staff member who performed the action.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
