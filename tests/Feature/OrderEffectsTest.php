<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Affiliate;
use App\Models\AdminDashboardSetting;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Book\Models\Book;
use Tests\TestCase;

/** What an online order moves: stock, copies sold, points, commission; and the rules of placing, cancelling, deleting it. */
class OrderEffectsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    private function book(array $more = []): Book
    {
        static $n = 0;
        $n++;

        return Book::create($more + ['title' => "বই {$n}", 'slug' => "boi-{$n}", 'price' => 300, 'stock_quantity' => 5, 'is_active' => true]);
    }

    private function product(array $more = []): Product
    {
        return Product::create($more + ['type' => 'grocery', 'title' => 'মধু', 'price' => 500, 'stock' => 4, 'is_active' => true]);
    }

    private function order(array $items, array $more = [])
    {
        return $this->postJson(route('cart.checkout'), $more + [
            'customer_name' => 'ক্রেতা', 'customer_phone' => '01811000000', 'customer_address' => 'সেন্ট্রাল রোড, রংপুর', 'district' => 'outside',
            'cart_items' => json_encode($items),
        ]);
    }

    private function buyer(): User
    {
        return $this->person(['role' => 'customer', 'reg_status' => 'approved', 'is_active' => true, 'phone' => '01811000000', 'phone_verified_at' => now(), 'email_verified_at' => now()]);
    }

    private function person(array $a): User
    {
        static $n = 0;
        $n++;

        return User::forceCreate($a + ['name' => "লোক {$n}", 'email' => "p{$n}@example.test", 'phone' => '0170000' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'password' => 'Zx9#Tq!mW4$vLr7', 'role' => 'customer']);
    }

    private function admin(): User
    {
        return $this->person(['role' => 'admin', 'is_active' => true]);
    }

    public function test_stock_leaves_with_the_order_and_comes_back_when_it_is_cancelled(): void
    {
        [$a, $b, $p] = [$this->book(), $this->book(), $this->product()];
        $this->order([['id' => $a->id, 'quantity' => 2], ['id' => $b->id, 'quantity' => 1], ['id' => $p->id, 'type' => 'grocery', 'quantity' => 3]])->assertOk();
        $order = Order::firstOrFail();
        $this->assertSame([3, 4, 1], [$a->fresh()->stock_quantity, $b->fresh()->stock_quantity, $p->fresh()->stock]);

        $order->update(['admin_notes' => 'x']);                       // saving again moves nothing
        $this->assertSame(3, $a->fresh()->stock_quantity);

        $order->update(['payment_status' => 'paid']);
        $this->assertSame([2, 1, 3], [$a->fresh()->sales_count, $b->fresh()->sales_count, (int) $p->fresh()->sales_count]);

        $order->update(['status' => 'returned']);
        $this->assertSame([5, 5, 4], [$a->fresh()->stock_quantity, $b->fresh()->stock_quantity, $p->fresh()->stock]);
        $this->assertSame([0, 0, 0], [$a->fresh()->sales_count, $b->fresh()->sales_count, (int) $p->fresh()->sales_count]);
        $this->assertSame(2, DB::table('product_stock_logs')->where('product_id', $p->id)->count());
    }

    public function test_only_what_is_in_stock_can_be_ordered(): void
    {
        $gone = $this->book(['stock_quantity' => 0]);
        $this->order([['id' => $gone->id, 'quantity' => 1]])->assertStatus(422);
        $few = $this->book(['stock_quantity' => 2]);
        $this->order([['id' => $few->id, 'quantity' => 3]])->assertStatus(422);
        $this->order([['id' => $few->id, 'quantity' => 1], ['id' => $few->id, 'quantity' => 2, 'format' => 'hardcover']])->assertStatus(422);
        $this->assertSame(0, Order::count());

        $soon = $this->book(['stock_quantity' => 0, 'stock_status' => 'pre_order']);
        $this->order([['id' => $soon->id, 'quantity' => 2]])->assertOk();
    }

    public function test_a_product_order_belongs_to_no_book(): void
    {
        $book = $this->book();
        $this->order([['id' => $this->product()->id, 'type' => 'grocery', 'quantity' => 1]])->assertOk();
        $order = Order::firstOrFail();
        $this->assertNull($order->book_id);
        $order->update(['payment_status' => 'paid']);
        $this->assertSame(0, (int) $book->fresh()->sales_count);
    }

    public function test_points_and_commission_come_with_the_money_and_go_with_a_refund(): void
    {
        $partner = $this->person(['is_active' => true]);
        Affiliate::create(['user_id' => $partner->id, 'affiliate_code' => 'RAFI', 'commission_rate' => 10, 'balance' => 0, 'total_earned' => 0, 'total_paid' => 0, 'status' => 'active']);
        $buyer = $this->buyer();
        $this->actingAs($buyer)->withCookie('ref_id', 'RAFI')->withCredentials();
        $this->order([['id' => $this->book()->id, 'quantity' => 2]])->assertOk();
        $order = Order::firstOrFail();

        $this->assertSame($partner->id, (int) $order->affiliate_id);
        $this->assertEquals(60, $order->commission_amount);
        $this->assertSame(0, (int) $buyer->fresh()->loyalty_points);
        $this->assertEquals(0, Affiliate::first()->balance);

        $order->update(['payment_status' => 'paid']);
        $this->assertSame((int) $order->points_earned, (int) $buyer->fresh()->loyalty_points);
        $this->assertEquals([60, 60], [(float) Affiliate::first()->balance, (float) $partner->fresh()->affiliate_balance]);

        $order->delete();
        $this->assertSame(0, (int) $buyer->fresh()->loyalty_points);
        $this->assertEquals(0, Affiliate::first()->balance);
        $order->restore();
        $this->assertEquals(60, Affiliate::first()->balance);
    }

    public function test_points_can_be_spent_once_they_are_given_a_value(): void
    {
        $buyer = $this->buyer();
        $buyer->forceFill(['loyalty_points' => 100])->save();
        $book = $this->book();
        $this->actingAs($buyer);
        $this->order([['id' => $book->id, 'quantity' => 1]], ['use_points' => 1])->assertOk();
        $this->assertSame(0, (int) Order::firstOrFail()->points_used);          // no value set: nothing is taken

        $this->travel(5)->minutes();                                             // the same order a moment later would be the same order
        AdminDashboardSetting::updateOrCreate(['key' => 'ecommerce_settings'], ['value' => ['points_value' => 0.5]]);
        $this->order([['id' => $book->id, 'quantity' => 1]], ['use_points' => 1])->assertOk();
        $order = Order::latest('id')->first();
        $this->assertSame(100, (int) $order->points_used);
        $this->assertEquals(50, $order->discount_amount);
        $this->assertSame(0, (int) $buyer->fresh()->loyalty_points);
        $order->update(['status' => 'cancelled']);
        $this->assertSame(100, (int) $buyer->fresh()->loyalty_points);
    }

    public function test_coupons_have_an_end_a_limit_and_a_target(): void
    {
        $book = $this->book(['stock_quantity' => 50]);
        $item = [['id' => $book->id, 'quantity' => 1]];
        Coupon::create(['code' => 'OLD', 'type' => 'percent', 'value' => 10, 'ends_at' => now()->subDay()]);
        Coupon::create(['code' => 'ONCE', 'type' => 'fixed', 'value' => 50, 'usage_limit' => 1]);
        Coupon::create(['code' => 'FOOD', 'type' => 'percent', 'value' => 10, 'applies_to' => 'grocery']);
        $this->order($item, ['coupon_code' => 'OLD'])->assertStatus(422);
        $this->order($item, ['coupon_code' => 'nothing'])->assertStatus(422);
        $this->order($item, ['coupon_code' => 'FOOD'])->assertStatus(422);
        $this->order($item, ['coupon_code' => 'once'])->assertOk();
        $this->assertEquals([50, 'ONCE'], [Order::first()->discount_amount, Order::first()->coupon_code]);
        $this->order($item, ['coupon_code' => 'ONCE'])->assertStatus(422);        // typed another way, so not the same request
        Order::first()->update(['status' => 'cancelled']);
        $this->order($item, ['coupon_code' => 'ONCE'])->assertOk();

        $this->order([...$item, ['id' => $this->product()->id, 'type' => 'grocery', 'quantity' => 1]], ['coupon_code' => 'FOOD'])->assertOk();
        $this->assertEquals(50, Order::latest('id')->first()->discount_amount);          // 10 % of the honey, not of the book
    }

    public function test_a_transaction_id_and_a_closed_gateway_are_refused(): void
    {
        $item = [['id' => $this->book()->id, 'quantity' => 1]];
        $this->order($item, ['payment_method' => 'bkash', 'transaction_id' => 'abc123xyz'])->assertOk();
        $this->order($item, ['payment_method' => 'bkash', 'transaction_id' => 'ABC123XYZ'])->assertOk();        // the same order sent twice: still one
        $this->order($item, ['payment_method' => 'bkash', 'transaction_id' => 'ABC123XYZ', 'customer_name' => 'অন্যজন'])->assertStatus(422);
        $this->order($item, ['payment_method' => 'card'])->assertStatus(422);
        $this->assertSame(1, Order::count());
    }

    public function test_the_area_must_fit_the_address_and_a_dearer_price_is_told(): void
    {
        $book = $this->book();
        $this->order([['id' => $book->id, 'quantity' => 1]], ['district' => 'dhaka'])->assertStatus(422);
        $this->order([['id' => $book->id, 'quantity' => 1, 'price' => 200]], ['prices_shown' => 1])->assertStatus(422)->assertJsonPath('changed.0.now', 300);
        $this->order([['id' => $book->id, 'quantity' => 1, 'price' => 200]])->assertOk();
        $this->assertEquals(300, Order::first()->unit_price);
    }

    public function test_the_buyer_sees_cancels_and_returns_only_their_own_order(): void
    {
        $this->order([['id' => $this->book()->id, 'quantity' => 1]], ['customer_email' => 'buyer@example.com'])->assertOk()
            ->assertJsonPath('redirect', route('order.placed', Order::first()->order_number));
        $order = Order::first();
        $this->assertSame('buyer@example.com', $order->customer_email);
        $this->get(route('order.placed', $order->order_number))->assertOk()->assertSee($order->order_number);

        session()->flush();
        session()->save();                                            // another browser
        $this->get(route('order.placed', $order->order_number))->assertRedirect();
        $this->post(route('order.cancel', $order->order_number))->assertNotFound();

        $buyer = $this->buyer();                                     // same phone, verified: the guest order is theirs
        $this->actingAs($buyer)->get(route('my-account', ['tab' => 'orders']))->assertOk()->assertSee($order->order_number);
        $this->getJson(route('my-account.orders.details', $order->id))->assertOk()->assertJsonPath('order.delivery_charge', (int) $order->shipping_cost);
        $this->actingAs($this->person(['is_active' => true]))->post(route('order.cancel', $order->order_number))->assertNotFound();

        $this->actingAs($buyer)->post(route('order.cancel', $order->order_number), ['reason' => 'ভুলে দিয়েছি'])->assertRedirect();
        $this->assertSame('cancelled', $order->fresh()->status);

        $order->update(['status' => 'delivered']);
        $this->post(route('order.return', $order->order_number), ['reason' => 'পাতা ছেঁড়া'])->assertRedirect();
        $this->assertSame('asked', $order->fresh()->return_status);
    }

    public function test_admin_bin_bulk_and_delivery_without_money(): void
    {
        $admin = $this->admin();
        $book = $this->book(['stock_quantity' => 9]);
        foreach (['cod', 'bkash', 'cod'] as $i => $m) {
            $this->order([['id' => $book->id, 'quantity' => 1]], ['payment_method' => $m, 'transaction_id' => $m === 'bkash' ? 'TRX00001' : null, 'customer_email' => "b{$i}@example.com"])->assertOk();
        }
        [$a, $b, $c] = Order::orderBy('id')->get()->all();
        $this->actingAs($admin);
        $this->post(route('admin.ecommerce-orders.bulk'), ['ids' => [$a->id, $b->id], 'status' => 'delivered'])->assertRedirect();
        $this->assertSame(['paid', 'pending'], [$a->fresh()->payment_status, $b->fresh()->payment_status]);
        $this->patchJson(route('admin.ecommerce-orders.status', $c), ['status' => 'delivered', 'money_received' => 0])->assertOk();
        $this->assertSame('pending', $c->fresh()->payment_status);

        $this->delete(route('admin.ecommerce-orders.destroy', $a))->assertRedirect();
        $this->assertSame(7, (int) $book->fresh()->stock_quantity);
        $this->get(route('admin.ecommerce-orders', ['status' => 'trash']))->assertOk()->assertSee($a->order_number);
        $this->post(route('admin.ecommerce-orders.restore', $a->id))->assertRedirect();
        $this->assertSame(6, (int) $book->fresh()->stock_quantity);
        $a->refresh()->delete();
        $this->delete(route('admin.ecommerce-orders.forever', $a->id))->assertRedirect();
        $this->assertNull(Order::withTrashed()->find($a->id));

        $csv = $this->get(route('admin.ecommerce-orders.export', ['kind' => 'book']))->assertOk()->streamedContent();
        $this->assertStringContainsString($b->order_number, $csv);
        $this->get(route('admin.ecommerce-orders', ['kind' => 'grocery']))->assertOk()->assertDontSee($b->order_number);
    }

    public function test_admin_writes_down_a_phone_order(): void
    {
        $book = $this->book();
        $this->actingAs($this->admin())->get(route('admin.ecommerce-orders.create'))->assertOk();
        $this->getJson(route('admin.ecommerce-orders.items', ['q' => $book->title]))->assertOk()->assertJsonPath('items.0.id', $book->id);
        $this->post(route('admin.ecommerce-orders.store'), [
            'customer_name' => 'ফোনের ক্রেতা', 'customer_phone' => '০১৮১১০০০০০১', 'customer_address' => 'রংপুর', 'district' => 'outside', 'payment_method' => 'cod',
            'items' => json_encode([['id' => $book->id, 'type' => 'book', 'title' => 'x', 'price' => 1, 'quantity' => 2]]), 'extra_discount' => 100, 'shipping_cost' => 80, 'paid_amount' => 200,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $order = Order::firstOrFail();
        $this->assertEquals([580, 'confirmed', 'partial', '01811000001'], [$order->total_amount, $order->status, $order->payment_status, $order->customer_phone]);
        $this->assertSame(3, (int) $book->fresh()->stock_quantity);
    }

    public function test_the_quote_says_what_the_checkout_will_charge(): void
    {
        $book = $this->book();
        $ask = ['items' => [['id' => $book->id, 'quantity' => 2, 'price' => 250]], 'area' => 'outside'];
        $quote = $this->postJson(route('cart.quote'), $ask)->assertOk()->json();
        $this->assertEquals(300, $quote['changed'][0]['now']);
        $this->order($ask['items'])->assertOk();
        $this->assertEquals($quote['total'], Order::first()->total_amount);
        $this->assertSame(3, $this->postJson(route("cart.quote"), ["items" => [["id" => $book->id, "quantity" => 9]]])->json("problems.0.max"));
    }
}
