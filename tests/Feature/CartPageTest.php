<?php

namespace Tests\Feature;

use App\Models\AdminDashboardSetting;
use App\Models\Order;
use App\Support\CartPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Book\Models\Book;
use Tests\TestCase;

/** The cart page and the checkout charge the same: one set of rules (App\Support\CartPricing). */
class CartPageTest extends TestCase
{
    use RefreshDatabase;

    private function book(): Book
    {
        return Book::where('slug', 'cart-book')->first() ?? Book::forceCreate(['title' => 'Cart Book', 'slug' => 'cart-book', 'price' => 400, 'discount_price' => 300, 'is_active' => true, 'stock_quantity' => 10]);
    }

    private function shop(array $settings, ?array $gateways = null): void
    {
        AdminDashboardSetting::create(['key' => 'ecommerce_settings', 'value' => $settings]);
        if ($gateways !== null) {
            AdminDashboardSetting::create(['key' => 'payment_gateways', 'value' => $gateways]);
        }
    }

    private function order(array $over = []): \Illuminate\Testing\TestResponse
    {
        $book = $this->book();

        return $this->postJson(route('cart.checkout'), array_merge([
            'customer_name' => 'Buyer', 'customer_phone' => '01712345678', 'customer_address' => 'College Road, Rangpur',
            'district' => 'outside', 'payment_method' => 'cod',
            'cart_items' => json_encode([['id' => $book->id, 'title' => 'Cart Book', 'price' => 300, 'quantity' => 2]]),
        ], $over));
    }

    public function test_the_page_loads_its_own_files_and_settings(): void
    {
        $this->shop(['delivery_dhaka' => 60, 'free_delivery_threshold' => 2000, 'coupon_enabled' => true]);
        $html = $this->get(route('cart'))->assertOk()->getContent();

        $this->assertStringContainsString('css/cart-page.css', $html);
        $this->assertStringContainsString('js/cart-page.js', $html);
        $this->assertStringContainsString('id="cartConfig"', $html);
        $this->assertStringContainsString('"freeDelivery":2000', $html);
        $this->assertStringContainsString('data-fee="60"', $html);
        $this->assertStringContainsString('id="couponCodeInput"', $html);
        $this->assertStringContainsString('name="gift_recipient_address"', $html);
    }

    public function test_mobile_banking_needs_the_trx_id(): void
    {
        $this->order(['payment_method' => 'bkash'])->assertStatus(422)->assertJsonValidationErrors('transaction_id');
        $this->assertSame(0, Order::count());

        $this->order(['payment_method' => 'bkash', 'transaction_id' => 'BL8X9Y2Z', 'payment_phone' => '01811111111'])->assertOk();
        $this->assertSame('BL8X9Y2Z', Order::first()->transaction_id);
    }

    public function test_cellfin_and_upay_orders_are_accepted(): void
    {
        $this->order(['payment_method' => 'upay', 'transaction_id' => 'UP123'])->assertStatus(422);     // not switched on
        \App\Models\AdminDashboardSetting::updateOrCreate(['key' => 'payment_gateways'], ['value' => ['upay' => ['enabled' => true, 'number' => '01558712810']]]);
        $this->order(['payment_method' => 'upay', 'transaction_id' => 'UP123'])->assertStatus(422);     // too short to be a TrxID
        $this->order(['payment_method' => 'upay', 'transaction_id' => 'UP1234567'])->assertOk();
        $this->assertSame('upay', Order::first()->payment_method);
    }

    public function test_checkout_charges_what_the_page_showed(): void
    {
        $this->shop([
            'delivery_outside' => 130, 'free_delivery_threshold' => 0,
            'coupon_enabled' => true, 'coupon_code' => 'BOI10', 'coupon_type' => 'percent', 'coupon_discount' => 10, 'coupon_min_order' => 500,
        ]);

        // 2 × ৳300 = ৳600, coupon 10% = ৳60, delivery ৳130 → ৳670
        $this->order(['coupon_code' => 'boi10'])->assertOk();
        $this->assertEquals(670, (float) Order::first()->total_amount);

        $this->postJson(route('cart.validate-coupon'), ['coupon_code' => 'BOI10', 'subtotal' => 400])
            ->assertStatus(422)->assertJson(['valid' => false]);
        $this->postJson(route('cart.validate-coupon'), ['coupon_code' => 'BOI10', 'subtotal' => 600])
            ->assertOk()->assertJson(['valid' => true, 'discount_amount' => 60]);
    }

    public function test_pricing_rules(): void
    {
        $s = array_merge(CartPricing::DEFAULTS, ['threshold_offer_enabled' => true, 'threshold_offer_amount' => 1000, 'threshold_offer_type' => 'flat_discount', 'threshold_offer_discount' => 100]);

        $this->assertSame(['discount' => 0.0, 'free_delivery' => false], CartPricing::offer(999, $s));
        $this->assertSame(['discount' => 100.0, 'free_delivery' => false], CartPricing::offer(1000, $s));
        $this->assertSame(120.0, CartPricing::deliveryFee('nowhere', $s));
        $this->assertFalse(CartPricing::coupon('IDEA2026', 900, $s)['ok']);   // coupons are off by default
    }
}
