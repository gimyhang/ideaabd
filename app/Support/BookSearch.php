<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Search, alphabetical order and the letter bar of the admin book list (admin/books).
 *
 * Search: every word must match somewhere — title (Bangla or English), subtitle, author, translator,
 * editor, publisher, category, subject (genre), tag, Idea serial, SKU or ISBN — in whichever way the
 * Bangla is stored (BanglaText). Order: by title, English title, author, publisher, category or subject,
 * Bangla names first in alphabet order (অ … হ) or English first (A … Z).
 */
final class BookSearch
{
    public const OWN_PUBLISHER = 2;
    public const OWN_NAME = 'আইডিয়া প্রকাশন';

    /** sort key => label for the select (the alphabetical ones also drive the letter bar). */
    public const SORTS = [
        'relevance'        => 'সবচেয়ে মিল',
        'latest'           => 'নতুন আগে',
        'oldest'           => 'পুরোনো আগে',
        'title_asc'        => 'নাম: অ → হ',
        'title_desc'       => 'নাম: হ → অ',
        'title_en'         => 'English name: A → Z',
        'author_asc'       => 'লেখক: অ → হ',
        'publisher_asc'    => 'প্রকাশক: অ → হ',
        'category_asc'     => 'ক্যাটাগরি: অ → হ',
        'genre_asc'        => 'বিষয়: অ → হ',
        'idea_serial_asc'  => 'সিরিয়াল ↑',
        'idea_serial_desc' => 'সিরিয়াল ↓',
        'price_low'        => 'দাম ↑',
        'price_high'       => 'দাম ↓',
        'sales_high'       => 'বেশি বিক্রি',
        'stock_low'        => 'স্টক ↑',
        'stock_high'       => 'স্টক ↓',
        'discount_high'    => 'বেশি ছাড়',
    ];

    /** Which name the letter bar looks at, for each alphabetical order. */
    public const LETTER_FIELDS = [
        'title_en'      => 'en',
        'author_asc'    => 'author',
        'publisher_asc' => 'publisher',
        'category_asc'  => 'category',
        'genre_asc'     => 'genre',
    ];

    public const LETTER_LABELS = ['title' => 'নামের', 'en' => 'English name', 'author' => 'লেখকের', 'publisher' => 'প্রকাশকের', 'category' => 'ক্যাটাগরির', 'genre' => 'বিষয়ের'];

    public const LETTERS_BN = ['অ', 'আ', 'ই', 'ঈ', 'উ', 'ঊ', 'ঋ', 'এ', 'ঐ', 'ও', 'ঔ', 'ক', 'খ', 'গ', 'ঘ', 'ঙ', 'চ', 'ছ', 'জ', 'ঝ', 'ঞ', 'ট', 'ঠ', 'ড', 'ঢ', 'ণ', 'ত', 'থ', 'দ', 'ধ', 'ন', 'প', 'ফ', 'ব', 'ভ', 'ম', 'য', 'র', 'ল', 'শ', 'ষ', 'স', 'হ', 'ড়', 'ঢ়', 'য়'];

    public static function lettersEn(): array
    {
        return range('A', 'Z');
    }

    public static function letterField(string $sort): string
    {
        return self::LETTER_FIELDS[$sort] ?? 'title';
    }

    /* ------------------------------------------------------------------ search */

