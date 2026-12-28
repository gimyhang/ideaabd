<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Modules\Author\Models\Author;
use Modules\Book\Models\Category;
use Modules\Ebook\Models\Ebook;
use Modules\Publisher\Models\Publisher;

/**
 * Filters, search, order and filter menus of the e-book catalogue (/ebooks).
 *
 * The address is read once by filters(): anything that is not plain text (?search[]=a) is dropped, and the
 * older addresses (?format=free, ?discount_min=1, ?filter=premium) are understood as the new ones.
 */
final class EbookCatalogue
{
    public const KEYS = ['search', 'category', 'author', 'publisher', 'format', 'price', 'sort'];

    public const FORMATS = ['epub' => 'EPUB', 'pdf' => 'PDF'];
    public const PRICES = ['free' => 'ফ্রি', 'paid' => 'পেইড', 'sale' => 'ছাড়ে'];
    public const SORTS = [
        'latest'      => 'নতুন আগে',
        'popular'     => 'বেশি পড়া',
        'bestselling' => 'বেশি বিক্রি',
        'rating'      => 'ভালো রেটিং',
        'price_low'   => 'কম দাম আগে',
        'price_high'  => 'বেশি দাম আগে',
    ];

    /** @var array<int, array{id:int,parent:?int,name:string,slug:string,active:bool}>|null */
    private ?array $tree = null;

    /** @param array<string, string> $f */
    public function __construct(public readonly array $f)
    {
    }

    public static function fromRequest(Request $request): self
    {
        $s = function (string $key, int $max = 120) use ($request): string {
            $v = $request->query($key);

            return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
        };
        $format = strtolower($s('format'));
        $price = strtolower($s('price'));
        $filter = strtolower($s('filter'));
        $sort = $s('sort');

        return new self([
            'search'    => $s('search') !== '' ? $s('search') : $s('q'),
            'category'  => $s('category'),
            'author'    => $s('author'),
            'publisher' => $s('publisher'),
            'format'    => isset(self::FORMATS[$format]) ? $format : '',
            'price'     => match (true) {
                isset(self::PRICES[$price])                => $price,
                isset(self::PRICES[$format])               => $format,
                (int) $s('discount_min') > 0               => 'sale',
                $filter === 'free'                         => 'free',
                in_array($filter, ['premium', 'paid'], true) => 'paid',
                default                                    => '',
            },
            'sort'      => isset(self::SORTS[$sort]) ? $sort : '',
        ]);
    }

    public function browsing(): bool
    {
        return implode('', $this->f) !== '';
    }

    /** Address of the catalogue with these filters changed ('' takes one off). */
    public function url(array $change = []): string
    {
        return route('ebook.index', array_filter(array_merge($this->f, $change), fn ($v) => $v !== ''));
    }

    // ── query ────────────────────────────────────────────────────────────────────────────────────────────────

    /** Apply every filter (but one: the menu of a filter counts what its other choices would give). */
    public function apply(Builder $q, ?string $except = null): Builder
    {
        foreach (['category', 'author', 'publisher', 'format', 'price', 'search'] as $key) {
            if ($key !== $except && $this->f[$key] !== '') {
                $this->{'by' . ucfirst($key)}($q, $this->f[$key]);
            }
        }

        return $q;
    }

    private function byCategory(Builder $q, string $val): void
    {
        $id = $this->categoryId($val);
        $id ? $q->whereIn('ebooks.category_id', $this->withDescendants($id)) : $q->whereRaw('1 = 0');
    }

    private function byAuthor(Builder $q, string $val): void
    {
        $a = $this->author($val);
        $q->where(function ($w) use ($a, $val) {
            if ($a) {
                $w->where('ebooks.author_id', $a->id)->orWhere('ebooks.author_name', $a->name);
            } else {
                foreach (self::likes(BanglaText::fold($val)) as $like) {
                    $w->orWhere('ebooks.author_name', 'like', $like)->orWhereHas('author', fn ($x) => $x->where('name', 'like', $like));
                }
            }
        });
    }

