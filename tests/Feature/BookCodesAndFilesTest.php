<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BarcodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Book\Models\Book;
use Tests\TestCase;

/**
 * SKUs and Idea serials are printed on labels, so two books never get the same one; a book that already
 * shares a code from the past can still be saved; and a replaced cover does not stay behind on disk.
 */
class BookCodesAndFilesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'Code Admin', 'email' => 'code-admin@example.test', 'phone' => '01710000088',
            'password' => Hash::make('test-password'), 'role' => 'admin', 'reg_type' => 'admin',
            'reg_status' => 'approved', 'is_active' => true,
        ]);
    }

    private function payload(array $over = []): array
    {
        $cat = \Modules\Book\Models\Category::firstOrCreate(['slug' => 'test-cat'], ['name' => 'Test Category']);
        $pub = DB::table('publishers')->where('slug', 'test-pub')->value('id')
            ?: DB::table('publishers')->insertGetId(['name' => 'Test Publisher', 'slug' => 'test-pub', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return array_merge(['title' => 'Test Book', 'category_id' => $cat->id, 'publisher_id' => $pub, 'price' => 100], $over);
    }

    private function book(array $over = []): Book
    {
        return Book::forceCreate(array_merge(['title' => 'Book ' . uniqid(), 'slug' => 'b-' . uniqid(), 'price' => 100, 'is_active' => true], $over));
    }

    /** Give two books the same code the way old data did: straight in the table, no checks. */
    private function clash(Book $a, Book $b, string $column, string $code): void
    {
        DB::table('books')->whereIn('id', [$a->id, $b->id])->update([$column => $code]);
    }

    public function test_the_next_sku_skips_codes_that_are_taken_even_by_a_deleted_book(): void
    {
        $this->book(['sku' => 'BK-00007']);
        $gone = $this->book(['sku' => 'BK-00008']);
        $gone->delete();

        $this->assertSame('BK-00009', BarcodeService::generateNextGeneralSku());
        $this->assertSame('MY-CODE', BarcodeService::uniqueSku('MY-CODE'));
        $this->assertSame('BK-00009', BarcodeService::uniqueSku('BK-00007'));
    }

    public function test_a_book_that_already_shares_its_sku_can_still_be_saved(): void
    {
        [$old, $new] = [$this->book(), $this->book()];
        $this->clash($old, $new, 'sku', 'BK-00101');

        $this->actingAs($this->admin())
            ->put(route('admin.content.update', ['type' => 'books', 'id' => $new->id]), $this->payload(['title' => 'Renamed', 'sku' => 'BK-00101']))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame('Renamed', $new->fresh()->title);
    }

    public function test_a_saved_book_keeps_its_codes_and_qr_unless_a_new_code_is_typed(): void
    {
        $book = $this->book(['sku' => 'BK-00042', 'idea_serial_no' => 'IP042']);
        $qr = $book->qr_payload;

        // Boxes left blank and the title changed: the barcode codes and the QR address stay the same.
        $this->actingAs($this->admin())
            ->put(route('admin.content.update', ['type' => 'books', 'id' => $book->id]), $this->payload(['title' => 'A New Title', 'sku' => '', 'idea_serial_no' => '']))
            ->assertSessionHasNoErrors();

        $fresh = $book->fresh();
        $this->assertSame('A New Title', $fresh->title);
        $this->assertSame('BK-00042', $fresh->sku);
        $this->assertSame('IP042', $fresh->idea_serial_no);
        $this->assertSame($qr, $fresh->qr_payload);

        // A code typed on purpose does replace the old one.
        $this->put(route('admin.content.update', ['type' => 'books', 'id' => $book->id]), $this->payload(['title' => 'A New Title', 'sku' => 'MY-SKU-1']))
            ->assertSessionHasNoErrors();
        $this->assertSame('MY-SKU-1', $book->fresh()->sku);
    }

    public function test_choosing_a_code_another_book_has_is_refused_and_names_that_book(): void
    {
        $owner = $this->book(['title' => 'Owner Book', 'sku' => 'BK-00500']);
        $other = $this->book(['sku' => 'BK-00501']);

        $this->actingAs($this->admin())
            ->put(route('admin.content.update', ['type' => 'books', 'id' => $other->id]), $this->payload(['sku' => 'BK-00500']))
            ->assertSessionHasErrors(['sku' => "SKU “BK-00500” আগে থেকেই বই #{$owner->id} “Owner Book”-এ আছে। Auto চাপুন বা অন্য কোড দিন।"]);
    }

    public function test_the_live_check_says_who_has_a_code_and_offers_a_free_one(): void
    {
        $owner = $this->book(['title' => 'Owner Book', 'sku' => 'BK-00042']);
        $admin = $this->admin();

        $this->actingAs($admin)->getJson(route('admin.books.check-code', ['column' => 'sku', 'value' => 'BK-00042']))
            ->assertOk()->assertJson(['taken' => true, 'book' => ['id' => $owner->id, 'title' => 'Owner Book'], 'suggest' => 'BK-00043']);

        $this->actingAs($admin)->getJson(route('admin.books.check-code', ['column' => 'sku', 'value' => 'BK-00042', 'ignore' => $owner->id]))
            ->assertOk()->assertJson(['taken' => false]);
    }

    public function test_sync_repairs_shared_codes_and_leaves_good_ones_alone(): void
    {
        [$a, $b, $c] = [$this->book(), $this->book(), $this->book()];
        $this->clash($a, $b, 'sku', 'BK-00010');
        DB::table('books')->where('id', $c->id)->update(['sku' => 'BK-00003', 'idea_serial_no' => 'IP050']);

        $this->actingAs($this->admin())->postJson(route('admin.books.sync-serials'))
            ->assertOk()->assertJson(['success' => true]);

        $this->assertSame('BK-00010', $a->fresh()->sku, 'the older book keeps its code');
        $this->assertNotSame('BK-00010', $b->fresh()->sku, 'the newer one gets a new code');
        $this->assertSame([], BarcodeService::duplicateCodes()['sku']);
        $this->assertSame('IP050', $c->fresh()->idea_serial_no, 'an existing serial is never renumbered');
        $this->assertSame('BK-00003', $c->fresh()->sku);
    }

    public function test_a_replaced_cover_is_removed_from_disk_unless_another_book_uses_it(): void
    {
        $dir = storage_path('app/public/books/covers');
        @mkdir($dir, 0777, true);
        foreach (['old-a.webp', 'shared.webp', 'new.webp'] as $f) {
            file_put_contents("$dir/$f", 'x');
        }

        $book = $this->book(['cover_image' => 'books/covers/old-a.webp']);
        $book->update(['cover_image' => 'books/covers/new.webp']);
        $this->assertFileDoesNotExist("$dir/old-a.webp");
        $this->assertFileExists("$dir/new.webp");

        $one = $this->book(['cover_image' => 'books/covers/shared.webp']);
        $this->book(['cover_image' => 'books/covers/shared.webp']);
        $one->update(['cover_image' => 'books/covers/new.webp']);
        $this->assertFileExists("$dir/shared.webp", 'still used by the other book');

        @unlink("$dir/shared.webp");
        @unlink("$dir/new.webp");
    }

    public function test_editing_a_book_resizes_its_cover_and_reuploading_keeps_the_file(): void
    {
        $book = $this->book();
        $url = route('admin.content.update', ['type' => 'books', 'id' => $book->id]);
        $upload = UploadedFile::fake()->image('wide-cover-' . uniqid() . '.png', 3000, 1500);
        $this->actingAs($this->admin());
        $path = null;
        try {
            for ($attempt = 0; $attempt < 2; $attempt++) {
                $this->put($url, $this->payload(['cover_image' => $upload]))->assertSessionHasNoErrors();
                $saved = $book->fresh()->cover_image;
                if ($path !== null) {
                    $this->assertSame($path, $saved);
                }
                $path = $saved;
                $this->assertFileExists(public_path('storage/' . $path));
                $info = getimagesize(storage_path('app/public/' . $path));
                $this->assertSame([1200, 600, 'image/webp'], [$info[0], $info[1], $info['mime']]);
            }
        } finally {
            if ($path) {
                \App\Services\ImageOptimizerService::deleteImageFile($path);
            }
        }
    }

    public function test_files_outside_our_upload_folder_are_never_removed(): void
    {
        $this->assertNull(\App\Support\BookFiles::ownRelativePath('images/default-cover.png'));
        $this->assertNull(\App\Support\BookFiles::ownRelativePath('https://cdn.example.org/books/covers/a.webp'));
        $this->assertNull(\App\Support\BookFiles::ownRelativePath('storage/books/../../.env'));
        $this->assertSame('books/covers/a.webp', \App\Support\BookFiles::ownRelativePath('/storage/books/covers/a.webp'));
    }
}
