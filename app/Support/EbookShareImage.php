<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Modules\Ebook\Models\Ebook;

/**
 * The picture Facebook or WhatsApp shows for an e-book that has no cover (1200 × 630): title and author on a
 * coloured board. Drawn once and kept outside the public folder; drawn again when the title or author changes.
 */
final class EbookShareImage
{
    public static function path(Ebook $e): ?string
    {
        if (!BanglaGd::available()) {
            return null;
        }
        $title = trim((string) $e->title);
        $by = trim((string) ($e->author?->name ?: $e->author_name));
        $dir = storage_path('app/ebook-share');
        $target = $dir . '/' . $e->id . '-' . substr(md5($title . '|' . $by), 0, 12) . '.png';
        if (is_file($target)) {
            return $target;
        }
        try {
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                return null;
            }
            $img = imagecreatetruecolor(1200, 630);
            for ($y = 0; $y < 630; $y++) {
                $t = $y / 629;
                imagefilledrectangle($img, 0, $y, 1199, $y, imagecolorallocate($img, (int) (53 - 28 * $t), (int) (103 - 50 * $t), (int) (204 - 92 * $t)));
            }
            imagefilledrectangle($img, 0, 0, 26, 629, imagecolorallocatealpha($img, 0, 0, 0, 90));      // spine
            imagefilledrectangle($img, 27, 0, 29, 629, imagecolorallocatealpha($img, 255, 255, 255, 100));
            $white = imagecolorallocate($img, 255, 255, 255);
            $soft = imagecolorallocate($img, 214, 226, 250);
            $lines = BanglaGd::wrap(62, $title, 1010, 3);
            $y = 300 - (count($lines) - 1) * 50;
            foreach ($lines as $line) {
                BanglaGd::draw($img, 62, 95, $y, $white, $line);
                $y += 104;
            }
            if ($by !== '') {
                BanglaGd::draw($img, 34, 97, $y, $soft, BanglaGd::wrap(34, $by, 1000, 1)[0] ?? '');
            }
            BanglaGd::draw($img, 27, 97, 570, $soft, 'ই-বুক • আইডিয়া প্রকাশন');
            $tmp = $target . '.' . getmypid() . '.tmp';
            $ok = imagepng($img, $tmp, 6) && @rename($tmp, $target);
            imagedestroy($img);
            if (!$ok) {
                @unlink($tmp);

                return null;
            }
            foreach (glob($dir . '/' . $e->id . '-*.png') ?: [] as $old) {
                if ($old !== $target) @unlink($old);
            }

            return $target;
        } catch (\Throwable $ex) {
            Log::warning('EbookShareImage #' . $e->id . ': ' . $ex->getMessage());

            return null;
        }
    }
}
