<?php

namespace Tests\Feature;

use App\Services\ImageOptimizerService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Every uploaded picture is turned upright, framed for where it is shown, shrunk to that size and saved
 * as a compact WebP; things that are not pictures (or would lose something) are kept as they are.
 */
class ImageUploadOptimizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    /** A noisy photo-like JPEG (noise makes it hard to compress, like a real photo). */
    private function photo(int $w, int $h, ?int $exifOrientation = null): string
    {
        $im = imagecreatetruecolor($w, $h);
        for ($y = 0; $y < $h; $y += 4) {
            for ($x = 0; $x < $w; $x += 4) {
                imagefilledrectangle($im, $x, $y, $x + 3, $y + 3, imagecolorallocate($im, ($x * 7 + mt_rand(0, 40)) % 256, ($y * 5 + mt_rand(0, 40)) % 256, mt_rand(0, 255)));
            }
        }
        // a red mark in the top-left corner, to see where "up" ended
        imagefilledrectangle($im, 0, 0, (int) ($w / 5), (int) ($h / 5), imagecolorallocate($im, 255, 0, 0));
        ob_start();
        imagejpeg($im, null, 92);
        $jpg = ob_get_clean();

        if ($exifOrientation) {
            // APP1 "Exif" block with one tag: Orientation (0x0112) — what a phone camera writes
            $tiff = "MM\x00\x2A\x00\x00\x00\x08" . "\x00\x01" . "\x01\x12\x00\x03\x00\x00\x00\x01" . pack('n', $exifOrientation) . "\x00\x00" . "\x00\x00\x00\x00";
            $app1 = "Exif\x00\x00" . $tiff;
            $jpg = "\xFF\xD8\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpg, 2);
        }

        return $jpg;
    }

    private function upload(string $bytes, string $name = 'photo.jpg', string $mime = 'image/jpeg'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, $mime, null, true);
    }

    private function stored(string $path): array
    {
        $bytes = Storage::disk('public')->get($path);
        $info = getimagesizefromstring($bytes);

        return [$info[0], $info[1], $info['mime'], strlen($bytes), $bytes];
    }

    public function test_a_big_book_cover_is_kept_whole_and_shrunk_to_cover_size(): void
    {
        $path = ImageOptimizerService::convertAndStore($this->upload($this->photo(2400, 3600)), 'books/covers', 'public');

        [$w, $h, $mime, $size] = $this->stored($path);
        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame('image/webp', $mime);
        $this->assertLessThanOrEqual(1200, $w);
        $this->assertEqualsWithDelta(1.5, $h / $w, 0.02);          // whole cover, same shape
        $this->assertGreaterThan(800, $w);                          // still sharp, not squeezed to a thumbnail
        $this->assertLessThan(400 * 1024, $size);
    }

    public function test_a_sideways_phone_photo_is_turned_upright(): void
    {
        // stored 600×400 with "rotate 90° clockwise" (orientation 6): it is really a 400×600 portrait
        $path = ImageOptimizerService::convertAndStore($this->upload($this->photo(600, 400, 6)), 'books/look_inside', 'public');

        [$w, $h, , , $bytes] = $this->stored($path);
        $this->assertSame([400, 600], [$w, $h]);
        // the red corner block (top-left in the stored picture) now sits at the top-right
        $im = imagecreatefromstring($bytes);
        $c = imagecolorsforindex($im, imagecolorat($im, $w - 10, 10));
        $this->assertGreaterThan(180, $c['red']);
        $this->assertLessThan(90, $c['green']);
    }

    public function test_author_and_profile_pictures_become_square_for_round_frames(): void
    {
        foreach (['authors', 'avatars', 'campaigns/participants'] as $folder) {
            $path = ImageOptimizerService::convertAndStore($this->upload($this->photo(1200, 1800)), $folder, 'public');
            [$w, $h] = $this->stored($path);
            $this->assertSame($w, $h, $folder);
            $this->assertLessThanOrEqual(800, $w, $folder);
        }
    }

    public function test_a_blog_cover_gets_a_large_sharp_size_not_a_thumbnail(): void
    {
        $path = ImageOptimizerService::convertAndStore($this->upload($this->photo(3000, 2000)), 'blog', 'public');
        [$w, $h] = $this->stored($path);
        // at most 1500×1000 (limited by the height), shape kept (3:2). This test picture is pure noise, the
        // hardest thing to compress, so it may be shrunk a little more to stay in budget — but never to a thumbnail.
        $this->assertLessThanOrEqual(1500, $w);
        $this->assertGreaterThan(1100, $w);
        $this->assertEqualsWithDelta(1.5, $w / $h, 0.01);
    }

    public function test_small_pictures_are_never_enlarged_and_logos_keep_transparency(): void
    {
        $im = imagecreatetruecolor(300, 120);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagefilledrectangle($im, 50, 30, 250, 90, imagecolorallocate($im, 20, 80, 200));
        ob_start();
        imagepng($im);
        $png = ob_get_clean();

        $path = ImageOptimizerService::convertAndStore($this->upload($png, 'logo.png', 'image/png'), 'publishers/logos', 'public');
        [$w, $h, , , $bytes] = $this->stored($path);
        $this->assertSame([300, 120], [$w, $h]);
        $out = imagecreatefromstring($bytes);
        $corner = imagecolorsforindex($out, imagecolorat($out, 2, 2));
        $this->assertGreaterThan(100, $corner['alpha']);           // still see-through
    }

    public function test_cropped_pictures_sent_as_data_urls_take_the_same_road(): void
    {
        $data = 'data:image/jpeg;base64,' . base64_encode($this->photo(1000, 1500));
        $path = ImageOptimizerService::convertBase64AndStore($data, 'authors', 'public');
        [$w, $h, $mime] = $this->stored($path);
        $this->assertSame('image/webp', $mime);
        $this->assertSame($w, $h);

        $this->assertNull(ImageOptimizerService::convertBase64AndStore('data:image/png;base64,' . base64_encode('not a picture'), 'blog', 'public'));
    }

    public function test_files_that_are_not_pictures_or_are_animated_are_kept_as_they_are(): void
    {
        $pdf = $this->upload("%PDF-1.4\n%test\n", 'sample.pdf', 'application/pdf');
        $p = ImageOptimizerService::convertAndStore($pdf, 'books/samples', 'public');
        $this->assertStringEndsWith('.pdf', $p);

        $gif = 'GIF89a' . "\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff" . str_repeat("\x00\x21\xF9\x04\x00\x0a\x00\x00\x00\x2c\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x44\x01\x00", 2) . ';';
        $g = ImageOptimizerService::convertAndStore($this->upload($gif, 'anim.gif', 'image/gif'), 'blog', 'public');
        $this->assertStringEndsWith('.gif', $g);
        $this->assertSame($gif, Storage::disk('public')->get($g));
    }

    public function test_the_same_picture_uploaded_twice_is_stored_once(): void
    {
        $bytes = $this->photo(800, 1200);
        $a = ImageOptimizerService::convertAndStore($this->upload($bytes), 'books/covers', 'public');
        $b = ImageOptimizerService::convertAndStore($this->upload($bytes), 'books/covers', 'public');
        $this->assertSame($a, $b);
    }

    public function test_dangerous_file_names_are_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ImageOptimizerService::convertAndStore($this->upload('<?php echo 1;', 'shell.php', 'image/jpeg'), 'blog', 'public');
    }
}
