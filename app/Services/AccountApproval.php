<?php

namespace App\Services;

use App\Mail\UserApprovedMail;
use App\Mail\UserRejectedMail;
use App\Models\User;
use App\Support\AccountRole;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Author\Models\Author;
use Modules\Publisher\Models\Publisher;

/**
 * Approve, refuse or put back an application. Every page (registrations, users, dashboard, role window) decides
 * through here, so the same button does the same thing everywhere: role, dates, directory entry, e-mail and log.
 */
class AccountApproval
{
    public function __construct(private AdminAccessService $access) {}

    /**
     * A sales representative is approved only on a letter signed by both sides, with the pay of that letter in the accounts:
     * this holds for every page. A shop, and a representative who is approved already, need none.
     */
    public function requireLetter(User $user, string $role): void
    {
        $before = AccountRole::current($user);
        if ($role !== 'seller' || \App\Support\Appointment::isShop($user) || ($before === 'seller' && $user->reg_status === User::STATUS_APPROVED)
            || ($user->reg_status === User::STATUS_APPROVED && in_array('seller', AccountRole::extras($user), true))) {
            return;
        }
        if ($why = app(AppointmentFlow::class)->blocks($user)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['status' => "{$user->name}: {$why} দোকান বা প্রতিষ্ঠান হলে আবেদনে ধরন \"প্রতিষ্ঠান / বুকশপ\" বাছুন, তাহলে নিয়োগপত্র লাগবে না।"]);
        }
    }

    /** @return string|null something the administrator should know */
    public function approve(User $user, ?string $role = null, bool $keep = false): ?string
    {
        $role = AccountRole::key($role ?? AccountRole::main($user));
        $before = AccountRole::current($user);
        // approved already: no second e-mail and no new date, only what was changed on the profile is published again
        $again = $user->reg_status === User::STATUS_APPROVED && $user->is_active && ($user->role === $role || AccountRole::key($user->role) === $role || in_array($role, AccountRole::extras($user), true));

        if (!$again) {
            $this->requireLetter($user, $role);
            AccountRole::grant($user, $role, $keep);
            $user->fill([
                'reg_status'        => User::STATUS_APPROVED,
                'is_active'         => true,
                'approved_by'       => auth()->id(),
                'approved_at'       => now(),
                'rejection_reason'  => null,
                'email_verified_at' => $user->email_verified_at ?: now(),
            ])->save();
        }

        $note = null;
        if ($role === 'author') {
            $this->safely(fn () => $this->publishAuthor($user));
        } elseif ($role === 'publisher') {
            $note = $this->safely(fn () => $this->publishPublisher($user));
        }
        $this->forgetCounts();
        if ($again) {
            return $note;
        }

        $extras = AccountRole::extras($user);
        $this->access->log('user_approved', "'{$user->name}' (#{$user->id}): " . AccountRole::label($before) . ' → ' . AccountRole::label($role)
            . ($extras ? ', সঙ্গে ' . implode(', ', array_map(AccountRole::label(...), array_diff([$user->role, ...$extras], [$role]))) : '') . ', অনুমোদন দেওয়া হয়েছে', 'User', $user->id);
        $this->mail($user, new UserApprovedMail($user, $role));

        return $note;
    }

    public function reject(User $user, string $reason): void
    {
        $first = $user->reg_status !== User::STATUS_REJECTED || $user->rejection_reason !== $reason;
        $user->fill(['reg_status' => User::STATUS_REJECTED, 'is_active' => false, 'rejection_reason' => $reason])->save();
        $this->hideFromDirectories($user);
        $this->forgetCounts();
        $this->access->log('user_rejected', "'{$user->name}' (#{$user->id}) এর " . AccountRole::label(AccountRole::main($user)) . " আবেদন বাতিল। কারণ: {$reason}", 'User', $user->id);
        if ($first) {
            $this->mail($user, new UserRejectedMail($user));
        }
    }

    /** Waiting again: the person signs in as a customer, the portal stays shut until it is approved. */
    public function putBack(User $user, ?string $role = null): void
    {
        $role = AccountRole::key($role ?? AccountRole::main($user));
        if ($role === 'buyer') {
            $user->reg_type = 'buyer';
            $user->role = User::ROLE_CUSTOMER;
        } elseif (!array_diff(AccountRole::granted($user), [$role])) {
            $user->role = User::ROLE_CUSTOMER;
            $user->reg_type = $role;
        } else {
            $user->reg_type = $role;   // it holds another portal already; that one comes back with the approval
        }
        $user->fill(['reg_status' => User::STATUS_PENDING, 'is_active' => true, 'rejection_reason' => null])->save();
        $this->hideFromDirectories($user);
        $this->forgetCounts();
        $this->access->log('user_pending', "'{$user->name}' (#{$user->id}) এর " . AccountRole::label($role) . ' আবেদন আবার অপেক্ষমাণ', 'User', $user->id);
    }

    public function setActive(User $user, bool $on): void
    {
        $user->is_active = $on;
        $user->save();
        foreach (['author' => 'authors', 'publisher' => 'publishers'] as $role => $table) {
            if (AccountRole::has($user, $role)) {
                $this->safely(fn () => $this->directoryRows($table, $user)->update(['is_active' => $on && $user->reg_status === User::STATUS_APPROVED]));
            }
        }
        $this->forgetDirectories();
        $this->access->log('user_status_toggle', "'{$user->name}' (#{$user->id}) এর অ্যাকাউন্ট " . ($on ? 'চালু' : 'বন্ধ') . ' করা হয়েছে', 'User', $user->id);
    }

    /** The author's entry in the public list, from what the account holds. $exact: an emptied box empties the entry too. */
    public function publishAuthor(User $user, bool $exact = false): Author
    {
        $reg = is_array($user->reg_data) ? $user->reg_data : [];
        $pick = fn (string ...$keys) => collect($keys)->map(fn ($k) => is_string($reg[$k] ?? null) ? trim($reg[$k]) : '')->first(fn ($v) => $v !== '');
        $name = $pick('pen_name', 'name_bn', 'name_bangla') ?? $user->name;
        $data = array_filter([
            'name'    => $name,
            'name_bn' => $pick('name_bn', 'name_bangla') ?? $name,
            'name_en' => $pick('name_en') ?? $user->name,
            'email'   => $user->email,
            'phone'   => $user->phone,
            'bio'     => $pick('bio'),
            'avatar'  => $user->avatar ?: ($reg['avatar'] ?? null),
            'website' => $pick('website'),
            'payout_account_type'    => $pick('payout_method', 'payout_type'),
            'payout_account_details' => $pick('payout_number', 'payout_details'),
            'social_links' => array_filter(['facebook' => $pick('facebook'), 'twitter' => $pick('twitter'), 'youtube' => $pick('youtube')]),
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);
        $live = ['user_id' => $user->id, 'is_active' => (bool) $user->is_active, 'is_verified' => $user->reg_status === User::STATUS_APPROVED];

        if ($author = $user->getAuthorRecord()) {
            $clear = $exact ? array_diff_key(array_intersect_key(['bio' => null, 'website' => null], $reg), $data) : [];
            $author->fill($data + $clear);
            $author->forceFill($live)->save();
        } else {
            $author = Author::findOrCreateUnified($data + $live);
        }
        $this->forgetDirectories();
        \Modules\Blog\Models\BlogPost::where(fn ($q) => $q->where('author_id', $user->id)->orWhere('submitted_by', $user->id))->update(['owner_name' => $name]);

        return $author;
    }

    /** The publisher's entry. A house that belongs to other contact details is never written over. */
    public function publishPublisher(User $user): ?string
    {
        $reg = is_array($user->reg_data) ? $user->reg_data : [];
        $name = self::houseName($user);
        $entry = $this->publisherEntry($user, $name, true);
        $entry->update([
            // a house already in the list keeps the name it is known by
            'name'        => $entry->is_verified ? $entry->name : $name,
            'email'       => $user->email ?: $entry->email,
            'phone'       => $user->phone ?: $entry->phone,
            'address'     => ($reg['address'] ?? null) ?: $entry->address,
            'country'     => ($reg['country'] ?? null) ?: ($entry->country ?: 'Bangladesh'),
            'is_active'   => (bool) $user->is_active,
            'is_verified' => true,
        ]);
        $this->forgetDirectories();

        return Publisher::where('name', $name)->whereKeyNot($entry->id)->exists()
            ? "“{$name}” নামে আরেকটি প্রকাশনী আগে থেকেই আছে, তার ফোন ও ইমেইল আলাদা। নতুনটি আলাদা রাখা হয়েছে; একই হলে প্রকাশক তালিকা থেকে মিলিয়ে নিন।"
            : null;
    }

    public static function houseName(User $user): string
    {
        foreach (['publisher_name', 'publishing_house_name', 'company_name'] as $key) {
            if (is_string($name = $user->reg_data[$key] ?? null) && trim($name) !== '') {
                return trim($name);
            }
        }

        return (string) $user->name;
    }

    /**
     * This account's own entry: by its e-mail or phone. A house of the same name counts only when it has no contact at
     * all, and only once the administrator approves ($claim). Otherwise a new, hidden entry is made.
     */
    public function publisherEntry(User $user, string $name, bool $claim = false): Publisher
    {
        $contact = array_filter(['email' => $user->email, 'phone' => $user->phone]);
        $entry = $contact ? Publisher::where(function ($q) use ($contact) {
            foreach ($contact as $column => $value) {
                $q->orWhere($column, $value);
            }
        })->first() : null;
        if (!$entry && $claim) {
            $entry = Publisher::where('name', $name)->where(fn ($q) => $q->whereNull('email')->orWhere('email', ''))
                ->where(fn ($q) => $q->whereNull('phone')->orWhere('phone', ''))->first();
        }
        if ($entry) {
            return $entry;
        }

        $slug = $base = Str::slug($name) ?: 'publisher-' . $user->id;
        for ($n = 2; Publisher::withTrashed()->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return Publisher::create(['name' => $name, 'slug' => $slug, 'email' => $user->email, 'phone' => $user->phone,
            'address' => $user->reg_data['address'] ?? null, 'country' => ($user->reg_data['country'] ?? null) ?: 'Bangladesh', 'is_active' => false, 'is_verified' => false]);
    }

    public function hideFromDirectories(User $user): void
    {
        if (AccountRole::has($user, 'author')) {
            $this->safely(fn () => $this->directoryRows('authors', $user)->update(['is_active' => false]));
        }
        if (AccountRole::has($user, 'publisher')) {
            $this->safely(fn () => $this->directoryRows('publishers', $user)->update(['is_active' => false, 'is_verified' => false]));
        }
        $this->forgetDirectories();
    }

    /** Directory entries of this person. A missing phone or email must not match every entry that has none. */
    public function directoryRows(string $table, User $user): \Illuminate\Database\Query\Builder
    {
        $keys = array_filter(['email' => $user->email, 'phone' => $user->phone, 'user_id' => $table === 'authors' ? $user->id : null]);

        return DB::table($table)->where(function ($q) use ($keys, $table, $user) {
            $keys ?: $q->whereRaw('1 = 0');
            foreach ($keys as $column => $value) {
                $q->orWhere($column, $value);
            }
        })->when($table === 'authors', fn ($q) => $q->where(fn ($w) => $w->whereNull('user_id')->orWhere('user_id', $user->id)));
    }

    private function mail(User $user, \Illuminate\Mail\Mailable $mail): void
    {
        if (AccountRole::realEmail($user->email)) {
            // an approval that is rolled back has told nobody
            DB::afterCommit(fn () => $this->safely(fn () => Mail::to($user->email)->send($mail)));
        }
    }

    private function forgetDirectories(): void
    {
        foreach (['authors_directory_all', 'featured_authors_home', 'publishers_directory_all', 'featured_publishers_home'] as $key) {
            Cache::forget($key);
        }
    }

    private function forgetCounts(): void
    {
        foreach (['admin_dash_pending_alerts', 'admin_dash_pending_records_10', 'admin_pending_registrations_count', 'admin_dash_recent_regs_6', 'admin_sidebar_pending_badges'] as $key) {
            Cache::forget($key);
        }
    }

    /** The decision itself is saved by now; a directory entry or a mail that fails is logged and does not undo it. */
    private function safely(callable $work): mixed
    {
        try {
            return $work();
        } catch (\Throwable $e) {
            Log::warning('Account approval follow-up failed: ' . $e->getMessage());

            return null;
        }
    }
}
