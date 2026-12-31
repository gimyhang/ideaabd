<?php

namespace Tests\Feature;

use App\Models\AdminDashboardSetting;
use App\Models\IdeaInvoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\CashFigures;
use App\Support\OrderPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Bills made from online orders, dues of one customer, and the kind of goods an order holds. */
class AccountingOrderBillTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create(['name' => 'হিসাব', 'email' => 'acc@example.test', 'phone' => '01710000066', 'password' => Hash::make('Zx9#Tq!mW4$vLr7'),
            'role' => 'admin', 'reg_type' => 'admin', 'reg_status' => 'approved', 'is_active' => true]));
    }

    private function bill(string $name, ?string $phone, float $due, string $type = 'invoice', array $more = []): IdeaInvoice
    {
        static $n = 0;
        $n++;

        return IdeaInvoice::create($more + ['invoice_no' => "T-{$n}", 'type' => $type, 'sales_category' => 'books', 'customer_name' => $name, 'customer_phone' => $phone,
            'invoice_date' => '2026-12-01', 'items' => [['title' => 'বই', 'quantity' => 1, 'price' => $due, 'subtotal' => $due]],
            'subtotal' => $due, 'grand_total' => $due, 'paid_amount' => 0, 'due_amount' => $due, 'payment_status' => 'unpaid']);
    }

    private function order(array $more = []): Order
    {
        return Order::create($more + ['customer_name' => 'রহিম', 'customer_phone' => '01711111111', 'customer_address' => 'ঢাকা', 'quantity' => 1, 'unit_price' => 500,
            'total_amount' => 500, 'payment_method' => 'bkash', 'payment_status' => 'pending', 'status' => 'pending',
            'items' => [['type' => 'book', 'id' => null, 'title' => 'বই', 'qty' => 1, 'price' => 500]]]);
    }

    public function test_dues_of_two_customers_are_never_added_together(): void
    {
        $mine = $this->bill('রহিম', '01711111111', 100);
        $this->bill('রহিম', '+8801711111111', 20);          // the same number typed another way
        $this->bill('রহিম', '01722222222', 1000);           // another person of the same name
        $this->bill('দোকান', '01711111111', 5000);          // another name on the same number
        $due = fn (array $q) => $this->getJson(route('admin.accounting.invoices.customer-due-info', $q))->assertOk()->json('total_due');
        $this->assertEquals(120, $due(['name' => 'রহিম', 'phone' => '01711111111']));
        $this->assertEquals(0, $due(['name' => 'রহিম']));    // two of them: the number has to tell
        $this->assertEquals(5000, $due(['name' => 'দোকান']));
        $this->get(route('admin.accounting.invoices.show', $mine))->assertOk()->assertSee('একাধিক বিলে বাকি')->assertSee('120.00')->assertDontSee('1,120.00')->assertDontSee('5,120.00')
            ->assertSee('আরও')->assertDontSee('has dues across')->assertDontSee('Bill &amp; Invoice', false);
    }

    public function test_the_bill_of_an_order_keeps_every_payment_on_its_own_day(): void
    {
        $this->travelTo('2026-10-05 10:00:00');
        $order = $this->order();
        $order->paymentLine = ['paid_on' => '2026-10-20'];
        OrderPayment::setPaid($order, 200)->save();
        $order->paymentLine = ['paid_on' => '2026-11-15'];
        OrderPayment::setPaid($order, 350)->save();
        $order->paymentLine = ['paid_on' => '2026-11-16'];
        OrderPayment::setPaid($order, 300)->save();          // 50 given back
        $this->travelTo('2026-12-20 10:00:00');
        $before = CashFigures::daily();
        // a quotation with the same number is not the bill
        $this->bill('রহিম', '01711111111', 500, 'quotation', ['reference_no' => $order->order_number]);
        $this->post(route('admin.accounting.invoices.sync-order', $order))->assertSessionHas('success');
        $invoice = IdeaInvoice::where('reference_no', $order->order_number)->where('type', 'invoice')->sole();
        $this->assertSame('2026-10-05', $invoice->invoice_date->toDateString());
        $this->assertSame([['2026-10-20', 200.0], ['2026-11-15', 100.0]],
            $invoice->payments()->reorder()->orderBy('payment_date')->get()->map(fn ($p) => [$p->payment_date->toDateString(), (float) $p->amount])->all());
        $this->assertEquals([300, 200], [$invoice->paid_amount, $invoice->due_amount]);
        // the money of each month is what it was before the bill
        foreach ([['2026-10-01', '2026-10-31'], ['2026-11-01', '2026-11-30'], ['2026-12-01', '2026-12-31']] as [$from, $to]) {
            $this->assertEquals(CashFigures::totals($before, $from, $to)['in'], CashFigures::totals(CashFigures::daily(), $from, $to)['in'], $from);
        }
        $this->post(route('admin.accounting.invoices.sync-order', $order))->assertSessionHas('info');
        $this->assertSame(1, IdeaInvoice::where('type', 'invoice')->count());
    }

    public function test_the_kind_filter_finds_orders_by_what_they_hold(): void
    {
        $pen = Product::forceCreate(['title' => 'কলম', 'slug' => 'pen', 'type' => 'stationery', 'price' => 10]);
        $rice = Product::forceCreate(['title' => 'চাল', 'slug' => 'rice', 'type' => 'grocery', 'price' => 90]);
        $book = $this->order(['customer_name' => 'বইক্রেতা']);
        $line = fn (Product $p) => ['type' => 'product', 'id' => $p->id, 'title' => $p->title, 'qty' => 1, 'price' => $p->price];
        $this->order(['customer_name' => 'কলমক্রেতা', 'items' => [$line($pen)]]);
        $this->order(['customer_name' => 'দুইক্রেতা', 'items' => [$line($pen), $line($rice), ['type' => 'book', 'id' => null, 'title' => 'বই', 'qty' => 1, 'price' => 5]]]);
        foreach (['' => [1, 1, 1], 'books' => [1, 0, 1], 'stationery' => [0, 1, 1], 'other' => [0, 0, 1], 'pvc_banner' => [0, 0, 0]] as $kind => $seen) {
            $page = $this->getJson(route('admin.accounting.index', ['stream' => 'online', 'category' => $kind]))->assertOk();
            foreach (['বইক্রেতা', 'কলমক্রেতা', 'দুইক্রেতা'] as $i => $name) {
                $this->assertSame((bool) $seen[$i], str_contains($page->json('html'), $name), "{$kind}: {$name}");
            }
        }
        $this->get(route('admin.accounting.index', ['category' => 'stationery']))->assertOk()->assertSee('স্টেশনারি');
        $this->assertNotNull($book);
    }

    public function test_the_order_invoice_and_slip_print_the_saved_name_and_phone(): void
    {
        AdminDashboardSetting::updateOrCreate(['key' => 'invoice_settings'], ['value' => ['business_name' => 'নতুন নাম', 'address' => 'নতুন ঠিকানা', 'phone' => '01999888777',
            'email' => 'new@example.test', 'sender_name' => 'পুরোনো নাম', 'invoice_terms' => 'সব পণ্য দেখে নিন']]);
        \App\Support\SiteSetting::clearCache();
        $order = $this->order();
        $this->get(route('admin.ecommerce-orders.invoice', $order))->assertOk()->assertSee('নতুন নাম')->assertSee('নতুন ঠিকানা')->assertSee('01999888777')
            ->assertSee('new@example.test')->assertSee('সব পণ্য দেখে নিন')->assertDontSee('01726976982')->assertDontSee('পুরোনো নাম');
        $this->get(route('admin.ecommerce-orders.slip', $order))->assertOk()->assertSee('নতুন নাম')->assertSee('01999888777')->assertDontSee('01558712870');
    }
}
