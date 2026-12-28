<?php

namespace App\Support;

/** Turns a drawn or uploaded signature into a clean PNG of our own making: nothing hidden in the sent file survives. */
class SignatureImage
{
    private const WIDTH = 900;

    private const HEIGHT = 300;

    /** A PNG sent by the signature box. @return string|null data URI; null when it is not a picture or nothing is drawn on it */
    public static function fromDataUri(string $uri): ?string
    {
        if (!str_starts_with($uri, 'data:image/png;base64,')) {
            return null;
        }
        $bytes = base64_decode(substr($uri, 22), true);

        return $bytes ? self::clean($bytes, [IMAGETYPE_PNG], 1200, 600, false) : null;
    }

    /** A photo or scan of a signature on white paper: the paper is made transparent. */
    public static function fromFile(string $path): ?string
    {
        $bytes = @file_get_contents($path);

        return $bytes ? self::clean($bytes, [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], 5000, 5000, true) : null;
    }

    private static function clean(string $bytes, array $types, int $maxW, int $maxH, bool $dropPaper): ?string
    {
        $size = @getimagesizefromstring($bytes);
        if (!$size || !in_array($size[2], $types, true) || $size[0] < 20 || $size[1] < 10 || $size[0] > $maxW || $size[1] > $maxH) {
            return null;
        }
        if (!$source = @imagecreatefromstring($bytes)) {
            return null;
        }
        $scale = min(1, self::WIDTH / $size[0], self::HEIGHT / $size[1]);
        [$w, $h] = [max(1, (int) round($size[0] * $scale)), max(1, (int) round($size[1] * $scale))];
        $out = imagecreatetruecolor($w, $h);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopyresampled($out, $source, 0, 0, 0, 0, $w, $h, $size[0], $size[1]);
        imagedestroy($source);

        $ink = 0;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($out, $x, $y);
                $alpha = ($c >> 24) & 127;
                $light = ((($c >> 16) & 255) * 3 + (($c >> 8) & 255) * 6 + ($c & 255)) / 10;
                if ($dropPaper && $alpha < 127 && $light > 150) {
                    // paper disappears, the edge of the ink fades out
                    $alpha = max($alpha, $light > 200 ? 127 : (int) (127 * ($light - 150) / 50));
                    imagesetpixel($out, $x, $y, ($alpha << 24) | ($c & 0xFFFFFF));
                }
                $ink += $alpha < 90 && $light < 200 ? 1 : 0;
            }
        }
        // an empty box, or a picture that is all one dark area, is not a signature
        if ($ink < 40 || $ink > $w * $h * 0.6) {
            imagedestroy($out);

            return null;
        }
        ob_start();
        imagepng($out, null, 9);
        $png = ob_get_clean();
        imagedestroy($out);

        return 'data:image/png;base64,' . base64_encode($png);
    }
}
