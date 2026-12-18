<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FooterVersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_footer_shows_local_when_no_commit_was_injected(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Version local');
    }

    public function test_login_footer_shows_the_running_commit(): void
    {
        config(['app.commit' => 'abc1234']);

        $this->get(route('login'))->assertOk()->assertSee('Version abc1234');
    }

    public function test_admin_and_vendor_footers_show_the_running_commit(): void
    {
        config(['app.commit' => 'abc1234']);
        $admin = User::factory()->create(['role' => 'admin']);
        $vendorUser = User::factory()->create(['role' => 'vendor']);
        Vendor::factory()->for($vendorUser)->create();

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertSee('Version abc1234');
        $this->actingAs($vendorUser)->get(route('vendor.dashboard'))->assertOk()->assertSee('Version abc1234');
    }
}
