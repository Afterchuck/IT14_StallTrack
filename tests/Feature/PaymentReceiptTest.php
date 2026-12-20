<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_reject_a_cash_request_and_the_vendor_can_submit_again(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$vendorUser, $vendor, $bill] = $this->vendorWithBill();
        $submission = [
            'bill_id' => $bill->id, 'amount' => '650.00', 'paid_at' => today()->toDateString(),
            'payment_method' => 'Cash', 'confirmed' => 1,
        ];
        $this->actingAs($vendorUser)->post(route('vendor.payment.store'), $submission)->assertSessionHasNoErrors();
        $payment = Payment::where('vendor_id', $vendor->id)->sole();

        $this->actingAs($admin)->patch(route('payments.verifications.reject', $payment), ['rejection_reason' => ''])
            ->assertSessionHasErrors('rejection_reason');
        $this->assertSame('Recorded', $payment->fresh()->status);

        $this->patch(route('payments.verifications.reject', $payment), ['rejection_reason' => 'The cash was never received.'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('payments.verifications', ['method' => 'cash']));
        $this->assertSame('Rejected', $payment->fresh()->status);
        $this->assertSame('0.00', $bill->fresh()->paid_amount);
        $this->assertDatabaseHas('activity_logs', ['action' => 'cash_payment_rejected', 'subject_id' => $payment->id]);
        $this->assertSame('Cash payment request rejected', $vendor->notifications()->sole()->data['title']);
        $this->patch(route('payments.verifications.confirm-cash', $payment), ['confirmed' => 1])->assertSessionHasErrors('payment');
        $this->get(route('payments.verifications', ['method' => 'cash', 'status' => 'rejected']))
            ->assertOk()
            ->assertSee('The cash was never received.');

        $this->actingAs($vendorUser)->get(route('vendor.notifications'))->assertOk()->assertSee('The cash was never received.');
        $this->post(route('vendor.payment.store'), $submission)->assertSessionHasNoErrors();
        $this->assertSame(1, Payment::where('vendor_id', $vendor->id)->where('status', 'Recorded')->count());
    }

    public function test_a_confirmed_cash_payment_cannot_be_rejected(): void
    {
        [, $vendor, $bill] = $this->vendorWithBill();
        $payment = Payment::factory()->for($vendor)->for($bill)->create(['submission_bill_id' => $bill->id]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->patch(route('payments.verifications.reject', $payment), ['rejection_reason' => 'Too late.'])
            ->assertSessionHasErrors('payment');

        $this->assertSame('Paid', $payment->fresh()->status);
    }

    public function test_confirmed_cash_payment_issues_an_official_receipt_to_vendor_collector_and_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $collector = User::factory()->create(['role' => 'collector', 'name' => 'Field Collector']);
        [$vendorUser, $vendor, $bill] = $this->vendorWithBill();

        $this->actingAs($vendorUser)->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id, 'amount' => '500.00', 'paid_at' => today()->toDateString(),
            'payment_method' => 'Cash', 'confirmed' => 1,
        ])->assertRedirect();
        $payment = Payment::where('vendor_id', $vendor->id)->sole();

        $this->get(route('vendor.payment.receipt', $payment))->assertNotFound();
        $this->get(route('vendor.payment.receipt.download', $payment))->assertOk()->assertDownload('payment-submission-'.$payment->id.'.svg');
        $this->actingAs($collector)->get(route('payments.receipt.show', $payment))->assertNotFound();

        $this->actingAs($collector)->post(route('collector.collection.confirm', $vendor), ['payment_method' => 'Cash'])->assertSessionHasNoErrors();
        $payment->refresh();
        $this->assertSame('Paid', $payment->status);
        $this->assertSame('500.00', $bill->fresh()->paid_amount);

        $this->assertNotNull($payment->confirmed_at);

        $this->actingAs($vendorUser)->get(route('vendor.dashboard'))
            ->assertOk()
            ->assertSee('id="payment-receipt-popup"', false)
            ->assertSee('Your cash payment was received and confirmed by Market Administration.')
            ->assertSee('Official Payment Receipt')
            ->assertSee('StallTrack logo')
            ->assertSee($payment->stalltrack_reference)
            ->assertDontSee($payment->receipt_number)
            ->assertDontSee('Official receipt number')
            ->assertSee($vendor->name)
            ->assertSee('C-12')
            ->assertSee('Dec 01, 2026 - Dec 31, 2026')
            ->assertSee('PHP 500.00')
            ->assertSee('CASH')
            ->assertSee($payment->paid_at->format('M d, Y'))
            ->assertSee('PARTIALLY PAID')
            ->assertDontSee('PAID / CONFIRMED')
            ->assertSeeInOrder(['Total billing amount', 'PHP 1,150.00', 'Amount paid (this transaction)', 'PHP 500.00', 'Total paid so far', 'PHP 500.00', 'Remaining balance', 'PHP 650.00'])
            ->assertSee('Date and time of confirmation')
            ->assertSee($payment->confirmed_at->format('M d, Y g:i A'))
            ->assertSee('Field Collector')
            ->assertDontSee('Transaction reference number')
            ->assertSee('Download receipt image');
        $this->get(route('vendor.payments'))->assertOk()->assertSee('id="payment-receipt-popup"', false);

        $this->post(route('vendor.payment.receipt.acknowledge', $payment))->assertRedirect();
        $this->assertNotNull($payment->fresh()->receipt_viewed_at);
        $this->get(route('vendor.dashboard'))->assertOk()->assertDontSee('id="payment-receipt-popup"', false);

        $this->get(route('vendor.payments'))
            ->assertOk()
            ->assertSee(route('vendor.payment.receipt', $payment), false)
            ->assertSee(route('vendor.payment.receipt.download', $payment), false);
        $this->get(route('vendor.payment.receipt', $payment))
            ->assertOk()
            ->assertSee($payment->stalltrack_reference)
            ->assertDontSee('Print receipt')
            ->assertSee('Download receipt image');
        $this->get(route('vendor.payment.receipt.download', $payment))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8')
            ->assertDownload('receipt-'.$payment->id.'.svg');

        foreach ([$collector, $admin] as $staff) {
            $this->actingAs($staff)->get(route('payments.receipt.show', $payment))->assertOk()->assertSee($payment->stalltrack_reference)->assertSee('PARTIALLY PAID');
            $this->get(route('payments.receipt.download', $payment))->assertOk()->assertDownload('receipt-'.$payment->id.'.svg');
        }
        $this->assertSame(1, Payment::where('vendor_id', $vendor->id)->count());
        $this->actingAs($collector)->get(route('collector.vendor', $vendor))->assertOk()->assertSee(route('payments.receipt.show', $payment), false);
        $this->actingAs($admin)->get(route('bills.show', $bill))->assertOk()->assertSee(route('payments.receipt.show', $payment), false);
    }

    public function test_e_wallet_receipt_pops_up_only_after_admin_approval_and_never_for_rejected_payments(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        [$vendorUser, $vendor, $bill] = $this->vendorWithBill();
        $submit = fn (string $reference): Payment => tap(Payment::where('vendor_id', $vendor->id)->latest('id'), function () use ($vendorUser, $bill, $reference): void {
            $this->actingAs($vendorUser)->post(route('vendor.payment.store'), [
                'bill_id' => $bill->id, 'amount' => '300.00', 'paid_at' => today()->toDateString(), 'payment_method' => 'E-Wallet',
                'proof' => UploadedFile::fake()->image('receipt.png'), 'confirmed' => 1,
            ])->assertSessionHasNoErrors();
            $this->post(route('vendor.payment.proof.store'), ['account_name' => 'Vendor Account', 'account_number' => '09171234567', 'reference_number' => $reference])->assertSessionHasNoErrors();
        })->firstOrFail();

        $rejected = $submit('EW-REJECT-1');
        $this->actingAs($vendorUser)->get(route('vendor.dashboard'))->assertOk()->assertSee('Payment Submission Receipt')->assertDontSee('Official Payment Receipt');
        $this->get(route('vendor.payment.receipt.download', $rejected))->assertOk()->assertDownload('payment-submission-'.$rejected->id.'.svg');
        $this->actingAs($admin)->patch(route('payments.verifications.reject', $rejected), ['rejection_reason' => 'No matching transfer.']);
        $this->actingAs($vendorUser)->get(route('vendor.dashboard'))->assertOk()->assertDontSee('id="payment-receipt-popup"', false);
        $this->get(route('vendor.payment.receipt.download', $rejected))->assertNotFound();

        $approved = $submit('EW-APPROVE-1');
        $this->actingAs($admin)->patch(route('payments.verifications.verify', $approved), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertContains('e_wallet_payment_verified', $vendor->notifications()->get()->pluck('data.kind'));

        $this->actingAs($vendorUser)->get(route('vendor.dashboard'))
            ->assertOk()
            ->assertSee('id="payment-receipt-popup"', false)
            ->assertSee('Your E-Wallet payment was verified and approved by Market Administration.')
            ->assertSee($approved->stalltrack_reference)
            ->assertDontSee($approved->receipt_number)
            ->assertSee('E-WALLET')
            ->assertSee('E-Wallet transaction reference number')
            ->assertSee($approved->stalltrack_reference)
            ->assertSee('EW-APPROVE-1')
            ->assertSee('PARTIALLY PAID')
            ->assertSee('PHP 850.00');
        $this->get(route('vendor.payment.receipt.download', $approved))->assertOk()->assertDownload('receipt-'.$approved->id.'.svg');
        $this->get(route('vendor.payment.receipt', $approved))->assertOk();
        $this->get(route('vendor.dashboard'))->assertOk()->assertDontSee('id="payment-receipt-popup"', false);
        $this->assertSame('300.00', $bill->fresh()->paid_amount);
    }

    public function test_a_submission_receipt_pops_up_as_soon_as_the_vendor_finishes_paying(): void
    {
        Storage::fake('local');
        [$vendorUser, $vendor, $bill] = $this->vendorWithBill();

        $this->actingAs($vendorUser)->followingRedirects()->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id, 'amount' => '400.00', 'paid_at' => today()->toDateString(),
            'payment_method' => 'Cash', 'confirmed' => 1,
        ])->assertOk()
            ->assertSee('id="payment-receipt-popup"', false)
            ->assertSee('Your cash payment request was submitted.')
            ->assertSee('Payment Submission Receipt')
            ->assertSee('AWAITING CASH COLLECTION')
            ->assertSee('PHP 400.00')
            ->assertSee('C-12')
            ->assertSee('It is not an official receipt')
            ->assertDontSee('Official Payment Receipt')
            ->assertSee('Download receipt image')
            ->assertSee(route('vendor.payment.receipt.download', Payment::where('vendor_id', $vendor->id)->sole()), false);
        $cashPayment = Payment::where('vendor_id', $vendor->id)->sole();
        $this->get(route('vendor.dashboard'))->assertOk()->assertDontSee('id="payment-receipt-popup"', false);
        $this->get(route('vendor.payment.receipt.download', $cashPayment))->assertOk()->assertDownload('payment-submission-'.$cashPayment->id.'.svg');
        $this->get(route('vendor.payment.receipt', $cashPayment))->assertNotFound();

        $this->followingRedirects()->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id, 'amount' => '300.00', 'paid_at' => today()->toDateString(),
            'payment_method' => 'E-Wallet', 'confirmed' => 1,
        ])->assertOk()
            ->assertSee('id="payment-receipt-popup"', false)
            ->assertSee('Next, go to your Payments page and click Upload receipt to add your receipt and transaction reference number.')
            ->assertSee('PENDING VERIFICATION')
            ->assertSee('E-WALLET')
            ->assertDontSee('Add it using Payment Proof')
            ->assertDontSee('onclick="window.print()"', false)
            ->assertDontSee('Transaction reference number');

        $this->followingRedirects()->post(route('vendor.payment.proof.store'), [
            'account_name' => 'Vendor Account', 'account_number' => '09171234567', 'reference_number' => 'EW-DONE-1',
            'proof' => UploadedFile::fake()->image('receipt.png'),
        ])->assertOk()
            ->assertSee('id="payment-receipt-popup"', false)
            ->assertSee('waiting for verification')
            ->assertSee('EW-DONE-1')
            ->assertSee('PENDING VERIFICATION')
            ->assertDontSee('PAID / VERIFIED');
        $this->assertSame('0.00', $bill->fresh()->paid_amount);
    }

    public function test_admin_receives_and_confirms_vendor_cash_payments_from_the_payment_review_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Market Admin']);
        [$vendorUser, $vendor, $bill] = $this->vendorWithBill();

        $this->actingAs($vendorUser)->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id, 'amount' => '650.00', 'paid_at' => today()->toDateString(),
            'payment_method' => 'Cash', 'confirmed' => 1,
        ])->assertRedirect();
        $payment = Payment::where('vendor_id', $vendor->id)->sole();

        $notification = $admin->notifications()->sole();
        $this->actingAs($admin)->post(route('admin.notifications.read', $notification))
            ->assertRedirect(route('payments.verifications', ['method' => 'cash', 'q' => $vendor->name]));
        $this->get(route('payments.verifications', ['method' => 'cash']))
            ->assertOk()
            ->assertSee('Cash payment requests')
            ->assertSee('1 waiting')
            ->assertSee($vendor->name)
            ->assertSee('PHP 650.00')
            ->assertSee('Confirm cash received');

        $this->patch(route('payments.verifications.confirm-cash', $payment))->assertSessionHasErrors('confirmed');
        $this->assertSame('Recorded', $payment->fresh()->status);

        $this->patch(route('payments.verifications.confirm-cash', $payment), ['confirmed' => 1])
            ->assertRedirect(route('payments.verifications', ['method' => 'cash']))
            ->assertSessionHasNoErrors();
        $payment->refresh();
        $this->assertSame('Paid', $payment->status);
        $this->assertSame($bill->id, $payment->bill_id);
        $this->assertSame($admin->id, $payment->recorded_by);
        $this->assertNotNull($payment->confirmed_at);
        $this->assertSame('650.00', $bill->fresh()->paid_amount);
        $this->assertSame('Partially paid', $bill->fresh()->status);
        $this->assertContains('collection_recorded', $vendor->notifications()->get()->pluck('data.kind'));

        $this->patch(route('payments.verifications.confirm-cash', $payment), ['confirmed' => 1])->assertSessionHasErrors('payment');
        $this->assertSame('650.00', $bill->fresh()->paid_amount);

        $this->get(route('payments.verifications', ['method' => 'cash', 'status' => 'approved']))
            ->assertOk()
            ->assertSee($payment->receipt_number)
            ->assertSee('Market Admin')
            ->assertSee(route('payments.receipt.show', $payment), false)
            ->assertSee(route('payments.receipt.download', $payment), false);

        $this->actingAs($vendorUser)->get(route('vendor.dashboard'))
            ->assertOk()
            ->assertSee('Your cash payment was received and confirmed by Market Administration.')
            ->assertSee('PARTIALLY PAID')
            ->assertSee('PHP 500.00')
            ->assertSee('Market Admin');
    }

    public function test_admins_are_notified_when_a_vendor_adds_e_wallet_payment_proof(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        [$vendorUser, , $bill] = $this->vendorWithBill();

        $this->actingAs($vendorUser)->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id, 'amount' => '300.00', 'paid_at' => today()->toDateString(),
            'payment_method' => 'E-Wallet', 'confirmed' => 1,
        ])->assertRedirect();
        $this->assertSame(1, $admin->notifications()->count());

        $this->post(route('vendor.payment.proof.store'), [
            'account_name' => 'Vendor Account', 'account_number' => '09171234567', 'reference_number' => 'EW-ADMIN-1',
            'proof' => UploadedFile::fake()->image('receipt.png'),
        ])->assertRedirect();

        $this->assertSame(2, $admin->notifications()->count());
        $this->assertContains('EW-ADMIN-1', $admin->notifications()->get()->pluck('data.reference_number'));
        $this->actingAs($admin)->get(route('payments.verifications'))->assertOk()->assertSee('EW-ADMIN-1')->assertSee('1 waiting');
    }

    public function test_stalltrack_generates_its_own_reference_without_replacing_the_vendors_e_wallet_reference(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        [$vendorUser, $vendor, $bill] = $this->vendorWithBill();

        $this->actingAs($vendorUser)->followingRedirects()->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id, 'amount' => '300.00', 'paid_at' => today()->toDateString(),
            'payment_method' => 'Cash', 'confirmed' => 1,
        ])->assertOk();
        $cashPayment = Payment::where('vendor_id', $vendor->id)->sole();
        $this->assertMatchesRegularExpression('/^STR-\d{8}-[A-Z0-9]{6}$/', $cashPayment->stalltrack_reference);
        $this->assertNull($cashPayment->reference_number);

        $this->followingRedirects()->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id, 'amount' => '200.00', 'paid_at' => today()->toDateString(),
            'payment_method' => 'E-Wallet', 'confirmed' => 1,
        ])->assertOk()
            ->assertSee('StallTrack reference number')
            ->assertDontSee('E-Wallet transaction reference number');
        $eWalletPayment = Payment::where('vendor_id', $vendor->id)->latest('id')->firstOrFail();
        $generatedReference = $eWalletPayment->stalltrack_reference;
        $this->assertNotSame($cashPayment->stalltrack_reference, $generatedReference);

        $this->post(route('vendor.payment.proof.store'), [
            'account_name' => 'Vendor Account', 'account_number' => '09171234567', 'reference_number' => 'GCASH-9988776655',
            'proof' => UploadedFile::fake()->image('receipt.png'),
        ])->assertRedirect();
        $eWalletPayment->refresh();
        $this->assertSame($generatedReference, $eWalletPayment->stalltrack_reference);
        $this->assertSame('GCASH-9988776655', $eWalletPayment->reference_number);

        $this->actingAs($admin)->patch(route('payments.verifications.verify', $eWalletPayment), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->actingAs($vendorUser)->get(route('vendor.payment.receipt', $eWalletPayment))
            ->assertOk()
            ->assertSee('StallTrack reference number')
            ->assertSee($generatedReference)
            ->assertSee('E-Wallet transaction reference number')
            ->assertSee('GCASH-9988776655');
        $this->get(route('vendor.payments', ['search' => $generatedReference]))->assertOk()->assertSee($generatedReference);
        $this->actingAs($admin)->get(route('payments.verifications', ['status' => 'approved', 'q' => $generatedReference]))
            ->assertOk()
            ->assertSee($generatedReference)
            ->assertSee('GCASH-9988776655');
    }

    public function test_the_receipt_is_removed_once_the_payment_status_changes_away_from_paid(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$vendorUser, $vendor, $bill] = $this->vendorWithBill();
        $this->actingAs($vendorUser)->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id, 'amount' => '500.00', 'paid_at' => today()->toDateString(),
            'payment_method' => 'Cash', 'confirmed' => 1,
        ])->assertRedirect();
        $payment = Payment::where('vendor_id', $vendor->id)->sole();
        $this->actingAs($admin)->patch(route('payments.verifications.confirm-cash', $payment), ['confirmed' => 1])->assertSessionHasNoErrors();

        $this->actingAs($vendorUser)->get(route('vendor.payments'))
            ->assertOk()
            ->assertSee(route('vendor.payment.receipt', $payment), false)
            ->assertSee(route('vendor.payment.receipt.download', $payment), false);

        $this->actingAs($admin)->patch(route('bills.payments.reverse', [$bill, $payment]), ['reversal_reason' => 'Cash was counterfeit.'])->assertSessionHasNoErrors();

        $this->actingAs($vendorUser)->get(route('vendor.payments'))
            ->assertOk()
            ->assertDontSee(route('vendor.payment.receipt', $payment), false)
            ->assertDontSee(route('vendor.payment.receipt.download', $payment), false);
        $this->get(route('vendor.dashboard'))->assertOk()->assertDontSee('id="payment-receipt-popup"', false);
        $this->get(route('vendor.payment.receipt', $payment))->assertNotFound();
        $this->get(route('vendor.payment.receipt.download', $payment))->assertNotFound();
        $this->actingAs($admin)->get(route('payments.receipt.show', $payment))->assertNotFound();
        $this->assertSame('0.00', $bill->fresh()->paid_amount);
    }

    public function test_vendors_can_only_open_their_own_receipts_and_cannot_use_staff_receipt_routes(): void
    {
        [$vendorUser] = $this->vendorWithBill();
        [, , $otherBill] = $this->vendorWithBill('C-13');
        $otherPayment = Payment::factory()->for($otherBill->vendor)->create([
            'bill_id' => $otherBill->id, 'payment_method' => 'Cash', 'status' => 'Paid',
        ]);

        $this->actingAs($vendorUser)->get(route('vendor.payment.receipt', $otherPayment))->assertNotFound();
        $this->get(route('vendor.payment.receipt.download', $otherPayment))->assertNotFound();
        $this->get(route('payments.receipt.show', $otherPayment))->assertForbidden();
        $this->get(route('payments.receipt.download', $otherPayment))->assertForbidden();
        $this->post(route('vendor.payment.receipt.acknowledge', $otherPayment))->assertNotFound();
        $this->get(route('vendor.dashboard'))->assertOk()->assertDontSee($otherPayment->stalltrack_reference);
        $this->assertNull($otherPayment->fresh()->receipt_viewed_at);
    }

    /** @return array{0: User, 1: Vendor, 2: Bill} */
    private function vendorWithBill(string $stallNumber = 'C-12'): array
    {
        $user = User::factory()->create(['role' => 'vendor']);
        $vendor = Vendor::factory()->for($user)->create();
        $rental = Rental::factory()->for($vendor)->create(['start_date' => '2026-01-01', 'end_date' => '2027-12-31', 'rent_amount' => '1150.00']);
        $rental->stall->update(['stall_number' => $stallNumber]);
        $bill = Bill::factory()->for($vendor)->create([
            'rental_id' => $rental->id, 'stall_number' => $stallNumber, 'amount' => '1150.00',
            'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'due_date' => '2026-12-10',
        ]);

        return [$user, $vendor, $bill];
    }
}
