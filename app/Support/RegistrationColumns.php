<?php

namespace App\Support;

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What the registrations page shows for one kind of account: a seller's shop and letter, a publisher's licence,
 * an author's books, a customer's orders. The list, its extra filter and the CSV file all read it from here.
 */
final class RegistrationColumns
{
    public const COLUMNS = [
        'seller'    => ['kind' => 'ধরন', 'shop' => 'দোকান', 'area' => 'এলাকা', 'letter' => 'নিয়োগপত্র'],
        'publisher' => ['house' => 'প্রকাশনীর নাম', 'license' => 'ট্রেড লাইসেন্স', 'books' => 'বইয়ের সংখ্যা'],
        'author'    => ['pen' => 'লেখকনাম', 'genre' => 'লেখার বিষয়', 'books' => 'বইয়ের সংখ্যা', 'titles' => 'বইয়ের নাম'],
        'buyer'     => ['district' => 'জেলা', 'orders' => 'অর্ডার সংখ্যা', 'spent' => 'মোট কেনাকাটা'],
    ];

    /** The filter that belongs to one kind: heading and choices. */
    public const FILTERS = [
        'seller'    => ['সেলারের ধরন', ['representative' => 'বিক্রয় প্রতিনিধি', 'business' => 'প্রতিষ্ঠান / বুকশপ']],
        'publisher' => ['ট্রেড লাইসেন্স', ['yes' => 'নম্বর দেওয়া আছে', 'no' => 'নম্বর নেই']],
        'author'    => ['বই', ['yes' => 'বই আছে', 'no' => 'বই নেই']],
        'buyer'     => ['অর্ডার', ['yes' => 'অর্ডার করেছেন', 'no' => 'এখনো করেননি']],
    ];

    private const LICENSE = ['trade_license', 'trade_license_no'];

    public static function filter($query, string $type, string $choice): void
    {
        if (!isset(self::FILTERS[$type][1][$choice])) {
            return;
        }
        $yes = $choice === 'yes';
        $filled = fn ($q, string $key) => $q->whereNotNull("reg_data->{$key}")->where("reg_data->{$key}", '<>', '')->where("reg_data->{$key}", '<>', 'null');
        // the same rule as SellerProfile::type(): a licence on file makes it a business, unless the seller said otherwise
        $hasLicense = fn ($q) => $q->where(function ($w) use ($filled) {
            foreach (self::LICENSE as $key) {
                $w->orWhere(fn ($x) => $filled($x, $key));
            }
        });

        match ($type) {
            'seller' => $choice === 'representative'
                ? $query->where('reg_data->seller_type', 'representative')
                : $query->where(fn ($q) => $q->where('reg_data->seller_type', 'business')
                    ->orWhere(fn ($w) => $filled($w, 'trade_license')->where(fn ($x) => $x->whereNull('reg_data->seller_type')->orWhereNotIn('reg_data->seller_type', array_keys(SellerProfile::TYPES))))),
            'publisher' => $yes ? $hasLicense($query)
                : $query->whereNotIn('users.id', $hasLicense(User::query())->select('users.id')),
            'author' => $query->whereExists(self::authorBooks()->select(DB::raw(1)), 'and', !$yes),
            'buyer' => $query->whereHas('orders', fn ($q) => $q->counted(), $yes ? '>=' : '<', 1),
        };
    }

    /** Books of the author profile that belongs to users.id. */
    private static function authorBooks()
    {
        return DB::table('authors as ra')->where(self::ownProfile(...))
            ->join('book_author as rba', 'rba.author_id', '=', 'ra.id')->join('books as rb', 'rb.id', '=', 'rba.book_id')
            ->whereNull('ra.deleted_at')->whereNull('rb.deleted_at');
    }

    /** The profile linked to the account or, once approved, the office's own entry with the same contact. */
    private static function ownProfile($q): void
    {
        $q->whereColumn('ra.user_id', 'users.id')
            ->orWhere(fn ($w) => $w->whereNull('ra.user_id')->where('users.reg_status', User::STATUS_APPROVED)
                ->where(fn ($x) => $x->where(fn ($e) => $e->where('ra.email', '<>', '')->whereColumn('ra.email', 'users.email'))
                    ->orWhere(fn ($p) => $p->where('ra.phone', '<>', '')->whereColumn('ra.phone', 'users.phone'))));
    }

    /**
     * @param  Collection<int, User>  $users
     * @return array<int, array<string, string>>  user id => [column => text], a fixed number of queries however long the page is
     */
    public static function values(Collection $users, string $type): array
    {
        if (!isset(self::COLUMNS[$type]) || $users->isEmpty()) {
            return [];
        }
        $ids = $users->pluck('id')->all();
        $extra = match ($type) {
            'author' => DB::table('users')->whereIn('users.id', $ids)->join('authors as ra', fn ($j) => $j->where(self::ownProfile(...)))
                ->join('book_author as rba', 'rba.author_id', '=', 'ra.id')->join('books as rb', 'rb.id', '=', 'rba.book_id')
                ->whereNull('ra.deleted_at')->whereNull('rb.deleted_at')
                ->orderBy('rb.id')->distinct()->get(['users.id as user_id', 'rb.id as book_id', 'rb.title'])->groupBy('user_id'),
            'buyer' => Order::counted()->whereIn('user_id', $ids)->toBase()->selectRaw('user_id, COUNT(*) AS n, SUM(total_amount) AS total')->groupBy('user_id')->get()->keyBy('user_id'),
            'publisher' => self::publisherBooks($users),
            default => collect(),
        };

        return $users->mapWithKeys(fn (User $u) => [$u->id => self::row($u, $type, $extra)])->all();
    }

