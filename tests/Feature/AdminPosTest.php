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
            'items' => [['id' => $book->id, 'qty' => 2]],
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
        $this->postJson(route('admin.pos.settings'), ['sell_without_stock' => false, 'edit_price' => false, 'presets' => '0, 10'])->assertOk();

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
    public function test_idea_books_without_a_publisher_or_stock_are_on_the_counter_and_scan_by_serial(): void
    {
        $this->book('idea-no-pub', ['publisher_id' => null, 'stock_quantity' => 0, 'idea_serial_no' => 'IP042']);
        $this->book('hidden', ['is_active' => false]);
        $this->actingAs($this->admin());

        $books = collect($this->getJson(route('admin.pos.offline-catalog'))->assertOk()->json('books'))->keyBy('title');
        $this->assertTrue($books['পোস বই idea-no-pub']['own']);
        $this->assertContains('IP042', $books['পোস বই idea-no-pub']['code']);
        $this->assertArrayNotHasKey('পোস বই hidden', $books->all(), 'an inactive book is not sold');

        $this->getJson(route('admin.pos.search', ['q' => 'IP042']))->assertOk()->assertJsonPath('0.title', 'পোস বই idea-no-pub');
        $this->getJson(route('admin.pos.search', ['only_idea' => 1]))->assertOk()->assertJsonFragment(['title' => 'পোস বই idea-no-pub']);
    }

    public function test_typed_in_items_and_changed_prices_are_billed_and_kept_on_the_receipt(): void
    {
        $book = $this->book('price-edit', ['stock_quantity' => 1]);
        $this->register(0);
        $this->actingAs($this->admin());

        $res = $this->postJson(route('admin.pos.checkout'), [
            'items' => [
                ['title' => 'পুরোনো সংস্করণ', 'price' => 150, 'qty' => 2],
                ['id' => $book->id, 'qty' => 3, 'price' => 250],
            ],
            'payment_method' => 'cash',
        ])->assertOk();

        $res->assertJsonPath('sale.total', 1050);
        $lines = PosSale::first()->items_json;
        $this->assertTrue($lines[0]['manual']);
        $this->assertNull($lines[0]['id']);
        $this->assertEquals(300, $lines[1]['list_price']);
        $this->assertEquals(2, $lines[1]['uncounted']);
        $this->assertSame(0, (int) $book->fresh()->stock_quantity, 'stock never goes below zero');

        $this->postJson(route('admin.pos.void', PosSale::first()->id))->assertOk();
        $this->assertSame(1, (int) $book->fresh()->stock_quantity, 'only the copy that was really taken comes back');
    }

    public function test_a_typed_in_item_needs_a_name_and_price(): void
    {
        $this->register();
        $this->actingAs($this->admin())->postJson(route('admin.pos.checkout'), ['items' => [['qty' => 1]], 'payment_method' => 'cash'])
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.title', 'items.0.price']);
    }

    public function test_price_changes_are_ignored_when_switched_off_and_settings_shape_the_page(): void
    {
        $book = $this->book();
        $this->register();
        $this->actingAs($this->admin());

        $this->postJson(route('admin.pos.settings'), ['sell_without_stock' => true, 'edit_price' => false, 'presets' => '৫, 10, 10, 200, x'])
            ->assertOk()->assertJsonPath('settings.presets', [5, 10]);

        $this->postJson(route('admin.pos.checkout'), ['items' => [['id' => $book->id, 'qty' => 1, 'price' => 1]], 'payment_method' => 'cash'])
            ->assertOk()->assertJsonPath('sale.total', 300);

        $this->get(route('admin.pos.index'))->assertOk()->assertSee('data-preset="5"', false)->assertDontSee('data-preset="30"', false)->assertSee('হাতে লিখুন');
    }
    public function test_search_matches_like_the_shop_whatever_the_bangla_spelling(): void
    {
        $pub = \Modules\Publisher\Models\Publisher::create(['name' => 'অন্য প্রকাশনী', 'slug' => 'onno', 'email' => 'p@example.test', 'phone' => '01700000003', 'is_active' => true, 'is_verified' => true]);
        // stored with য + nukta (two code points), as some keyboards type it
        $this->book('jouno', ['title' => "যৌন অপরাধ ও আইন", 'title_en' => 'Sexual Offences', 'publisher_id' => $pub->id, 'author_name' => 'রহিম উদ্দিন']);
        $this->book('ondho', ['title' => "অন্ধকারের \u{09AF}\u{09BC}াত্রী", 'idea_serial_no' => 'IP077']);
        $this->book('ebook', ['title' => 'যৌন অপরাধ (ই-বুক)', 'format' => 'ebook']);
        $this->actingAs($this->admin());

        $titles = fn (string $q, array $extra = []) => collect($this->getJson(route('admin.pos.search', ['q' => $q] + $extra))->assertOk()->json())->pluck('title')->all();

        $this->assertSame(['যৌন অপরাধ ও আইন'], $titles('যৌন অপরাধ'), 'an e-book is not sold at the stall');
        $this->assertSame(['যৌন অপরাধ ও আইন'], $titles('sexual'));
        $this->assertSame(['যৌন অপরাধ ও আইন'], $titles('অপরাধ রহিম'), 'words may match different fields');
        $this->assertSame(['যৌন অপরাধ ও আইন'], $titles('অন্য প্রকাশনী'));
        $this->assertSame(["অন্ধকারের \u{09AF}\u{09BC}াত্রী"], $titles("\u{09DF}াত্রী"), "typed with the single-letter য় it still finds the two-letter spelling");
        $this->assertSame(["অন্ধকারের \u{09AF}\u{09BC}াত্রী"], $titles('ip077'));
        $this->assertSame([], $titles('যৌন', ['only_idea' => 1]), 'the own-books filter still applies on the server');

        // the page gets a folded search text, so typing either spelling finds it there too
        $book = collect($this->getJson(route('admin.pos.offline-catalog'))->json('books'))->firstWhere('title', "অন্ধকারের \u{09AF}\u{09BC}াত্রী");
        $this->assertStringContainsString("\u{09DF}াত্রী", $book['q']);
        $this->assertStringContainsString('ip077', $book['q']);
        $this->assertStringEndsWith('/books/ondho', $book['url']);
    }
    public function test_books_carry_their_publisher_shelf_and_search_comes_alphabetically(): void
    {
        $pub = \Modules\Publisher\Models\Publisher::create(['name' => 'সময় প্রকাশন', 'slug' => 'somoy', 'email' => 's@example.test', 'phone' => '01700000013', 'is_active' => true, 'is_verified' => true]);
        $this->book('s1', ['title' => 'হাওয়া বদল', 'author_name' => 'একই লেখক', 'publisher_id' => $pub->id]);
        $this->book('s2', ['title' => 'আকাশ', 'author_name' => 'একই লেখক', 'publisher_id' => null]);
        $this->book('s3', ['title' => 'কলম', 'author_name' => 'একই লেখক', 'publisher_id' => $pub->id]);
        $this->actingAs($this->admin());

        $books = collect($this->getJson(route('admin.pos.offline-catalog'))->json('books'))->keyBy('title');
        $this->assertSame('own', $books['আকাশ']['pub']);
        $this->assertSame('আইডিয়া প্রকাশন', $books['আকাশ']['pub_name']);
        $this->assertSame((string) $pub->id, $books['কলম']['pub']);
        $this->assertSame('সময় প্রকাশন', $books['কলম']['pub_name']);

        $titles = fn (array $q) => collect($this->getJson(route('admin.pos.search', $q))->assertOk()->json())->pluck('title')->all();
        $this->assertSame(['আকাশ', 'কলম', 'হাওয়া বদল'], $titles(['q' => 'একই লেখক']), 'alphabetical, not own-first');
        $this->assertSame(['কলম', 'হাওয়া বদল'], $titles(['q' => 'লেখক', 'filter' => 'pub:' . $pub->id]));

        $this->get(route('admin.pos.index'))->assertOk()->assertSee('id="psPubs"', false)->assertSee('সব প্রকাশনী');
    }
}