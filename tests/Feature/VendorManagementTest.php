<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\Stall;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendorManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_search_matches_full_name_stall_and_section_and_combines_with_status(): void
    {
        $juan = Vendor::factory()->create(['name' => 'Juan Dela Cruz', 'stall_number' => 'ST-000035', 'market_section' => 'Fresh Produce', 'status' => 'Active']);
        $other = Vendor::factory()->create(['name' => 'Juan Reyes', 'stall_number' => 'ST-9', 'market_section' => 'Dry Goods', 'status' => 'Inactive']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $find = fn (array $filters) => $this->get(route('vendors.index', $filters))->assertOk()->viewData('vendors')->pluck('id')->all();

        $this->assertSame([$juan->id], $find(['search' => 'Juan Dela Cruz']));
        $this->assertSame([$juan->id], $find(['search' => '000035']));
        $this->assertSame([$juan->id], $find(['search' => 'fresh']));
        $this->assertEqualsCanonicalizing([$juan->id, $other->id], $find(['search' => 'Juan']));
        $this->assertSame([$other->id], $find(['search' => 'Juan', 'contract_status' => 'Inactive']));
        $this->assertSame([], $find(['search' => '%']));
        $this->get(route('vendors.index'))
            ->assertSee('id="vendorDirectory"', false)
            ->assertSee('2 vendors found')
            ->assertDontSee('All sections');
    }

    public function test_vendor_summary_counts_every_vendor_regardless_of_page_or_search(): void
    {
        Vendor::factory()->count(12)->create(['status' => 'Active', 'monthly_rent' => '100.00']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        foreach ([[], ['search' => 'no such vendor']] as $filters) {
            $this->get(route('vendors.index', $filters))->assertOk()
                ->assertViewHas('registeredVendors', 12)
                ->assertViewHas('activeVendors', 12)
                ->assertViewHas('monthlyRentVolume', fn ($total): bool => (float) $total === 1200.0);
        }
    }

    public function test_adding_a_vendor_with_an_email_creates_a_login_that_sets_its_own_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('vendors.store'), [
            'first_name' => 'Lina',
            'last_name' => 'Cruz',
            'email' => 'Lina@Example.com',
            'contact_number' => '+63 917 555 0000',
        ])->assertSessionHasNoErrors()->assertRedirect(route('vendors.index'));

        $user = User::where('email', 'lina@example.com')->sole();
        $this->assertSame('vendor', $user->role);
        $this->assertTrue($user->must_set_password);
        $this->assertSame('+639175550000', $user->mobile_number);
        $this->assertSame('Approved', $user->vendor->approval_status);
        $this->assertSame('Active', $user->vendor->status);

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => 'lina@example.com'])->assertRedirect(route('vendor.password.setup'));
        $this->post(route('vendor.password.setup.store'), [
            'password' => 'market-stall-2026',
            'password_confirmation' => 'market-stall-2026',
        ])->assertSessionHasNoErrors()->assertRedirect(route('vendor.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->get(route('vendor.dashboard'))->assertOk();
    }

    public function test_adding_a_vendor_rejects_a_used_email_and_allows_no_email(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'taken@example.com']);
        $details = ['first_name' => 'Lina', 'last_name' => 'Cruz'];

        $this->actingAs($admin)->post(route('vendors.store'), [...$details, 'email' => 'TAKEN@example.com'])
            ->assertSessionHasErrors('email');
        $this->assertDatabaseCount('vendors', 0);

        $this->post(route('vendors.store'), $details)->assertSessionHasNoErrors();
        $this->assertNull(Vendor::sole()->user_id);
        $this->assertSame('Pending', Vendor::sole()->status);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_admin_can_record_a_payment_without_entering_a_receipt_number(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $vendor = Vendor::factory()->create();

        $this->actingAs($admin)->post(route('payments.store'), [
            'vendor_id' => $vendor->id,
            'amount' => '1200.00',
            'paid_at' => today()->toDateString(),
        ])->assertSessionHasNoErrors()->assertRedirect(route('payments'));

        $payment = Payment::firstOrFail();
        $this->assertMatchesRegularExpression('/^RCT-[0-9A-HJKMNP-TV-Z]{26}$/', $payment->receipt_number);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'vendor_id' => $vendor->id,
            'receipt_number' => $payment->receipt_number,
        ]);
    }

    public function test_admin_can_manage_a_vendor_payment_and_details(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Stall::create(['stall_number' => 'A-01', 'market_section' => 'Fresh Produce', 'status' => 'Available']);
        $vendor = Vendor::create([
            'name' => 'Vendor One',
            'email' => 'vendor@example.com',
            'stall_number' => 'A-01',
            'market_section' => 'Fresh Produce',
            'monthly_rent' => 1200,
            'billing_cycle' => 'Monthly',
            'contract_start_date' => today(),
            'contract_end_date' => today()->addYear(),
            'status' => 'Active',
        ]);

        $this->actingAs($admin)->get(route('vendors.show', $vendor))
            ->assertOk()
            ->assertSee('Vendor One');

        $this->actingAs($admin)->post(route('vendors.payments.store', $vendor), [
            'amount' => 1200,
            'paid_at' => today()->toDateString(),
            'receipt_number' => 'OR-100001',
        ])->assertRedirect(route('vendors.show', $vendor));

        $payment = Payment::firstOrFail();
        $this->assertMatchesRegularExpression('/^RCT-[0-9A-HJKMNP-TV-Z]{26}$/', $payment->receipt_number);
        $this->assertNotSame('OR-100001', $payment->receipt_number);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'vendor_name' => 'Vendor One',
            'receipt_number' => $payment->receipt_number,
            'status' => 'Recorded',
        ]);

        $this->actingAs($admin)->patch(route('vendors.payments.paid', [$vendor, $payment]))
            ->assertSessionHasErrors('payment');
        $this->assertSame('Recorded', $payment->fresh()->status);

        $bill = Bill::factory()->for($vendor)->create(['amount' => '1200.00']);
        $this->actingAs($admin)->patch(route('vendors.payments.paid', [$vendor, $payment]))
            ->assertRedirect(route('vendors.show', $vendor));

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'bill_id' => $bill->id,
            'status' => 'Paid',
        ]);
        $this->assertSame('1200.00', $bill->fresh()->paid_amount);
        $this->assertSame('Fully paid', $bill->fresh()->status);

        $this->actingAs($admin)->put(route('vendors.update', $vendor), [
            'first_name' => 'Vendor',
            'last_name' => 'Updated',
            'email' => 'vendor@example.com',
            'status' => 'Active',
        ])->assertRedirect(route('vendors.show', $vendor));

        $this->assertDatabaseHas('vendors', ['id' => $vendor->id, 'first_name' => 'Vendor', 'last_name' => 'Updated', 'stall_number' => 'A-01']);
        $this->assertDatabaseHas('payments', ['vendor_name' => 'Vendor Updated', 'receipt_number' => $payment->receipt_number]);
    }

    public function test_admin_can_edit_a_vendor_from_the_management_popup(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $stall = Stall::create([
            'stall_number' => 'M-01',
            'market_section' => 'Fresh Produce',
            'status' => 'Available',
            'monthly_rate' => 1800,
        ]);
        $vendor = Vendor::create(['name' => 'Popup Vendor', 'status' => 'Inactive']);

        $this->actingAs($admin)->get(route('vendors.index'))
            ->assertSee('id="editVendorModal"', false)
            ->assertSee('id="editVendorForm"', false)
            ->assertSee('data-vendor-name="Popup Vendor"', false)
            ->assertSee('onclick="openEditVendorModal(this)"', false)
            ->assertDontSee('href="'.route('vendors.show', $vendor).'"', false)
            ->assertDontSee(route('vendors.edit', $vendor))
            ->assertDontSee('>Details</a>', false);

        $this->put(route('vendors.update', $vendor), [
            '_form' => 'edit_vendor_modal',
            '_vendor_id' => $vendor->id,
            'first_name' => 'Updated Popup',
            'last_name' => 'Vendor',
            'email' => 'popup-vendor@example.com',
            'contact_number' => '09170000000',
            'residential_address' => 'Market Road',
            'stall_number' => $stall->stall_number,
            'contract_start_date' => today()->toDateString(),
            'status' => 'Active',
        ])->assertSessionHasNoErrors()->assertRedirect(route('vendors.index'));

        $this->assertDatabaseHas('vendors', [
            'id' => $vendor->id,
            'first_name' => 'Updated Popup',
            'last_name' => 'Vendor',
            'email' => 'popup-vendor@example.com',
            'stall_number' => null,
            'contract_start_date' => null,
            'status' => 'Active',
        ]);
        $this->assertDatabaseHas('stalls', ['id' => $stall->id, 'status' => 'Available']);
        $this->assertDatabaseCount('rentals', 0);
    }

    public function test_editing_a_vendor_never_changes_their_rental_and_inactive_requires_ending_it_first(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $stall = Stall::factory()->create(['stall_number' => 'R-01', 'market_section' => 'Dry Goods', 'monthly_rate' => 2500, 'status' => 'Available']);
        $otherStall = Stall::factory()->create(['status' => 'Available']);
        $vendor = Vendor::create(['name' => 'Renting Vendor']);
        $this->actingAs($admin)->post(route('rentals.store'), [
            'vendor_id' => $vendor->id, 'stall_id' => $stall->id, 'start_date' => '2026-11-05', 'billing_cycle' => 'Monthly', 'status' => 'Active',
        ])->assertSessionHasNoErrors();
        $rental = Rental::sole();
        $details = ['first_name' => 'Renamed', 'last_name' => 'Vendor', 'status' => 'Active'];

        $this->put(route('vendors.update', $vendor), $details)->assertSessionHasNoErrors();
        $this->put(route('vendors.update', $vendor), [
            ...$details, 'stall_number' => $otherStall->stall_number, 'market_section' => 'Food Court',
            'monthly_rent' => 1, 'contract_start_date' => '2026-01-01',
        ])->assertSessionHasNoErrors();
        $this->put(route('vendors.update', $vendor), [...$details, 'status' => 'Inactive'])
            ->assertSessionHasErrors(['status' => "End this vendor's rental on the Rentals page first."]);

        $this->assertSame($rental->getAttributes(), $rental->fresh()->getAttributes());
        $vendor->refresh();
        $this->assertSame('Renamed Vendor', $vendor->name);
        $this->assertSame('Active', $vendor->status);
        $this->assertSame('R-01', $vendor->stall_number);
        $this->assertSame('Dry Goods', $vendor->market_section);
        $this->assertSame('2500.00', $vendor->monthly_rent);
        $this->assertSame('2026-11-05', $vendor->contract_start_date->toDateString());
        $this->assertSame('Occupied', $stall->fresh()->status);
        $this->assertSame('Available', $otherStall->fresh()->status);

        $this->post(route('rentals.end', $rental))->assertSessionHasNoErrors();
        $this->put(route('vendors.update', $vendor), [...$details, 'status' => 'Inactive'])->assertSessionHasNoErrors();
        $this->assertSame('Inactive', $vendor->fresh()->status);
    }

    public function test_vendor_forms_show_the_registered_date_and_no_stall_or_rental_fields(): void
    {
        $vendor = Vendor::factory()->create();
        $vendor->forceFill(['created_at' => '2026-12-14 02:00:00', 'contract_start_date' => '2026-12-19'])->save();
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('vendors.index'))->assertOk()->assertSee('data-vendor-date-registered="Dec 14, 2026"', false);
        $this->get(route('vendors.edit', $vendor))->assertOk()->assertSee('Dec 14, 2026');
        foreach ([route('vendors.index'), route('vendors.edit', $vendor), route('vendors.create')] as $url) {
            $page = $this->get($url)->assertOk();
            foreach (['stall_number', 'market_section', 'monthly_rent', 'billing_cycle', 'contract_start_date'] as $field) {
                $page->assertDontSee('name="'.$field.'"', false);
            }
        }
    }

    public function test_admin_can_open_stall_details_and_use_matching_details_and_edit_actions(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $stall = Stall::create([
            'stall_number' => 'C-12',
            'market_section' => 'Dry Goods',
            'location' => 'Building C',
            'stall_type' => 'Standard',
            'dimensions' => '3m x 3m',
            'monthly_rate' => 2500,
            'status' => 'Available',
        ]);

        $this->actingAs($admin)
            ->get(route('stalls'))
            ->assertDontSee('>Details<', false)
            ->assertSee('Rate per square meter')
            ->assertSee('Length × Width')
            ->assertSee('stall_rate_per_sqm_input')
            ->assertSee('Edit stall C-12')
            ->assertSee('id="editStallModal"', false);

        $this->get(route('vendors.index'))
            ->assertDontSee('Rate per square meter')
            ->assertDontSee('stall_rate_per_sqm_input')
            ->assertDontSee('stall_rate_formula')
            ->assertSee('id="editVendorModal"', false);
    }

    public function test_admin_can_delete_a_vendor_without_rental_or_payment_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $vendor = Vendor::create(['name' => 'Unlinked Vendor', 'status' => 'Inactive']);

        $this->actingAs($admin)->get(route('vendors.show', $vendor))
            ->assertSee('id="deleteVendorModal"', false)
            ->assertSee('Delete vendor account?', false)
            ->assertSee('Permanently delete', false);

        $this->get(route('vendors.index'))
            ->assertSee('id="deleteVendorModal"', false)
            ->assertSee('id="deleteVendorForm"', false)
            ->assertSee('data-delete-url="'.route('vendors.destroy', $vendor).'"', false)
            ->assertSee('data-vendor-name="Unlinked Vendor"', false)
            ->assertDontSee('onsubmit="return confirm(', false);

        $this->delete(route('vendors.destroy', $vendor))
            ->assertRedirect(route('vendors.index'))
            ->assertSessionHas('success', 'Vendor account deleted.');

        $this->assertDatabaseMissing('vendors', ['id' => $vendor->id]);
    }

    public function test_vendor_delete_is_disabled_and_rejected_while_a_stall_is_assigned(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $vendor = Vendor::create([
            'name' => 'Assigned Vendor',
            'stall_number' => 'A-02',
            'status' => 'Active',
        ]);

        $this->actingAs($admin)->get(route('vendors.show', $vendor))
            ->assertSee('This vendor is linked to stall A-02.', false)
            ->assertSee('id="vendor-delete-disabled"', false)
            ->assertDontSee('id="deleteVendorModal"', false);
        $this->get(route('vendors.index'))
            ->assertSee('Cannot delete vendor Assigned Vendor because it is linked to a stall or has rental or payment history', false);

        $this->from(route('vendors.show', $vendor))->delete(route('vendors.destroy', $vendor))
            ->assertSessionHasErrors([
                'vendor' => 'This vendor is still linked to a stall. Unassign the vendor from the stall before deleting the account.',
            ]);

        $this->assertModelExists($vendor);
        $this->assertDatabaseHas('vendors', ['id' => $vendor->id, 'stall_number' => 'A-02']);
    }

    public function test_admin_cannot_delete_a_vendor_with_direct_payment_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $vendor = Vendor::create(['name' => 'Paid Vendor', 'status' => 'Inactive']);
        Payment::create([
            'vendor_id' => $vendor->id,
            'vendor_name' => $vendor->name,
            'receipt_number' => 'OR-DELETE-001',
            'paid_at' => today(),
            'amount' => 100,
            'status' => 'Paid',
        ]);

        $this->actingAs($admin)->from(route('vendors.index'))->delete(route('vendors.destroy', $vendor))
            ->assertSessionHasErrors([
                'vendor' => 'This vendor has rental or payment history and cannot be deleted. Set the vendor to inactive instead.',
            ]);

        $this->assertModelExists($vendor);
        $this->assertDatabaseHas('payments', ['receipt_number' => 'OR-DELETE-001', 'vendor_id' => $vendor->id]);
    }

    public function test_admin_cannot_delete_a_vendor_with_rental_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $vendor = Vendor::create(['name' => 'Former Tenant', 'status' => 'Inactive']);
        $stall = Stall::create(['stall_number' => 'H-01', 'market_section' => 'Dry Goods', 'status' => 'Available']);
        $rental = Rental::create([
            'vendor_id' => $vendor->id,
            'stall_id' => $stall->id,
            'contract_number' => 'CTR-H01',
            'start_date' => today()->subYear(),
            'end_date' => today()->subDay(),
            'rent_amount' => 1000,
            'billing_cycle' => 'Monthly',
            'status' => 'Expired',
        ]);

        $this->actingAs($admin)->from(route('vendors.index'))->delete(route('vendors.destroy', $vendor))
            ->assertSessionHasErrors([
                'vendor' => 'This vendor has rental or payment history and cannot be deleted. Set the vendor to inactive instead.',
            ]);

        $this->assertModelExists($vendor);
        $this->assertModelExists($rental);
    }
}
