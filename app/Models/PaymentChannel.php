<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An online payment channel (E-Wallet) with the QR code and account vendors pay into.
 */
class PaymentChannel extends Model
{
    // Columns the admin can set from the Payment Methods page.
    protected $fillable = [
        'provider', 'is_enabled', 'account_name', 'receiving_number', 'instructions', 'qr_path', 'is_default',
    ];

    // Read the on/off flags as true/false.
    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'is_default' => 'boolean'];
    }

    /**
     * Public web address of the QR image, or null when no QR has been uploaded.
     */
    public function qrUrl(): ?string
    {
        if (! $this->qr_path) {
            return null;
        }

        // The built-in demo QR lives in /public instead of uploaded storage.
        if ($this->qr_path === 'demo-e-wallet-qr.svg') {
            return asset($this->qr_path);
        }

        // Build the address from the current site so it works on any domain.
        return asset('storage/'.$this->qr_path);
    }
}
