<?php

namespace App\Support;

use App\Models\User;

/**
 * The one place that says what an account is.
 *
 * `role` is what the account may do now, `reg_type` what it asked to be, `extra_roles` further portals the
 * administrator let it keep. Every list, count and badge asks here, so an applicant for "seller" is never
 * a customer on one page and a seller on the next: main() puts each account in exactly one group.
 */
final class AccountRole
{
    public const PORTAL = ['seller', 'publisher', 'author'];

    /** Roles a member of the public can have; everything else is staff. */
    public const APPLICANT = ['seller', 'publisher', 'author', 'buyer', 'customer'];

    public const LABELS = ['seller' => 'সেলার', 'publisher' => 'প্রকাশক', 'author' => 'লেখক', 'buyer' => 'ক্রেতা', 'staff' => 'কর্মকর্তা'];

    public const COLOURS = ['seller' => 'primary', 'publisher' => 'info', 'author' => 'success', 'buyer' => 'dark', 'staff' => 'secondary'];

    /** What people are looked for by, besides name, e-mail, phone and number. */
    private const SEARCHED = ['shop_name', 'publisher_name', 'publishing_house_name', 'company_name', 'pen_name', 'name_bn', 'name_en'];

    /** "customer" and "buyer" are the same person. */
    public static function key(?string $role): string
    {
        return in_array($role, [null, '', 'customer', 'user'], true) ? 'buyer' : $role;
    }

    public static function label(?string $role): string
    {
        return self::LABELS[self::key($role)] ?? (string) $role;
    }

    public static function isStaff(User $user): bool
    {
        if (!in_array(self::key($user->role), self::APPLICANT, true)) {
            return true;
        }

        return $user->custom_role_id !== null && !in_array($user->role, self::PORTAL, true);
    }

    /** The group the account belongs to: seller, publisher, author, buyer or staff. Same rule as mainSql(). */
    public static function main(User $user): string
    {
        if (self::isStaff($user)) {
            return 'staff';
        }
        $portal = in_array($user->role, self::PORTAL, true);
        if ($portal && $user->reg_status === User::STATUS_APPROVED) {
            return $user->role;
        }
        if (in_array($user->reg_type, self::PORTAL, true)) {
            return $user->reg_type;
        }

        return $portal ? $user->role : 'buyer';
    }

    /** Portals the office has already given. A role still waiting for its first approval is not one. @return string[] */
    public static function granted(User $user): array
    {
        $held = self::extras($user);
        $waiting = $user->reg_status !== User::STATUS_APPROVED && in_array($user->reg_type, [$user->role, null, '', 'buyer', 'customer'], true);
        if (in_array($user->role, self::PORTAL, true) && !$waiting) {
            array_unshift($held, $user->role);
        } elseif ($user->reg_status === User::STATUS_APPROVED && in_array($user->reg_type, self::PORTAL, true)) {
            array_unshift($held, $user->reg_type);   // approved on the users page before both columns were kept in step
        }

        return array_values(array_unique($held));
    }

    /** What the account is while its application waits: a customer, or the portal it already has. */
    public static function current(User $user): string
    {
        return self::isStaff($user) ? 'staff' : (self::granted($user)[0] ?? ($user->reg_status === User::STATUS_APPROVED ? self::main($user) : 'buyer'));
    }

    /** @return string[] */
    public static function extras(User $user): array
    {
        return array_values(array_intersect(self::PORTAL, array_filter(explode(',', (string) ($user->getAttributes()['extra_roles'] ?? '')))));
    }

    /** Has, or has asked for, this portal. For records that must be reachable while an application waits too. */
    public static function has(User $user, string $role): bool
    {
        return !self::isStaff($user) && ($user->role === $role || in_array($role, self::extras($user), true) || self::main($user) === $role
            || ($user->reg_type === $role && $user->reg_status !== User::STATUS_APPROVED));
    }

    /** Give a portal (not saved). With $keep the portals already given stay open beside it. */
    public static function grant(User $user, string $role, bool $keep = false): void
    {
        $role = self::key($role);
        $all = [$role];
        if ($keep && $role !== 'buyer' && self::ready()) {
            $all = array_values(array_unique([$role, ...self::granted($user)]));
        }
        // bills, stock and pay all follow role = seller, so a seller who is something else too stays one in that column
        $main = in_array('seller', $all, true) ? 'seller' : $role;
        $user->role = $main === 'buyer' ? User::ROLE_CUSTOMER : $main;
        $user->reg_type = $main;
        $user->custom_role_id = null;
        if (self::ready()) {
            $user->forceFill(['extra_roles' => implode(',', array_diff($all, [$main])) ?: null]);
        }
    }

