<?php

namespace Tests\Feature;

use App\Models\AdminDashboardSetting;
use App\Models\Order;
use App\Models\User;
use App\Support\CartPricing;
use App\Support\OrderPayment;
use App\Support\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\Book\Models\Book;
use Tests\TestCase;

/** Cart, payment and order fixes: what a buyer is told about money, and what the admin's payment page keeps to itself. */
class CartPayFixesTest extends TestCase
{
    use RefreshDatabase;

    private function gateways(array $g): void
    {
        AdminDashboardSetting::updateOrCreate(['key' => 'payment_gateways'], ['value' => $g]);
        SiteSetting::clearCache();
        Cache::flush();
    }

    private function admin(): User
    {
        return User::forceCreate(['name' => 'প্রধান', 'email' => 'boss@example.com', 'password' => 'x', 'role' => User::ROLE_SUPER_ADMIN, 'reg_status' => 'approved', 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function book(): Book
    {
        return Book::forceCreate(['title' => 'কার্টের বই', 'slug' => 'cart-book', 'price' => 200, 'stock_quantity' => 20, 'is_active' => true]);
    }

    private function buy(array $over = [], bool $json = true)
    {
        $b = Book::first() ?? $this->book();
        $data = array_merge(['customer_name' => 'রহিম', 'customer_phone' => '01712345678', 'customer_address' => 'রংপুর সদর', 'district' => 'outside', 'payment_method' => 'cod',
            'cart_items' => json_encode([['id' => $b->id, 'title' => $b->title, 'price' => 200, 'quantity' => 1, 'format' => 'paperback']])], $over);

        return $json ? $this->postJson('/cart/checkout', $data) : $this->post('/cart/checkout', $data);
    }

    private function order(array $over = []): Order
    {
        return Order::forceCreate($over + ['order_number' => 'IDP-T-' . (Order::count() + 1), 'customer_name' => 'করিম', 'customer_phone' => '01711000009', 'customer_address' => 'রংপুর',
            'district' => 'outside', 'quantity' => 1, 'unit_price' => 500, 'total_amount' => 500, 'shipping_cost' => 0, 'status' => 'pending', 'payment_status' => 'pending', 'payment_method' => 'bkash']);
    }

    public function test_the_cart_is_emptied_by_an_order_once_and_not_by_any_other_message(): void
    {
        $this->withSession(['success' => 'রিভিউ জমা হয়েছে'])->get('/cart')->assertOk()->assertDontSee("removeItem('idea_cart')", false);
        $no = $this->buy()->assertOk()->json('order_number');
        $this->get(route('order.placed', $no))->assertOk()->assertSee("removeItem('idea_cart')", false)->assertSee('পণ্য হাতে পেয়ে দেবেন');
        $this->get(route('order.placed', $no))->assertDontSee("removeItem('idea_cart')", false);
    }

    public function test_a_trxid_left_over_from_another_method_is_not_kept_on_a_cash_order(): void
    {
        $this->buy(['transaction_id' => 'ABCD1234', 'payment_phone' => '01712345678'])->assertOk();
        $this->assertNull(Order::first()->transaction_id);
    }

    public function test_the_order_page_says_how_to_pay_what_is_still_due(): void
    {
        $o = $this->order();
        $this->withSession(['placed_orders' => [$o->id]])->get(route('order.placed', $o->order_number))->assertOk()
            ->assertSee('01558712810')->assertSee('সেন্ড মানি')->assertSee('টাকা এখনো পাইনি')->assertDontSee('এসএমএসেও পাঠিয়েছি');
        $o->update(['payment_status' => 'paid', 'paid_amount' => 500]);
        $this->get(route('order.placed', $o->order_number))->assertSee('পরিশোধিত')->assertDontSee('ফোন করে অর্ডারটি নিশ্চিত');
        // the buyer's own browser opens tracking without typing the phone again; somebody else's does not
        $this->get('/track-order?order_number=' . $o->order_number)->assertSee('মোট বিল');
        $this->flushSession();
        $this->get('/track-order?order_number=' . $o->order_number)->assertOk()->assertDontSee('মোট বিল');
    }

    public function test_the_gateway_result_pages_tell_a_stranger_nothing(): void
    {
        $o = $this->order(['transaction_id' => 'SECRETTRX', 'payment_method' => 'card']);
        $to = $this->post('/payment/sslcommerz/fail', ['tran_id' => $o->order_number])->headers->get('Location');
        $this->get($to)->assertOk()->assertDontSee('SECRETTRX')->assertDontSee($o->order_number);
        $this->withSession(['placed_orders' => [$o->id]])->get($to)->assertOk()->assertSee($o->order_number);
        $this->get('/payment/success')->assertOk()->assertDontSee('টাকা পেয়েছি, ধন্যবাদ');
        $this->get('/payment/success?order=' . $o->order_number)->assertDontSee($o->order_number);
    }

    public function test_bkash_own_page_takes_the_money_when_it_is_set_up(): void
    {
        $this->gateways(['cod' => ['enabled' => false], 'bkash' => ['enabled' => true, 'number' => '01558712810', 'mode' => 'automated', 'app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p', 'sandbox' => true]]);
        Http::fake(['*/token/grant' => Http::response(['id_token' => 'T']), '*/create' => Http::response(['bkashURL' => 'https://bkash.example/pay', 'paymentID' => 'P1', 'statusCode' => '0000']),
            '*/execute*' => Http::response(['statusCode' => '0000', 'transactionStatus' => 'Completed', 'trxID' => 'BKTRX99', 'paymentID' => 'P1', 'amount' => '320'])]);
        $this->assertArrayNotHasKey('number', CartPricing::payMethods()['bkash']);
        $this->buy(['payment_method' => 'bkash'])->assertOk()->assertJsonPath('redirect', 'https://bkash.example/pay');
        $o = Order::first();
        $to = $this->get('/payment/bkash/callback?paymentID=P1&status=success')->headers->get('Location');
        $this->get($to)->assertOk()->assertSee($o->order_number);
        $this->assertSame('BKTRX99', $o->fresh()->transaction_id);
        $this->assertGreaterThan(0, $o->fresh()->amountPaid());
    }

    public function test_a_test_gateway_is_not_offered_on_the_live_site(): void
    {
        $this->gateways(['sslcommerz' => ['enabled' => true, 'store_id' => 'a', 'store_passwd' => 'b', 'sandbox' => true]]);
        $this->assertArrayHasKey('card', CartPricing::payMethods());
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertArrayNotHasKey('card', CartPricing::payMethods());
        $this->app->detectEnvironment(fn () => 'testing');
    }

    public function test_the_payment_page_never_prints_a_secret_and_keeps_what_it_does_not_show(): void
    {
        $this->gateways(['bkash' => ['enabled' => true, 'number' => '01558712810', 'app_secret' => 'TOP-SECRET-1'], 'sslcommerz' => ['enabled' => true, 'store_id' => 'shop1', 'store_passwd' => 'TOP-SECRET-2'],
            'global_scripts' => ['header_script' => 'OLD', 'checkout_notice' => 'কথা'], 'shurjopay' => ['prefix' => 'IDEA']]);
        $this->actingAs($this->admin())->get('/admin/payments')->assertOk()->assertDontSee('TOP-SECRET')->assertSee('রাখা আছে')->assertSee('shop1');

        $save = fn (array $g) => $this->from('/admin/payments')->put('/admin/payments', ['g' => $g]);
        $save(['bkash' => ['enabled' => '1', 'number' => '০১৭১২-৩৪৫৬৭৮', 'type' => 'merchant', 'app_secret' => ''], 'sslcommerz' => ['enabled' => '1', 'store_passwd' => '']])->assertSessionHasNoErrors()->assertRedirect('/admin/payments');
        $kept = AdminDashboardSetting::where('key', 'payment_gateways')->first()->value;
        $this->assertSame(['01712345678', 'TOP-SECRET-1', 'TOP-SECRET-2', 'OLD', 'IDEA'], [$kept['bkash']['number'], $kept['bkash']['app_secret'], $kept['sslcommerz']['store_passwd'], $kept['global_scripts']['header_script'], $kept['shurjopay']['prefix']]);
        $this->assertSame('পেমেন্ট', CartPricing::wallets()['bkash']['how']);

        $save(['nagad' => ['enabled' => '1', 'number' => '12345']])->assertSessionHasErrors('g.nagad.number');
        $save(['bkash' => ['enabled' => '1', 'mode' => 'automated']])->assertSessionHasErrors('g.bkash.mode');
        $save(['bank' => ['enabled' => '1', 'account_no' => '2050XXXXXXXXX']])->assertSessionHasErrors('g.bank.account_no');
        $off = ['enabled' => '0'];
        $save(['cod' => $off, 'bkash' => $off, 'nagad' => $off, 'sslcommerz' => $off])->assertSessionHasErrors('g');
    }

    public function test_the_admin_settles_a_payment_from_the_list(): void
    {
        $o = $this->order(['transaction_id' => 'TRX777888']);
        $this->actingAs($this->admin());
        $this->get('/admin/payments?tab=trx&payment=verify')->assertOk()->assertSee('TRX777888')->assertSee('মেলেনি');
        $this->patch("/admin/payments/{$o->id}/status", ['payment_status' => 'failed'])->assertSessionHas('success');
        $this->assertNull($o->refresh()->transaction_id);
        $this->assertStringContainsString('TRX777888 মেলেনি', $o->admin_notes);
        $this->patch("/admin/payments/{$o->id}/status", ['payment_status' => 'paid'])->assertSessionHas('success');
        $this->assertSame('paid', OrderPayment::state($o->refresh()));
        $dead = $this->order(['status' => 'cancelled']);
        $this->patch("/admin/payments/{$dead->id}/status", ['payment_status' => 'paid'])->assertSessionHas('error');
        $this->assertSame(0.0, $dead->refresh()->amountPaid());
    }

    public function test_the_report_counts_only_money_that_came(): void
    {
        $this->order(['status' => 'processing', 'total_amount' => 700]);                                        // not paid
        $this->order(['payment_status' => 'partial', 'paid_amount' => 150]);
        $this->order(['payment_method' => 'bank', 'payment_status' => 'paid', 'customer_name' => '=1+1']);
        $this->order(['payment_status' => 'paid', 'status' => 'cancelled']);
        $this->actingAs($this->admin());
        $ways = $this->get('/admin/gateway-reports')->assertOk()->assertSee('ব্যাংক')->viewData('ways');
        $this->assertSame([150.0, 1050.0, 500.0], [$ways['bkash']['got'], $ways['bkash']['due'], $ways['bank']['got']]);
        $csv = $this->get('/admin/gateway-reports?export=1&gateway=bank')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringNotContainsString('IDP-T-1,', $csv);
    }

    public function test_a_bank_reference_can_be_reported_and_waits_for_the_admin(): void
    {
        $this->gateways(['bank' => ['enabled' => true, 'bank_name' => 'Islami Bank', 'account_no' => '20501234567']]);
        $o = $this->order(['payment_method' => 'bank']);
        $this->post(route('order.track.payment'), ['order_number' => $o->order_number, 'phone' => '01711000009', 'method' => 'bank', 'transaction_id' => 'REF 12-3456', 'amount' => '৫০০'])->assertOk()->assertSee('20501234567');
        $this->assertSame('REF123456', $o->refresh()->transaction_id);
        $this->assertSame('verify', OrderPayment::state($o));
    }
}
