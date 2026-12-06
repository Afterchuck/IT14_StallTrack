<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Payment;
use App\Models\PaymentChannel;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VendorPaymentMethodsTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_sees_cash_and_only_admin_published_e_wallet_qr_codes(): void
    {
        [$user, $vendor] = $this->vendorWithOutstandingBill();
        PaymentChannel::updateOrCreate(['provider' => 'GCash'], [
            'is_enabled' => true,
            'is_default' => true,
            'account_name' => 'Public Market',
            'receiving_number' => '+639171234567',
            'qr_path' => 'payment-channel-qrs/gcash.png',
        ]);
        PaymentChannel::create([
            'provider' => 'Maya',
            'is_enabled' => true,
            'qr_path' => null,
        ]);

        $this->actingAs($user)->get(route('vendor.dashboard'))
            ->assertOk()
            ->assertDontSee('Record payment');
        $this->get(route('vendor.payments'))
            ->assertOk()
            ->assertSee('Record payment')
            ->assertSee(route('vendor.payment.create'), false);
        $this->actingAs($user)->get(route('vendor.payment.create'))
            ->assertOk()
            ->assertSee('Cash payment')
            ->assertSee('E-Wallet payment')
            ->assertSee('Have you finished paying?')
            ->assertSee('Yes, submit payment')
            ->assertSee('Confirm payment method')
            ->assertSee('Do you want to select')
            ->assertSee('payment-channel-qrs/gcash.png')
            ->assertSee('Cash payment selected.')
            ->assertSee('E-Wallet selected.')
            ->assertSee('Upload payment proof (optional)')
            ->assertDontSee('Maya');
    }

    public function test_vendor_can_submit_a_cash_payment_without_a_wallet_reference(): void
    {
        [$user, $vendor, $bill] = $this->vendorWithOutstandingBill();

        $this->actingAs($user)->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id,
            'amount' => '500.00',
            'paid_at' => today()->toDateString(),
            'payment_method' => 'Cash',
            'confirmed' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('payments', [
            'vendor_id' => $vendor->id,
            'submission_bill_id' => $bill->id,
            'amount' => '500.00',
            'payment_method' => 'Cash',
            'reference_number' => null,
            'status' => 'Recorded',
        ]);
    }

    public function test_vendor_without_a_bill_can_submit_an_e_wallet_reference_and_optional_proof(): void
    {
        $user = User::factory()->create(['role' => 'vendor']);
        $vendor = Vendor::factory()->for($user)->create();
        $this->actingAs($user)->get(route('vendor.payment.create'))
            ->assertOk()
            ->assertSee('Choose a payment method')
            ->assertSee('Cash payment')
            ->assertSee('E-Wallet payment')
            ->assertSee('demo-gcash-qr.svg')
            ->assertSee('Upload e-wallet proof')
            ->assertSee('Submit e-wallet proof');

        $this->post(route('vendor.payment.store'), [
            'amount' => '500.00',
            'paid_at' => today()->toDateString(),
            'payment_method' => 'GCash',
            'reference_number' => 'GCASH-NO-BILL',
            'confirmed' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('payments', [
            'vendor_id' => $vendor->id,
            'amount' => '500.00',
            'payment_method' => 'GCash',
            'reference_number' => 'GCASH-NO-BILL',
            'submission_bill_id' => null,
            'status' => 'Recorded',
        ]);

        $notification = $vendor->notifications()->sole();
        $this->assertSame('e_wallet_payment_submitted', $notification->data['kind']);
        $this->actingAs($user)->get(route('vendor.notifications'))
            ->assertOk()
            ->assertSee('E-wallet payment under verification')
            ->assertSee('Payment being verified');
    }

    public function test_vendor_must_use_a_published_wallet_and_provide_its_reference(): void
    {
        [$user, $vendor, $bill] = $this->vendorWithOutstandingBill();
        PaymentChannel::updateOrCreate(['provider' => 'GCash'], [
            'is_enabled' => true,
            'is_default' => true,
            'qr_path' => 'payment-channel-qrs/gcash.png',
        ]);

        $data = [
            'bill_id' => $bill->id,
            'amount' => '500.00',
            'paid_at' => today()->toDateString(),
            'payment_method' => 'GCash',
            'confirmed' => 1,
        ];

        $this->actingAs($user)->post(route('vendor.payment.store'), $data)
            ->assertSessionHasErrors('reference_number');
        $this->post(route('vendor.payment.store'), [...$data, 'payment_method' => 'Maya', 'reference_number' => 'MAYA-123'])
            ->assertSessionHasErrors('payment_method');
        $this->post(route('vendor.payment.store'), [...$data, 'reference_number' => 'GCASH-123'])
            ->assertRedirect();
        $this->assertDatabaseHas('payments', [
            'vendor_id' => $vendor->id,
            'payment_method' => 'GCash',
            'reference_number' => 'GCASH-123',
            'proof_path' => null,
            'submission_bill_id' => null,
            'status' => 'Recorded',
        ]);
        Storage::fake('local');
        $this->post(route('vendor.payment.store'), [...$data, 'reference_number' => 'GCASH-124', 'proof' => UploadedFile::fake()->image('payment.png')])
            ->assertRedirect();

        $this->assertDatabaseHas('payments', [
            'vendor_id' => $vendor->id,
            'payment_method' => 'GCash',
            'reference_number' => 'GCASH-124',
            'status' => 'Recorded',
        ]);
        $payment = Payment::where('vendor_id', $vendor->id)
            ->where('reference_number', 'GCASH-124')
            ->firstOrFail();

        $this->assertNotNull($payment->proof_path);
        Storage::disk('local')->assertExists($payment->proof_path);
    }

    public function test_admin_can_review_an_e_wallet_photo_and_verify_its_reference_without_applying_a_bill_payment(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        [$vendorUser, $vendor, $bill] = $this->vendorWithOutstandingBill();
        Storage::disk('local')->put('vendor-payment-proofs/'.$vendor->id.'/payment.png', 'proof');
        $payment = Payment::factory()->for($vendor)->create([
            'amount' => '500.00',
            'payment_method' => 'GCash',
            'reference_number' => 'GCASH-123',
            'proof_path' => 'vendor-payment-proofs/'.$vendor->id.'/payment.png',
            'status' => 'Recorded',
        ]);

        $this->actingAs($admin)->get(route('payments.verifications'))
            ->assertOk()
            ->assertSee('GCASH-123')
            ->assertSee('Verify e-wallet reference')
            ->assertSee(route('payments.proof', $payment), false);

        $this->patch(route('payments.verifications.verify', $payment))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'bill_id' => null, 'status' => 'Paid', 'recorded_by' => $admin->id]);
        $this->assertSame('0.00', $bill->fresh()->paid_amount);
        $notification = $vendor->notifications()->sole();
        $this->assertSame('e_wallet_payment_verified', $notification->data['kind']);
        $this->actingAs($vendorUser)->get(route('vendor.notifications'))
            ->assertOk()
            ->assertSee('E-wallet payment verified')
            ->assertSee('Payment successful');
        $this->post(route('vendor.notifications.read', $notification))
            ->assertRedirect(route('vendor.payments'));
        $this->assertNotNull($notification->fresh()->read_at);
    }

    /** @return array{0: User, 1: Vendor, 2: Bill} */
    private function vendorWithOutstandingBill(): array
    {
        $user = User::factory()->create(['role' => 'vendor']);
        $vendor = Vendor::factory()->for($user)->create();
        $bill = Bill::factory()->for($vendor)->create(['amount' => '1000.00']);

        return [$user, $vendor, $bill];
    }
}
