<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Book\Models\Book;
use Tests\TestCase;

/** Fixes from the live-site audit (Dec 2026). */
class SiteAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private static int $n = 0;

    private function book(array $over = []): Book
    {
        $i = ++self::$n;

        return Book::forceCreate(array_merge([
            'title' => "Audit Book {$i}", 'slug' => "audit-book-{$i}", 'price' => 400, 'discount_price' => 300,
            'is_active' => true, 'stock_quantity' => 10,
        ], $over));
    }

    private function checkout(array $items): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('cart.checkout'), [
            'customer_name' => 'Audit Buyer', 'customer_phone' => '01712345678', 'customer_address' => 'College Road, Rangpur',
            'district' => 'outside', 'payment_method' => 'cod', 'cart_items' => json_encode($items),
        ]);
    }

    public function test_the_english_letter_filter_no_longer_crashes(): void
    {
        $this->book(['title' => 'English Title']);
        $this->book(['title' => 'বাংলা শিরোনাম', 'author_name' => 'লেখক']);

        // Was REGEXP: a 500 on the live MySQL and on SQLite (no REGEXP function)
        $this->get('/books?letter=A-Z')->assertOk()->assertSee('English Title')->assertDontSee('বাংলা শিরোনাম');
        $this->get('/publishers?letter=A-Z')->assertOk();
    }

    public function test_checkout_refuses_an_item_it_cannot_price_from_the_database(): void
    {
        $book = $this->book();

        // Unknown id: the browser's price (here negative) used to be charged as-is
        $this->checkout([
            ['id' => $book->id, 'title' => $book->title, 'price' => 300, 'quantity' => 1],
            ['id' => 999999, 'title' => 'Fake', 'price' => -5000, 'quantity' => 1],
        ])->assertStatus(422)->assertJson(['success' => false]);

        $this->checkout([['id' => 'x', 'title' => 'Fake', 'price' => 1, 'quantity' => 3]])->assertStatus(422);
        $this->assertSame(0, Order::count());
    }

    public function test_a_book_without_a_price_cannot_be_ordered_for_free(): void
    {
        $book = $this->book(['price' => 0, 'discount_price' => 0]);

        $this->checkout([['id' => $book->id, 'title' => $book->title, 'price' => 0, 'quantity' => 1]])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'দাম এখনো নির্ধারিত হয়নি'));
        $this->assertSame(0, Order::count());

        // a priced book still goes through
        $ok = $this->book();
        $this->checkout([['id' => $ok->id, 'title' => $ok->title, 'price' => 1, 'quantity' => 1]])->assertOk();
        $this->assertSame('300.00', number_format((float) Order::firstOrFail()->unit_price, 2, '.', ''));
    }

    public function test_the_card_says_price_coming_soon_instead_of_zero(): void
    {
        $book = $this->book(['price' => 0, 'discount_price' => 0]);
        $html = view('book::frontend.partials.book-card', ['book' => $book])->render();

        $this->assertStringContainsString('মূল্য শীঘ্রই', $html);
        $this->assertStringNotContainsString('৳০', $html);
    }

    public function test_a_book_without_reviews_shows_no_invented_stars(): void
    {
        $book = $this->book();
        $card = view('book::frontend.partials.book-card', ['book' => $book])->render();
        $this->assertStringNotContainsString('fa-star', $card);        // used to show a made-up 4.8

        $this->get(route('book.show', $book->slug))->assertOk()->assertSee('এখনো কোনো রিভিউ নেই');
    }

    public function test_home_has_one_h1_and_no_decorative_clutter(): void
    {
        $this->book();
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertLessThanOrEqual(1, substr_count($html, '<h1'));
        $this->assertStringNotContainsString('idea-slider-nav-btn', $html);   // the duplicate floating arrows
        $this->assertStringNotContainsString('ডায়নামিক এক্সপ্লোরার', $html);
        $this->assertStringNotContainsString('📘', $html);
    }

    public function test_old_broken_links_redirect(): void
    {
        $this->get('/authors/sakil-masud')->assertRedirect('/authors/shakil-masud')->assertStatus(301);
        $this->get('/webzine')->assertRedirect('/webzines')->assertStatus(301);
    }
}