    public static function search(Builder $query, string $term): void
    {
        $words = BanglaText::words($term);
        if (! $words) {
            return;
        }
        $genres = Schema::hasTable('genres');

        foreach ($words as $word) {
            $likes = array_map(fn ($v) => '%' . self::escape($v) . '%', BanglaText::spellings($word));
            $own = mb_strlen($word) >= 3 && (str_contains('idea prokashon prakashon', $word) || str_contains(self::OWN_NAME, $word) || str_contains('আইডিয়া', $word));

            $query->where(function ($w) use ($likes, $genres, $own) {
                foreach ($likes as $like) {
                    foreach (['title', 'title_en', 'subtitle', 'author_name', 'translator_name', 'editor_name', 'isbn', 'sku', 'idea_serial_no', 'slug'] as $col) {
                        $w->orWhere('books.' . $col, 'like', $like);
                    }
                    // an ISBN typed without its dashes
                    $w->orWhereRaw("REPLACE(books.isbn, '-', '') like ?", [$like])
                      ->orWhereHas('publisher', fn ($p) => $p->where('name', 'like', $like))
                      ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $like))
                      ->orWhereHas('authorLink', fn ($a) => $a->where('name', 'like', $like))
                      ->orWhereHas('authors', fn ($a) => $a->where('name', 'like', $like))
                      ->orWhereHas('tags', fn ($t) => $t->where('name', 'like', $like));
                    $w->orWhere('books.genre_category', 'like', $like);
                    if ($genres) {
                        $w->orWhereIn('books.genre_category', DB::table('genres')->select('slug')->where('name_bn', 'like', $like)->orWhere('name_en', 'like', $like));
                    }
                }
                if ($own) {
                    // Idea's own books carry no publisher, or Idea's id (Book::is_idea_prokashon)
                    $w->orWhereNull('books.publisher_id')->orWhere('books.publisher_id', self::OWN_PUBLISHER);
                }
            });
        }
    }

    /** Closest titles first: the whole search as the title, then titles that start with it, then the rest. */
    public static function byRelevance(Builder $query, string $term): void
    {
        $t = BanglaText::fold($term);
        $e = self::escape($t);
        $query->orderByRaw('CASE WHEN LOWER(books.title) = ? THEN 0 WHEN LOWER(books.title) LIKE ? THEN 1 WHEN LOWER(books.title) LIKE ? THEN 2 ELSE 3 END', [$t, $e . '%', '%' . $e . '%'])
            ->orderBy('books.title');
    }

    /* ------------------------------------------------------------------ alphabetical order */

    /**
     * Name to sort on, as SQL, with its bindings. Books with no such name go last; Bangla names come
     * before English ones (English first for the English-title order).
     */
    public static function nameSql(string $field): array
    {
        return match ($field) {
            'en'        => ["COALESCE(NULLIF(books.title_en, ''), books.title)", []],
            'author'    => ["COALESCE(NULLIF(books.author_name, ''), (SELECT a.name FROM authors a WHERE a.id = books.author_link_id))", []],
            'publisher' => ['(CASE WHEN books.publisher_id IS NULL OR books.publisher_id = ? THEN ? ELSE (SELECT p.name FROM publishers p WHERE p.id = books.publisher_id) END)', [self::OWN_PUBLISHER, self::OWN_NAME]],
            'category'  => ['(SELECT c.name FROM categories c WHERE c.id = books.category_id)', []],
            'genre'     => Schema::hasTable('genres')
                ? ["COALESCE((SELECT COALESCE(NULLIF(g.name_bn, ''), g.name_en) FROM genres g WHERE g.slug = books.genre_category), NULLIF(books.genre_category, ''))", []]
                : ["NULLIF(books.genre_category, '')", []],
            default     => ['books.title', []],
        };
    }

    public static function alphabetical(Builder $query, string $field, bool $desc = false): void
    {
        [$name, $b] = self::nameSql($field);
        $dir = $desc ? 'DESC' : 'ASC';
        $banglaFirst = $field !== 'en';

        $query->orderByRaw("CASE WHEN {$name} IS NULL OR {$name} = '' THEN 1 ELSE 0 END", array_merge($b, $b))
            ->orderByRaw('CASE WHEN ' . self::isBangla($name) . ' THEN ' . ($banglaFirst ? 0 : 1) . ' ELSE ' . ($banglaFirst ? 1 : 0) . ' END', $b)
            ->orderByRaw("{$name} {$dir}", $b);
        if ($field !== 'title') {
            // same name: by title, Bangla titles first
            $query->orderByRaw('CASE WHEN ' . self::isBangla('books.title') . ' THEN 0 ELSE 1 END')->orderBy('books.title');
        }
    }

    /** SQL: the text starts with a Bangla letter (Unicode block U+0980–U+09FF). */
    private static function isBangla(string $expr): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "unicode(substr({$expr}, 1, 1)) BETWEEN 2432 AND 2559"
            // ORD() gives a UTF-8 character's bytes as one number: U+0980 = E0 A6 80, U+09FF = E0 A7 BF
            : "ORD(SUBSTRING({$expr}, 1, 1)) BETWEEN 14722688 AND 14722751";
    }

    /* ------------------------------------------------------------------ letter bar */

    /** Books whose name (title, English title, author, …) starts with the letter; "#" = with a digit. */
    public static function startsWith(Builder $query, string $field, string $letter): void
    {
        [$name, $b] = self::nameSql($field);
        if ($letter === '#') {
            $digits = array_merge(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']);
            $query->where(function ($w) use ($name, $b, $digits) {
                foreach ($digits as $d) {
                    $w->orWhereRaw("{$name} LIKE ?", array_merge($b, [$d . '%']));
                }
            });

            return;
        }
        $query->where(function ($w) use ($name, $b, $letter) {
            foreach (BanglaText::spellings(BanglaText::fold($letter)) as $spelling) {
                $w->orWhereRaw("{$name} LIKE ?", array_merge($b, [self::escape($spelling) . '%']));
            }
        });
    }

    public static function validLetter(?string $letter): ?string
    {
        $letter = trim((string) $letter);
        if ($letter === '#') {
            return '#';
        }
        $upper = mb_strtoupper($letter);

        return in_array($letter, self::LETTERS_BN, true) ? $letter : (in_array($upper, self::lettersEn(), true) ? $upper : null);
    }

    private static function escape(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
