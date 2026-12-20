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
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentDeductionTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejecting_a_stale_cash_request_lets_the_collector_collect_the_next_bill(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $collector = User::factory()->create(['role' => 'collector']);
        [, $vendor, $bill] = $this->vendorWithDecemberBill('1000.00');
        $nextBill = Bill::factory()->for($vendor)->create([
            'amount' => '1000.00', 'period_start' => '2027-01-01', 'period_end' => '2027-01-31', 'due_date' => '2027-01-10',
        ]);
        $staleRequest = Payment::factory()->for($vendor)->create([
            'amount' => '1000.00', 'status' => 'Recorded', 'submission_bill_id' => $bill->id,
        ]);
        $this->actingAs($admin)->post(route('bills.payments.store', $bill), [
            'amount' => '1000.00', 'paid_at' => today()->toDateString(), 'payment_method' => 'Cash', 'confirmed' => 1,
        ])->assertSessionHasNoErrors();

        $this->get(route('payments.verifications', ['method' => 'cash']))
            ->assertOk()
            ->assertSee('Reject cash request')
            ->assertDontSee('Confirm cash received');
        $this->actingAs($collector)->post(route('collector.collection.confirm', $vendor), ['payment_method' => 'Cash'])
            ->assertSessionHasErrors('payment_method');

        $this->actingAs($admin)->patch(route('payments.verifications.reject', $staleRequest), ['rejection_reason' => 'The bill was already paid.'])
            ->assertSessionHasNoErrors();
        $this->actingAs($collector)->post(route('collector.collection.confirm', $vendor), ['payment_method' => 'Cash'])
            ->assertSessionHasNoErrors();

        $this->assertBalance($bill, '0.00', 'Fully paid');
        $this->assertBalance($nextBill, '0.00', 'Fully paid');
    }

    public function test_partial_payments_accumulate_until_the_bill_is_fully_paid_and_stay_paid(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $collector = User::factory()->create(['role' => 'collector']);
        [$vendorUser, $vendor, $bill] = $this->vendorWithDecemberBill();

        $firstPayment = $this->submitEWalletPayment($vendorUser, $bill, '500.00');
        $this->assertBalance($bill, '1150.00', 'Unpaid');

        $this->actingAs($admin)->patch(route('payments.verifications.verify', $firstPayment), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertBalance($bill, '650.00', 'Partially paid');
        $this->actingAs($vendorUser)->get(route('vendor.payment.create'))
            ->assertOk()
            ->assertSee('PHP 650.00 remaining')
            ->assertDontSee('PHP 1,150.00 remaining');

        $rejectedPayment = $this->submitEWalletPayment($vendorUser, $bill, '300.00');
        $this->actingAs($admin)->patch(route('payments.verifications.reject', $rejectedPayment), ['rejection_reason' => 'Amount not received.'])->assertSessionHasNoErrors();
        $this->assertBalance($bill, '650.00', 'Partially paid');

        $secondPayment = $this->submitEWalletPayment($vendorUser, $bill, '300.00');
        $this->actingAs($admin)->patch(route('payments.verifications.verify', $secondPayment), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertBalance($bill, '350.00', 'Partially paid');

        $this->actingAs($vendorUser)->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id, 'amount' => '350.00', 'paid_at' => today()->toDateString(),
            'payment_method' => 'Cash', 'confirmed' => 1,
        ])->assertRedirect();
        $this->assertBalance($bill, '350.00', 'Partially paid');
        $this->actingAs($collector)->post(route('collector.collection.confirm', $vendor), ['payment_method' => 'Cash'])->assertSessionHasNoErrors();

        $this->assertBalance($bill, '0.00', 'Fully paid');
        $this->assertSame('1150.00', $bill->fresh()->paid_amount);
        $this->assertSame(4, Payment::where('vendor_id', $vendor->id)->count());
        $this->assertSame(['Paid', 'Rejected', 'Paid', 'Paid'], Payment::where('vendor_id', $vendor->id)->orderBy('id')->pluck('status')->all());

        $this->actingAs($vendorUser)->get(route('vendor.payment.create'))->assertOk()->assertDontSee('PHP 1,150.00 remaining');
        $this->actingAs($vendorUser)->get(route('vendor.dashboard'))->assertOk()->assertSee('₱0.00');
        $this->assertBalance($bill, '0.00', 'Fully paid');
    }

    public function test_fifteen_hundred_bill_is_settled_by_500_300_700_across_cash_and_e_wallet_and_stays_fully_paid(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $collector = User::factory()->create(['role' => 'collector']);
        [$vendorUser, $vendor, $bill] = $this->vendorWithDecemberBill('1500.00');

        $firstCash = $this->submitCashPayment($vendorUser, $bill, '500.00');
        $this->assertBalance($bill, '1500.00', 'Unpaid');
        $this->actingAs($admin)->patch(route('payments.verifications.confirm-cash', $firstCash), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertBalance($bill, '1000.00', 'Partially paid');

        $pending = $this->submitEWalletPayment($vendorUser, $bill, '300.00');
        $rejected = $this->submitEWalletPayment($vendorUser, $bill, '300.00');
        $this->actingAs($admin)->patch(route('payments.verifications.reject', $rejected), ['rejection_reason' => 'No matching transfer.'])->assertSessionHasNoErrors();
        $this->assertBalance($bill, '1000.00', 'Partially paid');
        $this->actingAs($admin)->patch(route('payments.verifications.verify', $pending), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertBalance($bill, '700.00', 'Partially paid');

        $this->actingAs($vendorUser)->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id, 'amount' => '700.01', 'paid_at' => today()->toDateString(), 'payment_method' => 'Cash', 'confirmed' => 1,
        ])->assertSessionHasErrors('amount');

        $this->submitCashPayment($vendorUser, $bill, '700.00');
        $this->actingAs($collector)->post(route('collector.collection.confirm', $vendor), ['payment_method' => 'Cash'])->assertSessionHasNoErrors();

        $this->assertBalance($bill, '0.00', 'Fully paid');
        $this->assertSame('1500.00', $bill->fresh()->amount);
        $this->assertSame('1500.00', $bill->fresh()->paid_amount);
        $this->assertSame(['Paid', 'Paid', 'Rejected', 'Paid'], Payment::where('vendor_id', $vendor->id)->orderBy('id')->pluck('status')->all());
        $this->assertSame(['500.00', '300.00', '700.00'], Payment::where('bill_id', $bill->id)->where('status', 'Paid')->orderBy('id')->pluck('amount')->all());

        $this->actingAs($vendorUser)->post(route('logout'));
        $this->actingAs($vendorUser)->get(route('vendor.dashboard'))->assertOk();
        $this->get(route('vendor.payments'))->assertOk();
        $this->get(route('vendor.payment.create'))->assertOk()->assertDontSee('PHP 1,500.00 remaining');
        $this->get(route('vendor.bills.show', $bill))->assertOk()->assertSee('Fully paid');
        $this->assertBalance($bill, '0.00', 'Fully paid');

        $this->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id, 'amount' => '100.00', 'paid_at' => today()->toDateString(), 'payment_method' => 'Cash', 'confirmed' => 1,
        ])->assertSessionHasErrors('bill_id');
        $this->actingAs($admin)->post(route('bills.payments.store', $bill), [
            'amount' => '100.00', 'paid_at' => today()->toDateString(), 'payment_method' => 'Cash', 'confirmed' => 1,
        ])->assertSessionHasErrors('amount');
        $this->post(route('bills.store'), [
            'vendor_id' => $vendor->id, 'rental_id' => $bill->rental_id, 'period_start' => '2026-12-01', 'period_end' => '2026-12-31',
            'due_date' => '2026-12-10', 'amount' => '1500.00',
        ])->assertSessionHasErrors('period_start');

        $this->assertSame(1, Bill::where('vendor_id', $vendor->id)->count());
        $this->assertBalance($bill, '0.00', 'Fully paid');
    }

    public function test_collector_collects_a_previous_stall_debt_before_the_current_stall_bill(): void
    {
        $collector = User::factory()->create(['role' => 'collector']);
        [, $vendor, $currentBill] = $this->vendorWithDecemberBill('3000.00');
        $previousRental = Rental::factory()->for($vendor)->create(['status' => 'Terminated']);
        $oldBill = Bill::factory()->for($vendor)->create([
            'rental_id' => $previousRental->id,
            'stall_number' => 'OLD-01',
            'amount' => '2200.00',
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'due_date' => '2026-11-10',
        ]);

        $this->actingAs($collector)->get(route('collector.dashboard'))
            ->assertOk()
            ->assertViewHas('rentals', fn ($rentals): bool => $rentals->sole()->vendor->bills->first()->is($oldBill));
        $this->get(route('collector.vendor', $vendor))
            ->assertOk()
            ->assertViewHas('bill', fn (Bill $bill): bool => $bill->is($oldBill))
            ->assertSee('Stall OLD-01');

        $this->post(route('collector.collection.confirm', $vendor), ['payment_method' => 'Cash'])->assertSessionHasNoErrors();
        $this->assertBalance($oldBill, '0.00', 'Fully paid');
        $this->assertBalance($currentBill, '3000.00', 'Unpaid');

        $this->get(route('collector.vendor', $vendor))
            ->assertViewHas('bill', fn (Bill $bill): bool => $bill->is($currentBill));
    }

    public function test_a_single_full_payment_marks_the_bill_fully_paid(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$vendorUser, , $bill] = $this->vendorWithDecemberBill('1500.00');

        $payment = $this->submitEWalletPayment($vendorUser, $bill, '1500.00');
        $this->assertBalance($bill, '1500.00', 'Unpaid');
        $this->actingAs($admin)->patch(route('payments.verifications.verify', $payment), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->patch(route('payments.verifications.verify', $payment), ['confirmed' => 1])->assertSessionHasErrors('payment');

        $this->assertBalance($bill, '0.00', 'Fully paid');
        $this->assertSame('1500.00', $bill->fresh()->amount);
        $this->assertSame(1, Payment::where('bill_id', $bill->id)->count());
    }

    public function test_vendor_is_notified_whenever_the_admin_sets_a_payment_status(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$vendorUser, $vendor, $bill] = $this->vendorWithDecemberBill('1500.00');
        $kinds = fn (): array => $vendor->notifications()->get()->pluck('data.kind')->all();

        $this->actingAs($admin)->post(route('bills.payments.store', $bill), [
            'amount' => '400.00', 'paid_at' => today()->toDateString(), 'payment_method' => 'Cash', 'confirmed' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(['collection_recorded'], $kinds());
        $recorded = Payment::where('bill_id', $bill->id)->sole();

        $unlinked = Payment::factory()->for($vendor)->create(['amount' => '100.00', 'payment_method' => 'Cash', 'status' => 'Recorded']);
        $this->patch(route('vendors.payments.paid', [$vendor, $unlinked]))->assertSessionHasNoErrors();
        $this->assertSame(2, collect($kinds())->filter(fn (string $kind): bool => $kind === 'collection_recorded')->count());

        $legacy = Payment::factory()->for($vendor)->create(['amount' => '200.00', 'payment_method' => 'Bank transfer', 'status' => 'Recorded']);
        $this->post(route('bills.receipts.allocate', $bill), ['payment_id' => $legacy->id, 'confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertSame(3, collect($kinds())->filter(fn (string $kind): bool => $kind === 'collection_recorded')->count());
        $this->assertBalance($bill, '800.00', 'Partially paid');

        $this->patch(route('bills.payments.reverse', [$bill, $recorded]), ['reversal_reason' => 'Counted twice.'])->assertSessionHasNoErrors();
        $this->assertContains('payment_reversed', $kinds());
        $this->assertBalance($bill, '1200.00', 'Partially paid');

        $this->actingAs($vendorUser)->get(route('vendor.notifications'))
            ->assertOk()
            ->assertSee('Payment received: PHP 400.00 via Cash')
            ->assertSee('Payment received: PHP 200.00 via Bank transfer')
            ->assertSee('Payment reversed: PHP 400.00')
            ->assertSee('Reason: Counted twice.')
            ->assertSee('Remaining balance: PHP 1,200.00');
        $reversal = $vendor->notifications()->get()->firstWhere('data.kind', 'payment_reversed');
        $this->post(route('vendor.notifications.read', $reversal))->assertRedirect(route('vendor.bills.show', $bill));
    }

    public function test_reversing_a_verified_payment_recalculates_the_balance_from_remaining_verified_payments(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$vendorUser, , $bill] = $this->vendorWithDecemberBill();
        $first = $this->submitEWalletPayment($vendorUser, $bill, '500.00');
        $second = $this->submitEWalletPayment($vendorUser, $bill, '300.00');
        $this->actingAs($admin)->patch(route('payments.verifications.verify', $first), ['confirmed' => 1]);
        $this->actingAs($admin)->patch(route('payments.verifications.verify', $second), ['confirmed' => 1]);
        $this->assertBalance($bill, '350.00', 'Partially paid');

        $this->patch(route('bills.payments.reverse', [$bill, $second]), ['reversal_reason' => 'Bounced transfer.'])->assertSessionHasNoErrors();

        $this->assertBalance($bill, '650.00', 'Partially paid');
        $this->assertSame('Reversed', $second->fresh()->status);
    }

    public function test_a_verified_payment_cannot_exceed_the_remaining_balance(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$vendorUser, $vendor, $bill] = $this->vendorWithDecemberBill();
        $first = $this->submitEWalletPayment($vendorUser, $bill, '1000.00');

        $this->actingAs($vendorUser)->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id, 'amount' => '500.00', 'paid_at' => today()->toDateString(), 'payment_method' => 'Cash', 'confirmed' => 1,
        ])->assertSessionHasErrors('amount');

        $second = Payment::factory()->for($vendor)->create([
            'vendor_name' => $vendor->name, 'amount' => '500.00', 'payment_method' => 'E-Wallet', 'reference_number' => 'LEGACY-OVERLAP',
            'submission_bill_id' => $bill->id, 'status' => Payment::STATUS_PENDING_VERIFICATION,
        ]);

        $this->actingAs($admin)->patch(route('payments.verifications.verify', $first), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->patch(route('payments.verifications.verify', $second), ['confirmed' => 1])->assertSessionHasErrors('amount');

        $this->assertBalance($bill, '150.00', 'Partially paid');
        $this->assertSame('Pending Verification', $second->fresh()->status);
    }

    public function test_the_same_stall_and_period_cannot_be_billed_twice_even_under_a_new_rental(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [, $vendor, $bill] = $this->vendorWithDecemberBill();
        $replacementRental = Rental::factory()->for($vendor)->create([
            'stall_id' => $bill->rental->stall_id,
            'start_date' => '2026-12-01',
            'end_date' => '2027-11-30',
            'rent_amount' => '1150.00',
        ]);

        $this->actingAs($admin)->post(route('bills.store'), [
            'vendor_id' => $vendor->id,
            'rental_id' => $replacementRental->id,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'due_date' => '2026-12-10',
            'amount' => '1150.00',
        ])->assertSessionHasErrors('period_start');

        $this->assertSame(1, Bill::where('vendor_id', $vendor->id)->count());
    }

    public function test_each_receipt_shows_the_running_totals_of_a_bill_paid_500_then_600_then_400(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$vendorUser, , $bill] = $this->vendorWithDecemberBill('1500.00');

        $first = $this->submitEWalletPayment($vendorUser, $bill, '500.00');
        $this->actingAs($admin)->patch(route('payments.verifications.verify', $first), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertBalance($bill, '1000.00', 'Partially paid');
        $this->actingAs($vendorUser)->get(route('vendor.bills.show', $bill))->assertOk()->assertSee('Pay this bill');

        $second = $this->submitCashPayment($vendorUser, $bill, '600.00');
        $this->actingAs($admin)->patch(route('payments.verifications.confirm-cash', $second), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertBalance($bill, '400.00', 'Partially paid');

        $third = $this->submitEWalletPayment($vendorUser, $bill, '400.00');
        $this->actingAs($admin)->patch(route('payments.verifications.verify', $third), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertBalance($bill, '0.00', 'Fully paid');
        $this->assertSame('1500.00', $bill->fresh()->amount);
        $this->assertSame(1, Bill::where('vendor_id', $bill->vendor_id)->count());

        $expectedReceipts = [
            [$first, '500.00', '500.00', '1000.00', 'PARTIALLY PAID'],
            [$second, '600.00', '1100.00', '400.00', 'PARTIALLY PAID'],
            [$third, '400.00', '1500.00', '0.00', 'PAID / CONFIRMED'],
        ];
        foreach ($expectedReceipts as [$payment, $thisPayment, $paidToDate, $remaining, $status]) {
            $summary = $payment->fresh(['bill', 'submissionBill'])->billSummary();
            $this->assertSame(['bill_total' => '1500.00', 'this_payment' => $thisPayment, 'paid_to_date' => $paidToDate, 'remaining' => $remaining, 'status' => $status], $summary);
            $this->actingAs($vendorUser)->get(route('vendor.payment.receipt', $payment))
                ->assertOk()
                ->assertSee($status)
                ->assertSeeInOrder(['Total billing amount', 'PHP 1,500.00', 'Amount paid (this transaction)', 'PHP '.number_format((float) $thisPayment, 2), 'Total paid so far', 'PHP '.number_format((float) $paidToDate, 2), 'Remaining balance', 'PHP '.number_format((float) $remaining, 2)]);
        }

        $this->actingAs($vendorUser)->get(route('vendor.bills.show', $bill))
            ->assertOk()
            ->assertDontSee('Pay this bill')
            ->assertSee('This bill is fully paid')
            ->assertSee($first->stalltrack_reference)
            ->assertSee($second->stalltrack_reference)
            ->assertSee($third->stalltrack_reference);
    }

    public function test_bill_page_lists_pending_and_rejected_submissions_alongside_confirmed_payments(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$vendorUser, , $bill] = $this->vendorWithDecemberBill('1500.00');

        $confirmed = $this->submitEWalletPayment($vendorUser, $bill, '500.00');
        $this->actingAs($admin)->patch(route('payments.verifications.verify', $confirmed), ['confirmed' => 1])->assertSessionHasNoErrors();
        $rejected = $this->submitEWalletPayment($vendorUser, $bill, '200.00');
        $this->actingAs($admin)->patch(route('payments.verifications.reject', $rejected), ['rejection_reason' => 'No matching transfer.'])->assertSessionHasNoErrors();
        $pending = $this->submitCashPayment($vendorUser, $bill, '300.00');

        $this->actingAs($vendorUser)->get(route('vendor.bills.show', $bill))
            ->assertOk()
            ->assertSee('Pay this bill')
            ->assertSeeInOrder([$confirmed->stalltrack_reference, 'Confirmed'])
            ->assertSeeInOrder([$rejected->stalltrack_reference, 'Rejected'])
            ->assertSeeInOrder([$pending->stalltrack_reference, 'Awaiting cash collection']);
        $this->assertBalance($bill, '1000.00', 'Partially paid');
    }

    public function test_vendor_cannot_submit_more_than_the_balance_left_after_payments_awaiting_review(): void
    {
        [$vendorUser, $vendor, $bill] = $this->vendorWithDecemberBill('1500.00');

        $this->submitEWalletPayment($vendorUser, $bill, '1000.00');

        $this->actingAs($vendorUser)->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id, 'amount' => '500.01', 'paid_at' => today()->toDateString(), 'payment_method' => 'Cash', 'confirmed' => 1,
        ])->assertSessionHasErrors(['amount' => 'You can pay up to PHP 500.00 right now. Your remaining balance is PHP 1,500.00, and PHP 1,000.00 of it is already waiting for Market Administration to confirm.']);

        $this->submitCashPayment($vendorUser, $bill, '500.00');
        $this->assertSame(2, Payment::where('vendor_id', $vendor->id)->count());
        $this->assertBalance($bill, '1500.00', 'Unpaid');
    }

    private function submitEWalletPayment(User $vendorUser, Bill $bill, string $amount): Payment
    {
        Storage::fake('local');

        $this->actingAs($vendorUser)->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id,
            'amount' => $amount,
            'paid_at' => today()->toDateString(),
            'payment_method' => 'E-Wallet',
            'proof' => UploadedFile::fake()->image('receipt.png'),
            'confirmed' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('vendor.payment.proof.store'), [
            'account_name' => 'Vendor Account',
            'account_number' => '09171234567',
            'reference_number' => 'REF-'.Str::ulid(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        return Payment::where('submission_bill_id', $bill->id)->latest('id')->firstOrFail();
    }

    private function submitCashPayment(User $vendorUser, Bill $bill, string $amount): Payment
    {
        $this->actingAs($vendorUser)->post(route('vendor.payment.store'), [
            'bill_id' => $bill->id,
            'amount' => $amount,
            'paid_at' => today()->toDateString(),
            'payment_method' => 'Cash',
            'confirmed' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        return Payment::where('submission_bill_id', $bill->id)->where('payment_method', 'Cash')->latest('id')->firstOrFail();
    }

    private function assertBalance(Bill $bill, string $expectedBalance, string $expectedStatus): void
    {
        $freshBill = $bill->fresh();

        $this->assertSame($expectedBalance, $freshBill->balance);
        $this->assertSame($expectedStatus, $freshBill->status);
        $this->assertSame(
            Bill::cents($freshBill->amount) - $freshBill->verifiedPaidCents(),
            Bill::cents($freshBill->balance),
            'Remaining balance must equal the billed amount minus verified payments.'
        );
    }

    /** @return array{0: User, 1: Vendor, 2: Bill} */
    private function vendorWithDecemberBill(string $amount = '1150.00'): array
    {
        $user = User::factory()->create(['role' => 'vendor']);
        $vendor = Vendor::factory()->for($user)->create();
        $rental = Rental::factory()->for($vendor)->create([
            'start_date' => '2026-01-01',
            'end_date' => '2027-12-31',
            'rent_amount' => $amount,
        ]);
        $bill = Bill::factory()->for($vendor)->create([
            'rental_id' => $rental->id,
            'stall_number' => $rental->stall->stall_number,
            'amount' => $amount,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'due_date' => '2026-12-10',
        ]);

        return [$user, $vendor, $bill];
    }
}
