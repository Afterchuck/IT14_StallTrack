<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * E-Wallet is the only online payment channel. Past Maya payments in the payments table are kept.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('payment_channels')->where('provider', 'Maya')->delete();
            DB::table('payment_channels')->where('provider', 'E-Wallet')->update(['is_default' => true, 'updated_at' => now()]);
        });
    }

    /**
     * Restore an empty, disabled Maya channel; its previous account details cannot be recovered.
     */
    public function down(): void
    {
        DB::table('payment_channels')->insertOrIgnore([
            'provider' => 'Maya',
            'is_enabled' => false,
            'is_default' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
