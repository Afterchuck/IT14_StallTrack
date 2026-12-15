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
        $demoVendorEmails = [
            'elena@example.com',
            'marcus@example.com',
            'teresa@example.com',
            'danilo@example.com',
            'mateo@example.com',
            'ana@example.com',
            'rosa@example.com',
            'juan@example.com',
        ];
        $demoStallNumbers = [
            'A-102', 'B-045', 'C-110', 'M-012', 'D-102', 'A-014', 'B-021',
            'C-028', 'A-105', 'B-050', 'C-115', 'M-018', 'D-108', 'E-001',
        ];

        DB::transaction(function () use ($demoVendorEmails, $demoStallNumbers): void {
            $demoVendorIds = DB::table('vendors')->whereIn('email', $demoVendorEmails)->pluck('id');
            $demoStallIds = DB::table('stalls')->whereIn('stall_number', $demoStallNumbers)->pluck('id');
            $demoRentalNumbers = array_map(
                fn (string $stallNumber): string => 'RNT-'.str_replace('-', '', $stallNumber),
                $demoStallNumbers
            );

            DB::table('rentals')
                ->whereIn('contract_number', $demoRentalNumbers)
                ->whereIn('vendor_id', $demoVendorIds)
                ->whereIn('stall_id', $demoStallIds)
                ->whereNotExists(fn ($bills) => $bills->selectRaw('1')
                    ->from('bills')
                    ->whereColumn('bills.rental_id', 'rentals.id'))
                ->delete();

            DB::table('vendors')
                ->whereIn('id', $demoVendorIds)
                ->whereNotExists(fn ($rentals) => $rentals->selectRaw('1')
                    ->from('rentals')
                    ->whereColumn('rentals.vendor_id', 'vendors.id'))
                ->whereNotExists(fn ($bills) => $bills->selectRaw('1')
                    ->from('bills')
                    ->whereColumn('bills.vendor_id', 'vendors.id'))
                ->whereNotExists(fn ($payments) => $payments->selectRaw('1')
                    ->from('payments')
                    ->whereColumn('payments.vendor_id', 'vendors.id'))
                ->whereNotExists(fn ($supportRequests) => $supportRequests->selectRaw('1')
                    ->from('support_requests')
                    ->whereColumn('support_requests.vendor_id', 'vendors.id'))
                ->delete();

            DB::table('stalls')
                ->whereIn('id', $demoStallIds)
                ->whereNotExists(fn ($rentals) => $rentals->selectRaw('1')
                    ->from('rentals')
                    ->whereColumn('rentals.stall_id', 'stalls.id'))
                ->delete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Removed sample records cannot be restored by rolling back this migration.
    }
};
