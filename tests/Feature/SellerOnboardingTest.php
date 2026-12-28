<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\SellerPayPlan;
use App\Models\User;
use App\Support\Bn;
use App\Support\ProfileCompletion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SellerOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    private function user(string $role, array $attrs = []): User
    {
        $this->seq++;

        return User::create($attrs + [
            'name' => "ব্যবহারকারী {$this->seq}", 'email' => "s{$this->seq}@example.test", 'phone' => '0171000' . (1000 + $this->seq),
            'password' => Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => $role, 'reg_type' => $role,
            'reg_status' => User::STATUS_APPROVED, 'is_active' => true,
            'email_verified_at' => now(), 'phone_verified_at' => now(),
        ]);
    }

    private function applicant(array $reg = []): User
    {
        return $this->user('customer', ['reg_type' => 'seller', 'reg_status' => User::STATUS_PENDING, 'reg_data' => $reg]);
    }

    private function kyc(User $user, array $data)
    {
        return $this->actingAs($user)->from('/my-account?tab=kyc')->post(route('my-account.kyc.update'), $data + [
            'requested_role' => 'seller', 'district' => 'রংপুর', 'address' => 'স্টেশন রোড',
        ]);
    }

    public function test_a_business_must_give_a_trade_licence_and_a_representative_need_not(): void
    {
        $user = $this->applicant();
        $this->kyc($user, ['seller_type' => 'business'])->assertSessionHasErrors(['shop_name', 'seller_trade_license']);
        $this->kyc($user, [])->assertSessionHasErrors('seller_type');

        $this->kyc($user, ['seller_type' => 'business', 'shop_name' => 'বই ঘর', 'seller_trade_license' => 'TL-9'])->assertSessionHasNoErrors();
        $this->assertSame('TL-9', $user->fresh()->reg_data['trade_license']);

        // switching to representative: no licence asked, the business details go
        $this->kyc($user, ['seller_type' => 'representative', 'emergency_phone' => '01711111111', 'guarantor_name' => 'করিম'])->assertSessionHasNoErrors();
        $data = $user->fresh()->reg_data;
        $this->assertSame('representative', $data['seller_type']);
        $this->assertSame('করিম', $data['guarantor_name']);
        $this->assertArrayNotHasKey('trade_license', $data);
        $this->assertArrayNotHasKey('shop_name', $data);
        $this->assertArrayNotHasKey('license', ProfileCompletion::of($user->fresh())['items']);
    }

    public function test_a_pending_seller_edits_their_profile_but_the_portal_stays_closed(): void
    {
        $this->post(route('register.submit', 'seller'), [
            'name' => 'নতুন বিক্রেতা', 'email' => 'new@example.test', 'phone' => '01712345678',
            'password' => 'Zx9#Tq!mW4$vLr7', 'password_confirmation' => 'Zx9#Tq!mW4$vLr7',
            'shop_name' => 'নতুন বুকশপ', 'address' => 'ঢাকা',
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertSame(['customer', 'seller', 'pending', true], [$user->role, $user->reg_type, $user->reg_status, $user->is_active]);

        $this->actingAs($user)->get('/my-account?tab=kyc')->assertOk()->assertSee('name="seller_type"', false);
        $this->actingAs($user)->get('/seller/dashboard')->assertRedirect(route('pending.approval'));
        $this->actingAs($user)->get('/seller/bills/create')->assertRedirect(route('pending.approval'));
    }

    public function test_the_admins_print_form_carries_the_sellers_details_and_blank_rows(): void
    {
        $admin = $this->user('admin');
        $seller = $this->applicant(['seller_type' => 'representative', 'sales_area' => 'দিনাজপুর সদর', 'guarantor_nid' => '1234567890', 'emergency_phone' => '01999999999']);

        $html = $this->actingAs($admin)->get(route('admin.registrations.print', $seller))->assertOk()->getContent();

        foreach (['বিক্রয় প্রতিনিধি', 'দিনাজপুর সদর', '01999999999', '1234567890', 'জামিনদারের মোবাইল', 'রক্তের গ্রুপ'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('ট্রেড লাইসেন্স', $html);
    }

    public function test_only_the_admin_sets_pay_and_the_seller_reads_it(): void
    {
        Carbon::setTestNow('2026-12-15 12:00:00');
        $admin = $this->user('admin');
        $seller = $this->user('seller');
        $plan = ['pay_type' => 'both', 'monthly_salary' => 10000, 'commission_percent' => 5, 'commission_base' => 'collected',
                 'monthly_target' => 2000, 'target_rule' => 'bonus', 'target_bonus' => 500];

        $this->actingAs($seller)->post(route('admin.registrations.pay-plan', $seller), $plan)->assertForbidden();
        $this->assertNull(SellerPayPlan::first());
        $this->actingAs($admin)->post(route('admin.registrations.pay-plan', $seller), $plan)->assertSessionHasNoErrors();

        $bill = ['seller_id' => $seller->id, 'customer_name' => 'গ্রাহক', 'items' => [], 'subtotal' => 3000, 'total' => 3000,
                 'paid_amount' => 3000, 'due_amount' => 0, 'payment_status' => 'paid'];
        $invoice = Bill::create($bill + ['type' => 'invoice']);
        Bill::create(['type' => 'quotation', 'total' => 9000, 'paid_amount' => 9000] + $bill);   // an offer earns nothing
        Bill::create(['type' => 'challan'] + $bill);

        $before = $seller->fresh()->payPlan->monthSummary();
        $this->assertSame([0.0, 3000.0], [$before['base'], $before['pending']]);
        $this->actingAs($admin)->post(route('admin.registrations.verify-bills', $seller), ['bill_ids' => [$invoice->id], 'action' => 'verify']);
        $summary = $seller->fresh()->payPlan->monthSummary();
        $this->assertSame([3000.0, 150.0, 500.0, 10650.0], [$summary['base'], $summary['commission'], $summary['bonus'], $summary['total']]);

        $this->actingAs($seller)->get('/seller/dashboard')->assertOk()->assertSee('id="payCard"', false)->assertSee('৳' . Bn::num(10650));
        $this->actingAs($admin)->get(route('admin.registrations.show', $seller))->assertOk()->assertSee(route('subadmin.bills.index', ['seller_id' => $seller->id]), false);
        $this->actingAs($admin)->get(route('admin.sub-admins.show', $seller))->assertOk()->assertSee('name="pay_type"', false);
        $this->actingAs($admin)->get(route('admin.registrations.print', $seller))->assertOk()->assertSee('বেতন ও কমিশন');
        Carbon::setTestNow();
    }

    public function test_commission_can_depend_on_reaching_the_target(): void
    {
        $seller = $this->user('seller');
        $seller->payPlan()->create(['effective_month' => now()->format('Y-m'), 'pay_type' => 'commission', 'commission_percent' => 10, 'commission_base' => 'sales', 'monthly_target' => 5000, 'target_rule' => 'required']);
        $bill = Bill::create(['seller_id' => $seller->id, 'customer_name' => 'ক', 'items' => [], 'total' => 4000, 'paid_amount' => 0, 'due_amount' => 4000, 'payment_status' => 'unpaid']);
        $bill->forceFill(['verified_at' => now(), 'verified_by' => 1, 'verified_total' => 4000, 'verified_paid' => 0])->save();

        $summary = $seller->payPlan->monthSummary();
        $this->assertSame([0.0, 80], [$summary['commission'], $summary['progress']]);
    }

    public function test_editing_a_waiting_applicant_keeps_them_a_seller_who_can_sign_in(): void
    {
        $admin = $this->user('admin');
        $seller = $this->applicant();

        $this->actingAs($admin)->get(route('admin.registrations.edit', $seller))->assertOk()
            ->assertSee('<option value="seller" selected', false)->assertSee('name="seller_type"', false);

        $this->actingAs($admin)->put(route('admin.registrations.update', $seller), [
            'name' => $seller->name, 'email' => $seller->email, 'phone' => $seller->phone, 'role' => 'seller', 'reg_status' => 'pending',
            'seller_type' => 'business', 'shop_name' => 'বই মেলা', 'trade_license' => 'TL-5', 'blood_group' => 'O+',
        ])->assertSessionHasNoErrors();

        $seller->refresh();
        $this->assertSame(['customer', 'seller', true], [$seller->role, $seller->reg_type, $seller->is_active]);
        $this->assertSame(['TL-5', 'O+', 'বই মেলা'], [$seller->reg_data['trade_license'], $seller->reg_data['blood_group'], $seller->reg_data['shop_name']]);

        $this->actingAs($admin)->patch(route('admin.registrations.approve', $seller));
        $this->assertSame('seller', $seller->fresh()->role);
    }

    public function test_a_waiting_applicant_can_be_deleted_and_a_bill_number_cannot_repeat(): void
    {
        $admin = $this->user('admin');
        $gone = $this->applicant();
        $this->actingAs($admin)->delete(route('admin.registrations.cancel', $gone))->assertRedirect();
        $this->assertNull(User::withTrashed()->find($gone->id));

        $seller = $this->user('seller');
        $data = ['bill_no' => 'B-1', 'customer_name' => 'ক', 'items' => [['title' => 'বই', 'qty' => 1, 'price' => 100]],
                 'payment_method' => 'cash', 'payment_status' => 'paid'];
        $this->actingAs($seller)->post(route('subadmin.bills.store'), $data)->assertSessionHasNoErrors();
        $this->actingAs($seller)->post(route('subadmin.bills.store'), $data)->assertSessionHasErrors('bill_no');
    }

    public function test_details_and_files_are_saved_before_approval_and_the_portal_opens_only_on_approval(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $admin = $this->user('admin');
        $seller = $this->applicant();

        // the applicant, not yet approved
        $this->kyc($seller, ['seller_type' => 'business', 'shop_name' => 'বই ঘর', 'seller_trade_license' => 'TL-9', 'established' => '২০১৫', 'father_name' => 'করিম',
            'trade_license_file' => \Illuminate\Http\UploadedFile::fake()->image('tl.jpg'), 'nid_file' => \Illuminate\Http\UploadedFile::fake()->image('nid.jpg')])
            ->assertSessionHasNoErrors();
        $data = $seller->fresh()->reg_data;
        $this->assertSame(['বই ঘর', 'TL-9', '2015', 'করিম'], [$data['shop_name'], $data['trade_license'], $data['established'], $data['father_name']]);
        $this->assertArrayHasKey('trade_license_file', $data);
        $this->assertArrayHasKey('nid_file', $data);
        $this->actingAs($seller->fresh())->get('/seller/dashboard')->assertRedirect(route('pending.approval'));

        // the admin fills in more on the applicant's behalf, still without approving
        $this->actingAs($admin)->put(route('admin.registrations.update', $seller), [
            'name' => $seller->name, 'email' => $seller->email, 'phone' => $seller->phone, 'role' => 'seller', 'reg_status' => 'pending',
            'seller_type' => 'business', 'mother_name' => 'রহিমা', 'established' => '২০১৬',
        ])->assertSessionHasNoErrors();
        $data = $seller->fresh()->reg_data;
        $this->assertSame(['বই ঘর', 'রহিমা', '2016'], [$data['shop_name'], $data['mother_name'], $data['established']]);
        $this->assertArrayHasKey('trade_license_file', $data);
        foreach (['/seller/dashboard', '/seller/bills/create', '/seller/pay'] as $url) {
            $this->actingAs($seller->fresh())->get($url)->assertRedirect(route('pending.approval'));
        }

        $this->actingAs($admin)->patch(route('admin.registrations.approve', $seller))->assertSessionHasNoErrors();
        $this->actingAs($seller->fresh())->get('/seller/dashboard')->assertOk();
    }

    /** Submits what a phone browser really sends: every box of the page, hidden role sections included, mostly empty. */
    public function test_the_real_kyc_form_saves_with_its_empty_boxes(): void
    {
        foreach (['representative', 'business'] as $type) {
            $seller = $this->applicant();
            $page = $this->actingAs($seller)->get('/my-account?tab=kyc')->assertOk()->getContent();
            $dom = new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="utf-8"?>' . $page);
            $x = new \DOMXPath($dom);

            $pairs = [];
            foreach ($x->query('//form[@id="kycForm"]//input | //form[@id="kycForm"]//select | //form[@id="kycForm"]//textarea') as $el) {
                $name = $el->getAttribute('name');
                if ($name === '' || in_array($el->getAttribute('type'), ['file', 'radio', 'checkbox'], true)) {
                    continue;
                }
                $value = $el->nodeName === 'textarea' ? $el->textContent : $el->getAttribute('value');
                if ($el->nodeName === 'select') {
                    $chosen = $x->query('.//option[@selected]', $el)->item(0);
                    $value = $chosen ? $chosen->getAttribute('value') : '';
                }
                $pairs[] = urlencode($name) . '=' . urlencode($value);
            }
            parse_str(implode('&', $pairs), $form);
            $this->assertArrayHasKey('genres', $form);
            $form = array_merge($form, ['requested_role' => 'seller', 'seller_type' => $type, 'father_name' => 'করিম'],
                $type === 'business' ? ['shop_name' => 'বই ঘর', 'seller_trade_license' => 'TL-1'] : []);

            $this->actingAs($seller)->from('/my-account?tab=kyc')->post(route('my-account.kyc.update'), $form)->assertSessionHasNoErrors();
            $this->assertSame('করিম', $seller->fresh()->reg_data['father_name']);
        }
    }
}
