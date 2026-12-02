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
            $table->foreignId('submission_bill_id')->nullable()->after('bill_id')->constrained('bills')->nullOnDelete();
            $table->string('reference_number', 100)->nullable()->after('payment_method');
            $table->string('proof_path')->nullable()->after('reference_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('submission_bill_id');
            $table->dropColumn(['reference_number', 'proof_path']);
        });
    }
};
