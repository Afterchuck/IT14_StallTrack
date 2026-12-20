<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Payment;
use App\Models\PaymentChannel;
use App\Models\Rental;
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
        PaymentChannel::updateOrCreate(['provider' => 'E-Wallet'], [
            'is_enabled' => true,
            'is_default' => true,
            'account_name' => 'Public Market',
            'receiving_number' => '+639171234567',
            'qr_path' => 'payment-channel-qrs/e-wallet.png',
        ]);
        PaymentChannel::create([
            'provider' => 'Unpublished Wallet',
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
            ->assertSee('payment-channel-qrs/e-wallet.png')
            ->assertSee('Bring the selected amount to Market Administration.')
            ->assertSee('Scan the QR code and pay, then add your receipt and reference number with the Upload receipt button on your Payments page.')
            ->assertDontSee('data-open-payment-proof', false)
            ->assertDontSee('E-Wallet account name')
            ->assertDontSee('E-Wallet account number')
            ->assertDontSee('id="reference-number-e-wallet', false)
            ->assertDontSee('Payment receipt (JPG or PNG, up to 5 MB)')
            ->assertSee('Cash payment form')
            ->assertSee('Submit cash payment request')
            ->assertSee('E-Wallet payment form')
            ->assertSee('Submit E-Wallet payment for verification')
            ->assertSee('data-payment-modal', false)
            ->assertDontSee('Unpublished Wallet');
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
            'amount_received' => '500.00',
            'change_amount' => '0.00',
            'remaining_balance' => '0.00',
        ]);
    }

    public function test_cash_payment_selection_notifies_each_market_collector(): void
    {
        [$user, $vendor, $bill] = $this->vendorWithOutstandingBill();
        $firstCollector = User::factory()->create(['role' => 'collector']);
        $secondCollector = User::factory()->create(['role' => 'collector']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($user)->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id,
            'amount' => '500.00',
            'amount_received' => '500.00',
            'paid_at' => today()->toDateString(),
            'payment_method' => 'Cash',
            'confirmed' => 1,
        ])->assertRedirect();

        $payment = Payment::where('vendor_id', $vendor->id)->sole();

        foreach ([$firstCollector, $secondCollector] as $collector) {
            $notification = $collector->fresh()->notifications()->sole();

            $this->assertSame('cash_payment_selected', $notification->data['kind']);
            $this->assertSame($payment->id, $notification->data['payment_id']);
            $this->assertSame($vendor->name.' selected cash payment', $notification->data['title']);
            $this->assertSame('500.00', $notification->data['balance']);
        }

        $adminNotification = $admin->fresh()->notifications()->sole();
        $this->assertSame('vendor_payment_submitted', $adminNotification->data['kind']);
        $this->assertSame($payment->id, $adminNotification->data['payment_id']);
        $this->assertSame($vendor->name.' submitted a Cash payment', $adminNotification->data['title']);
        $this->actingAs($admin)->get(route('admin.notifications'))
            ->assertOk()
            ->assertSee($vendor->name.' submitted a Cash payment')
            ->assertSee('Review payment');
        $this->post(route('admin.notifications.read', $adminNotification))
            ->assertRedirect(route('payments.verifications', ['method' => 'cash', 'q' => $vendor->name]));
        $this->actingAs($firstCollector)->get(route('collector.dashboard'))
            ->assertOk()
            ->assertSee($vendor->name.' selected cash payment');
    }

    public function test_vendor_cannot_submit_a_second_cash_request_for_a_bill_awaiting_collection(): void
    {
        [$user, $vendor, $bill] = $this->vendorWithOutstandingBill();
        $data = [
            'bill_id' => $bill->id,
            'amount' => '500.00',
            'amount_received' => '500.00',
            'paid_at' => today()->toDateString(),
            'payment_method' => 'Cash',
            'confirmed' => 1,
        ];

        $this->actingAs($user)->post(route('vendor.payment.store'), $data)->assertRedirect();
        $this->post(route('vendor.payment.store'), $data)->assertSessionHasErrors('bill_id');

        $this->assertSame(1, Payment::where('vendor_id', $vendor->id)->count());
    }

    public function test_vendor_without_a_bill_sees_a_message_and_cannot_submit_a_payment(): void
    {
        $user = User::factory()->create(['role' => 'vendor']);
        $vendor = Vendor::factory()->for($user)->create();

        $this->actingAs($user)->get(route('vendor.payment.create'))
            ->assertOk()
            ->assertSee('No bills yet')
            ->assertSee("You don't have a stall assigned yet.", false)
            ->assertSee('No active rental')
            ->assertDontSee('Monthly rental active')
            ->assertSee(route('vendor.support'), false)
            ->assertDontSee('demo-e-wallet-qr.svg')
            ->assertDontSee('Choose cash or an official e-wallet QR code')
            ->assertDontSee('name="amount"', false);

        foreach (['E-Wallet', 'Cash'] as $paymentMethod) {
            $this->post(route('vendor.payment.store'), [
                'amount' => '500.00',
                'paid_at' => today()->toDateString(),
                'payment_method' => $paymentMethod,
                'confirmed' => 1,
            ])->assertSessionHasErrors(['bill_id' => 'You can submit a payment once a bill has been issued.']);
        }
        $this->assertSame(0, Payment::count());

        Rental::factory()->for($vendor)->create(['status' => 'Active']);
        $this->get(route('vendor.payment.create'))
            ->assertOk()
            ->assertSee('No bills yet')
            ->assertSee("Market Administration hasn't issued your first bill yet.", false)
            ->assertDontSee("You don't have a stall assigned yet.", false)
            ->assertSee('Monthly rental active')
            ->assertDontSee('No active rental');
    }

    public function test_vendor_with_every_bill_paid_sees_that_nothing_is_due(): void
    {
        [$user, , $bill] = $this->vendorWithOutstandingBill();
        $bill->update(['paid_amount' => '1000.00']);

        $this->actingAs($user)->get(route('vendor.payment.create'))
            ->assertOk()
            ->assertSee("You're all caught up")
            ->assertDontSee('No bills yet')
            ->assertDontSee('name="amount"', false);
    }

    public function test_vendor_can_still_upload_a_receipt_for_an_earlier_payment_without_a_bill(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'vendor']);
        $vendor = Vendor::factory()->for($user)->create();
        $payment = Payment::factory()->for($vendor)->create([
            'amount' => '500.00', 'payment_method' => 'E-Wallet', 'status' => 'Pending Verification',
        ]);

        $this->actingAs($user)->get(route('vendor.payment.create'))
            ->assertOk()
            ->assertSee('No bills yet')
            ->assertSee('Your E-Wallet payment of PHP 500.00 still needs its receipt.');
        $this->post(route('vendor.payment.proof.store'), [
            'account_name' => 'Vendor Account',
            'reference_number' => 'EWALLET-NO-BILL',
            'proof' => UploadedFile::fake()->image('payment.png'),
        ])->assertRedirect(route('vendor.payments'))->assertSessionHasNoErrors();

        $payment->refresh();
        $this->assertSame('EWALLET-NO-BILL', $payment->reference_number);
        $this->assertNull($payment->submission_bill_id);
        $this->assertSame('Pending Verification', $payment->status);
        Storage::disk('local')->assertExists($payment->proof_path);

        $adminNotification = $admin->notifications()->sole();
        $this->assertSame('vendor_payment_submitted', $adminNotification->data['kind']);
        $this->assertSame($payment->id, $adminNotification->data['payment_id']);
        $this->assertSame('E-Wallet', $adminNotification->data['payment_method']);
        $this->actingAs($admin)->post(route('admin.notifications.read', $adminNotification))
            ->assertRedirect(route('payments.verifications', ['q' => 'EWALLET-NO-BILL']));
    }

    public function test_e_wallet_payment_needs_only_a_published_wallet_then_receipt_and_details_through_payment_proof(): void
    {
        Storage::fake('local');
        [$user, $vendor, $bill] = $this->vendorWithOutstandingBill();
        $data = [
            'bill_id' => $bill->id,
            'amount' => '500.00',
            'paid_at' => today()->toDateString(),
            'payment_method' => 'E-Wallet',
            'confirmed' => 1,
        ];

        $this->actingAs($user)->post(route('vendor.payment.store'), [...$data, 'payment_method' => 'Maya'])
            ->assertSessionHasErrors('payment_method');
        $this->post(route('vendor.payment.store'), $data)
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $payment = Payment::where('vendor_id', $vendor->id)->sole();
        $this->assertNull($payment->reference_number);
        $this->assertNull($payment->proof_path);
        $this->assertSame('Pending Verification', $payment->status);
        $this->assertSame('0.00', $bill->fresh()->paid_amount);
        $this->assertSame('e_wallet_payment_submitted', $vendor->notifications()->sole()->data['kind']);
        $this->get(route('vendor.notifications'))
            ->assertOk()
            ->assertSee('E-wallet payment under verification')
            ->assertSee('Payment being verified');

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->patch(route('payments.verifications.verify', $payment), ['confirmed' => 1])
            ->assertSessionHasErrors('payment');
        $this->get(route('payments.verifications'))->assertOk()->assertSee('Approval is unavailable until it is provided.');
        $this->assertSame('0.00', $bill->fresh()->paid_amount);

        $details = ['account_name' => 'Vendor Account', 'account_number' => '09171234567', 'reference_number' => ' EWALLET-123 '];
        $this->actingAs($user)->post(route('vendor.payment.proof.store'), $details)
            ->assertSessionHasErrors('proof');
        $this->post(route('vendor.payment.proof.store'), [...$details, 'proof' => UploadedFile::fake()->image('payment.png')])
            ->assertRedirect(route('vendor.payments'));
        $payment->refresh();
        $this->assertSame('EWALLET-123', $payment->reference_number);
        $this->assertSame('Vendor Account', $payment->account_name);
        Storage::disk('local')->assertExists($payment->proof_path);

        $this->actingAs($admin)->patch(route('payments.verifications.verify', $payment), ['confirmed' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('500.00', $bill->fresh()->paid_amount);
    }

    public function test_admin_can_review_an_e_wallet_photo_and_apply_its_verified_amount_to_the_selected_bill(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        [$vendorUser, $vendor, $bill] = $this->vendorWithOutstandingBill();
        Storage::disk('local')->put('vendor-payment-proofs/'.$vendor->id.'/payment.png', 'proof');
        $payment = Payment::factory()->for($vendor)->create([
            'amount' => '500.00',
            'payment_method' => 'E-Wallet',
            'reference_number' => 'EWALLET-123',
            'account_name' => 'Vendor Account',
            'account_number' => '09171234567',
            'proof_path' => 'vendor-payment-proofs/'.$vendor->id.'/payment.png',
            'submission_bill_id' => $bill->id,
            'status' => 'Pending Verification',
        ]);

        $this->actingAs($admin)->get(route('payments.verifications'))
            ->assertOk()
            ->assertSee('EWALLET-123')
            ->assertSee('Vendor Account')
            ->assertDontSee('09171234567')
            ->assertDontSee('account number')
            ->assertSee('Approve payment')
            ->assertSee($bill->stall_number)
            ->assertSee($bill->period_start->format('M d, Y'))
            ->assertSee(route('payments.proof', $payment), false);
        $this->get(route('payments.proof', $payment))->assertOk();
        $this->actingAs($vendorUser)->get(route('payments.proof', $payment))
            ->assertForbidden();

        $this->actingAs($admin);
        $this->patch(route('payments.verifications.verify', $payment))
            ->assertSessionHasErrors('confirmed');
        $this->assertSame('0.00', $bill->fresh()->paid_amount);

        $this->patch(route('payments.verifications.verify', $payment), ['confirmed' => 1])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'bill_id' => $bill->id, 'status' => 'Paid', 'recorded_by' => $admin->id, 'reviewed_by' => $admin->id]);
        $this->assertNotNull($payment->fresh()->reviewed_at);
        $this->assertSame('500.00', $bill->fresh()->paid_amount);
        $this->assertSame('Partially paid', $bill->fresh()->status);

        $this->patch(route('payments.verifications.verify', $payment), ['confirmed' => 1])
            ->assertSessionHasErrors('payment');
        $this->assertSame('500.00', $bill->fresh()->paid_amount);
        $this->get(route('payments.verifications', ['status' => 'approved']))
            ->assertOk()
            ->assertSee('EWALLET-123')
            ->assertSee('Approved by')
            ->assertSee($admin->name)
            ->assertDontSee('Approve payment');
        $this->actingAs($vendorUser)->get(route('vendor.payment.receipt', $payment))
            ->assertOk()
            ->assertSee('EWALLET-123');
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

    public function test_e_wallet_receipt_must_be_a_jpg_or_png_up_to_five_megabytes(): void
    {
        Storage::fake('local');
        [$user, , $bill] = $this->vendorWithOutstandingBill();
        $paymentChannel = PaymentChannel::query()->where('is_enabled', true)->whereNotNull('qr_path')->firstOrFail();
        $data = [
            'bill_id' => $bill->id,
            'amount' => '500.00',
            'paid_at' => today()->toDateString(),
            'payment_method' => $paymentChannel->provider,
            'account_name' => 'Vendor Account',
            'account_number' => '09171234567',
            'reference_number' => 'WALLET-RECEIPT-1',
            'confirmed' => 1,
        ];

        $this->actingAs($user)->post(route('vendor.payment.store'), [...$data, 'proof' => UploadedFile::fake()->create('payment.gif', 20, 'image/gif')])
            ->assertSessionHasErrors('proof');
        $this->post(route('vendor.payment.store'), [...$data, 'proof' => UploadedFile::fake()->image('payment.png')->size(5121)])
            ->assertSessionHasErrors('proof');
        $this->post(route('vendor.payment.store'), [...$data, 'proof' => UploadedFile::fake()->image('payment.jpg')->size(5000)])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

    public function test_collector_confirmation_applies_the_selected_cash_amount_and_reuses_its_payment_record(): void
    {
        $user = User::factory()->create(['role' => 'vendor']);
        $vendor = Vendor::factory()->for($user)->create();
        $rental = Rental::factory()->for($vendor)->create();
        Bill::factory()->for($vendor)->create([
            'rental_id' => $rental->id,
            'amount' => '300.00',
            'period_start' => today()->subMonth()->startOfMonth()->toDateString(),
            'period_end' => today()->subMonth()->endOfMonth()->toDateString(),
            'due_date' => today()->subDays(3)->toDateString(),
        ]);
        $bill = Bill::factory()->for($vendor)->create([
            'rental_id' => $rental->id,
            'amount' => '1000.00',
        ]);
        $collector = User::factory()->create(['role' => 'collector']);

        $this->actingAs($user)->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id,
            'amount' => '1000.00',
            'paid_at' => today()->toDateString(),
            'payment_method' => 'Cash',
            'confirmed' => 1,
        ])->assertRedirect();

        $submission = Payment::where('vendor_id', $vendor->id)->sole();
        $this->assertDatabaseHas('payments', [
            'id' => $submission->id,
            'status' => 'Recorded',
            'amount' => '1000.00',
            'amount_received' => '1000.00',
            'remaining_balance' => '0.00',
        ]);

        $this->actingAs($collector)->get(route('collector.vendor', $vendor))
            ->assertOk()
            ->assertSee('Vendor cash payment awaiting collection')
            ->assertSee('1,000.00')
            ->assertSee('Cash Hand');
        $this->post(route('collector.collection.confirm', $vendor), [
            'payment_method' => 'QR Pay',
        ])->assertSessionHasErrors('payment_method');
        $this->post(route('collector.collection.confirm', $vendor), [
            'payment_method' => 'Cash',
        ])->assertRedirect(route('collector.vendor', $vendor));

        $this->assertDatabaseHas('payments', [
            'id' => $submission->id,
            'bill_id' => $bill->id,
            'status' => 'Paid',
            'amount' => '1000.00',
            'amount_received' => '1000.00',
            'remaining_balance' => '0.00',
            'recorded_by' => $collector->id,
        ]);
        $this->assertSame('1000.00', $bill->fresh()->paid_amount);
        $this->assertSame(1, Payment::where('vendor_id', $vendor->id)->count());
    }

    public function test_admin_can_reject_a_pending_e_wallet_submission(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$vendorUser, $vendor, $bill] = $this->vendorWithOutstandingBill();
        $payment = Payment::factory()->for($vendor)->create([
            'payment_method' => 'E-Wallet',
            'reference_number' => 'EWALLET-REJECT',
            'status' => 'Pending Verification',
        ]);

        $this->actingAs($admin)->patch(route('payments.verifications.reject', $payment), [
            'rejection_reason' => 'The screenshot does not match the submitted reference.',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'Rejected',
            'recorded_by' => $admin->id,
            'reviewed_by' => $admin->id,
            'rejection_reason' => 'The screenshot does not match the submitted reference.',
        ]);
        $this->assertSame('0.00', $bill->fresh()->paid_amount);
        $this->patch(route('payments.verifications.verify', $payment), ['confirmed' => 1])
            ->assertSessionHasErrors('payment');
        $this->assertSame('0.00', $bill->fresh()->paid_amount);
        $this->get(route('payments.verifications', ['status' => 'rejected']))
            ->assertOk()
            ->assertSee('EWALLET-REJECT')
            ->assertSee('The screenshot does not match the submitted reference.');

        $notification = $vendor->notifications()->sole();
        $this->assertSame('e_wallet_payment_rejected', $notification->data['kind']);
        $this->actingAs($vendorUser)->get(route('vendor.notifications'))
            ->assertOk()
            ->assertSee('Payment needs correction');
        $this->get(route('vendor.payments'))
            ->assertOk()
            ->assertSee('Reason: The screenshot does not match the submitted reference.')
            ->assertSee('Submit a new payment');
    }

    public function test_rejection_requires_a_reason(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [, $vendor] = $this->vendorWithOutstandingBill();
        $payment = Payment::factory()->for($vendor)->create([
            'payment_method' => 'E-Wallet',
            'reference_number' => 'EWALLET-NO-REASON',
            'status' => 'Pending Verification',
        ]);

        $this->actingAs($admin)->patch(route('payments.verifications.reject', $payment), ['rejection_reason' => ''])
            ->assertSessionHasErrors('rejection_reason');

        $this->assertSame('Pending Verification', $payment->fresh()->status);
    }

    public function test_admin_cannot_approve_an_older_submission_whose_reference_is_already_approved(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [, $vendor, $bill] = $this->vendorWithOutstandingBill();
        Payment::factory()->for($vendor)->create([
            'payment_method' => 'E-Wallet',
            'reference_number' => 'EWALLET-APPROVED',
            'status' => 'Paid',
        ]);
        $duplicate = Payment::factory()->for($vendor)->create([
            'amount' => '300.00',
            'payment_method' => 'E-Wallet',
            'reference_number' => 'ewallet-approved',
            'submission_bill_id' => $bill->id,
            'status' => 'Pending Verification',
        ]);

        $this->actingAs($admin)->patch(route('payments.verifications.verify', $duplicate), ['confirmed' => 1])
            ->assertSessionHasErrors('payment');

        $this->assertSame('Pending Verification', $duplicate->fresh()->status);
        $this->assertSame('0.00', $bill->fresh()->paid_amount);
    }

    public function test_payment_proof_is_added_to_the_latest_e_wallet_payment_waiting_for_proof(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        [$user, $vendor, $bill] = $this->vendorWithOutstandingBill();
        $payment = Payment::factory()->for($vendor)->create([
            'amount' => '400.00',
            'payment_method' => 'E-Wallet',
            'account_name' => 'Typed Name',
            'account_number' => '09171234567',
            'submission_bill_id' => $bill->id,
            'status' => 'Pending Verification',
        ]);

        $this->actingAs($user)->get(route('vendor.payment.create'))
            ->assertOk()
            ->assertDontSee('data-open-payment-proof', false)
            ->assertDontSee('id="proof-account-name"', false)
            ->assertDontSee('New E-Wallet payment');

        $this->post(route('vendor.payment.proof.store'), [
            'account_name' => 'Receipt Name',
            'account_number' => '09170000000',
            'reference_number' => ' PROOF-REF-1 ',
            'proof' => UploadedFile::fake()->image('receipt.png'),
        ])->assertRedirect(route('vendor.payments'));

        $payment->refresh();
        $this->assertSame('Receipt Name', $payment->account_name);
        $this->assertSame('PROOF-REF-1', $payment->reference_number);
        $this->assertSame('Pending Verification', $payment->status);
        $this->assertSame(1, Payment::where('vendor_id', $vendor->id)->count());
        $this->assertSame('0.00', $bill->fresh()->paid_amount);
        Storage::disk('local')->assertExists($payment->proof_path);

        $this->actingAs($admin)->get(route('payments.verifications'))
            ->assertOk()
            ->assertSee('PROOF-REF-1')
            ->assertSee(route('payments.proof', $payment), false)
            ->assertDontSee('Waiting for the vendor to upload payment proof');
    }

    public function test_vendor_uploads_a_receipt_for_a_chosen_pending_e_wallet_payment_from_the_payments_list(): void
    {
        Storage::fake('local');
        [$user, $vendor, $bill] = $this->vendorWithOutstandingBill();
        $pending = fn (string $amount): Payment => Payment::factory()->for($vendor)->create([
            'amount' => $amount, 'payment_method' => 'E-Wallet', 'submission_bill_id' => $bill->id, 'status' => 'Pending Verification',
        ]);
        $older = $pending('300.00');
        $newer = $pending('200.00');
        $cash = Payment::factory()->for($vendor)->create(['payment_method' => 'Cash', 'submission_bill_id' => $bill->id, 'status' => 'Recorded']);
        $otherVendorPayment = Payment::factory()->create(['payment_method' => 'E-Wallet', 'status' => 'Pending Verification']);

        $this->actingAs($user)->get(route('vendor.payments'))
            ->assertOk()
            ->assertSee('id="row-proof-'.$older->id.'"', false)
            ->assertSee('id="row-proof-'.$newer->id.'"', false)
            ->assertDontSee('id="row-proof-'.$cash->id.'"', false)
            ->assertSee('Upload receipt');

        $this->post(route('vendor.payment.proof.store'), [
            'payment_id' => $older->id,
            'account_name' => 'Receipt Name',
            'reference_number' => 'ROW-REF-1',
            'proof' => UploadedFile::fake()->image('receipt.png'),
        ])->assertRedirect(route('vendor.payments'))->assertSessionHasNoErrors();

        $this->assertSame('ROW-REF-1', $older->fresh()->reference_number);
        Storage::disk('local')->assertExists($older->fresh()->proof_path);
        $this->assertNull($newer->fresh()->reference_number);
        $this->assertSame(4, Payment::count());
        $this->get(route('vendor.payments'))->assertOk()->assertSee('Replace receipt');

        foreach ([$cash, $otherVendorPayment] as $notAllowed) {
            $this->post(route('vendor.payment.proof.store'), [
                'payment_id' => $notAllowed->id, 'account_name' => 'X', 'account_number' => '1', 'reference_number' => 'ROW-REF-X',
                'proof' => UploadedFile::fake()->image('receipt.png'),
            ])->assertSessionHasErrors('payment_id');
            $this->assertNull($notAllowed->fresh()->reference_number);
        }
    }

    public function test_payment_proof_requires_receipt_and_reference_and_rejects_a_reused_reference(): void
    {
        Storage::fake('local');
        [$user, $vendor] = $this->vendorWithOutstandingBill();
        Payment::factory()->for($vendor)->create(['payment_method' => 'E-Wallet', 'reference_number' => 'USED-REF', 'status' => 'Paid']);
        $pendingPayment = Payment::factory()->for($vendor)->create(['payment_method' => 'E-Wallet', 'status' => 'Pending Verification']);

        $this->actingAs($user)->post(route('vendor.payment.proof.store'), [])
            ->assertSessionHasErrors(['account_name', 'reference_number', 'proof'])
            ->assertSessionDoesntHaveErrors('account_number')
            ->assertSessionDoesntHaveErrors('amount');
        $this->post(route('vendor.payment.proof.store'), ['account_name' => 'A', 'account_number' => '09170000000', 'reference_number' => 'used-ref', 'proof' => UploadedFile::fake()->image('receipt.png')])
            ->assertSessionHasErrors('reference_number');

        $this->assertNull($pendingPayment->fresh()->proof_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_payment_proof_without_a_payment_waiting_for_proof_creates_a_new_e_wallet_submission(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        [$user, $vendor, $bill] = $this->vendorWithOutstandingBill();
        $proof = [
            'proof_form' => 1,
            'account_name' => 'Receipt Name',
            'account_number' => '09170000000',
            'reference_number' => 'NEW-PROOF-1',
        ];

        $this->actingAs($user)->get(route('vendor.payment.create'))
            ->assertOk()
            ->assertDontSee('id="proof-amount"', false)
            ->assertDontSee('id="proof-payment-id"', false)
            ->assertDontSee('id="proof-bill-id"', false);

        $this->post(route('vendor.payment.proof.store'), [...$proof, 'proof' => UploadedFile::fake()->image('receipt.jpg')])
            ->assertSessionHasErrors('amount');
        $this->post(route('vendor.payment.proof.store'), [...$proof, 'amount' => '1500.00', 'proof' => UploadedFile::fake()->image('receipt.jpg')])
            ->assertSessionHasErrors('amount');

        $this->post(route('vendor.payment.proof.store'), [...$proof, 'amount' => '350.00', 'proof' => UploadedFile::fake()->image('receipt.jpg')])
            ->assertRedirect(route('vendor.payments'));

        $payment = Payment::where('vendor_id', $vendor->id)->sole();
        $this->assertSame('Pending Verification', $payment->status);
        $this->assertSame('350.00', $payment->amount);
        $this->assertSame('E-Wallet', $payment->payment_method);
        $this->assertSame('NEW-PROOF-1', $payment->reference_number);
        $this->assertSame($bill->id, $payment->submission_bill_id);
        $this->assertSame('0.00', $bill->fresh()->paid_amount);
        Storage::disk('local')->assertExists($payment->proof_path);
        $this->assertSame('vendor_payment_submitted', $admin->notifications()->sole()->data['kind']);
    }

    public function test_admin_configures_only_e_wallet_and_needs_a_qr_code_to_enable_it(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        PaymentChannel::query()->delete();

        $this->actingAs($admin)->get(route('payment-methods.index'))
            ->assertOk()
            ->assertSee('E-Wallet')
            ->assertDontSee('Maya');
        $channel = PaymentChannel::sole();
        $this->assertSame('E-Wallet', $channel->provider);
        $this->assertFalse((bool) $channel->is_enabled);

        $this->put(route('payment-methods.update'), ['channels' => ['E-Wallet' => ['enabled' => 1]]])
            ->assertSessionHasErrors('channels.E-Wallet.qr');
        $this->assertFalse((bool) $channel->fresh()->is_enabled);

        $this->put(route('payment-methods.update'), ['channels' => ['E-Wallet' => [
            'enabled' => 1,
            'account_name' => 'Public Market',
            'qr' => UploadedFile::fake()->image('qr.png'),
        ]]])->assertSessionHasNoErrors()->assertRedirect(route('payment-methods.index'));
        $this->assertTrue((bool) $channel->fresh()->is_enabled);
        $this->assertTrue((bool) $channel->fresh()->is_default);
        Storage::disk('public')->assertExists($channel->fresh()->qr_path);

        $this->put(route('payment-methods.update'), ['channels' => ['E-Wallet' => ['enabled' => 1]]])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($channel->fresh()->qr_path);
    }

    public function test_uploaded_qr_code_loads_from_the_address_the_admin_is_visiting(): void
    {
        config(['app.url' => 'http://other-domain.test', 'filesystems.disks.public.url' => 'http://other-domain.test/storage']);
        Storage::forgetDisk('public');
        $admin = User::factory()->create(['role' => 'admin']);
        PaymentChannel::updateOrCreate(['provider' => 'E-Wallet'], [
            'is_enabled' => true,
            'is_default' => true,
            'qr_path' => 'payment-channel-qrs/e-wallet.png',
        ]);

        $this->actingAs($admin)->get('http://127.0.0.1:8000'.route('payment-methods.index', absolute: false))
            ->assertOk()
            ->assertSee('src="http://127.0.0.1:8000/storage/payment-channel-qrs/e-wallet.png"', false);
    }

    public function test_collector_sees_the_qr_code_published_by_the_admin(): void
    {
        $rental = Rental::factory()->create();
        $channel = PaymentChannel::updateOrCreate(['provider' => 'E-Wallet'], [
            'is_enabled' => true,
            'is_default' => true,
            'account_name' => 'Public Market',
            'receiving_number' => '+639171234567',
            'qr_path' => 'payment-channel-qrs/e-wallet.png',
        ]);

        $this->actingAs(User::factory()->create(['role' => 'collector']))
            ->get(route('collector.vendor', $rental->vendor))
            ->assertOk()
            ->assertSee('src="'.$channel->qrUrl().'"', false)
            ->assertSee('Public Market')
            ->assertSee('+639171234567')
            ->assertDontSee('No payment QR code has been published');
    }

    public function test_collector_sees_a_message_when_the_admin_has_no_enabled_qr_code(): void
    {
        $rental = Rental::factory()->create();
        $channel = PaymentChannel::updateOrCreate(['provider' => 'E-Wallet'], [
            'is_enabled' => false,
            'is_default' => true,
            'qr_path' => 'payment-channel-qrs/e-wallet.png',
        ]);
        $this->actingAs(User::factory()->create(['role' => 'collector']));

        $this->get(route('collector.vendor', $rental->vendor))
            ->assertOk()
            ->assertSee('No payment QR code has been published by Market Administration.')
            ->assertDontSee($channel->qrUrl(), false);

        $channel->update(['is_enabled' => true, 'qr_path' => null]);
        $this->get(route('collector.vendor', $rental->vendor))
            ->assertOk()
            ->assertSee('No payment QR code has been published by Market Administration.');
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
