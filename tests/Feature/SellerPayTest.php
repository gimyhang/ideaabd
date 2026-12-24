<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\SellerPayout;
use App\Models\SellerPayPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SellerPayTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        return $this->make(['role' => $role, 'reg_type' => $role === 'seller' ? 'seller' : null, 'approved_at' => now()]);
    }

    private function make(array $attrs): User
    {
        static $n = 0;
        $n++;

        return User::create($attrs + ['name' => "ব্যবহারকারী {$n}", 'email' => "p{$n}@example.test", 'phone' => '0172000' . (1000 + $n),
            'password' => \Illuminate\Support\Facades\Hash::make('Zx9#Tq!mW4$vLr7'), 'reg_status' => 'approved', 'is_active' => true,
            'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function bill(User $seller, float $total, float $paid): Bill
    {
        return Bill::create(['seller_id' => $seller->id, 'customer_name' => 'ক', 'items' => [], 'subtotal' => $total,
            'total' => $total, 'paid_amount' => $paid, 'due_amount' => $total - $paid, 'payment_status' => $paid >= $total ? 'paid' : 'partial']);
    }

    private function plan(array $extra = []): array
    {
        return $extra + ['pay_type' => 'commission', 'commission_percent' => 10, 'commission_base' => 'collected'];
    }

    public function test_commission_counts_verified_money_only(): void
    {
        $admin = $this->user('admin');
        $seller = $this->user('seller');
        $other = $this->user('seller');
        $this->actingAs($admin)->post(route('admin.registrations.pay-plan', $seller), $this->plan())->assertSessionHasNoErrors();
        $bill = $this->bill($seller, 1000, 400);
        $foreign = $this->bill($other, 500, 500);

        $this->actingAs($seller)->post(route('admin.registrations.verify-bills', $seller), ['bill_ids' => [$bill->id], 'action' => 'verify'])->assertForbidden();
        $this->actingAs($admin)->post(route('admin.registrations.verify-bills', $seller), ['bill_ids' => [$bill->id, $foreign->id], 'action' => 'verify']);
        $this->assertNull($foreign->fresh()->verified_at);
        $this->assertSame(40.0, $seller->payPlan->monthSummary()['commission']);

        // the seller marking it paid afterwards adds nothing until the admin looks again
        $this->actingAs($seller)->post(route('subadmin.bills.quick-pay', $bill));
        $summary = $seller->payPlan->monthSummary();
        $this->assertSame([40.0, 600.0], [$summary['commission'], $summary['pending']]);

        // lowered after verification: the lower figure counts
        $bill->refresh()->update(['paid_amount' => 100]);
        $this->assertSame(10.0, $seller->payPlan->monthSummary()['commission']);
    }

    public function test_past_months_keep_their_own_rate_and_payments_cannot_exceed_the_due(): void
    {
        $admin = $this->user('admin');
        $seller = $this->user('seller');

        Carbon::setTestNow('2026-11-10 10:00:00');
        $this->actingAs($admin)->post(route('admin.registrations.pay-plan', $seller), $this->plan());
        $old = $this->bill($seller, 1000, 1000);

        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->actingAs($admin)->post(route('admin.registrations.pay-plan', $seller), $this->plan(['commission_percent' => 20]));
        $this->actingAs($admin)->post(route('admin.registrations.verify-bills', $seller), ['bill_ids' => [$old->id], 'action' => 'verify']);

        $history = SellerPayPlan::history($seller->id);
        $this->assertSame(['2026-12', '2026-11'], array_keys($history));
        $this->assertSame(100.0, $history['2026-11']['commission']);
        $this->assertSame(20.0, $seller->fresh()->payPlan->commission_percent);

        $pay = ['month' => '2026-11', 'amount' => 70, 'method' => 'cash', 'paid_on' => '2026-12-10'];
        $this->actingAs($seller)->post(route('admin.registrations.payout', $seller), $pay)->assertForbidden();
        $this->actingAs($admin)->post(route('admin.registrations.payout', $seller), $pay)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.registrations.payout', $seller), $pay)->assertSessionHasErrors('amount');
        $this->assertSame(1, SellerPayout::count());
        $this->assertSame(30.0, SellerPayPlan::history($seller->id)['2026-11']['due']);

        $payout = SellerPayout::first();
        $this->actingAs($seller)->get('/seller/pay?month=2026-11')->assertOk()->assertSee($payout->receipt_no)->assertSee($old->bill_no)->assertDontSee('name="bill_ids[]"', false);
        $this->actingAs($seller)->get(route('subadmin.pay.receipt', $payout))->assertOk()->assertSee($payout->receipt_no);
        $this->actingAs($this->user('seller'))->get(route('subadmin.pay.receipt', $payout))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.registrations.pay', [$seller, 'month' => '2026-11']))->assertOk()->assertSee('name="bill_ids[]"', false)->assertSee('name="amount"', false);
        $this->actingAs($admin)->get(route('admin.registrations.receipt', [$seller, $payout]))->assertOk();
        $this->actingAs($seller)->get('/seller/dashboard')->assertOk()->assertSee(route('subadmin.pay'), false);

        $this->actingAs($admin)->post(route('admin.registrations.payout-void', [$seller, $payout]), ['void_reason' => 'ভুল'])->assertSessionHasNoErrors();
        $this->assertSame(100.0, SellerPayPlan::history($seller->id)['2026-11']['due']);
        $this->assertSame(1, SellerPayout::count());
    }

    public function test_licence_and_guarantor_copies_are_private(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $admin = $this->user('admin');
        $applicant = $this->make(['role' => 'customer', 'reg_type' => 'seller', 'reg_status' => 'pending', 'is_active' => true, 'reg_data' => []]);
        $kyc = ['requested_role' => 'seller', 'seller_type' => 'business', 'shop_name' => 'বই ঘর', 'seller_trade_license' => 'TL-1'];

        $this->actingAs($applicant)->post(route('my-account.kyc.update'), $kyc + ['trade_license_file' => UploadedFile::fake()->create('x.html', 5, 'text/html')])
            ->assertSessionHasErrors('trade_license_file');
        $this->actingAs($applicant)->post(route('my-account.kyc.update'), $kyc + [
            'trade_license_file' => UploadedFile::fake()->image('licence.jpg'),
            'guarantor_nid_file' => UploadedFile::fake()->image('nid.jpg'),   // not for a business
        ])->assertSessionHasNoErrors();

        $data = $applicant->fresh()->reg_data;
        $this->assertStringStartsWith('private:documents/nid/', $data['trade_license_file']);
        $this->assertArrayNotHasKey('guarantor_nid_file', $data);
        $this->assertSame([], Storage::disk('public')->allFiles());

        $url = route('admin.registrations.seller-document', [$applicant, 'trade_license_file']);
        $this->actingAs($applicant)->get($url)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($admin)->get(route('admin.registrations.show', $applicant))->assertOk()->assertSee($url, false);
        $this->actingAs($admin)->get(route('admin.registrations.print', $applicant))->assertOk()->assertDontSee('documents/nid/');
    }
}
