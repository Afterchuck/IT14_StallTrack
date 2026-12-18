<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * Keep only Cash and E-Wallet: drop the Maya checkout channel and relabel recorded non-cash payments as E-Wallet.
     */
    public function up(): void
    {
        $mayaQrPaths = DB::table('payment_channels')->where('provider', 'Maya')->whereNotNull('qr_path')->pluck('qr_path');

        DB::transaction(function (): void {
            DB::table('payment_channels')->where('provider', 'Maya')->delete();
            DB::table('payment_channels')->where('provider', 'E-Wallet')->update(['is_default' => true, 'updated_at' => now()]);
            DB::table('payments')
                ->whereNotNull('payment_method')
                ->whereNotIn('payment_method', ['Cash', 'E-Wallet'])
                ->update(['payment_method' => 'E-Wallet']);
        });

        $sharedQrPaths = DB::table('payment_channels')->whereIn('qr_path', $mayaQrPaths)->pluck('qr_path');
        Storage::disk('public')->delete($mayaQrPaths->diff($sharedQrPaths)->all());
    }

    /**
     * The removed Maya settings and original payment method labels cannot be restored.
     */
    public function down(): void
    {
        //
    }
};
