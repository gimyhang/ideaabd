<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identity documents (NID / passport scans) live on the private disk, never under public/storage,
 * so they open only through an admin route that checks permission. A stored value looks like
 * "private:documents/nid/abc.jpg"; older values without the prefix are files still on the public disk.
 */
final class PrivateDocs
{
    public const PREFIX = 'private:';

    /** What an identity document upload may be: pictures or a PDF, nothing a browser would run. */
    public const RULE = 'file|mimes:jpeg,jpg,png,webp,pdf|max:10240';

    public static function store(UploadedFile $file, string $folder = 'documents/nid'): string
    {
        $small = self::optimized($file);
        if ($small !== null) {
            $path = $folder . '/' . \Illuminate\Support\Str::random(40) . '.jpg';
            $path = Storage::disk('local')->put($path, $small) ? $path : false;
        } else {
            $path = $file->store($folder, 'local');
        }
        throw_unless($path, \RuntimeException::class, 'Identity document could not be stored.');
        return self::PREFIX . $path;
    }

    /** Longest side of a stored picture: enough to read every line of an identity card. */
    private const MAX_SIDE = 2000;

    /**
     * A smaller, upright JPEG copy of an uploaded picture, without the camera's location data.
     * Null keeps the upload as it is: a PDF, an unreadable or huge picture, or one already small.
     */
    private static function optimized(UploadedFile $file): ?string
    {
        $source = $file->getRealPath();
        $info = $source ? @getimagesize($source) : false;
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] * $info[1] > 24_000_000) {
            return null;
        }
        $image = @imagecreatefromstring((string) file_get_contents($source));
        if (!$image) {
            return null;
        }

        $turn = 0;
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $turn = [3 => 180, 6 => -90, 8 => 90][(int) (@exif_read_data($source)['Orientation'] ?? 1)] ?? 0;
        }

        $scale = min(1, self::MAX_SIDE / max($info[0], $info[1]));
        $width = max(1, (int) round($info[0] * $scale));
        $height = max(1, (int) round($info[1] * $scale));
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));   // transparent parts print white
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
        if ($turn) {
            $canvas = imagerotate($canvas, $turn, 0);
        }

        ob_start();
        imagejpeg($canvas, null, 85);
        $jpeg = (string) ob_get_clean();

        return $jpeg !== '' && ($turn || $scale < 1 || strlen($jpeg) < $file->getSize()) ? $jpeg : null;
    }

    public static function isPrivate(?string $stored): bool
    {
        return is_string($stored) && str_starts_with($stored, self::PREFIX);
    }

    /** Moves a file still on the public disk to the private one; returns the value to keep. */
    public static function secure(?string $stored): ?string
    {
        if (! $stored || self::isPrivate($stored)) {
            return $stored;
        }
        $path = ltrim($stored, '/');
        if (! preg_match('~^(?:documents/nid|kyc_documents)/~', $path) || str_contains($path, '..') || str_contains($path, '\\')) {
            return $stored;
        }
        $target = 'documents/legacy/' . $path;
        $private = Storage::disk('local');
        $public = Storage::disk('public');
        if (! $public->exists($path)) {
            return $private->exists($target) ? self::PREFIX . $target : $stored;
        }
        $contents = $public->get($path);
        throw_unless(is_string($contents) && $private->put($target, $contents), \RuntimeException::class, 'Identity document could not be moved.');
        throw_unless($public->delete($path), \RuntimeException::class, 'Identity document could not be made private.');

        return self::PREFIX . $target;
    }

    /** Only serve private identity documents in formats the registration form accepts. */
    public static function mimeType(?string $stored): string
    {
        abort_unless(self::isPrivate($stored), 404);
        $path = substr($stored, strlen(self::PREFIX));
        abort_unless(preg_match('~^documents/(?:nid|legacy)/~', $path) && ! str_contains($path, '..') && ! str_contains($path, '\\') && Storage::disk('local')->exists($path), 404);
        $mime = Storage::disk('local')->mimeType($path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true), 415);
        return $mime;
    }

    public static function response(?string $stored): Response
    {
        $mime = self::mimeType($stored);
        $path = substr($stored, strlen(self::PREFIX));
        return Storage::disk('local')->response($path, 'identity-document.' . match ($mime) {
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf',
        }, [
            'Content-Type'           => $mime,
            'Cache-Control'          => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; object-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'",
            'X-Robots-Tag'           => 'noindex, nofollow',
        ], 'inline');
    }
}
