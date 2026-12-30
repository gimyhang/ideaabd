<?php

namespace App\Support;

use App\Models\EventCampaign;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** Totals, place / category counts and mismatches of one campaign. Only numbers and ids are cached, never people. */
final class CampaignAnalysis
{
    public const NO_DIVISION = 'অনির্ধারিত বিভাগ';
    public const NO_DISTRICT = 'অনির্ধারিত জেলা';

    private const COLUMNS = ['id', 'event_campaign_id', 'user_id', 'registration_number', 'name', 'phone', 'email', 'district', 'thana', 'address',
        'institution_or_org', 'designation_or_class', 'status', 'payment_status', 'amount_paid', 'form_data', 'created_at'];

    public static function for(EventCampaign $c): array
    {
        return Cache::remember("camp_{$c->id}_facts_" . self::fingerprint($c), 300, fn () => self::build($c));
    }

    /** Changes with every new, edited or deleted registration, and when a linked account's number changes. */
    public static function fingerprint(EventCampaign $c): string
    {
        $rows = $c->registrations()->toBase()
            ->selectRaw('status, payment_status, count(*) as n, max(id) as last_id, max(updated_at) as at, sum(amount_paid) as paid')
            ->groupBy('status', 'payment_status')->orderBy('status')->orderBy('payment_status')->get();
        $users = User::query()->whereIn('id', $c->registrations()->toBase()->select('user_id')->whereNotNull('user_id'))->max('updated_at');

        return md5(json_encode([$rows, $users, Cache::get(self::revisionKey($c->id)), 3]));
    }

    /** Two edits inside the same second leave the same time stamp, so each save also moves this mark. */
    public static function touch(?int $campaignId): void
    {
        if ($campaignId) {
            Cache::put(self::revisionKey($campaignId), uniqid('', true), 86400);
        }
    }

    private static function revisionKey(int $id): string
    {
        return "camp_{$id}_rev";
    }

