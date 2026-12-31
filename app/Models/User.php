<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    // Role constants
    const ROLE_SUPER_ADMIN= 'super_admin';
    const ROLE_ADMIN      = 'admin';
    const ROLE_SUB_ADMIN  = 'sub_admin';
    const ROLE_SELLER     = 'seller';
    const ROLE_PUBLISHER  = 'publisher';
    const ROLE_AUTHOR     = 'author';
    const ROLE_BUYER      = 'buyer';
    const ROLE_CUSTOMER   = 'customer';

    // Registration status
    const STATUS_PENDING  = 'pending';
    const STATUS_APPROVED = 'approved';
    const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'name', 'email', 'phone', 'password',
        'role', 'custom_role_id', 'avatar', 'is_active',
        'reg_status', 'reg_type', 'reg_data',
        'approved_by', 'approved_at', 'rejection_reason',
        'loyalty_points', 'affiliate_balance',
        'email_verified_at', 'phone_verified_at',
        'force_password_reset', 'ip_whitelist', 'session_invalidated_at',
    ];

    // Never sent along when a user is turned into JSON (API answers, model dumps): secrets and the identity details in reg_data.
    protected $hidden = ['password', 'remember_token', 'reg_data', 'ip_whitelist', 'otp_expires_at', 'session_invalidated_at', 'must_change_password', 'force_password_reset', 'two_step_secret', 'two_step_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at'      => 'datetime',
            'phone_verified_at'      => 'datetime',
            'password'               => 'hashed',
            'is_active'              => 'boolean',
            'reg_data'               => 'array',
            'loyalty_points'         => 'integer',
            'affiliate_balance'      => 'decimal:2',
            'force_password_reset'   => 'boolean',
            'session_invalidated_at' => 'datetime',
            'two_step_secret'        => 'encrypted',
            'two_step_codes'         => 'array',
            'two_step_at'            => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // one spelling each for a plain account, and no approval date on an account that is not approved
        static::saving(function (self $user) {
            if ($user->role === self::ROLE_BUYER) {
                $user->role = self::ROLE_CUSTOMER;
            }
            if ($user->reg_type === self::ROLE_CUSTOMER) {
                $user->reg_type = self::ROLE_BUYER;
            }
            if ($user->reg_status !== null && $user->reg_status !== self::STATUS_APPROVED && $user->isDirty(['reg_status', 'approved_at'])) {
                $user->approved_at = null;
                $user->approved_by = null;
            }
        });
    }

    // ─── Role & Permission IAM helpers ───────────────────────────────
    public function customRole()
    {
        return $this->belongsTo(AdminRole::class, 'custom_role_id');
    }

    public function directPermissions()
    {
        return $this->belongsToMany(
            AdminPermission::class,
            'user_has_permissions',
            'user_id',
            'permission_id'
        )->withPivot('is_granted')->withTimestamps();
    }

    /**
     * Check if user has permission (Super Admin -> Direct Override -> Role Inheritance).
     */
    public function hasPermission(string $permissionKey): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        // 1. Check User Direct Overrides
        $directOverride = \Illuminate\Support\Facades\DB::table('user_has_permissions')
            ->join('admin_permissions', 'user_has_permissions.permission_id', '=', 'admin_permissions.id')
            ->where('user_has_permissions.user_id', $this->id)
            ->where('admin_permissions.key', $permissionKey)
            ->select('user_has_permissions.is_granted')
            ->first();

        if ($directOverride !== null) {
            return (bool) $directOverride->is_granted;
        }

        // 2. Check Assigned Custom Role or Base Role
        $roleSlug = $this->customRole?->slug ?? $this->role;

        return \Illuminate\Support\Facades\DB::table('role_has_permissions')
            ->join('admin_permissions', 'role_has_permissions.permission_id', '=', 'admin_permissions.id')
            ->where('role_has_permissions.role', $roleSlug)
            ->where('admin_permissions.key', $permissionKey)
            ->exists();
    }

    /**
     * Get human-readable role name with badge.
     */
    public function getRoleDisplayName(): string
    {
        if ($this->customRole) {
            return $this->customRole->name;
        }

        return match ($this->role) {
            self::ROLE_ADMIN     => 'সুপার অ্যাডমিন (Admin)',
            self::ROLE_SUB_ADMIN => 'সাব-অ্যাডমিন (Sub Admin)',
            self::ROLE_SELLER    => 'সেলার / আউটলেট',
            self::ROLE_PUBLISHER => 'প্রকাশক (Publisher)',
            self::ROLE_AUTHOR    => 'লেখক (Author)',
            self::ROLE_BUYER, self::ROLE_CUSTOMER => 'ক্রেতা / পাঠক',
            default              => ucfirst(str_replace('_', ' ', $this->role)),
        };
    }

    public function isAdmin(): bool      
    { 
        // The administrator is decided by the role column only. It is never inferred from an e-mail, a phone number
        // or a row id, because users can edit those themselves (or register with a lookalike number).
        return in_array($this->role, [self::ROLE_ADMIN, 'super_admin'], true);
    }
    public function isSuperAdmin(): bool { return $this->isAdmin(); }
    public function hasAdminPermission(string $permissionKey): bool { return $this->hasPermission($permissionKey); }
    public function isSubAdmin(): bool   { return $this->isAdmin() || in_array($this->role, [self::ROLE_SUB_ADMIN, self::ROLE_ADMIN], true) || ($this->custom_role_id !== null); }
    public function isSeller(): bool     { return $this->isAdmin() || in_array($this->role, [self::ROLE_SELLER, self::ROLE_SUB_ADMIN], true) || \App\Support\AccountRole::has($this, 'seller'); }
    public function isPublisher(): bool  { return $this->isAdmin() || \App\Support\AccountRole::has($this, 'publisher'); }
    public function isAuthor(): bool     { return $this->isAdmin() || \App\Support\AccountRole::has($this, 'author'); }
    public function isBuyer(): bool      { return true; }
    public function isCustomer(): bool   { return in_array($this->role, [self::ROLE_BUYER, self::ROLE_CUSTOMER], true); }
    public function hasRole(string $role): bool { return $this->isAdmin() || $this->role === $role || ($this->customRole && $this->customRole->slug === $role); }

    // Verification status helpers (Customer mobile & email verification)
    public function isPhoneVerified(): bool
    {
        return !empty($this->phone_verified_at) || !empty($this->reg_data['phone_verified_at']);
    }

    public function isEmailVerified(): bool
    {
        return !empty($this->email_verified_at);
    }

    /**
     * Determine if user can place book orders:
     * - Customers must verify both mobile phone & email.
     * - All other users (Author, Publisher, Seller, Staff) must be approved by Admin.
     */
    public function canCustomerOrder(): bool
    {
        $status = $this->getOrderEligibilityStatus();
        return $status['can_order'];
    }

    /**
     * Get detailed order eligibility breakdown for notifications and error handling.
     */
    public function getOrderEligibilityStatus(): array
    {
        if ($this->isAdmin()) {
            return ['can_order' => true, 'reason' => null];
        }

        if ($this->isCustomer()) {
            // Quick ordering: a customer never has to verify before buying. Verification is asked for at tracking time
            // (OrderTrackingController); set shop.require_verified_customer_orders to true to bring the old rule back.
            if (config('shop.require_verified_customer_orders', false) !== true) {
                return ['can_order' => true, 'reason' => null];
            }

            $phoneVerified = $this->isPhoneVerified();
            $emailVerified = $this->isEmailVerified();

            if (!$phoneVerified && !$emailVerified) {
                return [
                    'can_order' => false,
                    'reason' => 'both_unverified',
                    'message' => 'অর্ডার সম্পন্ন করতে আপনার মোবাইল নম্বর ও ইমেইল ঠিকানা উভয়টিই ভেরিফাই করা আবশ্যক।',
                ];
            }

            if (!$phoneVerified) {
                return [
                    'can_order' => false,
                    'reason' => 'phone_unverified',
                    'message' => 'অর্ডার সম্পন্ন করতে আপনার মোবাইল নম্বরটি ভেরিফাই করা আবশ্যক।',
                ];
            }

            if (!$emailVerified) {
                return [
                    'can_order' => false,
                    'reason' => 'email_unverified',
                    'message' => 'অর্ডার সম্পন্ন করতে আপনার ইমেইল ঠিকানাটি ভেরিফাই করা আবশ্যক।',
                ];
            }

            return ['can_order' => true, 'reason' => null];
        }

        // For non-customers (Author, Publisher, Seller, Staff)
        // Buying books is not a seller's or author's work: whoever still waits for approval (or was refused) buys like any
        // other customer. Their dashboard stays shut (portal.approved). Only an account the office switched off is stopped.
        if (!$this->isApproved() && !$this->is_active && !$this->isPending()) {
            $roleLabel = match ($this->role) {
                self::ROLE_AUTHOR    => 'লেখক',
                self::ROLE_PUBLISHER => 'প্রকাশক',
                self::ROLE_SELLER    => 'সেলার',
                default              => 'ইউজার',
            };
            return [
                'can_order' => false,
                'reason' => 'account_off',
                'message' => "আপনার {$roleLabel} অ্যাকাউন্টটি বন্ধ আছে। নিজের জন্য কিনতে লগআউট করে অতিথি হিসেবে অর্ডার করুন, বা আমাদের ফোন করুন।",
            ];
        }

        return ['can_order' => true, 'reason' => null];
    }

    // Registration status helpers
    public function isPending(): bool  { return $this->isAdmin() ? false : ($this->reg_status === self::STATUS_PENDING); }
    public function isApproved(): bool { 
        if ($this->isAdmin()) {
            return true;
        }
        // Applicants for a privileged role (author / publisher / seller) stay locked out until an admin approves,
        // even though they sign in with the plain 'customer' role while pending.
        if (in_array($this->role, [self::ROLE_AUTHOR, self::ROLE_SELLER, self::ROLE_PUBLISHER], true)
            || in_array($this->reg_type, ['author', 'publisher', 'seller'], true)) {
            return $this->reg_status === self::STATUS_APPROVED && (bool) $this->is_active;
        }
        return $this->reg_status === self::STATUS_APPROVED || in_array($this->role, [self::ROLE_BUYER, self::ROLE_CUSTOMER, self::ROLE_ADMIN], true); 
    }
    public function isRejected(): bool { return $this->isAdmin() ? false : ($this->reg_status === self::STATUS_REJECTED); }

    // ─── Relationships ───────────────────────────────────────────────
    public function orders()
    {
        return $this->hasMany(\App\Models\Order::class, 'user_id');
    }

    public function bills()
    {
        return $this->hasMany(\App\Models\Bill::class, 'seller_id');
    }

    public function appointmentLetter()
    {
        return $this->hasOne(\App\Models\AppointmentLetter::class);
    }

    public function payPlan()
    {
        // the one in force: a plan for the next fair may already be waiting
        return $this->hasOne(\App\Models\SellerPayPlan::class)->where('effective_month', '<=', now()->format('Y-m'))->orderByDesc('effective_month');
    }

    public function wishlists()
    {
        return $this->hasMany(\Modules\Book\Models\Wishlist::class, 'user_id');
    }

    public function getPublisherRecord(): ?\Modules\Publisher\Models\Publisher
    {
        // By this account's own e-mail / phone. An empty value never matches: where('email', null) would pick
        // any publisher without an e-mail.
        $publisher = null;
        if (!empty($this->email) || !empty($this->phone)) {
            $publisher = \Modules\Publisher\Models\Publisher::where(function ($q) {
                if (!empty($this->email)) $q->orWhere('email', $this->email);
                if (!empty($this->phone)) $q->orWhere('phone', $this->phone);
            })->first();
        }

        // By name only when that publisher's contact belongs to no other account: registering under another
        // house's name must not open its books, orders and payments.
        foreach (array_filter([$this->name, $this->reg_data['publisher_name'] ?? null]) as $name) {
            if ($publisher) {
                break;
            }
            $candidate = \Modules\Publisher\Models\Publisher::where('name', $name)->first();
            if ($candidate && !$this->contactBelongsToSomeoneElse($candidate->email, $candidate->phone)) {
                $publisher = $candidate;
            }
        }

        // Auto-create publisher record if not found but user is approved publisher
        if (!$publisher && $this->isPublisher() && $this->isApproved()) {
            $pName = !empty($this->reg_data['publisher_name']) ? $this->reg_data['publisher_name'] : $this->name;
            $slug = \Illuminate\Support\Str::slug($pName) ?: 'publisher-' . $this->id;
            if (\Modules\Publisher\Models\Publisher::where('slug', $slug)->exists()) {
                $slug .= '-' . $this->id;
            }
            $publisher = \Modules\Publisher\Models\Publisher::create([
                'name'        => $pName,
                'slug'        => $slug,
                'email'       => $this->email,
                'phone'       => $this->phone,
                'address'     => $this->reg_data['address'] ?? null,
                'is_active'   => true,
                'is_verified' => true,
            ]);
        }

        return $publisher;
    }

    public function authorProfile(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\Modules\Author\Models\Author::class, 'user_id');
    }

    public function royalties(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\AuthorRoyalty::class, 'user_id');
    }

    public function payoutRequests(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\AuthorPayoutRequest::class, 'user_id');
    }

    public function honorariums(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\AuthorHonorarium::class, 'author_user_id');
    }

    public function givenHonorariums(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\AuthorHonorarium::class, 'donor_user_id');
    }

    public function ebookLibrary(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\UserEbookLibrary::class, 'user_id');
    }

    public function purchasedEbooks(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(\Modules\Ebook\Models\Ebook::class, 'user_ebook_library', 'user_id', 'ebook_id')
            ->withPivot(['access_type', 'last_read_page', 'progress_percent', 'bookmarks_data', 'is_active'])
            ->withTimestamps();
    }

    public function author(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->authorProfile();
    }

    /** Is this e-mail or phone the login of another account? */
    private function contactBelongsToSomeoneElse(?string $email, ?string $phone): bool
    {
        if (empty($email) && empty($phone)) {
            return false;
        }

        return static::query()->whereKeyNot($this->id ?? 0)->where(function ($q) use ($email, $phone) {
            if (!empty($email)) $q->orWhere('email', $email);
            if (!empty($phone)) $q->orWhere('phone', $phone);
        })->exists();
    }

    public function getAuthorRecord(): ?\Modules\Author\Models\Author
    {
        if (empty($this->id)) {
            return null;
        }

        try {
            $author = \Modules\Author\Models\Author::where('user_id', $this->id)->first();
            if ($author) {
                return $author;
            }

            // Matching by email, phone or name, and creating a profile, waits for the admin's approval.
            if ($this->reg_status !== self::STATUS_APPROVED && !$this->isAdmin()) {
                return null;
            }

            if (!empty($this->email) || !empty($this->phone)) {
                // Only a profile nobody has claimed yet: another author's record never opens for this account.
                $author = \Modules\Author\Models\Author::whereNull('user_id')->where(function($q) {
                    if (!empty($this->email)) $q->orWhere('email', $this->email);
                    if (!empty($this->phone)) $q->orWhere('phone', $this->phone);
                })->first();
            }

            $regData = is_array($this->reg_data) ? $this->reg_data : [];
            $penName = !empty($regData['pen_name']) ? trim($regData['pen_name']) : (!empty($regData['name_bn']) ? trim($regData['name_bn']) : null);
            $nameBn = !empty($regData['name_bn']) ? trim($regData['name_bn']) : (!empty($regData['name_bangla']) ? trim($regData['name_bangla']) : $penName);

            if (!$author && !empty($penName)) {
                $author = \Modules\Author\Models\Author::whereNull('user_id')->where(fn ($q) => $q->where('name', $penName)->orWhere('name_bn', $penName))->first();
            }

            if (!$author && !empty($this->name)) {
                $author = \Modules\Author\Models\Author::whereNull('user_id')->where(fn ($q) => $q->where('name', $this->name)->orWhere('name_en', $this->name))->first();
            }

            if (!$author && $this->exists && $this->isAuthor()) {
                $displayName = $penName ?: $this->name;
                $slug = \Illuminate\Support\Str::slug($this->name ?: $displayName) ?: 'author-' . $this->id;
                if (\Modules\Author\Models\Author::where('slug', $slug)->exists()) {
                    $slug .= '-' . $this->id . '-' . \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(4));
                }
                $author = \Modules\Author\Models\Author::create([
                    'user_id'            => $this->id,
                    'name'               => $displayName,
                    'name_bn'            => $nameBn ?: $displayName,
                    'name_en'            => $this->name,
                    'slug'               => $slug,
                    'email'              => $this->email,
                    'phone'              => $this->phone,
                    'bio'                => $regData['bio'] ?? null,
                    'avatar'             => $this->avatar ?: ($regData['avatar'] ?? null),
                    'website'            => $regData['website'] ?? null,
                    'is_active'          => true,
                    'is_verified'        => true,
                    'royalty_percentage' => 50.00,
                    'wallet_balance'     => 0.00,
                ]);
            } elseif ($author && empty($author->user_id) && $this->exists) {
                $author->update(['user_id' => $this->id]);
            }

            return $author;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("User::getAuthorRecord failed: " . $e->getMessage());
            return null;
        }
    }

    public function getDesignationAttribute(): string
    {
        if (!empty($this->reg_data['designation'])) {
            return (string) $this->reg_data['designation'];
        }

        try {
            $emp = \App\Models\IdeaEmployee::where('email', $this->email)
                ->orWhere('phone', $this->phone)
                ->orWhere('name', $this->name)
                ->first();
            if ($emp && !empty($emp->designation)) {
                return $emp->designation;
            }
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        return match ($this->role) {
            'admin'     => 'ব্যবস্থাপনা পরিচালক (অ্যাডমিন)',
            'sub_admin' => 'সহকারী ব্যবস্থাপক / কর্মকর্তা',
            'seller'    => 'সেলস ও বিলিং এক্সিকিউটিভ',
            'publisher' => 'প্রকাশক ও পরিবেশক',
            default     => 'বিল প্রস্তুতকারী কর্মকর্তা',
        };
    }

    public function getDesignationEnAttribute(): string
    {
        if (!empty($this->reg_data['designation'])) {
            return (string) $this->reg_data['designation'];
        }

        try {
            $emp = \App\Models\IdeaEmployee::where('email', $this->email)
                ->orWhere('phone', $this->phone)
                ->orWhere('name', $this->name)
                ->first();
            if ($emp && !empty($emp->designation)) {
                return $emp->designation;
            }
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        return match ($this->role) {
            'admin'     => 'Managing Director / Admin',
            'sub_admin' => 'Assistant Manager / Executive',
            'seller'    => 'Sales & Billing Executive',
            'publisher' => 'Publisher / Distributor',
            default     => 'Billing Officer / Creator',
        };
    }

    /**
     * Dynamic Avatar URL for User
     */
    public function getAvatarUrlAttribute(): ?string
    {
        if ($this->exists && $this->getKey()) {
            return \Illuminate\Support\Facades\Cache::remember(
                'user_avatar_url_' . $this->getKey() . '_' . ($this->updated_at?->timestamp ?? 0),
                300,
                fn () => $this->resolveAvatarUrl()
            );
        }

        return $this->resolveAvatarUrl();
    }

    private function resolveAvatarUrl(): ?string
    {
        $avatar = $this->avatar 
            ?? ($this->reg_data['avatar'] ?? null)
            ?? ($this->reg_data['photo'] ?? null)
            ?? ($this->reg_data['profile_photo'] ?? null);

        if (empty($avatar)) {
            try {
                $author = $this->getAuthorRecord();
                if ($author && !empty($author->avatar)) {
                    $avatar = $author->avatar;
                }
            } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }
        }

        if (empty($avatar)) {
            try {
                $emp = \App\Models\IdeaEmployee::where('email', $this->email)
                    ->orWhere('phone', $this->phone)
                    ->orWhere('name', $this->name)
                    ->first();
                if ($emp && !empty($emp->avatar)) {
                    $avatar = $emp->avatar;
                } elseif ($emp && !empty($emp->photo)) {
                    $avatar = $emp->photo;
                }
            } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }
        }

        if (!empty($avatar)) {
            $avatar = trim((string) $avatar);
            $avatar = str_replace('\\', '/', $avatar);

            if (str_starts_with($avatar, 'data:image')) {
                return $avatar;
            }

            if (str_starts_with($avatar, 'http://') || str_starts_with($avatar, 'https://')) {
                return $avatar;
            }

            $cleanPath = ltrim($avatar, '/');
            if (str_starts_with($cleanPath, 'storage/')) {
                return asset($cleanPath);
            }
            if (str_starts_with($cleanPath, 'public/')) {
                return asset('storage/' . substr($cleanPath, 7));
            }

            return asset('storage/' . $cleanPath);
        }

        return self::initialsAvatar($this->name);
    }

    /**
     * A letter avatar drawn here (inline SVG), so a member's name is never sent to an outside image service.
     */
    public static function initialsAvatar(?string $name, string $background = '#0284c7'): string
    {
        $words = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: ['U'];
        $letters = mb_strtoupper(mb_substr($words[0], 0, 1) . (isset($words[1]) ? mb_substr($words[1], 0, 1) : ''));
        $text = htmlspecialchars($letters, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="128" height="128" viewBox="0 0 128 128">'
            . '<rect width="128" height="128" fill="' . htmlspecialchars($background, ENT_QUOTES) . '"/>'
            . '<text x="50%" y="50%" dy=".35em" text-anchor="middle" fill="#fff" font-family="Arial,sans-serif" font-size="52" font-weight="700">'
            . $text . '</text></svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * User Initials
     */
    public function getInitialsAttribute(): string
    {
        $name = trim($this->name ?? '');
        if (empty($name)) {
            return 'ইউ';
        }

        $words = preg_split('/\s+/u', $name);
        if (count($words) >= 2) {
            return mb_substr($words[0], 0, 1) . mb_substr($words[1], 0, 1);
        }

        return mb_substr($name, 0, 1);
    }
}
