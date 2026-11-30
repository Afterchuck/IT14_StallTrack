<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentChannel extends Model
{
    protected $fillable = [
        'provider', 'is_enabled', 'account_name', 'receiving_number', 'instructions', 'qr_path', 'is_default',
    ];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'is_default' => 'boolean'];
    }
}
