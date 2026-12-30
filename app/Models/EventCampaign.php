<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EventCampaign extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'event_campaigns';

    protected $fillable = [
        'title',
        'slug',
        'type',
        'badge_text',
        'short_description',
        'description',
        'banner_image',
        'theme_color',
        'has_fee_or_donation',
        'fee_amount',
        'is_donation_flexible',
        'min_donation',
        'payment_methods',
        'payment_instructions',
        'custom_fields',
        'form_settings',
        'table_settings',
        'starts_at',
        'ends_at',
        'max_participants',
        'is_active',
        'success_message',
        'redirect_url',
        'contact_phone',
        'contact_email',
    ];

    protected $casts = [
        'has_fee_or_donation'  => 'boolean',
        'is_donation_flexible' => 'boolean',
        'fee_amount'           => 'decimal:2',
        'min_donation'         => 'decimal:2',
        'custom_fields'        => 'array',
        'form_settings'        => 'array',
        'table_settings'       => 'array',
        'is_active'            => 'boolean',
        'starts_at'            => 'datetime',
        'ends_at'              => 'datetime',
        'max_participants'     => 'integer',
    ];

    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class, 'event_campaign_id');
    }

    public function getPublicUrlAttribute(): string
    {
        return url('/' . ltrim($this->slug, '/'));
    }

    public function isExpired(): bool
    {
        if ($this->ends_at && now()->isAfter($this->ends_at)) {
            return true;
        }
        return false;
    }

    public function isFull(): bool
    {
        if ($this->max_participants && $this->registrations()->count() >= $this->max_participants) {
            return true;
        }
        return false;
    }

    /**
     * The event's own logo, wherever the admin uploaded it: the card designer's event logo, the form header logo,
     * or an older "logo_url" setting. Stored path / URL, or null when the event has no logo.
     */
    public function eventLogoPath(): ?string
    {
        $fs = is_array($this->form_settings ?? null) ? $this->form_settings : [];
        $card = is_array($fs['card_design'] ?? null) ? $fs['card_design'] : [];
        foreach ([$card['event_logo_image'] ?? null, $fs['logo_image'] ?? null, $fs['logo_url'] ?? null] as $p) {
            if (is_string($p) && trim($p) !== '') {
                return trim($p);
            }
        }

        return null;
    }

    /** One range and one starting size for the form logo, whichever screen sets or shows it. */
    public const LOGO_MIN = 30;
    public const LOGO_MAX_WIDTH = 350;
    public const LOGO_MAX_HEIGHT = 250;
    public const LOGO_DEFAULT = 75;

    /** What a campaign is called on screen, by its type. */
    public const TYPE_LABELS = [
        'event' => 'অনুষ্ঠান', 'writer' => 'লেখক নিবন্ধন', 'library' => 'পাঠাগার', 'book_grant' => 'বই অনুদান', 'scholarship' => 'শিক্ষাবৃত্তি',
        'donation' => 'অনুদান', 'competition' => 'প্রতিযোগিতা', 'workshop' => 'কর্মশালা',
    ];

    /** Icons an admin can pick for a form without a logo. */
    public const EMBLEMS = [
        'fa-feather-pointed' => 'পালক কলম', 'fa-book-open' => 'খোলা বই', 'fa-graduation-cap' => 'গ্র্যাজুয়েশন টুপি', 'fa-file-signature' => 'ফরম ও স্বাক্ষর',
        'fa-award' => 'সম্মাননা', 'fa-star' => 'তারা', 'fa-pen-nib' => 'কলমের নিব', 'fa-scroll' => 'সনদ',
    ];

    public const FORM_FONTS = ['Hind Siliguri', 'Noto Serif Bengali', 'Tiro Bangla', 'Kalpurush', 'Inter'];

    /** The logo of the registration form: uploaded in the studio, else the older link the library page saved. */
    public function formLogoPath(): ?string
    {
        $fs = is_array($this->form_settings) ? $this->form_settings : [];
        foreach ([$fs['logo_image'] ?? null, $fs['logo_url'] ?? null] as $p) {
            if (is_string($p) && trim($p) !== '') {
                return trim($p);
            }
        }

        return null;
    }

    /** Address of the form logo, or null when none is set or its file is gone (so no broken picture is drawn). */
    public function formLogoUrl(): ?string
    {
        $p = $this->formLogoPath();
        if ($p === null || str_starts_with($p, 'data:image')) {
            return $p;
        }
        if ($rel = \App\Support\CampaignFiles::relative($p)) {
            if (\Illuminate\Support\Facades\Storage::disk('public')->exists($rel) || is_file(public_path('storage/' . $rel))) {
                return '/storage/' . $rel;
            }
            if (is_file(public_path($rel))) {
                return '/' . $rel;
            }

            return null;
        }
        if (! preg_match('#^https?://[^/]+(/.*)$#i', $p, $m)) {
            return null;
        }

        // this site's own public file by full address (e.g. /images/logo.png), or a picture kept elsewhere
        return is_file(public_path(ltrim($m[1], '/'))) ? $m[1] : $p;
    }

    /** Place and date lines of the form as people read them: what is saved, else what this form has always shown. */
    public function formFacts(): array
    {
        $fs = is_array($this->form_settings) ? $this->form_settings : [];
        $old = in_array((string) $this->slug, self::LEGACY_SLUGS[self::KIND_WRITER], true)
            ? ['venue' => 'স্থান: সরকারি টিচার্স ট্রেনিং কলেজ, রংপুর, বাংলাদেশ', 'date' => 'তারিখ: ১৩ নভেম্বর ২০২৬'] : [];

        return [
            'venue' => (string) ($fs['form_venue'] ?? $old['venue'] ?? ''),
            'date'  => (string) ($fs['form_date'] ?? $old['date'] ?? ($this->starts_at ? 'তারিখ: ' . \App\Support\Bn::date($this->starts_at) : '')),
        ];
    }

    public function defaultEmblem(): string
    {
        return match ($this->kind()) {
            self::KIND_SCHOLARSHIP => 'fa-graduation-cap',
            self::KIND_LIBRARY     => 'fa-book-open',
            self::KIND_WRITER      => 'fa-feather-pointed',
            default                => 'fa-file-signature',
        };
    }

    /**
     * How the form logo is drawn: the same numbers for the forms, the prints and the studio. A smaller place passes
     * its own limits and the logo shrinks inside them in proportion.
     */
    public function logoLook(int $maxWidth = self::LOGO_MAX_WIDTH, int $maxHeight = self::LOGO_MAX_HEIGHT): array
    {
        $fs = is_array($this->form_settings) ? $this->form_settings : [];
        $size = (int) ($fs['logo_size'] ?? 0) ?: self::LOGO_DEFAULT;
        $w = max(self::LOGO_MIN, min(self::LOGO_MAX_WIDTH, (int) ($fs['logo_width'] ?? 0) ?: $size));
        $h = max(self::LOGO_MIN, min(self::LOGO_MAX_HEIGHT, (int) ($fs['logo_height'] ?? 0) ?: $size));
        $k = min(1, $maxWidth / $w, $maxHeight / $h);
        $shape = in_array($fs['logo_shape'] ?? '', ['circle', 'rounded', 'square'], true) ? $fs['logo_shape'] : 'default';
        $color = self::hexColor($fs['logo_border_color'] ?? null, '#0f172a');
        $border = max(0, min(10, (int) ($fs['logo_border_width'] ?? 0)));

        return [
            'width'  => (int) round($w * $k),
            'height' => (int) round($h * $k),
            'fit'    => in_array($fs['logo_fit'] ?? '', ['cover', 'fill', 'scale-down'], true) ? $fs['logo_fit'] : 'contain',
            'shape'  => $shape,
            'radius' => match ($shape) { 'circle' => '50%', 'rounded' => '12px', default => '0px' },
            'border_width' => $border,
            'border_color' => $color,
            'border' => $border ? "border: {$border}px solid {$color};" : '',
            'x'      => max(-150, min(150, (int) ($fs['logo_offset_x'] ?? 0))),
            'y'      => max(-150, min(150, (int) ($fs['logo_offset_y'] ?? 0))),
            'bg'     => in_array($fs['logo_bg'] ?? '', ['white', '#ffffff'], true) ? '#ffffff' : 'transparent',
            'icon'   => isset(self::EMBLEMS[$fs['emblem_icon'] ?? '']) ? $fs['emblem_icon'] : $this->defaultEmblem(),
        ];
    }

    /** #rrggbb as typed, or the fallback: colours go straight into style tags. */
    public static function hexColor(mixed $value, string $default = '#0284c7'): string
    {
        return is_string($value) && preg_match('/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', trim($value)) ? trim($value) : $default;
    }

    /** Why an address cannot be a campaign's: it already opens another page of the site. Null when it is free. */
    public static function slugProblem(string $slug): ?string
    {
        $slug = strtolower(trim($slug));
        if (in_array($slug, array_merge(...array_values(self::LEGACY_SLUGS)), true)) {
            return null;
        }
        $taken = file_exists(public_path($slug)) || collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->contains(fn ($route) => strtok(trim($route->uri(), '/'), '/') === $slug);

        return $taken ? "'{$slug}' ঠিকানাটি সাইটের অন্য পাতায় ব্যবহার হয়। অন্য একটি ঠিকানা দিন।" : null;
    }

    /** Changes the address and remembers the old one, so links already shared keep opening this campaign. */
    public function moveTo(string $slug): void
    {
        $slug = strtolower(trim($slug));
        $old = (string) $this->getOriginal('slug');
        $this->slug = $slug;
        if ($old === '' || $old === $slug) {
            return;
        }
        $fs = is_array($this->form_settings) ? $this->form_settings : [];
        $fs['old_slugs'] = array_slice(array_values(array_unique(array_diff([...(array) ($fs['old_slugs'] ?? []), $old], [$slug]))), -10);
        $this->form_settings = $fs;
    }

    /** The event logo as a data: URI (prints, PDFs and card images work without extra requests), or null. */
    public function eventLogoDataUri(): ?string
    {
        $p = $this->eventLogoPath();
        if ($p === null) {
            return null;
        }
        if (str_starts_with($p, 'data:image')) {
            return $p;
        }
        if (preg_match('#^https?://#i', $p)) {
            // a full link to this site's own storage: read the file instead of fetching it
            $p = preg_replace('#^https?://[^/]+/#', '', $p);
        }

        return EventRegistration::imageDataUri($p);
    }

    /**
     * Header / logo settings of the scholarship form, with English-only text and safe defaults.
     * One source for the application page, its A4 preview, the print, the PDF and the success page.
     */
    public function scholarshipHeader(): array
    {
        $fs = is_array($this->form_settings) ? $this->form_settings : [];
        $en = fn ($v, string $default = '') => (is_string($v) && trim($v) !== '' && !preg_match('/\p{Bengali}/u', $v)) ? trim($v) : $default;
        $side = in_array($fs['sch_logo_side'] ?? 'left', ['left', 'center', 'hidden'], true) ? ($fs['sch_logo_side'] ?? 'left') : 'left';

        return [
            'title'      => $en($fs['sch_title'] ?? null, 'Joyee Shikkhabritti'),
            'heading'    => $en($fs['sch_heading'] ?? null, 'Scholarship'),
            'session'    => $en($fs['sch_session'] ?? null, 'Session 2027'),
            'org'        => $en($fs['form_org'] ?? null),
            'subhead'    => $en($fs['form_subhead'] ?? null),
            'venue'      => $en($fs['form_venue'] ?? null),
            'date'       => $en($fs['form_date'] ?? null),
            'copy_tag'   => $en($fs['form_copy_tag'] ?? null),
            'logo_side'  => $side,
            'logo_size'  => $this->logoLook(160, 120)['height'],
            'logo_image' => $this->formLogoPath(),
        ];
    }

    /**
     * Why the public form is closed right now: 'inactive' | 'expired' | 'full', or null while it is open.
     */
    public function closedReason(): ?string
    {
        return match (true) {
            !$this->is_active  => 'inactive',
            $this->isExpired() => 'expired',
            $this->isFull()    => 'full',
            default            => null,
        };
    }

    /** Changes whenever something that is drawn on the share picture changes, so crawlers refetch it. */
    public function shareImageVersion(): string
    {
        return substr(md5(implode('|', [
            $this->banner_image, $this->title, $this->theme_color, $this->updated_at?->timestamp, 'v2',
        ])), 0, 10);
    }

    /**
     * Picture shown when the campaign's link is shared (Facebook, WhatsApp, ...): always a 1200x630 card
     * made from this campaign's own banner, never the site's main banner.
     */
    public function shareImageUrl(): string
    {
        return route('event.share-image', ['slug' => $this->slug, 'v' => $this->shareImageVersion()]);
    }

    /** The address people share: the campaign's own slug (not an old fixed address). */
    public function shareUrl(): string
    {
        return route('event.show', ['slug' => $this->slug]);
    }

    public function canAcceptRegistrations(): bool
    {
        return $this->is_active && !$this->isExpired() && !$this->isFull();
    }

    public const KIND_SCHOLARSHIP = 'scholarship';
    public const KIND_LIBRARY     = 'library';
    public const KIND_WRITER      = 'writer';
    public const KIND_EVENT       = 'event';

    /**
     * Old public addresses per kind. They only decide which campaign an old link opens; what a campaign IS
     * comes from its own type/flags (see kind()), so renaming a slug never turns one form into another.
     */
    public const LEGACY_SLUGS = [
        self::KIND_SCHOLARSHIP => ['jshikkhabritti', 'scholarship', 'shikkhabritti'],
        self::KIND_WRITER      => ['rsu', 'rsutshab', 'rangpursutsab'],
        self::KIND_LIBRARY     => ['pathagar', 'library', 'boi-bitoron', 'library-grant', 'pathagar-nibondhon'],
    ];

    /**
     * What this campaign is. Exactly one answer, decided in a fixed order from the campaign's own data:
     * scholarship, then library, then writer, otherwise a plain event. Campaigns saved before the type/flags
     * existed are recognised by their original slug.
     */
    public function kind(): string
    {
        $fs = is_array($this->form_settings) ? $this->form_settings : [];
        $slug = (string) $this->slug;

        if ($this->type === 'scholarship' || !empty($fs['is_scholarship_form']) || $slug === 'jshikkhabritti') {
            return self::KIND_SCHOLARSHIP;
        }
        if ($this->type === 'library' || !empty($fs['is_library_form']) || $slug === 'pathagar') {
            return self::KIND_LIBRARY;
        }
        if ($this->type === 'writer' || !empty($fs['is_writer_form']) || in_array($slug, self::LEGACY_SLUGS[self::KIND_WRITER], true)) {
            return self::KIND_WRITER;
        }

        return self::KIND_EVENT;
    }

    public function isScholarship(): bool { return $this->kind() === self::KIND_SCHOLARSHIP; }
    public function isLibrary(): bool     { return $this->kind() === self::KIND_LIBRARY; }
    public function isWriter(): bool      { return $this->kind() === self::KIND_WRITER; }

    /**
     * Resolve route binding by either numeric ID or campaign slug (e.g. 'rsu' or 3).
     */
    public function resolveRouteBinding($value, $field = null)
    {
        return $this->where($field ?? 'id', $value)
            ->orWhere('slug', $value)
            ->first() ?? abort(404);
    }

    /** Scholarship, library and writer applications are reviewed by an admin before a card or slip is issued. */
    public function requiresApproval(): bool
    {
        return $this->kind() !== self::KIND_EVENT || !empty($this->form_settings['requires_approval']);
    }

    /**
     * The campaign a public address belongs to: the campaign with exactly that slug, else (for an old address)
     * the first campaign of the kind that address stood for. Active campaigns win over closed ones.
     * With $create, an old address whose kind has no campaign at all gets a default one - unless the admin
     * deleted a campaign under that slug, which stays deleted.
     */
    public static function resolve(string $slug, bool $create = false): ?self
    {
        $exact = static::where('slug', $slug)->first();
        if ($exact) {
            return $exact;
        }
        // an address this campaign had before the admin renamed it
        $moved = static::where('form_settings', 'like', '%old_slugs%')->orderByDesc('is_active')->orderBy('id')->get()
            ->first(fn (self $c) => in_array($slug, (array) ($c->form_settings['old_slugs'] ?? []), true));
        if ($moved) {
            return $moved;
        }

        $kind = collect(self::LEGACY_SLUGS)->search(fn ($slugs) => in_array($slug, $slugs, true));
        if ($kind === false) {
            return null;
        }

        $found = static::orderByDesc('is_active')->orderBy('id')->get()->first(fn (self $c) => $c->kind() === $kind);
        if ($found || !$create || static::onlyTrashed()->where('slug', $slug)->exists()) {
            return $found;
        }

        return static::create(static::defaultsFor($kind, $slug));
    }

    /** Starting campaign for an old public address that has no campaign yet. */
    protected static function defaultsFor(string $kind, string $slug): array
    {
        $base = ['slug' => $slug, 'has_fee_or_donation' => false, 'fee_amount' => 0.00, 'is_active' => true, 'custom_fields' => []];

        return $base + match ($kind) {
            self::KIND_SCHOLARSHIP => [
                'title'             => 'Joyee Shikkha Britti Application Form',
                'type'              => 'scholarship',
                'badge_text'        => 'Education Scholarship 2026',
                'short_description' => 'Higher Secondary & Bachelor\'s Education Scholarship Application Form',
                'description'       => 'Higher Secondary and Bachelor\'s students can apply for the Joyee Shikkha Britti. Please provide accurate academic details. Max 50 words reason for scholarship.',
                'theme_color'       => '#0f3a68',
                'success_message'   => 'Your scholarship application has been successfully submitted! Please print or download your application form below.',
                'form_settings'     => ['is_scholarship_form' => true],
            ],
            self::KIND_WRITER => [
                'title'             => 'রংপুর সাহিত্য উৎসব ও লেখক সমাবেশ ২০২৬',
                'type'              => 'writer',
                'badge_text'        => 'লেখক ও প্রতিনিধি নিবন্ধন',
                'short_description' => 'রংপুর সাহিত্য উৎসব ও লিটিলম্যাগ মেলা ২০২৬ এ লেখক নিবন্ধন ও আমন্ত্রণ কার্ড সংগ্রহ ফরম।',
                'description'       => 'উত্তরবঙ্গের সর্ববৃহৎ সাহিত্য মিলনমেলায় অংশ নিতে লেখকবৃন্দকে এই ফরম পূরণ করার জন্য আমন্ত্রণ জানানো হচ্ছে।',
                'theme_color'       => '#991b1b',
                'success_message'   => 'আপনার লেখক নিবন্ধন সফলভাবে জমা হয়েছে! এডমিন অনুমোদন দিলে মোবাইল নম্বর দিয়ে লগইন করে আমন্ত্রণ কার্ড ডাউনলোড করতে পারবেন।',
                'form_settings'     => ['is_writer_form' => true, 'requires_approval' => true],
            ],
            default => [
                'title'             => 'বিনামূল্যে বই বিতরণ কর্মসূচি ও পাঠাগার নিবন্ধন ২০২৬',
                'type'              => 'library',
                'badge_text'        => 'পাঠাগার বই অনুদান ২০২৬',
                'short_description' => 'বিনামূল্যে বই বিতরণ কর্মসূচিতে অংশ নিয়ে পাঠাগার ও শিক্ষা প্রতিষ্ঠানের জন্য বই অনুদান প্রাপ্তির নিবন্ধন ফরম।',
                'description'       => 'আইডিয়া পাঠাগারের বিনামূল্যে বই বিতরণ কর্মসূচি, নিবন্ধন সম্পন্ন করুন।',
                'theme_color'       => '#047857',
                'success_message'   => 'আপনার পাঠাগারের নিবন্ধন সফলভাবে সম্পন্ন হয়েছে! বই অনুদানের তথ্য জানিয়ে দেওয়া হবে।',
                'form_settings'     => ['is_library_form' => true, 'requires_approval' => true],
            ],
        };
    }
}
