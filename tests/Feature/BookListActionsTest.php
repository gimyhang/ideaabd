<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Book\Models\Book;
use Tests\TestCase;

/**
 * Every button on the admin book list, called the way the page calls it (JSON, same payloads).
 */
class BookListActionsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'List Admin', 'email' => 'list-admin@example.test', 'phone' => '01710000066',
            'password' => Hash::make('test-password'), 'role' => 'admin', 'reg_type' => 'admin',
            'reg_status' => 'approved', 'is_active' => true,
        ]);
    }

    private function book(array $over = []): Book
    {
        return Book::forceCreate(array_merge([
            'title' => 'Book ' . uniqid(), 'slug' => 'b-' . uniqid(), 'price' => 200, 'stock_quantity' => 5,
            'is_active' => true, 'mod_status' => 'approved',
        ], $over));
    }

    public function test_the_list_shows_one_toolbar_per_book_and_no_dropdown_menu(): void
    {
        $book = $this->book(['sku' => 'BK-00500']);
        $html = $this->actingAs($this->admin())->get(route('admin.books'))->assertOk()->getContent();

        $this->assertStringContainsString('id="bookActionBtns_' . $book->id . '"', $html);
        $this->assertStringNotContainsString('bk-btn-more', $html);
        foreach (['দ্রুত সম্পাদনা', 'পুরো সম্পাদনা', 'দোকানে দেখুন', 'শেয়ারের লিংক কপি', 'মুছুন', 'QR নামান (PNG)', 'বারকোড নামান (PNG)', 'লেবেল প্রিন্ট'] as $tip) {
            $this->assertStringContainsString('data-tip="' . $tip . '"', $html, $tip);
        }
        foreach (['bki-pen', 'bki-doc', 'bki-open', 'bki-link', 'bki-trash', 'bki-qr', 'bki-qr-down', 'bki-bar-down', 'bki-print'] as $icon) {
            $this->assertStringContainsString('<symbol id="' . $icon . '"', $html, $icon);
        }
    }

    public function test_search_finds_books_across_the_whole_catalogue(): void
    {
        $this->book(['title' => 'রংপুরের পালা জারি']);
        $this->book(['title' => 'অন্য বই']);

        $this->actingAs($this->admin())->get(route('admin.books', ['search' => 'রংপুর']))
            ->assertOk()
            ->assertSee('রংপুরের পালা জারি')
            ->assertDontSee('অন্য বই');
    }

    public function test_code_data_gives_a_qr_and_a_barcode_that_can_be_saved_as_files(): void
    {
        $book = $this->book(['idea_serial_no' => 'IP451']);
        $data = $this->actingAs($this->admin())->getJson(route('admin.books.barcode-data', $book->id))
            ->assertOk()->assertJson(['success' => true, 'idea_serial_no' => 'IP451'])->json();

        // the page cuts the <svg> out of whatever wraps it before turning it into a PNG / SVG file
        foreach (['qr_svg', 'barcode_svg'] as $key) {
            $this->assertMatchesRegularExpression('/<svg[^>]*viewBox="[\d.\s-]+"[\s\S]*<\/svg>/', $data[$key], $key);
        }
        $this->assertSame($book->shortUrl(), $data['store_url']);
    }

    public function test_print_label_opens_for_one_and_for_several_books(): void
    {
        [$a, $b] = [$this->book(['sku' => 'BK-00601']), $this->book(['sku' => 'BK-00602'])];
        $this->actingAs($this->admin())->get(route('admin.books.print-labels', ['ids' => $a->id]))->assertOk();
        $this->get(route('admin.books.print-labels', ['ids' => $a->id . ',' . $b->id, 'copies' => 5]))->assertOk();
    }

    public function test_live_switch_review_buttons_and_bulk_show_hide(): void
    {
        $book = $this->book();
        $this->actingAs($this->admin());

        $this->postJson("/admin/books/{$book->id}/toggle-status")->assertOk()->assertJson(['success' => true]);
        $this->assertFalse((bool) $book->fresh()->is_active);

        // "Mark pending" and the bulk Show / Hide use quick-update with only these fields
        $this->postJson('/admin/books/quick-update', ['book_id' => $book->id, 'mod_status' => 'pending', 'is_active' => false])->assertOk()->assertJson(['success' => true]);
        $this->assertSame('pending', $book->fresh()->mod_status);

        $this->postJson("/admin/books/{$book->id}/reject", ['rejection_reason' => 'Cover is blurry'])->assertOk()->assertJson(['success' => true]);
        $this->assertSame('rejected', $book->fresh()->mod_status);

        $this->postJson("/admin/books/{$book->id}/approve")->assertOk()->assertJson(['success' => true]);
        $this->assertSame('approved', $book->fresh()->mod_status);

        $this->postJson('/admin/books/quick-update', ['book_id' => $book->id, 'is_active' => 1])->assertOk()->assertJson(['success' => true]);
        $this->assertTrue((bool) $book->fresh()->is_active);
    }

    public function test_sync_and_delete(): void
    {
        $book = $this->book();
        $this->actingAs($this->admin());

        $this->postJson(route('admin.books.sync-serials'))->assertOk()->assertJson(['success' => true]);

        $this->deleteJson("/admin/books/{$book->id}")->assertOk()->assertJson(['success' => true]);
        $this->assertSoftDeleted('books', ['id' => $book->id]);
    }
}
