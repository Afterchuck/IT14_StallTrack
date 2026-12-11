<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->decimal('amount_received', 10, 2)->nullable()->after('amount');
            $table->decimal('change_amount', 10, 2)->nullable()->after('amount_received');
            $table->decimal('remaining_balance', 10, 2)->nullable()->after('change_amount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['amount_received', 'change_amount', 'remaining_balance']);
        });
    }
};
