<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Support\OrderPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A buyer who paid by bKash/Nagad after ordering reports the TrxID on the tracking page; an admin confirms it. */
class OrderPaymentReportTest extends TestCase
{
    use RefreshDatabase;

    private function order(array $over = []): Order
    {
        static $n = 0;
        $n++;

        return Order::create(array_merge([
            'order_number' => "IDP-T-{$n}",
            'customer_name' => "Buyer {$n}", 'customer_phone' => '01711000009', 'customer_address' => 'Rangpur', 'district' => 'outside',
            'quantity' => 1, 'unit_price' => 700, 'shipping_cost' => 80, 'total_amount' => 780,
            'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => 'pending',
        ], $over));
    }

    private function report(Order $order, array $over = [])
    {
        return $this->post(route('order.track.payment'), array_merge([
            'order_number' => $order->order_number, 'phone' => '+88 01711-000009',
            'method' => 'bkash', 'transaction_id' => 'bk7q2xa9', 'payment_phone' => '০১৮১২৩৪৫৬৭৮', 'amount' => 780,
        ], $over));
    }

    public function test_the_tracking_page_offers_the_form_with_the_shop_numbers(): void
    {
        $order = $this->order();
        $this->post(route('order.track.lookup'), ['order_number' => $order->order_number, 'phone' => '01711000009'])
            ->assertOk()
            ->assertSee('পেমেন্ট জানান')
            ->assertSee(route('order.track.payment'), false)
            ->assertSee('01558712810')
            ->assertSee('id="payTrx"', false);
    }

    public function test_a_report_waits_for_the_admin_and_does_not_mark_the_order_paid(): void
    {
        $order = $this->order();

        $this->report($order)->assertOk()->assertSee('পেমেন্টের তথ্য পেয়েছি');

        $order->refresh();
        $this->assertSame('bkash', $order->payment_method);
        $this->assertSame('BK7Q2XA9', $order->transaction_id);
        $this->assertSame('01812345678', $order->payment_phone);
        $this->assertSame('pending', $order->payment_status);
        $this->assertEquals(0, $order->amountPaid());
        $this->assertSame('verify', OrderPayment::state($order));
        $this->assertStringContainsString('গ্রাহক পেমেন্ট জানিয়েছেন: বিকাশ BK7Q2XA9, ৳780', (string) $order->admin_notes);
    }

    public function test_the_phone_must_match_the_order(): void
    {
        $order = $this->order();
        $this->report($order, ['phone' => '01999999999'])->assertSessionHasErrors('order_number');
        $this->assertNull($order->refresh()->transaction_id);
    }

    public function test_mistakes_are_shown_on_the_order_page_not_the_empty_search(): void
    {
        $order = $this->order();
        $this->report($order, ['transaction_id' => 'ab-1', 'payment_phone' => '123'])
            ->assertStatus(422)
            ->assertSee($order->order_number)
            ->assertSee('ট্রানজেকশন আইডি');
        $this->assertNull($order->refresh()->transaction_id);
    }

    public function test_a_trxid_used_on_another_order_is_refused(): void
    {
        $this->order(['payment_method' => 'bkash', 'transaction_id' => 'BK7Q2XA9']);
        $order = $this->order();

        $this->report($order)->assertStatus(422)->assertSee('অন্য অর্ডারে ব্যবহার হয়েছে');
        $this->assertNull($order->refresh()->transaction_id);
    }

    public function test_no_form_once_money_is_recorded_or_the_order_is_closed(): void
    {
        $paid = $this->order(['payment_status' => 'paid']);
        $this->post(route('order.track.lookup'), ['order_number' => $paid->order_number, 'phone' => '01711000009'])
            ->assertOk()->assertSee('পরিশোধিত')->assertDontSee(route('order.track.payment'), false);
        $this->report($paid)->assertStatus(422);

        $cancelled = $this->order(['status' => 'cancelled']);
        $this->report($cancelled)->assertStatus(422);
        $this->assertNull($cancelled->refresh()->transaction_id);
    }
}