    /** Houses are matched as the publisher's own dashboard does it: by the account's e-mail or phone. */
    private static function publisherBooks(Collection $users): Collection
    {
        $emails = $users->pluck('email')->filter()->values();
        $phones = $users->pluck('phone')->filter()->values();
        $houses = DB::table('publishers')->whereNull('deleted_at')->where(fn ($q) => $q->whereIn('email', $emails)->orWhereIn('phone', $phones))->get(['id', 'email', 'phone']);
        $counts = DB::table('books')->whereNull('deleted_at')->whereIn('publisher_id', $houses->pluck('id'))->selectRaw('publisher_id, COUNT(*) AS n')->groupBy('publisher_id')->pluck('n', 'publisher_id');

        return $users->mapWithKeys(fn (User $u) => [$u->id => (int) $houses
            ->filter(fn ($h) => (filled($h->email) && strcasecmp($h->email, (string) $u->email) === 0) || (filled($h->phone) && $h->phone === $u->phone))
            ->sum(fn ($h) => $counts[$h->id] ?? 0)]);
    }

    private static function row(User $user, string $type, Collection $extra): array
    {
        $reg = is_array($user->reg_data) ? $user->reg_data : [];
        $pick = function (string ...$keys) use ($reg): string {
            foreach ($keys as $key) {
                $value = is_array($reg[$key] ?? null) ? implode(', ', array_filter($reg[$key], 'is_scalar')) : ($reg[$key] ?? '');
                if (is_scalar($value) && trim((string) $value) !== '') {
                    return trim((string) $value);
                }
            }

            return '';
        };
        $place = implode(', ', array_filter([$pick('thana'), $pick('district')]));
        $found = $extra[$user->id] ?? null;   // books of an author or publisher, orders of a customer

        return match ($type) {
            'seller' => [
                'kind'   => ['representative' => 'প্রতিনিধি', 'business' => 'প্রতিষ্ঠান'][SellerProfile::type($reg)] ?? 'জানাননি',
                'shop'   => $pick('shop_name'),
                'area'   => $pick('sales_area', 'zone') ?: $place,
                'letter' => self::letter($user),
            ],
            'publisher' => [
                'house'   => $pick('publisher_name', 'publishing_house_name', 'company_name'),
                'license' => $pick(...self::LICENSE),
                'books'   => Bn::digits((string) (int) $found),
            ],
            'author' => [
                'pen'    => $pick('pen_name', 'name_bn', 'name_bangla') ?: (string) $user->name,
                'genre'  => $pick('genres', 'genre'),
                'books'  => Bn::digits((string) ($found?->count() ?? 0)),
                'titles' => $found ? $found->pluck('title')->implode(', ') : '',
            ],
            'buyer' => [
                'district' => $pick('district', 'city'),
                'orders'   => Bn::digits((string) (int) ($found->n ?? 0)),
                'spent'    => '৳' . Bn::digits(number_format((float) ($found->total ?? 0))),
            ],
        };
    }

    private static function letter(User $user): string
    {
        if (SellerProfile::type(is_array($user->reg_data) ? $user->reg_data : []) === 'business') {
            return 'লাগে না';
        }
        $letter = $user->appointmentLetter;

        return match (true) {
            !$letter => 'তৈরি হয়নি',
            $letter->consented_at && $user->reg_status === User::STATUS_APPROVED => Appointment::past($letter->lastDay()) ? 'মেয়াদ শেষ' : 'নিয়োগ চূড়ান্ত',
            $letter->consented_at && $letter->issued_at => 'নিয়োগ চূড়ান্ত করা বাকি',
            (bool) $letter->consented_at => 'কর্তৃপক্ষের স্বাক্ষর বাকি',
            (bool) $letter->request_at => 'প্রশ্ন আছে',
            (bool) $letter->released_at => 'প্রার্থীর স্বাক্ষর বাকি',
            default => 'খসড়া',
        };
    }

    /** What an applicant has still to hand in. Only while it matters: before the approval. @return string[] */
    public static function missing(User $user): array
    {
        return $user->reg_status !== User::STATUS_PENDING || !in_array(AccountRole::main($user), AccountRole::PORTAL, true)
            ? [] : array_values(ProfileCompletion::of($user)['missing']);
    }

    public static function short(string $column, string $value): string
    {
        return $value === '' ? '—' : Str::limit($value, $column === 'titles' ? 70 : 40);
    }
}
