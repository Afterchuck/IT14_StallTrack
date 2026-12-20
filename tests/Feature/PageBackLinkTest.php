<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Bill;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\SupportRequest;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageBackLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_subpages_show_one_back_link_to_their_parent_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $vendor = Vendor::factory()->create();
        $bill = Bill::factory()->for($vendor)->create();
        $rental = Rental::factory()->for($vendor)->create(['start_date' => today(), 'end_date' => null]);
        $billingDate = today()->toDateString();

        $this->assertBackLink(route('vendors.create'), route('vendors.index'), 'Back to vendors');
        $this->assertBackLink(route('vendors.show', $vendor), route('vendors.index'), 'Back to vendors');
        $this->assertBackLink(route('vendors.edit', $vendor), route('vendors.show', $vendor), 'Back to vendor account');
        $this->assertBackLink(route('announcements.edit', Announcement::factory()->create()), route('announcements'), 'Back to announcements');
        $this->assertBackLink(route('admin.notifications'), route('dashboard'), 'Back to dashboard');
        $this->assertBackLink(route('admin.support.show', SupportRequest::factory()->create()), route('admin.notifications'), 'Back to notifications');
        $this->assertBackLink(route('due-dates'), route('dashboard'), 'Back to dashboard');
        $this->assertBackLink(route('payments.verifications'), route('payments'), 'Back to collections');
        $this->assertBackLink(route('payment-methods.index'), route('payments'), 'Back to collections');
        $this->assertBackLink(route('rental-billing'), route('payments'), 'Back to collections');
        $this->assertBackLink(route('bills.show', $bill), route('payments', ['vendor_id' => $vendor->id]), 'Back to collections');
        $this->assertBackLink(
            route('rental-billing.preview', ['rental' => $rental, 'billing_date' => $billingDate]),
            route('rental-billing', ['billing_date' => $billingDate]),
            'Back to rental billing',
        );
    }

    public function test_vendor_subpages_show_one_back_link_to_payments(): void
    {
        $vendorUser = User::factory()->create(['role' => 'vendor']);
        $vendor = Vendor::factory()->for($vendorUser)->create();
        $bill = Bill::factory()->for($vendor)->create();
        $payment = Payment::factory()->for($vendor)->create(['bill_id' => $bill->id]);
        $this->actingAs($vendorUser);

        foreach ([
            route('vendor.payment.create'),
            route('vendor.payment.submitted', $payment),
            route('vendor.payment.receipt', $payment),
            route('vendor.bills.show', $bill),
        ] as $url) {
            $this->assertBackLink($url, route('vendor.payments'), 'Back to payments');
        }
    }

    public function test_collector_subpages_show_one_back_link_to_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'collector']));
        $rental = Rental::factory()->create();

        $this->assertBackLink(route('collector.notifications'), route('collector.dashboard'), 'Back to dashboard');
        $this->assertBackLink(route('collector.vendor', $rental->vendor), route('collector.dashboard'), 'Back to roster');
    }

    public function test_main_navigation_pages_do_not_show_a_back_link(): void
    {
        $vendorUser = User::factory()->create(['role' => 'vendor']);
        Vendor::factory()->for($vendorUser)->create();
        $pagesByRole = [
            [User::factory()->create(['role' => 'admin']), ['dashboard', 'vendors.index', 'stalls', 'rentals', 'payments', 'reports', 'announcements']],
            [$vendorUser, ['vendor.dashboard', 'vendor.stall', 'vendor.payments', 'vendor.notifications', 'vendor.support']],
            [User::factory()->create(['role' => 'collector']), ['collector.dashboard']],
        ];

        foreach ($pagesByRole as [$user, $routeNames]) {
            foreach ($routeNames as $routeName) {
                $this->actingAs($user)->get(route($routeName))->assertOk()->assertDontSee('aria-label="Back to', false);
            }
        }
    }

    private function assertBackLink(string $url, string $parentUrl, string $label): void
    {
        $html = $this->get($url)->assertOk()->getContent();

        preg_match_all('/href="([^"]*)"\s+aria-label="(Back to [^"]*)"/', $html, $links);

        $this->assertSame([[e($parentUrl)], [$label]], [$links[1], $links[2]], "Unexpected Back links on {$url}.");
    }
}