    /** Pending / approved numbers for the tiles, straight from the database. */
    public static function counts(EventCampaign $c): array
    {
        $by = $c->registrations()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'total'     => (int) $by->sum(),
            'pending'   => (int) ($by['pending'] ?? 0),
            'confirmed' => (int) $by->only(CampaignFilter::APPROVED)->sum(),
            'attended'  => (int) ($by['attended'] ?? 0),
            'selected'  => (int) ($by['selected'] ?? 0),
            'rejected'  => (int) ($by['rejected'] ?? 0),
        ];
    }

    private static function build(EventCampaign $c): array
    {
        $regs = $c->registrations()->select(self::COLUMNS)->with('user:id,phone')->get();
        $divisions = $districts = $categories = [];
        $mags = 0;

        foreach ($regs as $r) {
            $dv = $r->resolved_division;
            $ds = $r->resolved_district;
            $divisions[$dv] = ($divisions[$dv] ?? 0) + 1;
            $districts[$ds] = ($districts[$ds] ?? 0) + 1;
            $mag = $r->isLittleMagEditor();
            $mags += $mag ? 1 : 0;
            foreach (self::categories($r, $mag) as $name) {
                $categories[$name] = ($categories[$name] ?? 0) + 1;
            }
        }
        arsort($categories);
        uksort($divisions, fn ($a, $b) => self::order($a, $b, self::NO_DIVISION));

        return [
            'totalCollected'      => (float) $regs->where('payment_status', 'verified')->sum('amount_paid'),
            'divisionStats'       => $divisions,
            'districtStats'       => $districts,
            'categoryStats'       => $categories,
            'totalLittleMagCount' => $mags,
            'totalGeoDivisions'   => count(array_diff(array_keys($divisions), [self::NO_DIVISION])),
            'totalGeoDistricts'   => count(array_diff(array_keys($districts), [self::NO_DISTRICT])),
        ] + self::conflicts($regs);
    }

    /** @return string[] */
    private static function categories(EventRegistration $r, bool $mag): array
    {
        $fd = $r->form_data ?? [];
        $cats = is_array($fd['author_categories'] ?? null) && $fd['author_categories']
            ? $fd['author_categories']
            : explode(',', (string) (is_scalar($fd['author_category'] ?? '') ? ($fd['author_category'] ?? '') : ''));
        $cats[] = $r->designation_or_class;
        if ($mag) {
            $cats[] = 'লিটিলম্যাগ সম্পাদক';
        }

        return array_unique(array_filter(array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', $cats)));
    }

    private static function digits(?string $phone): string
    {
        $d = preg_replace('/\D/', '', (string) $phone);

        return strlen($d) === 13 && str_starts_with($d, '880') ? substr($d, 2) : $d;
    }

    private static function conflicts(Collection $regs): array
    {
        $phones = $emails = [];
        foreach ($regs as $r) {
            $info = ['id' => $r->id, 'reg_no' => $r->registration_number, 'name' => $r->name];
            if (($p = self::digits($r->phone)) !== '') {
                $phones[$p][] = $info + ['phone' => $r->phone];
            }
            if (($e = strtolower(trim((string) $r->email))) !== '') {
                $emails[$e][] = $info + ['email' => $r->email];
            }
        }
        $known = array_merge(...array_values(BangladeshGeo::DIVISIONS));
        $map = [];
        $ids = ['all' => [], 'geo' => [], 'phone' => []];

        foreach ($regs as $r) {
            $p = self::digits($r->phone);
            $e = strtolower(trim((string) $r->email));
            $others = fn (array $group) => array_values(array_filter($group, fn ($i) => $i['id'] !== $r->id));
            $samePhone = $p !== '' ? $others($phones[$p] ?? []) : [];
            $sameEmail = $e !== '' ? $others($emails[$e] ?? []) : [];
            $userPhone = self::digits($r->user?->phone);
            $mismatch = $p !== '' && $userPhone !== '' && $userPhone !== $p;
            $geo = self::geo($r, $known);

            if (! $samePhone && ! $sameEmail && ! $mismatch && ! $geo['text']) {
                continue;
            }
            $ids['all'][] = $r->id;
            if ($geo['text']) {
                $ids['geo'][] = $r->id;
            }
            if ($samePhone || $sameEmail || $mismatch) {
                $ids['phone'][] = $r->id;
            }
            $map[$r->id] = [
                'has_conflict'          => true,
                'duplicate_phone'       => (bool) $samePhone,
                'other_regs_with_phone' => $samePhone,
                'user_mismatch'         => $mismatch,
                'user_phone'            => $r->user?->phone,
                'duplicate_email'       => (bool) $sameEmail,
                'other_regs_with_email' => $sameEmail,
                'geo_conflict'          => (bool) $geo['text'],
                'geo_conflict_details'  => $geo['text'],
                'norm_div'              => $geo['division'],
                'norm_dist'             => $geo['district'],
                'expected_div'          => $geo['expected'],
            ];
        }

        return [
            'conflictMap'        => $map,
            'conflictIds'        => $ids,
            'phoneConflictCount' => count($ids['phone']),
            'geoConflictCount'   => count($ids['geo']),
            'totalConflictCount' => count($ids['all']),
        ];
    }

    private static function geo(EventRegistration $r, array $known): array
    {
        $fd = $r->form_data ?? [];
        $rawDist = $r->district ?: ($fd['perm_district'] ?? ($fd['permanent_district'] ?? ($fd['district'] ?? null)));
        $div = BangladeshGeo::normalizeDivision($fd['perm_division'] ?? ($fd['division'] ?? null));
        $dist = BangladeshGeo::normalizeDistrict($rawDist);
        $expected = BangladeshGeo::getDivisionForDistrict($dist);
        $text = null;

        if (! empty($div) && ! empty($expected) && $div !== $expected) {
            $text = "{$dist} জেলা {$expected} বিভাগে, কিন্তু লেখা আছে {$div} বিভাগ।";
        } elseif (! empty($rawDist) && ! in_array($dist, $known, true)) {
            $text = "'{$rawDist}' নামে কোনো জেলা ৬৪ জেলার তালিকায় নেই।";
        }

        return ['text' => $text, 'division' => $div, 'district' => $dist, 'expected' => $expected];
    }

    /** Division => District => people, by name. Read only when the place tab is opened. */
    public static function geoList(EventCampaign $c): array
    {
        $list = [];
        foreach ($c->registrations()->select(self::COLUMNS)->with('user:id,phone')->orderBy('name')->get() as $r) {
            ($list[$r->resolved_division][$r->resolved_district] ??= collect())->push($r);
        }
        uksort($list, fn ($a, $b) => self::order($a, $b, self::NO_DIVISION));
        foreach ($list as &$districts) {
            uksort($districts, fn ($a, $b) => self::order($a, $b, self::NO_DISTRICT));
        }

        return $list;
    }

    /** Little magazine editors by magazine name. */
    public static function littleMags(EventCampaign $c): Collection
    {
        return $c->registrations()->with('user:id,phone')->get()->filter(fn ($r) => $r->isLittleMagEditor())
            ->sort(fn ($a, $b) => strcmp($a->magazine_name ?: $a->name, $b->magazine_name ?: $b->name))->values();
    }

    private static function order(string $a, string $b, string $last): int
    {
        return [$a === $last, $a] <=> [$b === $last, $b];
    }
}
