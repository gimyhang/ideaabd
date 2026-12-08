<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\BookPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Book\Models\Book;
use Tests\TestCase;

/**
 * A commission % typed into the price box (Tk 25 for a Tk 600 hardcover) must never become the selling price.
 */
class PercentAsPriceGuardTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'Price Admin', 'email' => 'price-admin@example.test', 'phone' => '01710000077',
            'password' => Hash::make('test-password'), 'role' => 'admin', 'reg_type' => 'admin',
            'reg_status' => 'approved', 'is_active' => true,
        ]);
    }

    private function book(array $over = []): Book
    {
        return Book::forceCreate(array_merge(['title' => 'Book ' . uniqid(), 'slug' => 'b-' . uniqid(), 'price' => 600, 'is_active' => true], $over));
    }

    public function test_the_rule(): void
    {
        $this->assertTrue(BookPricing::looksLikePercent(600, 25));
        $this->assertTrue(BookPricing::looksLikePercent(300, 40));
        $this->assertFalse(BookPricing::looksLikePercent(600, 450));   // a real offer
        $this->assertFalse(BookPricing::looksLikePercent(80, 25));     // cheap booklet: can be a real price
        $this->assertFalse(BookPricing::looksLikePercent(250, 99));    // 40 % off: plausible
        $this->assertSame(450.0, BookPricing::asPercentOf(600, 25));
    }

    public function test_quick_edit_refuses_a_percent_in_the_hardcover_price_box_and_says_what_to_do(): void
    {
        $book = $this->book(['cover_type' => 'hardcover', 'hardcover_price' => 600]);

        $res = $this->actingAs($this->admin())->postJson('/admin/books/quick-update', [
            'book_id' => $book->id, 'cover_type' => 'hardcover', 'hardcover_price' => 600, 'hardcover_discount_price' => 25,
        ])->assertStatus(422);

        $this->assertStringContainsString('25%', $res->json('message'));
        $this->assertStringContainsString('৳450', $res->json('message'));
        $this->assertNull(DB::table('books')->where('id', $book->id)->value('hardcover_discount_price'));

        // the real offer price saves
        $this->postJson('/admin/books/quick-update', [
            'book_id' => $book->id, 'cover_type' => 'hardcover', 'hardcover_price' => 600, 'hardcover_discount_price' => 450,
        ])->assertOk()->assertJson(['success' => true]);
        $this->assertEquals(450, DB::table('books')->where('id', $book->id)->value('hardcover_discount_price'));
    }

    public function test_quick_edit_of_other_fields_is_not_blocked_by_an_old_bad_price(): void
    {
        $book = $this->book(['discount_price' => 25]);
        $this->actingAs($this->admin())->postJson('/admin/books/quick-update', ['book_id' => $book->id, 'stock_quantity' => 9])
            ->assertOk()->assertJson(['success' => true]);
    }

    public function test_the_fix_command_lists_first_and_fixes_only_with_apply_and_can_undo(): void
    {
        $bad = $this->book(['cover_type' => 'hardcover', 'price' => 600, 'discount_price' => 25, 'hardcover_price' => 600, 'hardcover_discount_price' => 25]);
        $ok = $this->book(['price' => 600, 'discount_price' => 450]);

        $this->artisan('books:fix-percent-prices')->assertSuccessful();
        $this->assertEquals(25, DB::table('books')->where('id', $bad->id)->value('hardcover_discount_price'));

        $this->artisan('books:fix-percent-prices', ['--apply' => true])->assertSuccessful();
        $row = DB::table('books')->where('id', $bad->id)->first();
        $this->assertEquals(450, $row->hardcover_discount_price);
        $this->assertEquals(450, $row->discount_price);
        $this->assertEquals(450, DB::table('books')->where('id', $ok->id)->value('discount_price'));

        $log = collect(glob(storage_path('app/percent-price-fixes/*.json')))->sort()->last();
        $this->artisan('books:fix-percent-prices', ['--undo' => basename($log)])->assertSuccessful();
        $this->assertEquals(25, DB::table('books')->where('id', $bad->id)->value('hardcover_discount_price'));
        @unlink($log);
    }
}
