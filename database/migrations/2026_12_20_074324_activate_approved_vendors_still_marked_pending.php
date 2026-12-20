<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Approving a vendor account used to leave the vendor's own status as Pending.
     */
    public function up(): void
    {
        DB::table('vendors')
            ->whereNotNull('user_id')
            ->where('approval_status', 'Approved')
            ->where('status', 'Pending')
            ->update(['status' => 'Active', 'updated_at' => now()]);
    }

    /**
     * The corrected vendors cannot be told apart from other active vendors, so there is nothing to undo.
     */
    public function down(): void {}
};
