<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\ImageOptimizerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When a book's cover, look-inside pages or sample PDF are replaced, the old files are removed from disk.
 *
 * A file is only removed when it is one of our own uploads (under storage "books/…") and no other book or
 * e-book still points at it: covers are sometimes shared by a book and its e-book, and a shipped asset
 * (a default cover, a placeholder) is never touched.
 */
final class BookFiles
{
    /** Columns that hold uploaded files. */
    public const COLUMNS = ['cover_image', 'look_inside_images', 'sample_pdf_path'];

    /** Upload folders a replaced file may be removed from. */
    private const OWN_FOLDERS = ['books/'];

    /**
     * Every path a column value holds: a single path, a JSON list, or a comma separated list.
     *
     * @return list<string>
     */
    public static function paths(mixed $value): array
    {
        if (is_array($value)) {
            $list = $value;
        } else {
            $value = trim((string) $value);
            if ($value === '') {
                return [];
            }
            $decoded = str_starts_with($value, '[') ? json_decode($value, true) : null;
            $list = is_array($decoded) ? $decoded : (str_contains($value, ',') && ! str_starts_with($value, 'data:') ? explode(',', $value) : [$value]);
        }

        return array_values(array_unique(array_filter(array_map(fn ($p) => trim((string) $p), $list))));
    }

    /** "storage/books/covers/a.webp", "/storage/…" or our own full URL → "books/covers/a.webp"; null when not ours. */
    public static function ownRelativePath(string $path): ?string
    {
        if (str_starts_with($path, 'data:')) {
            return null;
        }
        if (preg_match('~^https?://~i', $path)) {
            $host = parse_url($path, PHP_URL_HOST);
            $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
            if (! $host || ! in_array(strtolower($host), array_filter([strtolower((string) $appHost), strtolower((string) request()?->getHost())]), true)) {
                return null;                                     // somebody else's server
            }
            $path = (string) parse_url($path, PHP_URL_PATH);
        }

        $rel = ltrim(str_replace('\\', '/', $path), '/');
        if (str_starts_with($rel, 'storage/')) {
            $rel = substr($rel, 8);
        }
        if (str_contains($rel, '..')) {
            return null;
        }
        foreach (self::OWN_FOLDERS as $folder) {
            if (str_starts_with($rel, $folder)) {
                return $rel;
            }
        }

        return null;
    }

    /**
     * Remove the files $old held that $new no longer holds.
     *
     * @return int files removed
     */
    public static function removeReplaced(mixed $old, mixed $new, int $bookId): int
    {
        $keep = array_filter(array_map([self::class, 'ownRelativePath'], self::paths($new)));
        $removed = 0;

        foreach (self::paths($old) as $path) {
            $rel = self::ownRelativePath($path);
            if (! $rel || in_array($rel, $keep, true) || self::usedElsewhere($rel, $bookId)) {
                continue;
            }
            if (ImageOptimizerService::deleteImageFile($rel)) {
                $removed++;
            }
        }

        return $removed;
    }

    /** Does any other book (deleted ones too, they can be restored) or any e-book still use this file? */
    public static function usedElsewhere(string $rel, int $bookId): bool
    {
        $name = basename($rel);
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $name) . '%';

        $books = DB::table('books')->where('id', '!=', $bookId)
            ->where(function ($q) use ($like) {
                foreach (array_filter(self::COLUMNS, fn ($c) => Schema::hasColumn('books', $c)) as $col) {
                    $q->orWhere($col, 'like', $like);
                }
            })
            ->exists();
        if ($books) {
            return true;
        }

        return Schema::hasTable('ebooks') && Schema::hasColumn('ebooks', 'cover_image')
            && DB::table('ebooks')->where('cover_image', 'like', $like)->exists();
    }
}
