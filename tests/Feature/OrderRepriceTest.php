<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Book\Models\Book;
use Tests\TestCase;

/**
 * An open order sold at a wrong price (a commission typed as the price) can be brought up to today's prices
 * from the invoice; paid / shipped orders cannot. The invoice's quick edit saves its few fields on their own.
 */
class OrderRepriceTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'admin', string $phone = '01710000088'): User
    {
        return User::create([
            'name' => 'Reprice ' . $role, 'email' => $role . uniqid() . '@example.test', 'phone' => $phone,
            'password' => Hash::make('test-password'), 'role' => $role, 'reg_type' => $role,
            'reg_status' => 'approved', 'is_active' => true,
        ]);
    }

    private function book(string $title, array $over): Book
    {
        static $n = 0;
        $title .= ($n++ ? ' ' . $n : '');   // several orders in one test: titles must stay unique in the catalogue
        return Book::forceCreate(array_merge(['title' => $title, 'slug' => 'b-' . uniqid(), 'is_active' => true], $over));
    }

    /** Order 14 in small: two hardcovers sold at the commission number instead of the price. */
    private function wrongOrder(array $over = []): array
    {
        $a = $this->book('রোকেয়া রচনাবলী', ['cover_type' => 'both', 'price' => 420, 'discount_price' => 357, 'hardcover_price' => 420, 'hardcover_discount_price' => 357]);
        $b = $this->book('পুরুষ', ['price' => 220]);
        $order = Order::create(array_merge([
            'customer_name' => 'Rafsun', 'customer_phone' => '01856950141', 'customer_address' => 'Nadir', 'district' => 'dhaka',
            'book_id' => $a->id, 'quantity' => 3, 'unit_price' => 18.67, 'shipping_cost' => 0, 'discount_amount' => 0,
            'total_amount' => 56, 'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => 'pending',
            'items' => [
                ['type' => 'book', 'id' => $a->id, 'title' => 'রোকেয়া রচনাবলী', 'format' => 'hardcover', 'qty' => 2, 'price' => 15],
                ['type' => 'book', 'id' => $b->id, 'title' => 'পুরুষ', 'format' => 'paperback', 'qty' => 1, 'price' => 26],
            ],
            'admin_notes' => 'অর্ডার আইটেম: রোকেয়া রচনাবলী [হার্ডকভার] (x2), পুরুষ (x1)',
        ], $over));

        return [$order, $a, $b];
    }

    public function test_the_invoice_shows_the_gap_and_the_update_panel(): void
    {
        [$order] = $this->wrongOrder();
        $html = $this->actingAs($this->user())->get(route('admin.ecommerce-orders.invoice', $order))->assertOk()->getContent();

        $this->assertStringContainsString('অর্ডারের দাম আর বইয়ের বর্তমান দাম মিলছে না (2টি লাইনে)', $html);
        $this->assertStringContainsString('Tk 934.00', $html);      // 2 × 357 + 220
        $this->assertStringContainsString('id="modalReprice"', $html);

        // toolbar: one Bengali word per feature
        foreach (['তালিকা', 'স্লিপ', 'সম্পাদনা', 'হালনাগাদ', 'হোয়াটসঅ্যাপ', 'লিংক', 'প্রিন্ট'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
        $this->assertStringNotContainsString('Quick Edit', $html);
        $this->assertStringNotContainsString('Print Invoice', $html);
    }

    public function test_preview_then_apply_today_prices_with_a_typed_override_and_shipping(): void
    {
        [$order, $a] = $this->wrongOrder(['shipping_cost' => 60, 'total_amount' => 116]);
        $this->actingAs($this->user());

        $this->getJson(route('admin.ecommerce-orders.reprice-preview', $order))
            ->assertOk()->assertJson(['changed' => 2, 'old_total' => 116, 'new_subtotal' => 934, 'new_total' => 994]);

        $this->postJson(route('admin.ecommerce-orders.reprice', $order), ['prices' => [1 => 200], 'shipping' => 0])
            ->assertOk()->assertJson(['success' => true, 'new_total' => 914]);   // 2 × 357 + 200

        $order->refresh();
        $this->assertEquals(914, $order->total_amount);
        $this->assertEquals(0, $order->shipping_cost);
        $this->assertEquals([357, 200], array_column($order->items, 'price'));
        $this->assertSame($a->id, $order->items[0]['id']);
        $this->assertStringContainsString('মূল্য হালনাগাদ', $order->admin_notes);
        $this->assertStringContainsString('৳116 → ৳914', $order->admin_notes);

        // printed invoice: new lines, the log is not printed in the note but shown on screen
        $html = $this->get(route('admin.ecommerce-orders.invoice', $order))->getContent();
        $this->assertStringContainsString('Tk 914.00', $html);
        $this->assertStringNotContainsString('<strong>Note:</strong> মূল্য হালনাগাদ', $html);
        // the line deliberately priced 200 (book is 220 today) is still pointed out
        $this->assertStringContainsString('মিলছে না (1টি লাইনে)', $html);
        $this->assertStringContainsString('মূল্য হালনাগাদ', $html);
    }

    public function test_affiliate_commission_and_loyalty_points_follow_the_new_total(): void
    {
        $customer = $this->user('user', '01710000089');
        $customer->forceFill(['loyalty_points' => 100])->save();
        $affiliate = $this->user('user', '01710000090');
        $affiliate->forceFill(['affiliate_balance' => 10])->save();
        [$order] = $this->wrongOrder(['user_id' => $customer->id, 'affiliate_id' => $affiliate->id, 'commission_amount' => 2.8, 'points_earned' => 0]);

        $this->actingAs($this->user())->postJson(route('admin.ecommerce-orders.reprice', $order))->assertOk();

        $order->refresh();
        $this->assertEquals(46.7, $order->commission_amount);                 // 5 % of 934
        $this->assertSame(45, (int) $order->points_earned);                    // floor(934 / 100) × 5
        $this->assertSame([10.0, 100], [(float) $affiliate->fresh()->affiliate_balance, (int) $customer->fresh()->loyalty_points]);   // not paid yet
        $order->update(['payment_status' => 'paid']);
        $this->assertEqualsWithDelta(56.7, (float) $affiliate->fresh()->affiliate_balance, 0.001);
        $this->assertSame(145, (int) $customer->fresh()->loyalty_points);
    }

    public function test_paid_shipped_or_unchanged_orders_are_not_repriced(): void
    {
        $this->actingAs($this->user());
        [$paid] = $this->wrongOrder(['payment_status' => 'paid']);
        $this->postJson(route('admin.ecommerce-orders.reprice', $paid))->assertStatus(422);
        $this->assertEquals(56, $paid->fresh()->total_amount);

        $shipped = Order::create(array_merge($paid->only(['customer_name', 'customer_phone', 'customer_address', 'district', 'book_id', 'quantity', 'unit_price', 'shipping_cost', 'discount_amount', 'total_amount', 'payment_method', 'items']), ['status' => 'shipped', 'payment_status' => 'pending']));
        $this->postJson(route('admin.ecommerce-orders.reprice', $shipped))->assertStatus(422)->assertJson(['success' => false]);

        [$open] = $this->wrongOrder();
        $this->postJson(route('admin.ecommerce-orders.reprice', $open))->assertOk();
        $this->postJson(route('admin.ecommerce-orders.reprice', $open))->assertStatus(422);   // nothing left to change
    }

    public function test_reprice_needs_an_admin(): void
    {
        [$order] = $this->wrongOrder();
        $this->actingAs($this->user('user', '01710000091'))->postJson(route('admin.ecommerce-orders.reprice', $order))->assertStatus(403);
        $this->assertEquals(56, $order->fresh()->total_amount);
    }

    public function test_the_invoice_quick_edit_saves_its_own_fields(): void
    {
        [$order] = $this->wrongOrder();
        $this->actingAs($this->user())->postJson(route('admin.ecommerce-orders.update', $order), [
            '_method' => 'PUT', 'payment_status' => 'pending', 'courier_name' => 'Steadfast', 'tracking_code' => 'ST1',
            'transaction_id' => 'TRX9', 'admin_notes' => $order->admin_notes,
        ])->assertOk()->assertJson(['success' => true]);

        $order->refresh();
        $this->assertSame('Steadfast', $order->courier_name);
        $this->assertSame('TRX9', $order->transaction_id);
        $this->assertSame('Rafsun', $order->customer_name);
        $this->assertEquals(56, $order->total_amount);
    }

    public function test_seller_bill_search_gives_todays_price_of_the_books_binding(): void
    {
        $hc = $this->book('হার্ড বই', ['cover_type' => 'hardcover', 'price' => 500, 'discount_price' => 450, 'hardcover_price' => 500, 'hardcover_discount_price' => 450]);
        $odd = $this->book('উল্টো অফার', ['price' => 300, 'discount_price' => 320]);   // "offer" above the MRP

        $rows = collect($this->actingAs($this->user())->getJson(route('subadmin.books.search', ['ids' => $hc->id . ',' . $odd->id]))->assertOk()->json())->keyBy('id');

        $this->assertEquals(450, $rows[$hc->id]['selling_price']);
        $this->assertEquals(10, $rows[$hc->id]['discount_pct']);
        $this->assertEquals(300, $rows[$odd->id]['selling_price']);
        $this->assertNull($rows[$odd->id]['discount_price']);
    }
}
