<?php

namespace Tests\Feature;

use App\Models\PosRegister;
use App\Models\PosSale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Book\Models\Book;
use Tests\TestCase;

/** The stall POS: priced by the server, live figures without reloads, offline bills synced once. */
class AdminPosTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'POS Admin', 'email' => 'pos-admin@example.test', 'phone' => '01710000077',
            'password' => Hash::make('test-password'), 'role' => 'admin', 'reg_type' => 'admin', 'reg_status' => 'approved', 'is_active' => true,
        ]);
    }

    private function book(string $slug = 'pos-book', array $over = []): Book
    {
        return Book::forceCreate(array_merge(['title' => 'পোস বই ' . $slug, 'slug' => $slug, 'price' => 400, 'discount_price' => 300, 'is_active' => true, 'stock_quantity' => 10, 'isbn' => '978' . crc32($slug)], $over));
    }

    private function register(float $cash = 1000): PosRegister
    {
        return PosRegister::create(['name' => 'বইমেলা স্টল', 'opening_cash' => $cash, 'current_cash' => $cash, 'status' => 'open']);
    }

    public function test_the_page_uses_its_own_files_and_carries_the_catalogue(): void
    {
        $this->book();
        $this->register();
        $html = $this->actingAs($this->admin())->get(route('admin.pos.index'))->assertOk()->getContent();

        foreach (['css/admin-pos.css', 'js/admin-pos.js', 'id="posConfig"', 'pos-book',  'আজ বিক্রি', 'আজকের বিল', 'ক্যাশ', 'বিকাশ'] as $needle) {
            $this->assertStringContainsString($needle, $html, "missing {$needle}");
        }
        $this->assertStringNotContainsString('function handleCheckout', $html);
    }

    public function test_no_register_means_no_sale_and_the_page_offers_to_open_one(): void
    {
        $book = $this->book();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.pos.index'))->assertOk()->assertSee('রেজিস্টার খোলা নেই');
        $this->assertSame(0, PosRegister::count(), 'opening the page must not open a register by itself');

        $this->postJson(route('admin.pos.checkout'), ['items' => [['id' => $book->id, 'qty' => 1]], 'payment_method' => 'cash'])
            ->assertStatus(422)->assertJson(['message' => 'আগে রেজিস্টার খুলুন।']);

        $this->postJson(route('admin.pos.register.open'), ['name' => 'স্টল ১', 'opening_cash' => 500])
            ->assertOk()->assertJsonPath('today.drawer', 500);
    }

    public function test_the_server_prices_the_bill_and_answers_with_live_figures(): void
    {
        $book = $this->book();
        $register = $this->register(1000);

        $res = $this->actingAs($this->admin())->postJson(route('admin.pos.checkout'), [
            // a tampered page price must not matter
            'items' => [['id' => $book->id, 'qty' => 2, 'price' => 1]],
            'discount_percent' => 10,
            'payment_method' => 'cash',
            'tendered_amount' => 600,
            'customer_name' => 'রিনা',
        ])->assertOk()->assertJson(['success' => true]);

        $res->assertJsonPath('sale.total', 540)
            ->assertJsonPath('sale.change', 60)
            ->assertJsonPath('today.bills', 1)
            ->assertJsonPath('today.copies', 2)
            ->assertJsonPath('today.drawer', 1540)
            ->assertJsonPath('stock.' . $book->id, 8);
        $this->assertStringContainsString('রিনা', $res->json('rows'));

        $sale = PosSale::first();
        $this->assertEquals(600, (float) $sale->subtotal);
        $this->assertEquals(60, (float) $sale->discount);
        $this->assertEquals(540, (float) $sale->paid_cash);
        $this->assertSame(8, (int) $book->fresh()->stock_quantity);
        $this->assertEquals(1540, (float) $register->fresh()->current_cash);
    }

    public function test_short_cash_and_too_few_copies_are_refused_without_touching_stock(): void
    {
        $book = $this->book();
        $this->register();
        $this->actingAs($this->admin());

        $this->postJson(route('admin.pos.checkout'), ['items' => [['id' => $book->id, 'qty' => 1]], 'payment_method' => 'cash', 'tendered_amount' => 100])
            ->assertStatus(422)->assertJson(['message' => 'গ্রাহকের দেওয়া টাকা বিলের চেয়ে কম।']);
        $this->postJson(route('admin.pos.checkout'), ['items' => [['id' => $book->id, 'qty' => 11]], 'payment_method' => 'cash'])
            ->assertStatus(422);
        $this->postJson(route('admin.pos.checkout'), ['items' => [['id' => $book->id, 'qty' => 1]], 'payment_method' => 'paypal'])
            ->assertStatus(422);

        $this->assertSame(10, (int) $book->fresh()->stock_quantity);
        $this->assertSame(0, PosSale::count());
    }

    public function test_a_split_bill_divides_cash_and_online(): void
    {
        $book = $this->book();
        $register = $this->register(0);

        $this->actingAs($this->admin())->postJson(route('admin.pos.checkout'), [
            'items' => [['id' => $book->id, 'qty' => 1]], 'payment_method' => 'split', 'paid_cash' => 100, 'trx_id' => 'BK1',
        ])->assertOk();

        $sale = PosSale::first();
        $this->assertEquals(100, (float) $sale->paid_cash);
        $this->assertEquals(200, (float) $sale->paid_online);
        $this->assertEquals(100, (float) $register->fresh()->current_cash);
    }

    public function test_void_puts_copies_back_and_takes_cash_out(): void
    {
        $book = $this->book();
        $register = $this->register(0);
        $this->actingAs($this->admin());
        $id = $this->postJson(route('admin.pos.checkout'), ['items' => [['id' => $book->id, 'qty' => 3]], 'payment_method' => 'cash'])->json('sale.id');

        $this->postJson(route('admin.pos.void', $id), ['reason' => 'ফেরত'])
            ->assertOk()
            ->assertJsonPath('today.bills', 0)
            ->assertJsonPath('today.voided', 1)
            ->assertJsonPath('stock.' . $book->id, 10);
        $this->assertEquals(0, (float) $register->fresh()->current_cash);
        $this->postJson(route('admin.pos.void', $id))->assertStatus(422);
    }

    public function test_an_offline_bill_is_recorded_once_even_if_sent_twice(): void
    {
        $book = $this->book();
        $this->register(0);
        $this->actingAs($this->admin());
        $bill = ['receipt_no' => 'POS-OFF-ABC', 'items' => [['id' => $book->id, 'title' => 'x', 'price' => 300, 'qty' => 2]],
                 'subtotal' => 600, 'discount' => 0, 'total' => 600, 'paid_cash' => 600, 'paid_online' => 0, 'payment_method' => 'cash'];

        $this->postJson(route('admin.pos.offline-sync'), ['sales' => [$bill]])->assertOk()->assertJsonPath('done', ['POS-OFF-ABC']);
        $this->postJson(route('admin.pos.offline-sync'), ['sales' => [$bill]])->assertOk()->assertJsonPath('synced_count', 0)->assertJsonPath('done', ['POS-OFF-ABC']);

        $this->assertSame(1, PosSale::count());
        $this->assertSame(8, (int) $book->fresh()->stock_quantity);
    }

    public function test_closing_the_register_reports_the_difference(): void
    {
        $this->register(1000);
        $this->actingAs($this->admin());

        $this->getJson(route('admin.pos.shift-report'))->assertOk()->assertJsonPath('expected', 1000);
        $this->postJson(route('admin.pos.register.close'), ['closing_cash' => 950])->assertOk()->assertJsonPath('difference', -50);
        $this->assertSame('closed', PosRegister::first()->status);
        $this->getJson(route('admin.pos.today'))->assertOk()->assertJsonPath('today.drawer', null);
    }
}
