<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

/**
 * The one set of filters for a campaign's registrations. The list, the CSV, the print, the cards, the coupons and
 * the group SMS all read the same request through this class, so they always mean the same people.
 */
final class CampaignFilter
{
    /** Everyone who got a yes: the "নিশ্চিত" tile, its filter, the print and the coupons all use this list. */
    public const APPROVED = ['confirmed', 'approved', 'selected', 'attended'];

    /** Query keys that carry a filter from the list to the CSV / print / SMS. */
    public const KEYS = ['search', 'status', 'payment_status', 'division', 'district', 'category', 'is_littlemag', 'has_conflict', 'conflict_type', 'sort'];

    /**
     * @param  Builder|HasMany  $q
     * @param  array{status?: string, sort?: string, except?: string[], conflicts?: array<string, int[]>}  $opt
     *         status / sort: used when the request names none; except: filters to skip.
     */
    public static function apply($q, Request|array $input, array $opt = [])
    {
        $in = $input instanceof Request ? $input->only(self::KEYS) : $input;
        $skip = $opt['except'] ?? [];
        $get = function (string $k) use ($in, $skip): string {
            $v = in_array($k, $skip, true) ? null : ($in[$k] ?? null);

            return is_scalar($v) ? trim((string) $v) : '';
        };

        if (($s = $get('search')) !== '') {
            self::search($q, $s);
        }
        if (! in_array('status', $skip, true)) {
            self::status($q, $get('status') !== '' ? $get('status') : ($opt['status'] ?? ''));
        }
        if (($p = $get('payment_status')) !== '') {
            $q->where('payment_status', $p);
        }

        [$division, $district] = self::place($get('division'), $get('district'));
        if ($division !== '') {
            self::division($q, $division);
        }
        if ($district !== '') {
            self::district($q, $district);
        }

        if (($cat = $get('category')) !== '') {
            self::category($q, $cat);
        } elseif (in_array($get('is_littlemag'), ['1', 'true', 'on'], true)) {
            self::littleMag($q);
        }

        if (in_array($get('has_conflict'), ['1', 'true', 'on'], true) && isset($opt['conflicts'])) {
            $ids = $opt['conflicts'][$get('conflict_type')] ?? $opt['conflicts']['all'] ?? [];
            $q->whereIn('id', $ids ?: [-1]);
        }

        self::sort($q, $get('sort') !== '' ? $get('sort') : ($opt['sort'] ?? 'latest'));

        return $q;
    }

    public static function status($q, string $status)
    {
        return match (true) {
            $status === '' || $status === 'all'                    => $q,
            in_array($status, ['confirmed', 'approved'], true)     => $q->whereIn('status', self::APPROVED),
            default                                                => $q->where('status', $status),
        };
    }

    /** A district outside the chosen division is dropped, so the division's people still show. @return array{0:string,1:string} */
    public static function place(string $division, string $district): array
    {
        if ($division !== '' && $district !== '') {
            $list = BangladeshGeo::DIVISIONS[BangladeshGeo::normalizeDivision($division) ?: $division] ?? [];
            $d = BangladeshGeo::normalizeDistrict($district);
            if ($list && $d && ! in_array($d, $list, true)) {
                $district = '';
            }
        }

        return [$division, $district];
    }

    /** "col contains text", where % and _ in the text are ordinary letters. */
    public static function contains($q, string $column, string $text, string $boolean = 'or')
    {
        $sql = $q->getQuery()->getGrammar()->wrap($column) . " like ? escape '!'";

        return $q->whereRaw($sql, ['%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text) . '%'], $boolean);
    }

    private static function anyContains($q, array $columns, array $texts)
    {
        return $q->where(function ($w) use ($columns, $texts) {
            foreach ($columns as $c) {
                foreach ($texts as $t) {
                    self::contains($w, $c, $t);
                }
            }
        });
    }

    private static function search($q, string $s): void
    {
        $digits = preg_replace('/[\s\-()+]+/', '', Bn::latin($s));
        $q->where(function ($w) use ($s, $digits) {
            foreach (['name', 'phone', 'email', 'registration_number', 'transaction_id', 'institution_or_org', 'designation_or_class', 'district', 'thana', 'address',
                'form_data->magazine_name', 'form_data->library_name', 'form_data->author_category', 'form_data->perm_division'] as $c) {
                self::contains($w, $c, $s);
            }
            // 01711-123456 and ০১৭১১১২৩৪৫৬ find the stored 01711123456
            if ($digits !== $s && ctype_digit($digits) && strlen($digits) >= 4) {
                self::contains($w, 'phone', preg_replace('/^880?(?=1)/', '', $digits));
            }
        });
    }

    private static function division($q, string $division): void
    {
        $name = BangladeshGeo::normalizeDivision($division) ?: $division;
        $districts = [];
        foreach (BangladeshGeo::DIVISIONS[$name] ?? [] as $d) {
            $districts = array_merge($districts, BangladeshGeo::getVariants($d));
        }
        $districts = array_values(array_unique(array_filter($districts)));
        $variants = array_values(array_filter(BangladeshGeo::getVariants($name))) ?: [$name];

        $q->where(function ($w) use ($variants, $districts) {
            foreach (['form_data->perm_division', 'form_data->division'] as $c) {
                foreach ($variants as $v) {
                    self::contains($w, $c, $v);
                }
            }
            if ($districts) {
                foreach (['district', 'form_data->district', 'form_data->perm_district', 'form_data->permanent_district'] as $c) {
                    $w->orWhereIn($c, $districts);
                }
            }
        });
    }

    private static function district($q, string $district): void
    {
        $name = BangladeshGeo::normalizeDistrict($district) ?: $district;
        self::anyContains($q, ['district', 'form_data->district', 'form_data->perm_district', 'form_data->permanent_district'],
            array_values(array_filter(BangladeshGeo::getVariants($name))) ?: [$name]);
    }

    private static function category($q, string $cat): void
    {
        if (in_array($cat, ['littlemag', 'লিটিলম্যাগ', 'লিটিলম্যাগাজিন', 'লিটিলম্যাগ সম্পাদক', 'ছোটকাগজ'], true)) {
            self::littleMag($q);

            return;
        }
        self::anyContains($q, ['form_data->author_category', 'form_data->author_categories', 'designation_or_class', 'form_data->genres', 'form_data->category', 'form_data->library_type'], [$cat]);
    }

    private static function littleMag($q): void
    {
        $q->where(function ($w) {
            $w->where(fn ($m) => $m->whereNotNull('form_data->magazine_name')->where('form_data->magazine_name', '!=', ''));
            foreach (['form_data->author_categories', 'form_data->author_category', 'designation_or_class'] as $c) {
                self::contains($w, $c, 'লিটিলম্যাগ');
            }
            self::contains($w, 'designation_or_class', 'সম্পাদক');
        });
    }

    private static function sort($q, string $sort): void
    {
        match ($sort) {
            'alpha', 'name' => $q->orderBy('name')->orderBy('id'),
            'alpha_desc'    => $q->orderByDesc('name')->orderBy('id'),
            'oldest'        => $q->orderBy('id'),
            'reg_no'        => $q->orderBy('registration_number')->orderBy('id'),
            default         => $q->orderByDesc('id'),
        };
    }

    /** The filter part of the current address, to hand to the CSV / print / SMS. */
    public static function query(Request $r, array $extra = []): array
    {
        $q = array_filter($r->only(self::KEYS), fn ($v) => is_scalar($v) && trim((string) $v) !== '');

        return array_merge($q, $extra);
    }
}
