<?php

namespace Tests\Feature;

use App\Models\Rental;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VendorApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_vendor_account_is_created_pending_and_not_authenticated(): void
    {
        $response = $this->post(route('register.store'), [
            'first_name' => 'Maria',
            'last_name' => 'Vendor',
            'email' => 'maria@example.com',
            'mobile_number' => '9171234567',
            'password' => 'A-long-test-passphrase-123',
            'password_confirmation' => 'A-long-test-passphrase-123',
            'terms' => '1',
        ]);

        $response->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Your account has been created and is awaiting admin approval.');
        $this->assertGuest();
        $this->assertDatabaseHas('vendors', [
            'email' => 'maria@example.com',
            'approval_status' => 'Pending',
        ]);
    }

    public function test_pending_vendor_cannot_log_in_until_approved(): void
    {
        $user = User::factory()->create([
            'email' => 'pending@example.com',
            'password' => 'A-long-test-passphrase-123',
            'role' => 'vendor',
        ]);
        Vendor::factory()->for($user)->create(['approval_status' => 'Pending']);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'A-long-test-passphrase-123',
        ])->assertSessionHasErrors([
            'email' => 'Your vendor account has not been approved yet. Please wait at least 24 hours for admin approval.',
        ]);

        $this->assertGuest();
    }

    public function test_admin_can_approve_a_vendor_account_and_vendor_can_then_log_in(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create([
            'email' => 'approved@example.com',
            'password' => 'A-long-test-passphrase-123',
            'role' => 'vendor',
        ]);
        $vendor = Vendor::factory()->for($user)->create(['approval_status' => 'Pending']);

        $this->actingAs($admin)
            ->patch(route('vendors.approval.update', $vendor), ['approval_status' => 'Approved'])
            ->assertRedirect(route('vendors.index'));
        $this->assertDatabaseHas('vendors', [
            'id' => $vendor->id,
            'approval_status' => 'Approved',
        ]);

        $this->post(route('logout'));
        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'A-long-test-passphrase-123',
        ])->assertRedirect(route('vendor.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    #[DataProvider('approvalChanges')]
    public function test_approval_change_keeps_the_vendor_status_in_step(string $savedApproval, string $savedStatus, string $choice, string $expectedStatus, string $label): void
    {
        $vendor = Vendor::factory()->for(User::factory()->create(['role' => 'vendor']))
            ->create(['name' => 'Status Vendor', 'approval_status' => $savedApproval, 'status' => $savedStatus]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->patch(route('vendors.approval.update', $vendor), ['approval_status' => $choice])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', "Status Vendor's account status is now {$label}.");

        $vendor->refresh();
        $this->assertSame($choice, $vendor->approval_status);
        $this->assertSame($expectedStatus, $vendor->status);
        $this->get(route('vendors.index'))->assertSee('<option value="'.$choice.'" selected>'.$label.'</option>', false);
    }

    /** @return array<string, array{string, string, string, string, string}> */
    public static function approvalChanges(): array
    {
        return [
            'approve pending' => ['Pending', 'Pending', 'Approved', 'Active', 'Active'],
            'reactivate inactive' => ['Approved', 'Inactive', 'Approved', 'Active', 'Active'],
            'back to pending' => ['Approved', 'Active', 'Pending', 'Pending', 'Pending'],
            'not approved' => ['Approved', 'Active', 'Not approved', 'Inactive', 'Not approved'],
        ];
    }

    public function test_approval_change_never_ends_a_rental(): void
    {
        $vendor = Vendor::factory()->for(User::factory()->create(['role' => 'vendor']))->create(['approval_status' => 'Approved', 'status' => 'Active']);
        $rental = Rental::factory()->for($vendor)->create(['status' => 'Active']);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->patch(route('vendors.approval.update', $vendor), ['approval_status' => 'Not approved'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Not approved', $vendor->fresh()->approval_status);
        $this->assertSame('Active', $vendor->fresh()->status);
        $this->assertSame('Active', $rental->fresh()->status);
    }

    public function test_approval_change_returns_to_the_same_search(): void
    {
        $vendor = Vendor::factory()->for(User::factory()->create(['role' => 'vendor']))->create(['approval_status' => 'Pending']);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->patch(route('vendors.approval.update', ['vendor' => $vendor, 'search' => 'Juan', 'contract_status' => 'Pending', 'other' => 'x']), ['approval_status' => 'Approved'])
            ->assertRedirect(route('vendors.index', ['search' => 'Juan', 'contract_status' => 'Pending']));
    }

    public function test_only_vendors_with_a_login_have_a_status_dropdown(): void
    {
        $inactive = Vendor::factory()->for(User::factory()->create(['role' => 'vendor']))->create(['approval_status' => 'Approved', 'status' => 'Inactive']);
        $withoutLogin = Vendor::factory()->create(['user_id' => null]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('vendors.index'))
            ->assertOk()
            ->assertSee('<option value="" selected>Inactive</option>', false)
            ->assertSee(route('vendors.approval.update', $inactive))
            ->assertDontSee(route('vendors.approval.update', $withoutLogin))
            ->assertDontSee('Edit account approval');
    }

    public function test_not_approved_vendor_is_logged_out_of_vendor_pages(): void
    {
        $user = User::factory()->create([
            'email' => 'rejected@example.com',
            'password' => 'A-long-test-passphrase-123',
            'role' => 'vendor',
        ]);
        Vendor::factory()->for($user)->create(['approval_status' => 'Not approved']);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'A-long-test-passphrase-123',
        ])->assertSessionHasErrors([
            'email' => 'Your vendor account has not been approved yet. Please wait at least 24 hours for admin approval.',
        ]);
        $this->assertGuest();

        $this->actingAs($user)
            ->get(route('vendor.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_non_admin_cannot_change_vendor_approval_status(): void
    {
        $user = User::factory()->create(['role' => 'vendor']);
        $vendor = Vendor::factory()->for($user)->create(['approval_status' => 'Pending']);

        $this->actingAs($user)
            ->patch(route('vendors.approval.update', $vendor), ['approval_status' => 'Approved'])
            ->assertForbidden();

        $this->assertDatabaseHas('vendors', [
            'id' => $vendor->id,
            'approval_status' => 'Pending',
        ]);
    }

    public function test_admin_vendor_list_has_account_approval_control_and_details_actions(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'vendor']);
        $vendor = Vendor::factory()->for($user)->create([
            'name' => 'Approval Candidate',
            'approval_status' => 'Pending',
        ]);

        $this->actingAs($admin)
            ->get(route('vendors.index'))
            ->assertSee('Not approved')
            ->assertSee(route('vendors.approval.update', $vendor))
            ->assertSee(route('vendors.show', $vendor))
            ->assertSee('id="editVendorModal"', false)
            ->assertDontSee('Edit details');
    }
}
