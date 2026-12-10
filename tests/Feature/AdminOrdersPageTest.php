<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Support\OrderBill;
use App\Support\OrderPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** The online-order list: clean columns, payment recorded in place (full / part), filters that find what needs checking. */
class AdminOrdersPageTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'Orders Admin', 'email' => 'orders-admin@example.test', 'phone' => '01710000066',
            'password' => Hash::make('test-password'), 'role' => 'admin', 'reg_type' => 'admin', 'reg_status' => 'approved', 'is_active' => true,
        ]);
    }

    private function order(array $over = []): Order
    {
        static $n = 0;
        $n++;

        return Order::create(array_merge([
            'customer_name' => "Buyer {$n}", 'customer_phone' => '0171100000' . $n, 'customer_address' => 'Rangpur', 'district' => 'outside',
            'quantity' => 1, 'unit_price' => 700, 'shipping_cost' => 80, 'total_amount' => 780,
            'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => 'pending',
            'items' => [['type' => 'book', 'id' => 1, 'title' => 'সুন্দরবননামা', 'qty' => 1, 'price' => 700]],
        ], $over));
    }

    public function test_the_list_has_six_plain_columns_and_its_own_files(): void
    {
        $this->order(['payment_method' => 'bkash', 'transaction_id' => 'BK7Q2X', 'payment_phone' => '01812345678']);
        $html = $this->actingAs($this->admin())->get(route('admin.ecommerce-orders'))->assertOk()->getContent();

        foreach (['<th>অর্ডার</th>', '<th>গ্রাহক</th>', '<th>পেমেন্ট</th>', '<th>অবস্থা</th>', 'css/admin-orders.css', 'js/admin-orders.js',
                  'id="paymentModal"', 'যাচাই বাকি', 'BK7Q2X', 'সুন্দরবননামা'] as $needle) {
            $this->assertStringContainsString($needle, $html, "missing {$needle}");
        }
        $this->assertStringNotContainsString('Orders Directory', $html);
        $this->assertStringNotContainsString('calculateEditTotal', $html);
    }

    public function test_a_part_payment_is_recorded_and_the_rest_stays_due(): void
    {
        $order = $this->order(['payment_method' => 'bkash']);

        $res = $this->actingAs($this->admin())->patchJson(route('admin.ecommerce-orders.payment', $order), [
            'method' => 'bkash', 'amount' => 300, 'transaction_id' => 'bk7q2x', 'payment_phone' => '01812345678',
        ])->assertOk()->assertJson(['success' => true]);

        $order->refresh();
        $this->assertSame('partial', $order->payment_status);
        $this->assertSame(300.0, $order->amountPaid());
        $this->assertSame(480.0, $order->amountDue());
        $this->assertSame('BK7Q2X', $order->transaction_id);
        $this->assertStringContainsString('id="order-' . $order->id . '"', $res->json('row'));
        $this->assertStringContainsString('বাকি ৳৪৮০', $res->json('row'));

        // the invoice counts the part payment too
        $bill = OrderBill::for($order);
        $this->assertSame(300.0, $bill['paid']);
        $this->assertSame(480.0, $bill['due']);
    }

    public function test_the_whole_amount_makes_it_paid_and_zero_makes_it_due_again(): void
    {
        $order = $this->order();
        $admin = $this->admin();

        $this->actingAs($admin)->patchJson(route('admin.ecommerce-orders.payment', $order), ['method' => 'cod', 'amount' => 780])->assertOk();
        $this->assertSame('paid', $order->fresh()->payment_status);

        $this->actingAs($admin)->patchJson(route('admin.ecommerce-orders.payment', $order), ['method' => 'cod', 'amount' => 0])->assertOk();
        $this->assertSame('pending', $order->fresh()->payment_status);
        $this->assertSame(780.0, $order->fresh()->amountDue());

        // a method the shop does not take is refused
        $this->actingAs($admin)->patchJson(route('admin.ecommerce-orders.payment', $order), ['method' => 'upay', 'amount' => 10])
            ->assertStatus(422)->assertJsonValidationErrors('method');
    }

    public function test_marking_paid_anywhere_records_the_full_amount(): void
    {
        $order = $this->order();
        $this->actingAs($this->admin())->patchJson(route('admin.ecommerce-orders.status', $order), ['status' => 'delivered', 'notify_customer' => 0])
            ->assertOk()->assertJsonStructure(['row']);

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame(780.0, (float) $order->paid_amount);
        $this->assertSame('paid', OrderPayment::state($order));
    }

    public function test_payment_filters_find_orders_to_check(): void
    {
        $admin = $this->admin();
        $toCheck = $this->order(['payment_method' => 'nagad', 'transaction_id' => 'NG55AA']);
        $cod = $this->order();
        $paid = $this->order(['payment_status' => 'paid']);

        $html = $this->actingAs($admin)->get(route('admin.ecommerce-orders', ['payment' => 'verify']))->assertOk()->getContent();
        $this->assertStringContainsString('id="order-' . $toCheck->id . '"', $html);
        $this->assertStringNotContainsString('id="order-' . $cod->id . '"', $html);

        $html = $this->actingAs($admin)->get(route('admin.ecommerce-orders', ['payment' => 'paid']))->getContent();
        $this->assertStringContainsString('id="order-' . $paid->id . '"', $html);
        $this->assertStringNotContainsString('id="order-' . $cod->id . '"', $html);

        // TrxID is searchable
        $html = $this->actingAs($admin)->get(route('admin.ecommerce-orders', ['search' => 'NG55AA']))->getContent();
        $this->assertStringContainsString('id="order-' . $toCheck->id . '"', $html);
        $this->assertStringNotContainsString('id="order-' . $paid->id . '"', $html);
    }
}
