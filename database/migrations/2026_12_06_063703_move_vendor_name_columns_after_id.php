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
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $columns = Schema::getColumnListing('vendors');
        if (($columns[1] ?? null) === 'first_name' && ($columns[2] ?? null) === 'last_name') {
            return;
        }

        Schema::table('vendors', function (Blueprint $table): void {
            $table->string('first_name')->nullable()->after('id')->change();
            $table->string('last_name')->nullable()->after('first_name')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        Schema::table('vendors', function (Blueprint $table): void {
            $table->string('first_name')->nullable()->after('approval_status')->change();
            $table->string('last_name')->nullable()->after('first_name')->change();
        });
    }
};
