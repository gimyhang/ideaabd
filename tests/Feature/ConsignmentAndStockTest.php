<?php

namespace Tests\Feature;

use App\Models\Consignment;
use App\Models\IdeaInvoice;
use App\Models\PosRegister;
use App\Models\PosSale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Book\Models\Book;
use Tests\TestCase;

/** Consignment, the book-fair (stall) report, and books on a bill / challan leaving stock. */
class ConsignmentAndStockTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create([
            'name' => 'Stock Admin', 'email' => 'stock-admin@example.test', 'phone' => '01710000066',
            'password' => Hash::make('test-password'), 'role' => 'admin', 'reg_type' => 'admin', 'reg_status' => 'approved', 'is_active' => true,
        ]));
    }

    private function book(string $title, int $stock, float $price = 300): Book
    {
        $this->n++;

        return Book::forceCreate(['title' => $title, 'slug' => 'cs-' . $this->n, 'price' => $price, 'is_active' => true, 'stock_quantity' => $stock]);
    }

    public function test_consignment_sends_bills_what_sold_and_takes_back_the_rest(): void
    {
        $a = $this->book('নদীর গল্প', 50, 400);
        $b = $this->book('পাহাড়ের গল্প', 3, 200);

        $this->get(route('admin.consignments.create'))->assertOk();
        $this->post(route('admin.consignments.store'), [
            'party_name' => 'বাতিঘর', 'party_phone' => '01800000001', 'sent_date' => now()->toDateString(), 'commission_percent' => 25,
            'items' => [
                ['book_id' => $a->id, 'title' => $a->title, 'unit_price' => 400, 'qty' => 10],
                ['book_id' => $b->id, 'title' => $b->title, 'unit_price' => 200, 'qty' => 5],     // more than in stock: stock stops at 0
                ['book_id' => $a->id, 'title' => $a->title, 'unit_price' => 400, 'qty' => 2],     // same book again: one line
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $c = Consignment::with('items')->firstOrFail();
        $this->assertCount(2, $c->items);
        $this->assertSame(12, $c->items->firstWhere('book_id', $a->id)->qty_sent);
        $this->assertSame(38, $a->fresh()->stock_quantity);
        $this->assertSame(0, $b->fresh()->stock_quantity);
        $this->get(route('admin.consignments.index'))->assertOk()->assertSee('বাতিঘর')->assertSee('১৭ কপি');
        $this->get(route('admin.consignments.show', $c))->assertOk()->assertSee('বিক্রির হিসাব');

        $ia = $c->items->firstWhere('book_id', $a->id);
        $ib = $c->items->firstWhere('book_id', $b->id);

        // more than the shop holds is refused
        $this->post(route('admin.consignments.sold', $c), ['date' => now()->toDateString(), 'qty' => [$ia->id => 13]])->assertSessionHasErrors('qty');

        // 4 sold at 400 less 25% = 300 each; 500 paid now
        $this->post(route('admin.consignments.sold', $c), ['date' => now()->toDateString(), 'qty' => [$ia->id => 4], 'paid' => 500, 'method' => 'cash'])->assertSessionHasNoErrors();
        $inv = IdeaInvoice::where('reference_no', $c->consignment_no)->firstOrFail();
        $this->assertEquals(1200, (float) $inv->grand_total);
        $this->assertEquals(700, (float) $inv->due_amount);
        $this->assertSame('বাতিঘর', $inv->customer_name);
        $this->assertSame(38, $a->fresh()->stock_quantity, 'a sale does not touch our stock again');

        // the rest comes back
        $this->post(route('admin.consignments.returned', $c), ['date' => now()->toDateString(), 'qty' => [$ia->id => 8, $ib->id => 5]])->assertSessionHasNoErrors();
        $this->assertSame(46, $a->fresh()->stock_quantity);
        $this->assertSame(5, $b->fresh()->stock_quantity);
        $this->assertSame('closed', $c->fresh()->status, 'nothing left with the shop');
        $this->assertCount(3, $c->fresh()->events);

        // the bill is in the customer ledger
        $this->get(route('admin.accounting.customer-ledger.index', ['search' => 'বাতিঘর']))->assertOk()->assertSee('বাতিঘর');
    }

    public function test_books_on_a_tracked_challan_leave_stock_and_come_back_on_edit_and_delete(): void
    {
        $a = $this->book('আলো', 20);
        $b = $this->book('ছায়া', 10);
        $base = [
            'type' => 'challan', 'sales_category' => 'books', 'invoice_no' => 'CHL-STK-1', 'customer_name' => 'Wholesaler',
            'invoice_date' => now()->toDateString(), 'payment_method' => 'Cash',
        ];
        $line = fn (Book $bk, int $q) => ['title' => $bk->title, 'item_type' => 'Book (Paperback)', 'book_id' => $bk->id, 'quantity' => $q, 'regular_price' => 300, 'price' => 300];

        $this->post(route('admin.accounting.invoices.store'), $base + ['deduct_stock' => 1, 'items' => [$line($a, 5), $line($b, 2)]])->assertSessionHasNoErrors();
        $inv = IdeaInvoice::where('invoice_no', 'CHL-STK-1')->firstOrFail();
        $this->assertSame([15, 8], [$a->fresh()->stock_quantity, $b->fresh()->stock_quantity]);

        // edit: 5 → 7 of one, the other removed
        $this->put(route('admin.accounting.invoices.update', $inv), $base + ['deduct_stock' => 1, 'items' => [$line($a, 7)]])->assertSessionHasNoErrors();
        $this->assertSame([13, 10], [$a->fresh()->stock_quantity, $b->fresh()->stock_quantity]);

        // switch off: everything back
        $this->put(route('admin.accounting.invoices.update', $inv), $base + ['deduct_stock' => 0, 'items' => [$line($a, 7)]])->assertSessionHasNoErrors();
        $this->assertSame(20, $a->fresh()->stock_quantity);

        // on again, then delete
        $this->put(route('admin.accounting.invoices.update', $inv), $base + ['deduct_stock' => 1, 'items' => [$line($a, 7)]]);
        $this->assertSame(13, $a->fresh()->stock_quantity);
        $this->delete(route('admin.accounting.invoices.destroy', $inv));
        $this->assertSame(20, $a->fresh()->stock_quantity);

        // without the switch (old forms, API) nothing moves; a quotation never moves stock
        $this->post(route('admin.accounting.invoices.store'), array_merge($base, ['invoice_no' => 'CHL-STK-2', 'items' => [$line($a, 3)]]));
        $this->post(route('admin.accounting.invoices.store'), array_merge($base, ['invoice_no' => 'QUO-STK-3', 'type' => 'quotation', 'deduct_stock' => 1, 'valid_until' => now()->addWeek()->toDateString(), 'subject' => 'Book supply', 'items' => [$line($a, 3)]]))->assertSessionHasNoErrors();
        $this->assertSame(20, $a->fresh()->stock_quantity);

        // ... until the quotation becomes a challan
        $q = IdeaInvoice::where('invoice_no', 'QUO-STK-3')->firstOrFail();
        $this->post(route('admin.accounting.invoices.convert', $q), ['target_type' => 'challan']);
        $this->assertSame(17, $a->fresh()->stock_quantity);
    }

    public function test_stall_report_adds_up_every_day_of_a_fair(): void
    {
        $this->travelTo('2026-12-15 12:00:00');   // the report without dates is of this month: on the 1st "yesterday" is not in it
        $book = $this->book('মেলার বই', 100);
        foreach ([2, 1] as $daysAgo) {
            $r = PosRegister::create(['name' => 'বইমেলা ২০২৭ — স্টল ২৪১', 'opening_cash' => 0, 'current_cash' => 0, 'status' => 'closed']);
            $r->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
            $s = PosSale::create(['register_id' => $r->id, 'receipt_no' => 'R-' . $daysAgo, 'subtotal' => 600, 'discount' => 60, 'total' => 540, 'paid_cash' => 540, 'paid_online' => 0, 'payment_method' => 'cash', 'status' => 'completed',
                'items_json' => [['id' => $book->id, 'title' => $book->title, 'price' => 300, 'quantity' => 2, 'total' => 600]]]);
            $s->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
        }
        $other = PosRegister::create(['name' => 'শোরুম', 'opening_cash' => 0, 'current_cash' => 0, 'status' => 'open']);
        PosSale::create(['register_id' => $other->id, 'receipt_no' => 'R-x', 'subtotal' => 100, 'discount' => 0, 'total' => 100, 'paid_cash' => 100, 'payment_method' => 'cash', 'status' => 'completed', 'items_json' => []]);

        $this->get(route('admin.pos.stall-report', ['stall' => 'বইমেলা ২০২৭ — স্টল ২৪১']))
            ->assertOk()->assertSee('৳১,০৮০')->assertSee('৪ কপি')->assertSee('মেলার বই')->assertSee('২ দিন');
        $this->get(route('admin.pos.stall-report'))->assertOk()->assertSee('৳১,১৮০');
    }
}
