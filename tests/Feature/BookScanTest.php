<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\CoverSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Book\Models\Book;
use Tests\TestCase;

/** বই চিনুন: cover fingerprints, the index the browser matches against, and the lookup by id / code / name. */
class BookScanTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('app/public/scan-test-' . getmypid());
        @mkdir($this->dir, 0777, true);
        $this->actingAs(User::create([
            'name' => 'Scan Admin', 'email' => 'scan-admin@example.test', 'phone' => '01710000077',
            'password' => Hash::make('test-password'), 'role' => 'admin', 'reg_type' => 'admin', 'reg_status' => 'approved', 'is_active' => true,
        ]));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        @rmdir($this->dir);
        parent::tearDown();
    }

    /** A 300×450 cover: a coloured background with a block, as a file under storage/app/public. */
    private function cover(array $bg, array $block, string $ext = 'png'): string
    {
        $im = imagecreatetruecolor(300, 450);
        imagefill($im, 0, 0, imagecolorallocate($im, ...$bg));
        imagefilledrectangle($im, 40, 60 + $this->n * 7, 260, 200 + $this->n * 7, imagecolorallocate($im, ...$block));
        $name = 'c' . (++$this->n) . '.' . $ext;
        $ext === 'png' ? imagepng($im, "{$this->dir}/{$name}") : imagejpeg($im, "{$this->dir}/{$name}", 90);
        imagedestroy($im);

        return 'scan-test-' . getmypid() . '/' . $name;
    }

    private function book(string $title, array $over = []): Book
    {
        $this->n++;

        return Book::forceCreate(array_merge(['title' => $title, 'slug' => 'scan-' . $this->n, 'price' => 300, 'is_active' => true, 'stock_quantity' => 5], $over));
    }

    public function test_fingerprint_has_the_agreed_shape_and_follows_the_picture(): void
    {
        $a = CoverSignature::fromFile(storage_path('app/public/' . $this->cover([200, 30, 30], [255, 255, 255])));
        $b = CoverSignature::fromFile(storage_path('app/public/' . $this->cover([20, 40, 200], [250, 220, 0], 'jpg')));

        $this->assertSame(CoverSignature::LENGTH, strlen($a));
        $this->assertMatchesRegularExpression('/^[0-9a-f]+$/', $a);
        $this->assertNotSame($a, $b);
        $this->assertNull(CoverSignature::localPath('https://cdn.example.com/x.jpg'));
        $this->assertNull(CoverSignature::localPath('no/such/file.jpg'));
    }

    public function test_index_builds_missing_fingerprints_once_and_again_when_the_cover_changes(): void
    {
        $one = $this->book('প্রথম বই', ['cover_image' => 'storage/' . $this->cover([200, 30, 30], [255, 255, 255])]);
        $two = $this->book('দ্বিতীয় বই', ['cover_image' => $this->cover([20, 40, 200], [250, 220, 0])]);
        $this->book('ছবি নেই', ['cover_image' => 'missing/cover.jpg']);
        $this->book('প্রচ্ছদ ছাড়া');

        $this->getJson(route('admin.books.scan.index'))->assertOk()->assertJsonPath('remaining', 3)->assertJsonCount(0, 'items');
        $this->postJson(route('admin.books.scan.build'))->assertOk()->assertJsonPath('done', 3)->assertJsonPath('made', 2)->assertJsonPath('remaining', 0);

        $index = $this->getJson(route('admin.books.scan.index'))->assertOk()->assertJsonPath('remaining', 0)->json('items');
        $this->assertEqualsCanonicalizing([$one->id, $two->id], array_column($index, 0));
        $this->postJson(route('admin.books.scan.build'))->assertJsonPath('done', 0);

        // a new cover is fingerprinted again
        $before = $one->fresh()->cover_sig;
        $one->forceFill(['cover_image' => $this->cover([0, 160, 60], [0, 0, 0])])->save();
        $this->getJson(route('admin.books.scan.index'))->assertJsonPath('remaining', 1);
        $this->postJson(route('admin.books.scan.build'))->assertJsonPath('made', 1);
        $this->assertNotSame($before, $one->fresh()->cover_sig);
    }

    public function test_lookup_by_ids_keeps_the_match_order_and_shows_price_and_stock(): void
    {
        $a = $this->book('আলো', ['price' => 400, 'discount_price' => 320, 'stock_quantity' => 12, 'isbn' => '978-984-000-111-2']);
        $b = $this->book('ছায়া', ['price' => 250, 'stock_quantity' => 0]);

        $books = $this->getJson(route('admin.books.scan.lookup', ['ids' => "{$b->id},{$a->id}"]))->assertOk()->json('books');
        $this->assertSame([$b->id, $a->id], array_column($books, 'id'));
        $this->assertSame(0, $books[0]['stock']);
        $this->assertSame(12, $books[1]['stock']);
        $this->assertEquals(400, $books[1]['price']);
        $this->assertEquals(320, $books[1]['selling']);

        // ISBN typed without dashes, or with Bangla digits
        $this->getJson(route('admin.books.scan.lookup', ['code' => '9789840001112']))->assertJsonPath('books.0.id', $a->id);
        $this->getJson(route('admin.books.scan.lookup', ['code' => '৯৭৮-৯৮৪-০০০-১১১-২']))->assertJsonPath('books.0.id', $a->id);
        $this->getJson(route('admin.books.scan.lookup', ['q' => 'ছায়া']))->assertJsonPath('books.0.id', $b->id);
        $this->getJson(route('admin.books.scan.lookup'))->assertJsonCount(0, 'books');
    }

    public function test_the_page_and_the_pos_button_are_there(): void
    {
        $this->get(route('admin.books.scan'))->assertOk()->assertSee('id="coverScan"', false)->assertSee('cover-scan.js', false);
        $this->get(route('admin.books.scan', ['embed' => 1]))->assertOk()->assertSee('cs-embed', false)->assertDontSee('adm-sidebar', false);
        $this->get(route('admin.pos.index'))->assertOk()->assertSee('data-action="cover"', false)->assertSee('psCoverFrame', false);
    }
}
