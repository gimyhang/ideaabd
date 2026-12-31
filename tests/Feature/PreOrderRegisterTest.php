<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\IdeaInvoice;
use App\Models\Order;
use App\Models\User;
use App\Support\PreOrders;
use App\Support\TwinSales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Pre-orders can be found, their money is told apart, and any sale prints on clean paper without being written twice. */
class PreOrderRegisterTest extends TestCase
{
    use RefreshDatabase;

    private ?User $boss = null;

    private function admin(): User
    {
        return $this->boss ??= $this->user('admin', 1);
    }

    private function user(string $role, int $n): User
    {
        return User::create(['name' => "User $n", 'email' => "po$n@example.test", 'phone' => '0170000010' . $n, 'password' => Hash::make('Zx9#Tq!mW4$vLr7'),
            'role' => $role, 'reg_type' => $role, 'reg_status' => User::STATUS_APPROVED, 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function invoice(array $over = []): IdeaInvoice
    {
        $this->actingAs($this->admin())->post(route('admin.accounting.invoices.store'), array_merge([
            'type' => 'invoice', 'sales_category' => 'books', 'invoice_no' => IdeaInvoice::nextNumber($over['type'] ?? 'invoice', 'books'),
            'customer_name' => 'রহিমা খাতুন', 'customer_phone' => '01711111111', 'invoice_date' => now()->toDateString(), 'payment_method' => 'cash', 'paid_amount' => 100,
            'items' => [['title' => 'নতুন ভোরের গল্প', 'item_type' => 'Book (Paperback)', 'quantity' => 2, 'regular_price' => 300, 'price' => 300]],
        ], $over))->assertSessionHasNoErrors();

        return IdeaInvoice::latest('id')->firstOrFail();
    }

    private function order(array $over = []): Order
    {
        return Order::create(array_merge(['order_number' => 'ORD-PO-' . (Order::count() + 1), 'customer_name' => 'করিম', 'customer_phone' => '01822222222', 'customer_address' => 'ঢাকা',
            'quantity' => 1, 'unit_price' => 500, 'shipping_cost' => 0, 'total_amount' => 500, 'status' => 'pending', 'payment_method' => 'cod', 'payment_status' => 'pending',
            'items' => [['type' => 'product', 'id' => 0, 'title' => 'ইলিশ মাছ', 'price' => 500, 'qty' => 1, 'arrives' => '৫ জানুয়ারি']]], $over));
    }

    public function test_a_new_order_of_goods_to_come_is_marked_and_a_plain_one_is_not(): void
    {
        $this->assertTrue($this->order()->fresh()->is_preorder);
        $this->assertNull($this->order(['items' => [['type' => 'product', 'id' => 0, 'title' => 'চাল', 'price' => 500, 'qty' => 1]]])->fresh()->is_preorder);
    }

    public function test_money_is_told_apart_before_and_after_delivery(): void
    {
        $inv = $this->invoice(['is_preorder' => 1, 'expected_on' => now()->subDays(3)->toDateString()]);
        $money = PreOrders::money();
        $this->assertSame([1, 1, 100.0, 500.0, 0.0], [$money['open'], $money['late'], $money['held'], $money['collect'], $money['owed']]);

        $this->get(route('admin.accounting.pre-orders.index'))->assertOk()->assertSee('রহিমা খাতুন')->assertSee('৩ দিন');
        $this->get(route('admin.accounting.pre-orders.index', ['q' => 'ভোরের']))->assertOk()->assertSee('রহিমা খাতুন');
        $this->get(route('admin.accounting.pre-orders.index', ['q' => '০১৭১১১']))->assertOk()->assertSee('রহিমা খাতুন');
        $this->get(route('admin.accounting.pre-orders.index', ['q' => 'নেই এমন']))->assertOk()->assertDontSee('রহিমা খাতুন');

        $this->post(route('admin.accounting.pre-orders.deliver', "invoice-{$inv->id}"), ['delivered_on' => now()->toDateString()])->assertSessionHas('success');
        $money = PreOrders::money();
        $this->assertSame([0, 0.0, 500.0], [$money['open'], $money['held'], $money['owed']]);
        $this->assertEquals(500, (float) $inv->fresh()->due_amount);

        $this->post(route('admin.accounting.pre-orders.deliver', "invoice-{$inv->id}"), ['undo' => 1])->assertSessionHas('success');
        $this->assertSame(1, PreOrders::money()['open']);
        $this->post(route('admin.accounting.pre-orders.deliver', "invoice-{$inv->id}"), ['delivered_on' => now()->addDays(2)->toDateString()])->assertSessionHasErrors('delivered_on');
    }

    public function test_an_order_and_its_bill_are_one_pre_order(): void
    {
        $order = $this->order();
        $inv = $this->invoice(['reference_no' => $order->order_number, 'is_preorder' => 1]);
        $this->assertSame(["order-{$order->id}"], PreOrders::rows()->pluck('key')->all());
        $this->assertTrue(PreOrders::find("invoice-{$inv->id}")->is($order));
        $this->get(route('admin.accounting.invoices.show', $inv->id))->assertOk()->assertSee('বিল ও চালান ছাপুন');
    }

    public function test_an_order_is_delivered_from_the_register(): void
    {
        $order = $this->order(['status' => 'shipped', 'payment_status' => 'paid', 'paid_amount' => 500]);
        $this->actingAs($this->admin())->post(route('admin.accounting.pre-orders.deliver', "order-{$order->id}"))->assertRedirect();
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->delivered_on);
    }

    public function test_old_sales_are_suggested_and_the_answer_is_kept(): void
    {
        $a = $this->invoice(['notes' => 'বইমেলার প্রি-অর্ডার']);
        $b = $this->invoice(['notes' => 'pre-order', 'customer_name' => 'সালাম', 'customer_phone' => '01733333333']);
        $this->assertCount(2, PreOrders::suggestions());
        $this->get(route('admin.accounting.pre-orders.index'))->assertOk()->assertSee('২টি বিক্রি প্রি-অর্ডার মনে হচ্ছে');
        $this->post(route('admin.accounting.pre-orders.mark'), ['keys' => ["invoice-{$a->id}"], 'answer' => 'yes', 'expected_on' => '2027-01-05'])->assertSessionHas('success');
        $this->post(route('admin.accounting.pre-orders.mark'), ['keys' => ["invoice-{$b->id}"], 'answer' => 'no'])->assertSessionHas('success');
        $this->assertCount(0, PreOrders::suggestions());
        $this->assertSame('2027-01-05', PreOrders::rows()->sole()->expected);
        $this->post(route('admin.accounting.pre-orders.mark'), ['keys' => ['user-1'], 'answer' => 'yes'])->assertSessionHasErrors();
    }

    public function test_paper_prints_every_kind_with_copies_and_saves_nothing(): void
    {
        $inv = $this->invoice(['is_preorder' => 1, 'expected_on' => '2027-01-05']);
        $order = $this->order();
        $bill = Bill::create(['seller_id' => $this->user('seller', 2)->id, 'bill_no' => 'B-1', 'type' => 'invoice', 'customer_name' => 'জামাল', 'bill_date' => now()->toDateString(),
            'items' => [['title' => 'সেলার বই', 'qty' => 2, 'price' => 100, 'line_total' => 200]], 'subtotal' => 200, 'total' => 200, 'paid_amount' => 50, 'due_amount' => 150]);
        $before = [IdeaInvoice::count(), Bill::count(), Order::count()];
        $this->actingAs($this->admin());
        $see = fn (array $with) => $this->get(route('admin.accounting.paper', $with))->assertOk();

        $see(['source' => 'invoice', 'id' => $inv->id])->assertSee('Original')->assertSee('Duplicate')->assertDontSee('Triplicate')->assertSee('Delivery by 05 Jan 2027')->assertSee('Advance paid')->assertSee('500.00');
        $see(['source' => 'invoice', 'id' => $inv->id, 'doc' => 'challan', 'copies' => 3])->assertSee('Triplicate')->assertDontSee('600.00')->assertDontSee('Collect on delivery');
        $see(['source' => 'invoice', 'id' => $inv->id, 'doc' => 'challan', 'collect' => 1])->assertSee('Collect on delivery: Tk 500.00');
        $see(['source' => 'invoice', 'id' => $inv->id, 'doc' => 'set', 'half' => 1])->assertSee('Delivery Challan')->assertSee('is-half');
        $see(['source' => 'order', 'id' => $order->id])->assertSee('ইলিশ মাছ');
        $see(['source' => 'bill', 'id' => $bill->id, 'doc' => 'bill'])->assertSee('সেলার বই')->assertSee('150.00');
        $this->get(route('admin.ecommerce-orders.paper', $order->id))->assertOk();
        $this->assertSame($before, [IdeaInvoice::count(), Bill::count(), Order::count()]);
    }

    public function test_list_search_finds_book_titles_and_shows_the_mark(): void
    {
        $this->invoice(['is_preorder' => 1]);
        $this->order();
        $this->get(route('admin.accounting.index', ['search' => 'ভোরের']))->assertOk()->assertSee('রহিমা খাতুন')->assertDontSee('করিম')->assertSee('অগ্রিম, যার বই এখনও দেওয়া হয়নি');
        $this->get(route('admin.accounting.index', ['search' => 'ইলিশ']))->assertOk()->assertSee('করিম')->assertDontSee('রহিমা খাতুন');
    }

    public function test_twins_are_pointed_out(): void
    {
        $this->invoice();
        $this->invoice();
        $twin = TwinSales::find()->sole();
        $this->assertSame(600.0, $twin['amount']);
        $this->get(route('admin.accounting.pre-orders.index'))->assertOk()->assertSee('হিসাবে দুবার ধরা মনে হচ্ছে');
    }

    public function test_export_and_doors(): void
    {
        $this->invoice(['is_preorder' => 1, 'customer_name' => '=1+1']);
        $csv = $this->get(route('admin.accounting.pre-orders.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv);
        $this->actingAs($this->user('buyer', 3));
        $key = 'invoice-' . IdeaInvoice::first()->id;
        foreach ([$this->get(route('admin.accounting.pre-orders.index')), $this->get(route('admin.accounting.paper', ['source' => 'invoice', 'id' => 1])), $this->post(route('admin.accounting.pre-orders.deliver', $key))] as $r) {
            $this->assertContains($r->status(), [302, 403]);
        }
        $this->assertNull(IdeaInvoice::first()->delivered_on);
    }
}
