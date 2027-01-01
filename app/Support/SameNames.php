<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\NameMerge;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Book\Models\Category;
use Modules\Publisher\Models\Publisher;
use Modules\SEO\Models\SeoRedirect;

/**
 * Publishers and categories written more than once. Names that differ only in spacing, hyphens or the way a letter was typed are
 * one name and are joined by themselves; names that only look alike are offered to the administrator. Whatever is moved is
 * written down, so a merge can be taken back. A publisher with an account of its own is never joined without the administrator:
 * the account would open the other one's books.
 */
final class SameNames
{
    public const KINDS = ['publisher' => 'প্রকাশনী', 'category' => 'ক্যাটাগরি'];

    private const MODELS = ['publisher' => Publisher::class, 'category' => Category::class];

    /** Everything that points at an entry. */
    private const LINKS = [
        'publisher' => ['books.publisher_id', 'ebooks.publisher_id', 'webzines.publisher_id', 'publisher_purchases.publisher_id', 'publisher_payments.publisher_id', 'supplier_payment_voids.publisher_id', 'fair_receipts.publisher_id'],
        'category'  => ['books.category_id', 'ebooks.category_id', 'publisher_purchase_items.category_id', 'categories.parent_id'],
    ];

    private const FILL = ['publisher' => ['logo', 'description', 'website', 'address', 'phone', 'email'], 'category' => ['icon_or_image', 'description']];

    /** Idea's own name as it has been typed. */
    private const OWN = ['আইডিয়া প্রকাশন', 'আইডিয়া প্রকাশনী', 'আইডিয়া প্রকাশনি', 'Idea Prokashon', 'Idea Prokashan', 'Idea Prokashoni', 'Idea Prokashan (আইডিয়া প্রকাশন)', 'আইডিয়া প্রকাশন (Idea Prokashon)'];

    /** Words that say "publisher" and nothing of which one. */
    private const PLAIN = ['প্রকাশন', 'প্রকাশনী', 'প্রকাশনি', 'প্রকাশনা', 'প্রকাশ', 'পাবলিকেশন', 'পাবলিকেশন্স', 'পাবলিশার্স', 'পাবলিশিং', 'লিমিটেড', 'লি', 'prokashon', 'prokashoni', 'prokashan', 'prokashani', 'publication', 'publications', 'publishers', 'publisher', 'publishing', 'limited', 'ltd'];

    public static function ready(): bool
    {
        return SchemaCache::has('name_merges');
    }

    public static function key(?string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', BanglaText::fold($name));
    }

    /** The same without the words every publisher has. */
    private static function loose(string $kind, ?string $name): string
    {
        $key = self::key($name);
        if ($kind !== 'publisher') {
            return $key;
        }
        $words = preg_split('/[^\p{L}\p{M}\p{N}]+/u', BanglaText::fold($name), -1, PREG_SPLIT_NO_EMPTY);
        $plain = array_map([BanglaText::class, 'fold'], self::PLAIN);
        $left = array_diff($words, $plain);

        return $left ? implode('', $left) : $key;
    }

    /** The entry that already has this name, before a second one is made. */
    public static function find(string $kind, ?string $name): ?Model
    {
        $name = trim((string) $name);
        $key = self::key($name);
        if ($key === '') {
            return null;
        }
        $model = self::MODELS[$kind];
        if ($kind === 'publisher' && self::ownName($name) && $own = Publisher::find(PosTerminal::OWN_PUBLISHER)) {
            return $own;
        }
        if ($same = $model::where('name', $name)->orderByDesc('is_active')->orderBy('id')->first()) {
            return $same;
        }
        $id = $model::orderByDesc('is_active')->orderBy('id')->pluck('name', 'id')->search(fn ($n) => self::key($n) === $key);

        return $id ? $model::find($id) : null;
    }

    public static function ownName(?string $name): bool
    {
        return in_array(self::key($name), array_map([self::class, 'key'], self::OWN), true);
    }

    /* ---------------- what is there twice ---------------- */

