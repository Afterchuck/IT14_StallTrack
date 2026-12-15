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
        Schema::create('support_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sender_name', 255);
            $table->string('sender_role', 20);
            $table->text('body');
            $table->timestamps();

            $table->index(['support_request_id', 'created_at']);
        });

        $vendorNameColumns = Schema::hasColumn('vendors', 'name')
            ? ['vendors.name as vendor_name']
            : ['vendors.first_name', 'vendors.last_name'];

        DB::table('support_requests')
            ->join('vendors', 'vendors.id', '=', 'support_requests.vendor_id')
            ->orderBy('support_requests.id')
            ->select([...[
                'support_requests.id',
                'support_requests.message',
                'support_requests.created_at',
                'support_requests.updated_at',
                'vendors.user_id',
            ], ...$vendorNameColumns])
            ->each(function (object $supportRequest): void {
                DB::table('support_messages')->insert([
                    'support_request_id' => $supportRequest->id,
                    'user_id' => $supportRequest->user_id,
                    'sender_name' => $supportRequest->vendor_name ?? trim($supportRequest->first_name.' '.$supportRequest->last_name),
                    'sender_role' => 'vendor',
                    'body' => $supportRequest->message,
                    'created_at' => $supportRequest->created_at,
                    'updated_at' => $supportRequest->updated_at,
                ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('support_messages');
    }
};
