<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->renameProvider('GCash', 'E-Wallet', 'demo-gcash-qr.svg', 'demo-e-wallet-qr.svg');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->renameProvider('E-Wallet', 'GCash', 'demo-e-wallet-qr.svg', 'demo-gcash-qr.svg');
    }

    private function renameProvider(string $from, string $to, string $fromDemoQr, string $toDemoQr): void
    {
        DB::transaction(function () use ($from, $to, $fromDemoQr, $toDemoQr): void {
            if (! DB::table('payment_channels')->where('provider', $to)->exists()) {
                DB::table('payment_channels')->where('provider', $from)->update(['provider' => $to, 'updated_at' => now()]);
            }

            DB::table('payment_channels')->where('qr_path', $fromDemoQr)->update(['qr_path' => $toDemoQr]);
            DB::table('payments')->where('payment_method', $from)->update(['payment_method' => $to]);
        });
    }
};