    /**
     * Groups of entries under one name, the one to keep first.
     *
     * @return Collection<int, object{kind: string, same: bool, auto: bool, rows: Collection}> same: one name; otherwise only alike
     */
    public static function groups(string $kind): Collection
    {
        $model = self::MODELS[$kind];
        $rows = $model::withCount('books')->get();
        if ($kind === 'publisher') {
            self::markAccounts($rows);
        }
        $rated = self::rated($kind);
        // what the administrator took apart again is not joined by itself
        $apart = self::ready() ? NameMerge::where('kind', $kind)->whereNotNull('undone_at')->pluck('from_id')->all() : [];
        $rows->each(function ($r) use ($kind, $rated) {
            $r->own = $kind === 'publisher' && (int) $r->id === PosTerminal::OWN_PUBLISHER;
            $r->rated = in_array((int) $r->id, $rated, true);
        });
        $ownThere = $rows->contains(fn ($r) => $r->own && self::ownName($r->name));
        $exact = fn ($r) => $ownThere && $kind === 'publisher' && self::ownName($r->name) ? 'own' : self::key($r->name);
        $order = fn (Collection $set) => $set->sortBy([['own', 'desc'], ['is_active', 'desc'], ['account', 'desc'], ['books_count', 'desc'], ['id', 'asc']])->values();

        $same = $rows->groupBy($exact)->filter(fn ($set, $key) => $key !== '' && $set->count() > 1)->map(function ($set) use ($kind, $order, $apart) {
            $set = $order($set);
            $others = $set->slice(1);

            return (object) ['kind' => $kind, 'same' => true, 'rows' => $set,
                'auto' => !$set->contains('rated', true) && !array_intersect($set->modelKeys(), $apart) && !$others->contains(fn ($r) => $r->account) && (!$set[0]->account || $set[0]->own)];
        })->values();
        if ($kind !== 'publisher') {
            return $same;
        }
        $alike = $rows->groupBy(fn ($r) => $ownThere && self::ownName($r->name) ? 'own' : self::loose($kind, $r->name))
            ->filter(fn ($set, $key) => $key !== '' && $set->groupBy($exact)->count() > 1)->map(fn ($set) => (object) ['kind' => $kind, 'same' => false, 'auto' => false, 'rows' => $order($set)])->values();

        return $same->concat($alike);
    }

    /** Which publishers belong to somebody's account (by its phone or e-mail). */
    private static function markAccounts(Collection $rows): void
    {
        $phones = $rows->pluck('phone')->filter()->flatMap(fn ($p) => [$p, PhoneNormalizer::toLocal($p), PhoneNormalizer::toE164($p)])->filter()->unique()->values()->all();
        $mails = $rows->pluck('email')->filter()->unique()->values()->all();
        $users = User::withTrashed()->where(fn ($q) => $q->whereIn('phone', $phones)->orWhereIn('email', $mails))->get(['phone', 'email']);
        $local = $users->pluck('phone')->filter()->map(fn ($p) => PhoneNormalizer::toLocal($p))->all();
        $mail = $users->pluck('email')->filter()->map(fn ($m) => mb_strtolower($m))->all();
        foreach ($rows as $r) {
            $r->account = ($r->phone && in_array(PhoneNormalizer::toLocal($r->phone), $local, true)) || ($r->email && in_array(mb_strtolower($r->email), $mail, true));
        }
    }

    /** Entries some seller has a special commission for. @return int[] */
    private static function rated(string $kind): array
    {
        if (!SchemaCache::hasColumn('seller_pay_plans', 'rates')) {
            return [];
        }

        return \App\Models\SellerPayPlan::whereNotNull('rates')->get(['id', 'rates'])->flatMap(fn ($p) => array_keys((array) ($p->rates[$kind === 'publisher' ? 'publishers' : 'categories'] ?? [])))->map('intval')->unique()->values()->all();
    }

    /* ---------------- joining ---------------- */

    /** Joins every name that is plainly the same one. Returns how many entries went away. */
    public static function mergeAll(): int
    {
        $n = 0;
        foreach (self::ready() ? array_keys(self::KINDS) : [] as $kind) {
            foreach (self::groups($kind)->where('auto', true) as $group) {
                $n += self::merge($kind, $group->rows[0]->id, $group->rows->slice(1)->modelKeys());
            }
        }

        return $n;
    }

    /** $from go into $to. Returns how many did. */
    public static function merge(string $kind, int $to, array $from): int
    {
        $model = self::MODELS[$kind];
        $n = DB::transaction(function () use ($kind, $to, $from, $model) {
            $keep = $model::lockForUpdate()->findOrFail($to);
            $n = 0;
            foreach ($model::whereKey(array_diff(array_map('intval', $from), [$to]))->orderBy('id')->lockForUpdate()->get() as $gone) {
                if ($kind === 'publisher' && (int) $gone->id === PosTerminal::OWN_PUBLISHER) {
                    throw new \DomainException('আইডিয়া প্রকাশনের মূল এন্ট্রিটিই রাখতে হবে।');
                }
                if ($kind === 'category' && $gone->slug === 'bibidh') {
                    throw new \DomainException('‘বিবিধ’ ক্যাটাগরিটিই রাখতে হবে।');
                }
                self::join($kind, $keep, $gone);
                $n++;
            }

            return $n;
        });
        self::forget();

        return $n;
    }

