<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->string('stalltrack_reference', 30)->nullable()->unique()->after('receipt_number');
        });

        DB::table('payments')->whereNull('stalltrack_reference')->orderBy('id')->select(['id', 'created_at'])
            ->each(function (object $payment): void {
                $date = ($payment->created_at ? Carbon::parse($payment->created_at) : now())->format('Ymd');
                do {
                    $reference = 'STR-'.$date.'-'.strtoupper(Str::random(6));
                } while (DB::table('payments')->where('stalltrack_reference', $reference)->exists());

                DB::table('payments')->where('id', $payment->id)->update(['stalltrack_reference' => $reference]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropUnique(['stalltrack_reference']);
            $table->dropColumn('stalltrack_reference');
        });
    }
};
