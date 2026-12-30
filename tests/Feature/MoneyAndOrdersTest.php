<?php

namespace Tests\Feature;

use App\Models\AdminDashboardSetting;
use App\Models\Order;
use App\Models\PosRegister;
use App\Models\PosSale;
use App\Models\PublisherPurchase;
use App\Models\User;
use App\Support\OrderPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Book\Models\Book;
use Tests\TestCase;

/** Orders, their payments, the counter and purchases: figures that have to agree with each other. */
class MoneyAndOrdersTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::unguarded(fn () => User::create(['name' => 'Admin', 'email' => 'admin-money@example.com', 'password' => 'secret-pass-1', 'role' => 'admin', 'is_active' => true]));
    }

    private function book(array $x = []): Book
    {
        static $n = 0;
        $n++;

        return Book::create($x + ['title' => "হিসাবের বই {$n}", 'slug' => "money-book-{$n}", 'price' => 200, 'stock_quantity' => 10, 'stock_status' => 'in_stock', 'is_active' => true]);
    }

    private function order(array $x = []): Order
    {
        return Order::create($x + ['customer_name' => 'ক্রেতা', 'customer_phone' => '01711111111', 'customer_address' => 'রংপুর', 'district' => 'outside', 'total_amount' => 1000,
            'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => 'pending'])->fresh();
    }

    private function buy(array $items, array $x = [])
    {
        return $this->postJson('/cart/checkout', $x + ['customer_name' => 'ক্রেতা', 'customer_phone' => '01711111119', 'customer_address' => 'কলেজ রোড, রংপুর সদর',
            'district' => 'outside', 'payment_method' => 'cod', 'cart_items' => json_encode($items)]);
    }

    private function line(Book $b, int $qty = 1): array
    {
        return ['id' => $b->id, 'title' => $b->title, 'price' => $b->price, 'qty' => $qty];
    }

    public function test_the_same_cart_sent_twice_is_one_order(): void
    {
        $b = $this->book(['stock_quantity' => 1]);
        $first = $this->buy([$this->line($b)])->assertOk()->json('order_number');
        $this->assertSame($first, $this->buy([$this->line($b)])->assertOk()->json('order_number'));
        $this->assertSame(1, Order::count());

        // another cart is another order
        $this->buy([$this->line($this->book())])->assertOk();
        $this->assertSame(2, Order::count());
    }

    public function test_checkout_refuses_what_cannot_be_right(): void
    {
        $b = $this->book();
        $this->buy([$this->line($this->book(['is_active' => false]))])->assertStatus(422);
        foreach ([['district' => 'zzz'], ['district' => str_repeat('ক', 400)], ['customer_phone' => '00000000'], ['customer_phone' => '0171111'],
            ['payment_method' => 'bkash', 'transaction_id' => 'A'], ['payment_method' => 'bank'], ['payment_method' => 'card']] as $bad) {
            $this->buy([$this->line($b)], $bad)->assertStatus(422);
        }
        $this->assertSame(0, Order::count());

        // the word e-book in the title of a printed book
        $this->buy([$this->line($this->book(['title' => 'ই-বুক তৈরির নিয়ম']))])->assertOk();
        $this->assertSame('book', Order::first()->items[0]['type']);
    }

    private function cardOn(): void
    {
        AdminDashboardSetting::updateOrCreate(['key' => 'payment_gateways'], ['value' => ['sslcommerz' => ['enabled' => '1', 'store_id' => 's', 'store_passwd' => 'p', 'sandbox' => '1']]]);
        \App\Support\SiteSetting::clearCache();
        \Illuminate\Support\Facades\Cache::flush();
    }

    public function test_a_card_page_that_does_not_open_keeps_one_order_and_can_be_tried_again(): void
    {
        $this->cardOn();
        Http::fake(['*/gwprocess/*' => Http::sequence()->push(['failedreason' => 'x'])->push(['GatewayPageURL' => 'https://pay.example/1'])->push(['GatewayPageURL' => 'https://pay.example/2'])]);
        $b = $this->book();
        $no = $this->buy([$this->line($b)], ['payment_method' => 'card'])->assertOk()->json('order_number');
        $this->get(route('order.placed', $no))->assertOk()->assertSee('কার্ডে');
        $this->buy([$this->line($b)], ['payment_method' => 'card'])->assertOk()->assertJsonPath('redirect', 'https://pay.example/1');
        $this->assertSame(1, Order::count());

        $order = Order::first();
        $this->post(route('sslcommerz.create'), ['order_id' => $order->id])->assertRedirect('https://pay.example/2');
        $this->flushSession();
        $this->post(route('sslcommerz.create'), ['order_id' => $order->id])->assertForbidden();   // somebody else
    }

    public function test_the_gateway_adds_what_it_took_once(): void
    {
        $this->cardOn();
        $o = $this->order(['payment_status' => 'partial', 'paid_amount' => 300]);
        Http::fake(['*validationserver*' => Http::response(['status' => 'VALID', 'tran_id' => $o->order_number, 'amount' => '700.00', 'currency_type' => 'BDT'])]);
        $data = ['tran_id' => $o->order_number, 'val_id' => 'V1', 'status' => 'VALID', 'card_type' => 'VISA'];

        $this->post('/payment/sslcommerz/ipn', $data)->assertOk();
        $to = $this->post('/payment/sslcommerz/success', $data)->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(route('payment.success') . '?', $to);
        $o->refresh();
        $this->assertSame(['paid', 'processing', 1000.0], [$o->payment_status, $o->status, $o->amountPaid()]);
        $this->assertSame([300.0, 700.0], $o->paymentLines()->pluck('amount')->map(fn ($a) => (float) $a)->all());

        // a payment for another transaction proves nothing here
        $p = $this->order();
        $this->assertStringStartsWith(route('payment.fail') . '?', $this->post('/payment/sslcommerz/success', ['tran_id' => $p->order_number, 'val_id' => 'V1'])->headers->get('Location'));
        $this->assertSame('pending', $p->fresh()->payment_status);
    }

    public function test_strangers_cannot_touch_an_order_through_the_payment_addresses(): void
    {
        $o = $this->order(['payment_status' => 'partial', 'paid_amount' => 300, 'payment_method' => 'bkash', 'transaction_id' => 'REAL123']);
        $before = $o->only(['payment_status', 'paid_amount', 'payment_method', 'transaction_id', 'admin_notes', 'payment_id']);
        $this->post('/payment/nagad/create', ['order_id' => $o->id])->assertStatus(422);
        $this->get('/payment/nagad/callback?status_code=00_0000&order_id=' . $o->order_number . '&payment_ref_id=FAKE');
        $this->post('/payment/sslcommerz/fail', ['tran_id' => $o->order_number]);
        $this->post('/payment/bkash/create', ['order_id' => $o->id])->assertForbidden();
        $this->assertSame($before, $o->fresh()->only(array_keys($before)));

        foreach (['/payment/nagad/callback?order_id[]=1&status_code=00_0000', '/payment/bkash/callback?paymentID[]=1&status=success', '/track-order?order_number[]=1', '/cart?x[]=1'] as $url) {
            $this->assertLessThan(500, $this->get($url)->status(), $url);
        }
        $this->assertLessThan(500, $this->post('/payment/sslcommerz/success', ['tran_id' => ['x']])->status());
    }

    public function test_an_order_only_moves_where_it_can_go(): void
    {
        $this->actingAs($this->admin());
        $to = fn (Order $o, string $s) => $this->patchJson(route('admin.ecommerce-orders.status', $o), ['status' => $s, 'notify_customer' => 0]);

        $done = $this->order(['status' => 'delivered', 'payment_status' => 'paid']);
        $to($done, 'pending')->assertStatus(422);
        $to($done, 'returned')->assertOk();

        $sent = $this->order(['status' => 'shipped']);
        $this->post(route('admin.ecommerce-orders.bulk'), ['ids' => [$sent->id], 'status' => 'confirmed']);
        $this->assertSame('shipped', $sent->fresh()->status);

        $b = $this->book(['stock_quantity' => 1]);
        $lines = ['items' => [['type' => 'book', 'id' => $b->id, 'title' => 'x', 'qty' => 1, 'price' => 200]], 'book_id' => $b->id];
        $o = $this->order($lines);
        $to($o, 'cancelled')->assertOk();
        $other = $this->order($lines);
        $to($o, 'confirmed')->assertStatus(422);                    // the last copy went to somebody else
        $to($other, 'cancelled')->assertOk();
        $to($o, 'confirmed')->assertOk();
        $this->assertSame(0, $b->fresh()->stock_quantity);
    }

    public function test_instalments_add_up_and_can_be_given_back(): void
    {
        $this->actingAs($this->admin());
        $o = $this->order();
        $pay = fn (array $d) => $this->patchJson(route('admin.ecommerce-orders.payment', $o), $d + ['method' => 'cod', 'amount' => 0]);
        $pay(['amount' => 300, 'mode' => 'add'])->assertOk();
        $pay(['amount' => 200, 'mode' => 'add'])->assertOk();
        $this->assertSame([500.0, 500.0], [$o->fresh()->amountPaid(), $o->fresh()->amountDue()]);
        $pay(['amount' => 600, 'mode' => 'add'])->assertStatus(422);
        $this->assertCount(2, $o->paymentLines());

        $pay(['mode' => 'refund'])->assertOk();
        $o->refresh();
        $this->assertSame(['refunded', 0.0, 0.0], [$o->payment_status, $o->amountPaid(), $o->amountDue()]);
        $this->assertSame(0.0, round((float) $o->paymentLines()->sum('amount'), 2));

        $this->order(['payment_method' => 'bkash', 'transaction_id' => 'ONE111', 'payment_status' => 'paid']);
        $this->patchJson(route('admin.ecommerce-orders.payment', $this->order()), ['method' => 'bkash', 'amount' => 1000, 'transaction_id' => 'one111'])->assertStatus(422);
    }

    public function test_an_edited_order_agrees_with_itself(): void
    {
        $this->actingAs($this->admin());
        $b = $this->book(['stock_quantity' => 10]);
        $o = $this->order(['items' => [['type' => 'book', 'id' => $b->id, 'title' => 'x', 'qty' => 1, 'price' => 200, 'kind' => 'book']], 'book_id' => $b->id, 'quantity' => 1, 'unit_price' => 200, 'shipping_cost' => 60, 'total_amount' => 260]);
        $edit = fn (array $d) => $this->putJson(route('admin.ecommerce-orders.update', $o), $d + ['notify_customer' => 0]);
        $edit(['quantity' => 4])->assertOk();
        $o->refresh();
        $this->assertSame([4, 860.0, 4, 6], [$o->quantity, (float) $o->total_amount, $o->items[0]['qty'], $b->fresh()->stock_quantity]);
        $edit(['quantity' => 40])->assertStatus(422);
        $edit(['discount_amount' => 9000])->assertStatus(422);

        $edit(['payment_status' => 'paid'])->assertOk();
        $edit(['shipping_cost' => 100])->assertOk();
        $this->assertSame([860.0, 40.0], [$o->fresh()->amountPaid(), $o->fresh()->amountDue()]);

        $cod = $this->order();
        $this->putJson(route('admin.ecommerce-orders.update', $cod), ['status' => 'delivered', 'notify_customer' => 0])->assertOk();
        $this->assertSame('paid', $cod->fresh()->payment_status);
    }

    public function test_dashboard_dates_and_odd_addresses(): void
    {
        $this->actingAs($this->admin());
        $this->get('/admin/dashboard?date_from=abc&date_to=2026-13-40')->assertOk()->assertSee('তারিখ ঠিক নয়');
        foreach (['/admin/dashboard?date_from[]=1&period[]=x', '/admin/users?search[]=1&page=99999999999999999999', '/admin/customers?search[]=1&district[]=x', '/admin/payments?method[]=x&search[]=1',
            '/admin/ecommerce-orders?status[]=x&search[]=y', '/admin/purchases/ledger?publisher_id[]=1&date_from=abc', '/admin/orders?search[]=x&status[]=1'] as $url) {
            $this->assertLessThan(500, $this->get($url)->status(), $url);
        }

        $svc = app(\App\Services\AdminDashboardService::class);
        $this->order(['total_amount' => 500]);
        $this->order(['total_amount' => 900, 'status' => 'cancelled']);
        $s = $svc->filteredStats(now()->toDateString(), now()->subDays(3)->toDateString());
        $this->assertSame([1, 500.0], [$s['filtered_orders'], $s['filtered_revenue']]);
        $this->assertCount(50, $svc->salesSeries('daily', now()->subDays(49)->toDateString(), null)['labels']);
    }

    public function test_an_old_purchase_memo_does_not_bring_sold_copies_back(): void
    {
        $this->actingAs($this->admin());
        $b = $this->book(['stock_quantity' => 0]);
        $form = fn (float $qty, array $x = []) => $x + ['purchase_no' => 'MEMO-1', 'payment_type' => 'credit', 'purchase_category' => 'books', 'publisher_name' => 'প্রকাশনী ক', 'purchase_date' => now()->toDateString(), 'discount_amount' => 0, 'paid_amount' => 0,
            'items' => [['book_id' => $b->id, 'title' => $b->title, 'quantity' => $qty, 'mrp_price' => 200, 'cost_price' => 100, 'unit_sale_price' => 180]]];
        $this->post(route('admin.purchases.store'), $form(10))->assertSessionHasNoErrors();
        $p = PublisherPurchase::latest('id')->firstOrFail();
        $this->assertSame(10, (int) $b->fresh()->stock_quantity);
        Book::whereKey($b->id)->update(['stock_quantity' => 2, 'price' => 350]);

        $again = ['publisher_id' => $p->publisher_id, 'publisher_name' => null];
        $this->put(route('admin.purchases.update', $p), $form(10, $again))->assertSessionHasNoErrors();
        $this->assertSame([2, 350.0], [(int) $b->fresh()->stock_quantity, (float) $b->fresh()->price]);
        $this->put(route('admin.purchases.update', $p), $form(13, $again))->assertSessionHasNoErrors();
        $this->assertSame(5, (int) $b->fresh()->stock_quantity);
        $this->put(route('admin.purchases.update', $p), $form(0, $again))->assertSessionHasErrors('items');
        $this->put(route('admin.purchases.update', $p), $form(1, $again + ['discount_amount' => 5000]))->assertSessionHasErrors('discount_amount');
    }

    public function test_the_counter_counts_its_drawer_and_offline_bills(): void
    {
        $this->actingAs($this->admin());
        $b = $this->book(['stock_quantity' => 2]);
        $bill = ['receipt_no' => 'POS-OFF-1', 'items' => [['id' => $b->id, 'title' => 'x', 'price' => 200, 'qty' => 5]], 'total' => 5, 'payment_method' => 'cash', 'timestamp' => now()->subDays(2)->toIso8601String()];
        $this->postJson(route('admin.pos.offline-sync'), ['sales' => [$bill]])->assertStatus(422);
        $this->assertSame(0, PosSale::count());

        $this->postJson(route('admin.pos.register.open'), ['name' => 'ক', 'opening_cash' => 0])->assertOk();
        $this->postJson(route('admin.pos.register.open'), ['name' => 'খ', 'opening_cash' => 0])->assertStatus(422);
        $this->assertSame(1, PosRegister::count());

        $this->postJson(route('admin.pos.offline-sync'), ['sales' => [$bill]])->assertOk();
        $sale = PosSale::firstOrFail();
        $this->assertSame([1000.0, now()->subDays(2)->toDateString(), 0], [(float) $sale->total, $sale->created_at->toDateString(), (int) $b->fresh()->stock_quantity]);
        $this->postJson(route('admin.pos.void', $sale->id))->assertOk();
        $this->assertSame(2, (int) $b->fresh()->stock_quantity);      // only the two that were really taken
    }
}
