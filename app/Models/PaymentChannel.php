<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class PaymentChannel extends Model
{
    protected $fillable = [
        'provider', 'is_enabled', 'account_name', 'receiving_number', 'instructions', 'qr_path', 'is_default',
    ];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'is_default' => 'boolean'];
    }

    public function qrUrl(): ?string
    {
        if (! $this->qr_path) {
            return null;
        }

        if ($this->qr_path === 'demo-e-wallet-qr.svg') {
            return asset($this->qr_path);
        }

        return Storage::disk('public')->url($this->qr_path);
    }
}