    /** Ask for a portal (not saved). Nothing opens: only an administrator's approval does that. */
    public static function apply(User $user, string $role): void
    {
        if (!self::granted($user)) {
            $user->role = User::ROLE_CUSTOMER;
        }
        $user->reg_type = $role;
        $user->reg_status = User::STATUS_PENDING;
        $user->rejection_reason = null;
    }

    public static function ready(): bool
    {
        return SchemaCache::hasColumn('users', 'extra_roles');
    }

    /** main() for the database. */
    public static function mainSql(): string
    {
        $portal = "('" . implode("','", self::PORTAL) . "')";
        $public = "('" . implode("','", self::APPLICANT) . "', '', 'user')";

        return "CASE WHEN users.role NOT IN {$public} THEN 'staff'"
            . " WHEN users.custom_role_id IS NOT NULL AND users.role NOT IN {$portal} THEN 'staff'"
            . " WHEN users.reg_status = 'approved' AND users.role IN {$portal} THEN users.role"
            . " WHEN users.reg_type IN {$portal} THEN users.reg_type"
            . " WHEN users.role IN {$portal} THEN users.role ELSE 'buyer' END";
    }

    public static function whereMain($query, string|array $roles)
    {
        $roles = array_map(self::key(...), (array) $roles);

        return $query->whereRaw('(' . self::mainSql() . ') IN (' . implode(',', array_fill(0, count($roles), '?')) . ')', $roles);
    }

    /** has() for the database. */
    public static function whereHas($query, string $role)
    {
        return $query->where(fn ($q) => self::whereMain($q, $role)->orWhere('users.role', $role)
            ->orWhere(fn ($w) => $w->where('users.reg_type', $role)->where('users.reg_status', '<>', User::STATUS_APPROVED)->whereIn('users.role', self::APPLICANT))
            ->when(self::ready(), fn ($w) => $w->orWhere('users.extra_roles', 'like', "%{$role}%")));
    }

    /** Waiting applicants for a portal. */
    public static function waiting($query)
    {
        return self::whereMain($query->where('users.reg_status', User::STATUS_PENDING), self::PORTAL);
    }

    /** @return array<string, int> accounts per group; they add up to the number of accounts */
    public static function counts($query): array
    {
        $rows = (clone $query)->reorder()->toBase()->selectRaw(self::mainSql() . ' AS main_role, COUNT(*) AS n')->groupBy('main_role')->pluck('n', 'main_role');

        return array_map('intval', array_replace(array_fill_keys(array_keys(self::LABELS), 0), $rows->all()));
    }

    /** @return array<string, array<string, int>> group => [all, pending, approved, rejected] */
    public static function countsByStatus($query): array
    {
        $out = array_fill_keys([...self::PORTAL, 'buyer'], ['all' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0]);
        $rows = (clone $query)->reorder()->toBase()->selectRaw(self::mainSql() . ' AS main_role, users.reg_status, COUNT(*) AS n')->groupBy('main_role', 'users.reg_status')->get();
        foreach ($rows as $row) {
            if (isset($out[$row->main_role])) {
                $out[$row->main_role]['all'] += (int) $row->n;
                $out[$row->main_role][$row->reg_status] = ($out[$row->main_role][$row->reg_status] ?? 0) + (int) $row->n;
            }
        }

        return $out;
    }

    /** Name, e-mail, phone (Bangla digits too), account number (#12) and the names of a shop, house or pen. */
    public static function search($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        $like = fn (string $v) => '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($v)) . '%';
        $latin = Bn::latin($term);
        $digits = preg_replace('/\D/', '', $latin);
        $grammar = $query->getQuery()->getGrammar();

        return $query->where(function ($q) use ($term, $latin, $digits, $like, $grammar) {
            foreach (['users.name', 'users.email'] as $column) {
                $q->orWhereRaw("LOWER({$column}) LIKE ? ESCAPE '!'", [$like($term)]);
            }
            foreach (self::SEARCHED as $key) {
                $q->orWhereRaw('LOWER(' . $grammar->wrap("users.reg_data->{$key}") . ") LIKE ? ESCAPE '!'", [$like($term)]);
            }
            // only a number typed as a number: 01712-345678, +880…, ০১৭…
            if ($digits !== '' && preg_match('/^[#+\d\s().\-]+$/', $latin)) {
                $core = strlen($digits) >= 10 ? preg_replace('/^(88)?0?/', '', $digits) : $digits;
                if (!str_starts_with($latin, '#') && strlen($core) >= 3) {
                    $q->orWhere('users.phone', 'like', "%{$core}%");
                }
                if (strlen($digits) <= 9) {
                    $q->orWhere('users.id', (int) $digits);
                }
            }
        });
    }

    /** An address made up by the site for an account without one: nothing sent there is read. */
    public static function realEmail(?string $email): bool
    {
        return filled($email) && !preg_match('/@(buyer|user|customer)\.ideaabd\.com$/i', $email);
    }
}
