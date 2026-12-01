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
        $channel = DB::table('payment_channels')->where('provider', 'GCash');

        if ($channel->exists()) {
            $channel->whereNull('qr_path')->update([
                'qr_path' => 'demo-gcash-qr.svg',
                'updated_at' => now(),
            ]);

            return;
        }

        DB::table('payment_channels')->insert([
            'provider' => 'GCash',
            'is_enabled' => true,
            'account_name' => 'StallTrack Public Market',
            'receiving_number' => '0917 123 4567',
            'instructions' => null,
            'qr_path' => 'demo-gcash-qr.svg',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('payment_channels')
            ->where('provider', 'GCash')
            ->where('qr_path', 'demo-gcash-qr.svg')
            ->update(['qr_path' => null, 'updated_at' => now()]);
    }
};
