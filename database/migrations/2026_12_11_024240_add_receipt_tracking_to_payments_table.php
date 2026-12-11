<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->timestamp('confirmed_at')->nullable()->after('reviewed_at');
            $table->timestamp('receipt_viewed_at')->nullable()->after('confirmed_at');
        });

        // Existing confirmed payments keep their history but should not pop up again.
        DB::table('payments')->where('status', 'Paid')->update([
            'confirmed_at' => DB::raw('COALESCE(reviewed_at, updated_at, created_at)'),
            'receipt_viewed_at' => DB::raw('COALESCE(updated_at, created_at)'),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn(['confirmed_at', 'receipt_viewed_at']);
        });
    }
};
