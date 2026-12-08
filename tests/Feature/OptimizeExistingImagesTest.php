<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Book\Models\Book;
use Tests\TestCase;

/**
 * Older uploads are optimised in place without disturbing the live site: originals stay on disk,
 * the row changes only after the new file checks out, and every change can be undone.
 */
class OptimizeExistingImagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['app.url' => 'https://www.example-shop.test']);
    }

    private function photo(string $path, int $w = 1600, int $h = 2400): string
    {
        $im = imagecreatetruecolor($w, $h);
        for ($y = 0; $y < $h; $y += 4) {
            for ($x = 0; $x < $w; $x += 4) {
                imagefilledrectangle($im, $x, $y, $x + 3, $y + 3, imagecolorallocate($im, ($x * 7 + mt_rand(0, 40)) % 256, ($y * 5 + mt_rand(0, 40)) % 256, mt_rand(0, 255)));
            }
        }
        ob_start();
        imagejpeg($im, null, 95);
        Storage::disk('public')->put($path, ob_get_clean());

        return $path;
    }

    private function book(array $over = []): Book
    {
        return Book::forceCreate(array_merge(['title' => 'Book ' . uniqid(), 'slug' => 'b-' . uniqid(), 'price' => 100, 'is_active' => true], $over));
    }

    private function cover(Book $b): string
    {
        return (string) DB::table('books')->where('id', $b->id)->value('cover_image');
    }

    public function test_an_old_cover_becomes_a_smaller_webp_and_the_original_stays(): void
    {
        $old = $this->photo('books/covers/old.jpg');
        $book = $this->book(['cover_image' => $old]);
        $stamp = DB::table('books')->where('id', $book->id)->value('updated_at');

        $this->artisan('images:optimize-existing', ['--pause' => 0])->assertSuccessful();

        $new = $this->cover($book);
        $this->assertStringStartsWith('books/covers/', $new);
        $this->assertStringEndsWith('.webp', $new);
        $info = getimagesizefromstring(Storage::disk('public')->get($new));
        $this->assertLessThanOrEqual(1800, $info[1]);
        $this->assertLessThan(Storage::disk('public')->size($old), Storage::disk('public')->size($new));
        Storage::disk('public')->assertExists($old);                                  // cached pages keep working
        $this->assertSame($stamp, DB::table('books')->where('id', $book->id)->value('updated_at'));
        $this->assertDatabaseHas('image_optimizations', ['row_id' => $book->id, 'old_path' => $old, 'new_path' => $new, 'status' => 'done']);
    }

    public function test_rollback_restores_the_old_paths_but_not_over_a_newer_upload(): void
    {
        $a = $this->book(['cover_image' => $this->photo('books/covers/a.jpg')]);
        $b = $this->book(['cover_image' => $this->photo('books/covers/b.jpg')]);
        $this->artisan('images:optimize-existing', ['--pause' => 0])->assertSuccessful();

        DB::table('books')->where('id', $b->id)->update(['cover_image' => 'books/covers/brand-new.webp']);   // admin uploaded since
        $this->artisan('images:optimize-existing', ['--rollback' => 'all'])->assertSuccessful();

        $this->assertSame('books/covers/a.jpg', $this->cover($a));
        $this->assertSame('books/covers/brand-new.webp', $this->cover($b));

        // and the nightly run does not convert them again
        $this->artisan('images:optimize-existing', ['--pause' => 0])->assertSuccessful();
        $this->assertSame('books/covers/a.jpg', $this->cover($a));
    }

    public function test_links_elsewhere_missing_files_and_webp_are_left_alone(): void
    {
        $values = [
            'https://lh3.googleusercontent.com/a/photo.jpg',
            'books/covers/missing.jpg',
            'books/covers/already.webp',
            'data:image/png;base64,AAAA',
            '/images/books/site-art.jpg',
        ];
        $books = array_map(fn ($v) => $this->book(['cover_image' => $v]), $values);

        $this->artisan('images:optimize-existing', ['--pause' => 0])->assertSuccessful();

        foreach ($books as $i => $b) {
            $this->assertSame($values[$i], $this->cover($b));
        }
        $this->assertSame(0, DB::table('image_optimizations')->count());
    }

    public function test_storage_prefixes_and_own_full_urls_keep_their_form(): void
    {
        $this->photo('authors/p1.jpg', 900, 1200);
        $this->photo('authors/p2.jpg', 900, 1200);
        $a = DB::table('authors')->insertGetId(['name' => 'A', 'slug' => 'a-' . uniqid(), 'avatar' => '/storage/authors/p1.jpg', 'created_at' => now(), 'updated_at' => now()]);
        $b = DB::table('authors')->insertGetId(['name' => 'B', 'slug' => 'b-' . uniqid(), 'avatar' => 'https://example-shop.test/storage/authors/p2.jpg', 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('images:optimize-existing', ['--pause' => 0])->assertSuccessful();

        $va = DB::table('authors')->where('id', $a)->value('avatar');
        $vb = DB::table('authors')->where('id', $b)->value('avatar');
        $this->assertMatchesRegularExpression('#^/storage/authors/.+\.webp$#', $va);
        $this->assertMatchesRegularExpression('#^https://example-shop\.test/storage/authors/.+\.webp$#', $vb);
        $info = getimagesizefromstring(Storage::disk('public')->get(substr($va, strlen('/storage/'))));
        $this->assertSame($info[0], $info[1]);                                         // profile pictures are framed square
    }

    public function test_look_inside_lists_are_converted_entry_by_entry(): void
    {
        $list = [$this->photo('books/look_inside/p1.jpg', 1400, 2000), 'books/look_inside/p2.webp', 'https://cdn.other.test/x.jpg'];
        $book = $this->book(['look_inside_images' => json_encode($list)]);

        $this->artisan('images:optimize-existing', ['--pause' => 0])->assertSuccessful();

        $now = json_decode((string) DB::table('books')->where('id', $book->id)->value('look_inside_images'), true);
        $this->assertCount(3, $now);
        $this->assertStringEndsWith('.webp', $now[0]);
        $this->assertNotSame($list[0], $now[0]);
        $this->assertSame($list[1], $now[1]);
        $this->assertSame($list[2], $now[2]);
    }

    public function test_dry_run_and_limit(): void
    {
        $books = [];
        foreach (range(1, 3) as $i) {
            $books[] = $this->book(['cover_image' => $this->photo("books/covers/c{$i}.jpg", 800, 1200)]);
        }

        $this->artisan('images:optimize-existing', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame('books/covers/c1.jpg', $this->cover($books[0]));
        $this->assertSame(0, DB::table('image_optimizations')->count());

        $this->artisan('images:optimize-existing', ['--limit' => 2, '--pause' => 0])->assertSuccessful();
        $this->assertSame(2, collect($books)->filter(fn ($b) => str_ends_with($this->cover($b), '.webp'))->count());
    }
}
