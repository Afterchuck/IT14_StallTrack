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
        if (Schema::hasColumn('vendors', 'name')) {
            Schema::table('vendors', function (Blueprint $table): void {
                if (! Schema::hasColumn('vendors', 'first_name')) {
                    $table->string('first_name')->nullable();
                }
                if (! Schema::hasColumn('vendors', 'last_name')) {
                    $table->string('last_name')->nullable();
                }
            });

            $vendorColumns = ['id', 'name'];
            if (Schema::hasColumn('vendors', 'first_name')) {
                $vendorColumns[] = 'first_name';
            }
            if (Schema::hasColumn('vendors', 'last_name')) {
                $vendorColumns[] = 'last_name';
            }

            DB::table('vendors')->select($vendorColumns)->orderBy('id')->each(function (object $vendor): void {
                $parts = preg_split('/\s+/', trim($vendor->name), 2) ?: [];
                DB::table('vendors')->where('id', $vendor->id)->update([
                    'first_name' => ($vendor->first_name ?? null) ?: ($parts[0] ?? ''),
                    'last_name' => ($vendor->last_name ?? null) ?: ($parts[1] ?? ''),
                ]);
            });

            Schema::table('vendors', function (Blueprint $table): void {
                $table->dropColumn('name');
            });
        }

        if (Schema::hasColumn('users', 'name')) {
            DB::table('users')->select(['id', 'name', 'first_name', 'last_name'])->orderBy('id')->each(function (object $user): void {
                $parts = preg_split('/\s+/', trim($user->name), 2) ?: [];
                DB::table('users')->where('id', $user->id)->update([
                    'first_name' => $user->first_name ?: ($parts[0] ?? ''),
                    'last_name' => $user->last_name ?: ($parts[1] ?? ''),
                ]);
            });

            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('name');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('users', 'name')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('name')->nullable();
            });
            DB::table('users')->select(['id', 'first_name', 'last_name'])->orderBy('id')->each(function (object $user): void {
                DB::table('users')->where('id', $user->id)->update(['name' => trim($user->first_name.' '.$user->last_name)]);
            });
        }

        if (! Schema::hasColumn('vendors', 'name')) {
            Schema::table('vendors', function (Blueprint $table): void {
                $table->string('name')->nullable();
            });
            DB::table('vendors')->select(['id', 'first_name', 'last_name'])->orderBy('id')->each(function (object $vendor): void {
                DB::table('vendors')->where('id', $vendor->id)->update(['name' => trim($vendor->first_name.' '.$vendor->last_name)]);
            });
        }
    }
};
