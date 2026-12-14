<?php

declare(strict_types=1);

namespace App\Support;

use Modules\Book\Models\Book;

/**
 * A small fingerprint of a book cover, so a phone photo of the cover can find the book.
 *
 * The cover is squeezed to 64 × 96 pixels, then averaged into
 *  - an 8 × 12 grey grid (96 bytes: the cover's light and dark layout), and
 *  - a 4 × 6 colour grid (72 bytes: its main colours),
 * written as 336 hex characters. The browser (public/js/cover-scan.js) builds the same fingerprint
 * from the camera picture and compares the two with a correlation, which does not mind the photo
 * being lighter, darker or warmer than the file.
 */
final class CoverSignature
{
    public const BASE_W = 64;
    public const BASE_H = 96;
    public const GRAY_W = 8;
    public const GRAY_H = 12;
    public const COLOR_W = 4;
    public const COLOR_H = 6;
    public const LENGTH = (self::GRAY_W * self::GRAY_H + self::COLOR_W * self::COLOR_H * 3) * 2;

    /** The cover file on this server for a book's cover_image value (null for remote or missing files). */
    public static function localPath(?string $cover): ?string
    {
        $cover = trim((string) $cover);
        if ($cover === '' || preg_match('#^https?://#i', $cover)) {
            return null;
        }
        $rel = ltrim(preg_replace('#^/?storage/#', '', $cover), '/');
        $base = preg_replace('/\.[^.\/]+$/', '', $rel);
        $candidates = [
            storage_path('app/public/' . $rel),
            public_path(ltrim($cover, '/')),
            storage_path('app/public/' . $base . '.webp'),
            storage_path('app/public/' . $base . '.avif'),
            public_path($base . '.webp'),
        ];
        foreach ($candidates as $path) {
            if (is_file($path) && ! preg_match('/\.svg$/i', $path)) {
                return $path;
            }
        }

        return null;
    }

    public static function fromFile(string $path): ?string
    {
        $data = @file_get_contents($path);
        if ($data === false || $data === '') {
            return null;
        }
        $img = @imagecreatefromstring($data);
        if (! $img) {
            return null;
        }
        $sig = self::fromImage($img);
        imagedestroy($img);

        return $sig;
    }

    public static function fromImage(\GdImage $src): string
    {
        $base = imagecreatetruecolor(self::BASE_W, self::BASE_H);
        // transparent covers sit on white, as they do on the page
        imagefill($base, 0, 0, imagecolorallocate($base, 255, 255, 255));
        imagecopyresampled($base, $src, 0, 0, 0, 0, self::BASE_W, self::BASE_H, imagesx($src), imagesy($src));

        $r = $g = $b = [];
        for ($y = 0; $y < self::BASE_H; $y++) {
            for ($x = 0; $x < self::BASE_W; $x++) {
                $c = imagecolorat($base, $x, $y);
                $r[$y][$x] = ($c >> 16) & 0xFF;
                $g[$y][$x] = ($c >> 8) & 0xFF;
                $b[$y][$x] = $c & 0xFF;
            }
        }
        imagedestroy($base);

        $out = '';
        foreach (self::cells(self::GRAY_W, self::GRAY_H) as [$x0, $y0, $x1, $y1]) {
            $sum = 0.0;
            $n = 0;
            for ($y = $y0; $y < $y1; $y++) {
                for ($x = $x0; $x < $x1; $x++) {
                    $sum += 0.299 * $r[$y][$x] + 0.587 * $g[$y][$x] + 0.114 * $b[$y][$x];
                    $n++;
                }
            }
            $out .= sprintf('%02x', (int) round($sum / max(1, $n)));
        }
        foreach (self::cells(self::COLOR_W, self::COLOR_H) as [$x0, $y0, $x1, $y1]) {
            $sr = $sg = $sb = 0;
            $n = 0;
            for ($y = $y0; $y < $y1; $y++) {
                for ($x = $x0; $x < $x1; $x++) {
                    $sr += $r[$y][$x];
                    $sg += $g[$y][$x];
                    $sb += $b[$y][$x];
                    $n++;
                }
            }
            $n = max(1, $n);
            $out .= sprintf('%02x%02x%02x', (int) round($sr / $n), (int) round($sg / $n), (int) round($sb / $n));
        }

        return $out;
    }

    /** [x0, y0, x1, y1] blocks of the 64 × 96 base picture, row by row. */
    private static function cells(int $w, int $h): array
    {
        $bw = intdiv(self::BASE_W, $w);
        $bh = intdiv(self::BASE_H, $h);
        $cells = [];
        for ($j = 0; $j < $h; $j++) {
            for ($i = 0; $i < $w; $i++) {
                $cells[] = [$i * $bw, $j * $bh, ($i + 1) * $bw, ($j + 1) * $bh];
            }
        }

        return $cells;
    }

    /** Books whose cover has no fingerprint yet, or changed since it was made. */
    public static function staleQuery()
    {
        return Book::query()
            ->whereNotNull('cover_image')->where('cover_image', '!=', '')
            ->where(function ($q) {
                $q->whereNull('cover_sig_of')->orWhereColumn('cover_sig_of', '!=', 'cover_image');
            });
    }

    /**
     * Make fingerprints for up to $limit books. A cover that cannot be read is marked as done
     * (cover_sig stays empty) so it is not tried again until the cover changes.
     */
    public static function build(int $limit = 60): array
    {
        $done = 0;
        $made = 0;
        foreach (self::staleQuery()->orderBy('id')->limit($limit)->get(['id', 'cover_image']) as $book) {
            $path = self::localPath($book->cover_image);
            $sig = $path ? self::fromFile($path) : null;
            Book::whereKey($book->id)->update(['cover_sig' => $sig, 'cover_sig_of' => $book->cover_image]);
            $done++;
            $made += $sig ? 1 : 0;
        }

        return ['done' => $done, 'made' => $made, 'remaining' => self::staleQuery()->count()];
    }
}
