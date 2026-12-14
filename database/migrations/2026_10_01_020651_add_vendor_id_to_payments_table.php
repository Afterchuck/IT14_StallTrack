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
            $table->foreignId('vendor_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        if (Schema::hasColumn('vendors', 'name')) {
            DB::statement('UPDATE payments SET vendor_id = (SELECT id FROM vendors WHERE vendors.name = payments.vendor_name) WHERE vendor_id IS NULL');
        } elseif (Schema::hasColumn('vendors', 'first_name') && Schema::hasColumn('vendors', 'last_name')) {
            $fullName = DB::getDriverName() === 'sqlite'
                ? "vendors.first_name || ' ' || vendors.last_name"
                : "CONCAT(vendors.first_name, ' ', vendors.last_name)";
            DB::statement("UPDATE payments SET vendor_id = (SELECT id FROM vendors WHERE {$fullName} = payments.vendor_name) WHERE vendor_id IS NULL");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropForeign(['vendor_id']);
            $table->dropColumn('vendor_id');
        });
    }
};
