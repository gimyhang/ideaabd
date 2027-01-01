<?php

namespace Tests\Feature;

use App\Models\IdeaInvoice;
use App\Models\PriceTier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Book\Models\Book;
use Modules\Inventory\Models\Inventory;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Services\InventoryService;
use Tests\TestCase;

/** Wholesale price tiers, low-stock alerts, and a book-fair stall that sells from its own shelf. */
class StockToolsTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create([
            'name' => 'Tools Admin', 'email' => 'tools@example.test', 'phone' => '01710000077',
            'password' => Hash::make('test-password'), 'role' => 'admin', 'reg_type' => 'admin', 'reg_status' => 'approved', 'is_active' => true,
        ]));
    }

    private function book(string $title, int $stock, float $price = 300): Book
    {
        $this->n++;

        return Book::forceCreate(['title' => $title, 'slug' => 'st-' . $this->n, 'price' => $price, 'is_active' => true, 'stock_quantity' => $stock]);
    }

    private function sold(Book $b, int $qty, int $daysAgo = 3): void
    {
        DB::table('inventory_movement_logs')->insert([
            'book_id' => $b->id, 'location_id' => app(InventoryService::class)->ensureCentralWarehouse()->id, 'type' => 'sale_out',
            'quantity_change' => -$qty, 'quantity_before' => 0, 'quantity_after' => 0, 'created_at' => now()->subDays($daysAgo), 'updated_at' => now(),
        ]);
    }

    public function test_price_tiers_are_managed_and_a_bill_remembers_its_tier(): void
    {
        $this->assertSame(3, PriceTier::count(), 'three starting tiers');
        $this->get(route('admin.price-tiers.index'))->assertOk()->assertSee('পাইকারি (হোলসেল)')->assertSee('৳২১০.০০');   // 300 less 30%

        $this->post(route('admin.price-tiers.store'), ['name' => 'স্কুল', 'discount_percent' => 20, 'min_qty' => 50, 'is_active' => 1])->assertSessionHasNoErrors();
        $school = PriceTier::where('name', 'স্কুল')->firstOrFail();
        $this->assertSame(240.0, $school->priceFor(300));
        $this->put(route('admin.price-tiers.update', $school), ['name' => 'স্কুল', 'discount_percent' => 22.5, 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($school->fresh()->is_active);
        $this->post(route('admin.price-tiers.store'), ['name' => '', 'discount_percent' => 120])->assertSessionHasErrors(['name', 'discount_percent']);

        // the bill form offers the active tiers only
        $this->get(route('admin.accounting.invoices.create', ['type' => 'invoice']))->assertOk()
            ->assertSee('id="priceTier"', false)->assertSee('পাইকারি (হোলসেল)')->assertDontSee('স্কুল —');

        $tier = PriceTier::where('name', 'পাইকারি (হোলসেল)')->firstOrFail();
        $base = ['type' => 'invoice', 'sales_category' => 'books', 'customer_name' => 'Wholesaler', 'invoice_date' => now()->toDateString(), 'payment_method' => 'Cash', 'deduct_stock' => 0,
            'items' => [['title' => 'বই', 'item_type' => 'Book (Paperback)', 'quantity' => 20, 'regular_price' => 300, 'price' => 210]]];
        $this->post(route('admin.accounting.invoices.store'), $base + ['invoice_no' => 'T-1', 'price_tier_id' => $tier->id])->assertSessionHasNoErrors();
        $this->post(route('admin.accounting.invoices.store'), $base + ['invoice_no' => 'T-2', 'price_tier_id' => 99999])->assertSessionHasNoErrors();
        $this->assertSame($tier->id, IdeaInvoice::where('invoice_no', 'T-1')->value('price_tier_id'));
        $this->assertNull(IdeaInvoice::where('invoice_no', 'T-2')->value('price_tier_id'), 'an unknown tier is not stored');

        $inv = IdeaInvoice::where('invoice_no', 'T-1')->first();
        $this->get(route('admin.accounting.invoices.edit', $inv))->assertOk()->assertSee('value="' . $tier->id . '" data-pct="30" data-min="20" selected', false);
        $this->get(route('admin.price-tiers.index'))->assertSee('১ বিল');

        // deleting a tier leaves the bill and its prices alone
        $this->delete(route('admin.price-tiers.destroy', $tier))->assertSessionHasNoErrors();
        $this->assertNull($inv->fresh()->price_tier_id);
        $this->assertEquals(4200, (float) $inv->fresh()->grand_total);
    }

    public function test_stock_alerts_flag_low_fast_selling_and_sold_out_books(): void
    {
        $low = $this->book('কম স্টক', 3);                   // under the default level of 5
        $fast = $this->book('দ্রুত বিক্রি', 40);              // 120 sold in 30 days → 4 a day → 10 days left
        $this->sold($fast, 120);
        $gone = $this->book('শেষ হয়ে গেছে', 0);              // sold recently, none left
        $this->sold($gone, 7, 40);
        $dead = $this->book('পুরনো বই', 0);                  // never sells: not an alert
        $fine = $this->book('যথেষ্ট আছে', 200);
        $this->sold($fine, 30);                               // 1 a day → 200 days

        $this->get(route('admin.stock-alerts.index'))->assertOk()
            ->assertSee('কম স্টক')->assertSee('দ্রুত বিক্রি')->assertSee('~10 দিনে')->assertSee('শেষ হয়ে গেছে')
            ->assertDontSee('পুরনো বই')->assertDontSee('যথেষ্ট আছে');
        $this->assertSame(3, \App\Support\StockAlerts::list()->count());
        $this->assertSame(['শেষ হয়ে গেছে', 'দ্রুত বিক্রি', 'কম স্টক'], \App\Support\StockAlerts::list()->pluck('book.title')->all(), 'sold out first, then soonest gone');
        $fastRow = \App\Support\StockAlerts::list()->firstWhere('book.id', $fast->id);
        $this->assertSame(200, $fastRow['order'], 'two months at 4 a day = 240, minus 40 in hand');

        // its own level for one book; the shop's rules for the rest
        $this->put(route('admin.stock-alerts.level', $fine->id), ['reorder_level' => 250])->assertSessionHasNoErrors();
        $this->assertSame(250, $fine->fresh()->reorder_level);
        $this->post(route('admin.stock-alerts.settings'), ['level' => 2, 'cover_days' => 5])->assertSessionHasNoErrors();
        $titles = \App\Support\StockAlerts::list()->pluck('book.title')->all();
        $this->assertContains('যথেষ্ট আছে', $titles);
        $this->assertNotContains('কম স্টক', $titles, '3 copies is fine once the level is 2');
        $this->assertNotContains('দ্রুত বিক্রি', $titles, '10 days left is fine once the cover is 5 days');

        $this->get(route('admin.stock-alerts.index', ['state' => 'out']))->assertOk()->assertSee('শেষ হয়ে গেছে')->assertDontSee('যথেষ্ট আছে</a>', false);
        \App\Support\StockAlerts::forget();
        $this->get(route('admin.books'))->assertOk()->assertSee('স্টক সতর্কতা');
    }

    public function test_a_stall_register_sells_from_the_stall_shelf_and_sends_the_rest_home(): void
    {
        $svc = app(InventoryService::class);
        $central = $svc->ensureCentralWarehouse();
        $stall = Location::create(['name' => 'বইমেলা স্টল ২৪১', 'code' => 'BM241', 'type' => 'showroom', 'is_central' => false, 'is_active' => true]);
        $book = $this->book('মেলার বই', 50);
        foreach ([1] as $n) {
            \Illuminate\Support\Facades\DB::table('publishers')->insertOrIgnore(['id' => 70 + $n, 'name' => 'প্রকাশনী ' . $n, 'slug' => 'pub-' . $n]);
        }
        $book->forceFill(['publisher_id' => 71])->save();   // Idea's own books need no sending (FairStallTest)
        Inventory::create(['book_id' => $book->id, 'location_id' => $central->id, 'quantity' => 40, 'min_alert_quantity' => 5]);
        Inventory::create(['book_id' => $book->id, 'location_id' => $stall->id, 'quantity' => 10, 'min_alert_quantity' => 0]);
        $at = fn (Location $l) => (int) Inventory::where('book_id', $book->id)->where('location_id', $l->id)->value('quantity');

        $this->get(route('admin.pos.index'))->assertOk()->assertSee('id="psRegPlace"', false)->assertSee('বইমেলা স্টল ২৪১');
        $this->postJson(route('admin.pos.register.open'), ['name' => 'মেলা ২০২৭', 'opening_cash' => 0, 'location_id' => $stall->id])
            ->assertOk()->assertJsonPath('register.stall', 'বইমেলা স্টল ২৪১');

        // the counter shows the stall's copies, not the whole shop's
        $card = collect($this->getJson(route('admin.pos.offline-catalog'))->json('books'))->firstWhere('id', $book->id);
        $this->assertSame(10, $card['stock']);

        $sale = $this->postJson(route('admin.pos.checkout'), ['items' => [['id' => $book->id, 'qty' => 3]], 'payment_method' => 'cash'])->assertOk();
        $this->assertSame(7, $sale->json('stock.' . $book->id));
        $this->assertSame([7, 40, 47], [$at($stall), $at($central), $book->fresh()->stock_quantity]);

        // more than the stall holds: the rest comes out of the warehouse, so the places still add up
        $this->postJson(route('admin.pos.checkout'), ['items' => [['id' => $book->id, 'qty' => 9]], 'payment_method' => 'cash'])->assertOk();
        $this->assertSame([0, 38, 38], [$at($stall), $at($central), $book->fresh()->stock_quantity]);

        // a void puts the copies back on the stall
        $this->postJson(route('admin.pos.void', ['id' => $sale->json('sale.id')]), ['reason' => 'ভুল'])->assertOk();
        $this->assertSame([3, 38, 41], [$at($stall), $at($central), $book->fresh()->stock_quantity]);

        // the report shows the shelf and sends what is left back to the warehouse
        $this->get(route('admin.pos.stall-report', ['stall' => 'মেলা ২০২৭']))->assertOk()->assertSee('স্টলে বাকি বই')->assertSee('সব গুদামে ফেরত');
        $this->post(route('admin.pos.stall-report.return'), ['stall' => 'মেলা ২০২৭'])->assertSessionHas('success');
        $this->assertSame([0, 41, 41], [$at($stall), $at($central), $book->fresh()->stock_quantity]);
        $this->post(route('admin.pos.stall-report.return'), ['stall' => 'মেলা ২০২৭'])->assertSessionHas('error');

        // a register without a stall keeps selling from the shop's whole stock
        $this->postJson(route('admin.pos.register.open'), ['name' => 'মেলা আবার', 'opening_cash' => 0, 'location_id' => $stall->id])->assertStatus(422);   // the fair's drawer is not counted yet
        $this->postJson(route('admin.pos.register.open'), ['name' => 'শোরুম', 'opening_cash' => 0])->assertOk()->assertJsonPath('register.stall', null);
        $this->postJson(route('admin.pos.checkout'), ['items' => [['id' => $book->id, 'qty' => 1]], 'payment_method' => 'cash'])->assertOk();
        $this->assertSame([0, 40, 40], [$at($stall), $at($central), $book->fresh()->stock_quantity]);
    }
}
