<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\UserEbookLibrary;

/**
 * A reader's bookmarks in one book (user_ebook_library.bookmarks_data), oldest first.
 * Each: id, page, cfi, percent, title (the reader's own name for it), note, color, chapter, excerpt, v (file version), at (ms).
 */
final class EbookBookmarks
{
    public const MAX = 500;
    public const COLORS = ['blue', 'red', 'green', 'yellow', 'purple'];

    /** What the reader page may send. */
    public static function rules(): array
    {
        return [
            'bookmarks'           => 'nullable|array|max:' . self::MAX,
            'bookmarks.*'         => 'array',
            'bookmarks.*.id'      => ['required', 'string', 'regex:/^[A-Za-z0-9_.-]{1,40}$/', 'distinct'],
            'bookmarks.*.page'    => 'nullable|integer|min:1|max:100000',
            'bookmarks.*.cfi'     => 'nullable|string|max:500',
            'bookmarks.*.percent' => 'nullable|integer|min:0|max:100',
            'bookmarks.*.title'   => 'nullable|string|max:120',
            'bookmarks.*.note'    => 'nullable|string|max:1000',
            'bookmarks.*.color'   => 'nullable|in:' . implode(',', self::COLORS),
            'bookmarks.*.chapter' => 'nullable|string|max:200',
            'bookmarks.*.excerpt' => 'nullable|string|max:200',
            'bookmarks.*.v'       => 'nullable|string|max:40',
            'bookmarks.*.at'      => 'nullable|integer|min:0',
            'bookmark_ids'        => 'nullable|array|max:' . self::MAX,
            'bookmark_ids.*'      => 'string|max:40',
        ];
    }

    /** The list with every bookmark in today's shape; older ones had no id, or a page number as their name. */
    public static function of(?UserEbookLibrary $entry): array
    {
        $out = [];
        foreach ((array) ($entry?->bookmarks_data ?? []) as $b) {
            if (is_array($b)) {
                $b = self::one($b);
                $out[$b['id']] = $b;
            }
        }
        uasort($out, fn ($a, $b) => $a['at'] <=> $b['at']);

        return array_values($out);
    }

    /** Add, or change those that are there. False when the book would hold too many. */
    public static function put(UserEbookLibrary $entry, array $new): bool
    {
        $all = array_column(self::of($entry), null, 'id');
        $had = count($all);
        foreach ($new as $b) {
            $b['at'] = min((int) ($b['at'] ?? 0) ?: self::now(), self::now());
            $all[$b['id']] = self::one($b);
        }
        if (count($all) > self::MAX && count($all) > $had) {
            return false;
        }
        $entry->bookmarks_data = array_values($all);

        return true;
    }

    /** @param list<string> $ids */
    public static function drop(UserEbookLibrary $entry, array $ids): void
    {
        $entry->bookmarks_data = array_values(array_filter(self::of($entry), fn ($b) => !in_array($b['id'], $ids, true)));
    }

    /** The name shown for it. */
    public static function name(array $b): string
    {
        return $b['title'] ?: ($b['chapter'] ?: ($b['page'] ? 'পৃষ্ঠা ' . Bn::num($b['page']) : 'বুকমার্ক'));
    }

    private static function one(array $b): array
    {
        $title = trim((string) ($b['title'] ?? ''));
        $at = (int) ($b['at'] ?? 0);
        if (!$at && !empty($b['time']) && preg_match('/^\d{4}-/', (string) $b['time'])) {
            $at = (int) strtotime((string) $b['time']) * 1000;
        }

        return [
            'id'      => (string) (($b['id'] ?? '') ?: 'old_' . substr(md5(json_encode([$b['cfi'] ?? '', $b['page'] ?? '', $title, $b['time'] ?? ''])), 0, 16)),
            'page'    => ((int) ($b['page'] ?? 0)) ?: null,
            'cfi'     => ($b['cfi'] ?? null) ?: null,
            'percent' => isset($b['percent']) ? (int) $b['percent'] : null,
            'title'   => preg_match('/^পৃষ্ঠা\s*[\d০-৯]*$/u', $title) ? '' : $title,
            'note'    => trim((string) ($b['note'] ?? '')),
            'color'   => in_array($b['color'] ?? '', self::COLORS, true) ? $b['color'] : 'blue',
            'chapter' => trim((string) ($b['chapter'] ?? '')),
            'excerpt' => trim((string) ($b['excerpt'] ?? '')),
            'v'       => ($b['v'] ?? null) ?: null,
            'at'      => $at,
        ];
    }

    private static function now(): int
    {
        return (int) round(microtime(true) * 1000);
    }
}