    private static function join(string $kind, Model $keep, Model $gone): void
    {
        $filled = [];
        // the kept category is not left under the one that goes, nor under itself
        if ($kind === 'category' && (int) $keep->parent_id === (int) $gone->id) {
            $filled['parent_id'] = $keep->parent_id;
            $keep->parent_id = (int) $gone->parent_id === (int) $keep->id ? null : $gone->parent_id;
        }
        foreach (self::FILL[$kind] as $column) {
            // the phone and e-mail of an account would open the kept publisher to that account
            if (trim((string) $keep->{$column}) === '' && trim((string) $gone->{$column}) !== '' && !(in_array($column, ['phone', 'email'], true) && self::contactTaken((string) $gone->{$column}))) {
                $filled[$column] = $keep->{$column};
                $keep->{$column} = $gone->{$column};
            }
        }
        if (!$keep->is_active && $gone->is_active) {
            $filled['is_active'] = false;
            $keep->is_active = true;
        }
        $keep->save();

        $moved = [];
        foreach (self::LINKS[$kind] as $link) {
            [$table, $column] = explode('.', $link);
            if (!SchemaCache::has($table) || !SchemaCache::hasColumn($table, $column)) {
                continue;
            }
            $ids = DB::table($table)->where($column, $gone->id)->when($link === 'categories.parent_id', fn ($q) => $q->where('id', '<>', $keep->id))->pluck('id')->all();
            foreach (array_chunk($ids, 500) as $some) {
                DB::table($table)->whereIn('id', $some)->update([$column => $keep->id]);
            }
            $ids && $moved[$link] = $ids;
        }
        if (self::ready()) {
            NameMerge::create(['kind' => $kind, 'from_id' => $gone->id, 'from_name' => $gone->name, 'from_slug' => $gone->slug, 'to_id' => $keep->id, 'moved' => $moved, 'filled' => $filled ?: null, 'merged_by' => auth()->id()]);
        }
        if ($kind === 'publisher' && SchemaCache::has('seo_redirects')) {
            SeoRedirect::where('target_url', '/publishers/' . $gone->slug)->update(['target_url' => '/publishers/' . $keep->slug]);
            SeoRedirect::updateOrCreate(['source_url' => '/publishers/' . $gone->slug], ['target_url' => '/publishers/' . $keep->slug, 'status_code' => 301, 'is_active' => true, 'notes' => 'একই নামের প্রকাশনী মার্জ']);
        }
        $gone->delete();
    }

    private static function contactTaken(string $contact): bool
    {
        return User::withTrashed()->where('email', $contact)->orWhereIn('phone', array_unique(array_filter([$contact, PhoneNormalizer::toLocal($contact), PhoneNormalizer::toE164($contact)])))->exists();
    }

    /** Takes a merge back: the entry returns with what was moved from it and has not been moved again since. */
    public static function undo(NameMerge $merge): void
    {
        $model = self::MODELS[$merge->kind];
        DB::transaction(function () use ($merge, $model) {
            $row = NameMerge::lockForUpdate()->findOrFail($merge->id);
            $gone = $model::onlyTrashed()->find($row->from_id);
            if ($row->undone_at || !$gone) {
                throw new \DomainException('এটি আর ফেরানো যাবে না।');
            }
            $gone->restore();
            $keep = $model::withTrashed()->find($row->to_id);
            foreach ((array) $row->filled as $column => $was) {
                if ($keep && ($column === 'parent_id' || $column === 'is_active' || $keep->{$column} === $gone->{$column})) {
                    $keep->{$column} = $was;
                }
            }
            $keep?->save();
            foreach ((array) $row->moved as $link => $ids) {
                [$table, $column] = explode('.', $link);
                foreach (array_chunk($ids, 500) as $some) {
                    DB::table($table)->whereIn('id', $some)->where($column, $row->to_id)->update([$column => $row->from_id]);
                }
            }
            if ($row->kind === 'publisher' && SchemaCache::has('seo_redirects')) {
                SeoRedirect::where('source_url', '/publishers/' . $row->from_slug)->delete();
            }
            $row->update(['undone_at' => now()]);
        });
        self::forget();
    }

    /** Where a category's old address leads now. */
    public static function categoryOf(string $slug): ?Category
    {
        $seen = [];
        $to = self::ready() ? NameMerge::where('kind', 'category')->where('from_slug', $slug)->whereNull('undone_at')->latest('id')->value('to_id') : null;
        while ($to && !isset($seen[$to])) {
            $seen[$to] = true;
            if ($found = Category::find($to)) {
                return $found;
            }
            $to = NameMerge::where('kind', 'category')->where('from_id', $to)->whereNull('undone_at')->latest('id')->value('to_id');
        }

        return null;
    }

    private static function forget(): void
    {
        foreach (['publishers_directory_all', 'featured_publishers_home', 'master_sitemap_xml_v2'] as $key) {
            Cache::forget($key);
        }
        SiteMenu::flush();
    }
}