    private function byPublisher(Builder $q, string $val): void
    {
        $p = $this->publisher($val);
        $p ? $q->where('ebooks.publisher_id', $p->id) : $q->whereRaw('1 = 0');
    }

    private function byFormat(Builder $q, string $val): void
    {
        $val === 'epub'
            ? $q->where(fn ($w) => $w->where(fn ($x) => $x->whereNotNull('epub_file_path')->where('epub_file_path', '!=', ''))->orWhere('file_type', 'epub')->orWhere('file_path', 'like', '%.epub'))
            : $q->where(fn ($w) => $w->where('file_type', 'pdf')->orWhere('file_path', 'like', '%.pdf'));
    }

    private function byPrice(Builder $q, string $val): void
    {
        match ($val) {
            'free' => self::free($q),
            'paid' => $q->where('price', '>', 0)->where(fn ($w) => $w->whereNull('discount_price')->orWhere('discount_price', '>', 0)),
            'sale' => self::sale($q),
        };
    }

    public static function free(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w->where('price', '<=', 0)->orWhere('discount_price', '=', 0));
    }

    public static function sale(Builder $q): Builder
    {
        return $q->where('discount_price', '>', 0)->whereColumn('discount_price', '<', 'price');
    }

    /** Every word must appear somewhere in the book's details, in whichever way the Bangla is stored. */
    private function bySearch(Builder $q, string $term): void
    {
        foreach (BanglaText::words($term, 6) as $word) {
            $this->word($q, $word);
        }
    }

    private function word(Builder $q, string $word, string $boolean = 'and'): void
    {
        $q->where(function ($w) use ($word) {
            foreach (self::likes($word) as $like) {
                foreach (['title', 'subtitle', 'author_name', 'translator_name', 'editor_name', 'rewriter_name', 'isbn', 'description'] as $col) {
                    $w->orWhere('ebooks.' . $col, 'like', $like);
                }
                foreach (['author', 'publisher', 'category'] as $rel) {
                    $w->orWhereHas($rel, fn ($x) => $x->where('name', 'like', $like));
                }
            }
        }, null, null, $boolean);
    }

    /** @return array<int, string> LIKE patterns; % and _ typed by the visitor are ordinary letters. */
    private static function likes(string $word): array
    {
        return array_map(fn ($v) => '%' . addcslashes($v, '%_\\') . '%', BanglaText::spellings($word));
    }

    /** Titles that match any one word of the search: shown when nothing matches all of them. */
    public function near(Builder $q): Builder
    {
        $words = array_filter(BanglaText::words($this->f['search'], 6), fn ($w) => mb_strlen($w) >= 3);

        return $words
            ? $q->where(function ($outer) use ($words) {
                foreach ($words as $w) {
                    $this->word($outer, $w, 'or');
                }
            })
            : $q->whereRaw('1 = 0');
    }

    /** Order of the list. Equal books always keep the same order, so no book repeats or goes missing between pages. */
    public function order(Builder $q): Builder
    {
        $pay = 'CASE WHEN ebooks.discount_price IS NOT NULL AND ebooks.discount_price < ebooks.price THEN ebooks.discount_price ELSE ebooks.price END';
        match ($this->f['sort']) {
            'price_low'   => $q->orderByRaw("$pay asc"),
            'price_high'  => $q->orderByRaw("$pay desc"),
            'bestselling' => $q->orderByDesc('sales_count'),
            'popular'     => $q->orderByDesc('read_count'),
            // a few reviews count for less than many: every book starts with five imagined 3.5-star reviews
            'rating'      => SchemaCache::has('reviews')
                ? $q->orderByRaw('(SELECT (COALESCE(SUM(r.rating), 0) + 17.5) / (COUNT(r.id) + 5) FROM reviews r WHERE r.ebook_id = ebooks.id AND r.is_approved = 1) desc')
                : null,
            default       => null,
        };

        return $q->orderByDesc('ebooks.id');
    }

    // ── what the address names ───────────────────────────────────────────────────────────────────────────────

    /** False when the address names a category, author or publisher that does not exist. */
    public function exists(): bool
    {
        return ($this->f['category'] === '' || $this->categoryId($this->f['category']))
            && ($this->f['publisher'] === '' || $this->publisher($this->f['publisher']));
    }

    private function author(string $val): ?Author
    {
        return once(fn () => Author::where('slug', $val)->orWhere('id', ctype_digit($val) ? (int) $val : 0)->first());
    }

    private function publisher(string $val): ?Publisher
    {
        return once(fn () => Publisher::where('slug', $val)->orWhere('id', ctype_digit($val) ? (int) $val : 0)->first());
    }

    private function tree(): array
    {
        return $this->tree ??= SchemaCache::has('categories')
            ? Category::orderBy('sort_order')->orderBy('id')->get(['id', 'parent_id', 'name', 'slug', 'is_active'])
                ->mapWithKeys(fn ($c) => [$c->id => ['id' => $c->id, 'parent' => $c->parent_id ? (int) $c->parent_id : null, 'name' => (string) $c->name, 'slug' => (string) ($c->slug ?: $c->id), 'active' => (bool) $c->is_active]])->all()
            : [];
    }

    private function categoryId(string $val): ?int
    {
        foreach ($this->tree() as $c) {
            if ($c['slug'] === $val || (string) $c['id'] === $val) {
                return $c['id'];
            }
        }

        return null;
    }

    /** @return array<int, int> */
    private function withDescendants(int $id): array
    {
        $ids = [$id];
        for ($i = 0; $i < count($ids); $i++) {
            foreach ($this->tree() as $c) {
                if ($c['parent'] === $ids[$i] && !in_array($c['id'], $ids, true)) {
                    $ids[] = $c['id'];
                }
            }
        }

        return $ids;
    }

    /** The chosen filters in words: key => label (for the chips, the heading and the page title). */
    public function chosen(): array
    {
        $f = $this->f;
        $cat = $f['category'] !== '' ? $this->categoryId($f['category']) : null;

        return array_filter([
            'search'    => $f['search'] !== '' ? '“' . $f['search'] . '”' : '',
            'category'  => $f['category'] !== '' ? ($cat ? $this->tree()[$cat]['name'] : $f['category']) : '',
            'author'    => $f['author'] !== '' ? ($this->author($f['author'])?->name ?? $f['author']) : '',
            'publisher' => $f['publisher'] !== '' ? ($this->publisher($f['publisher'])?->name ?? $f['publisher']) : '',
            'format'    => self::FORMATS[$f['format']] ?? '',
            'price'     => self::PRICES[$f['price']] ?? '',
        ], fn ($v) => $v !== '');
    }

    // ── menus ────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * The filter menus. Every number is what that choice gives together with the other filters already chosen.
     *
     * @return array<int, array{key:string,label:string,icon:string,value:string,find:bool,items:array}>
     */
    public function menus(): array
    {
        $base = fn (string $except) => $this->apply(Ebook::query()->where('ebooks.is_active', true), $except);
        $chosen = $this->chosen();
        $menus = [];
        $add = function (string $key, string $label, string $icon, Collection $rows, int $all) use (&$menus, $chosen) {
            if ($rows->isEmpty() && $this->f[$key] === '') {
                return;
            }
            $menus[] = ['key' => $key, 'label' => $label, 'icon' => $icon, 'value' => $chosen[$key] ?? 'সব', 'find' => $rows->count() > 8, 'items' => $rows
                ->map(fn ($r) => $r + ['child' => false, 'url' => $this->url([$key => $r['val']])])
                ->prepend(['name' => 'সব', 'val' => '', 'count' => $all, 'on' => $this->f[$key] === '', 'url' => $this->url([$key => '']), 'child' => false])->all()];
        };

        $byCat = $base('category')->toBase()->selectRaw('category_id, COUNT(*) as n')->groupBy('category_id')->pluck('n', 'category_id');
        $add('category', 'বিষয়', 'fa-layer-group', $this->categoryRows($byCat), (int) $byCat->sum());

        $f = $base('format');
        $formats = collect(self::FORMATS)->map(function ($name, $val) use ($f) {
            $q = clone $f;
            $this->byFormat($q, $val);

            return ['name' => $name, 'val' => $val, 'count' => $q->count(), 'on' => $this->f['format'] === $val];
        })->values();
        $add('format', 'ফরম্যাট', 'fa-file-lines', $formats, (clone $f)->count());

        $p = $base('price');
        $prices = collect(self::PRICES)->map(function ($name, $val) use ($p) {
            $q = clone $p;
            $this->byPrice($q, $val);

            return ['name' => $name, 'val' => $val, 'count' => $q->count(), 'on' => $this->f['price'] === $val];
        })->values();
        $add('price', 'দাম', 'fa-tag', $prices, (clone $p)->count());

        // the writer's name as the books show it: a linked author, or only a name typed on the book
        $rows = $base('author')->toBase()->leftJoin('authors', 'authors.id', '=', 'ebooks.author_id')
            ->selectRaw('authors.name as linked, authors.slug as slug, ebooks.author_name as typed, COUNT(*) as n')
            ->groupBy('authors.name', 'authors.slug', 'ebooks.author_name')->get();
        $me = BanglaText::fold($chosen['author'] ?? '');
        $authors = $rows->groupBy(fn ($r) => BanglaText::fold($r->linked ?: $r->typed))->reject(fn ($g, $k) => $k === '')
            ->map(fn ($g, $k) => ['name' => $g[0]->linked ?: $g[0]->typed, 'val' => (string) ($g->first(fn ($r) => $r->slug)?->slug ?: ($g[0]->linked ?: $g[0]->typed)), 'count' => (int) $g->sum('n'), 'on' => $k === $me])
            ->sortBy([['count', 'desc'], ['name', 'asc']])->take(80)->values();
        $add('author', 'লেখক', 'fa-feather', $authors, (int) $rows->sum('n'));

        $byPub = $base('publisher')->toBase()->whereNotNull('publisher_id')->selectRaw('publisher_id, COUNT(*) as n')->groupBy('publisher_id')->pluck('n', 'publisher_id');
        $pubs = Publisher::whereIn('id', $byPub->keys())->get(['id', 'name', 'slug'])
            ->map(fn ($x) => ['name' => $x->name, 'val' => (string) ($x->slug ?: $x->id), 'count' => (int) $byPub[$x->id], 'on' => in_array($this->f['publisher'], [(string) $x->slug, (string) $x->id], true)])
            ->toBase()->sortBy([['count', 'desc'], ['name', 'asc']])->take(80)->values();
        $add('publisher', 'প্রকাশক', 'fa-building', $pubs, $base('publisher')->count());

        return $menus;
    }

    /**
     * Every active category that holds an e-book, itself or in a sub-category at any depth, as a tree.
     * A category whose parent is hidden stands at the top level, so its books can still be found.
     */
    private function categoryRows(Collection $direct): Collection
    {
        $tree = $this->tree();
        $sum = [];
        foreach ($direct as $id => $n) {
            $at = (int) $id;
            for ($i = 0; $i < 10 && isset($tree[$at]); $i++) {
                $sum[$at] = ($sum[$at] ?? 0) + (int) $n;
                $at = (int) $tree[$at]['parent'];
            }
        }
        $current = $this->f['category'] !== '' ? $this->categoryId($this->f['category']) : null;
        $out = collect();
        $walk = function (?int $parent, int $depth) use (&$walk, $tree, $sum, $current, $out) {
            foreach ($tree as $c) {
                $shown = $c['active'] && isset($sum[$c['id']]);
                $parentShown = $c['parent'] && ($tree[$c['parent']]['active'] ?? false);
                if (!$shown || ($parent === null ? $parentShown : $c['parent'] !== $parent) || $depth > 5) {
                    continue;
                }
                $out->push(['name' => $c['name'], 'val' => $c['slug'], 'count' => $sum[$c['id']], 'on' => $current === $c['id'], 'child' => $depth > 0]);
                $walk($c['id'], $depth + 1);
            }
        };
        $walk(null, 0);

        return $out;
    }
}
