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
        return self::PREFIX . $file->store($folder, 'local');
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
        if (str_contains($path, '..') || ! Storage::disk('public')->exists($path)) {
            return $stored;
        }
        $target = 'documents/legacy/' . basename($path);
        Storage::disk('local')->put($target, Storage::disk('public')->get($path));
        Storage::disk('public')->delete($path);

        return self::PREFIX . $target;
    }

    /** Streams the document to an authorised viewer; never cached, never guessed as HTML. */
    public static function response(?string $stored): Response
    {
        abort_unless(self::isPrivate($stored), 404);
        $path = substr($stored, strlen(self::PREFIX));
        abort_if(str_contains($path, '..') || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, basename($path), [
            'Cache-Control'          => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'X-Robots-Tag'           => 'noindex, nofollow',
        ], 'inline');
    }
}
