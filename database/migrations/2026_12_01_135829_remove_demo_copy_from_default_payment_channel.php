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
        $channel = DB::table('payment_channels')
            ->where('provider', 'GCash')
            ->where('qr_path', 'demo-gcash-qr.svg')
            ->first();

        if (! $channel) {
            return;
        }

        $updates = ['updated_at' => now()];

        if ($channel->account_name === 'StallTrack Public Market (Demo)') {
            $updates['account_name'] = 'StallTrack Public Market';
        }

        if ($channel->instructions === 'School project demo only. Do not send real money.') {
            $updates['instructions'] = null;
        }

        DB::table('payment_channels')->where('id', $channel->id)->update($updates);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $channel = DB::table('payment_channels')
            ->where('provider', 'GCash')
            ->where('qr_path', 'demo-gcash-qr.svg')
            ->first();

        if (! $channel) {
            return;
        }

        $updates = ['updated_at' => now()];

        if ($channel->account_name === 'StallTrack Public Market') {
            $updates['account_name'] = 'StallTrack Public Market (Demo)';
        }

        if ($channel->instructions === null) {
            $updates['instructions'] = 'School project demo only. Do not send real money.';
        }

        DB::table('payment_channels')->where('id', $channel->id)->update($updates);
    }
};
