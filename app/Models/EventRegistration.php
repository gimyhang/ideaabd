<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EventRegistration extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'entries';

    protected $fillable = [
        'event_campaign_id',
        'user_id',
        'registration_number',
        'name',
        'phone',
        'email',
        'address',
        'district',
        'thana',
        'institution_or_org',
        'designation_or_class',
        'has_previous_books',
        'previous_books_year',
        'previous_books_count',
        'amount_paid',
        'payment_method',
        'transaction_id',
        'payment_status',
        'form_data',
        'status',
        'admin_notes',
        'ip_address',
    ];

    protected $casts = [
        'amount_paid'          => 'decimal:2',
        'form_data'            => 'array',
        'previous_books_count' => 'integer',
    ];

    public const STATUS_LABELS = ['confirmed' => 'অনুমোদিত', 'approved' => 'অনুমোদিত', 'selected' => 'নির্বাচিত', 'attended' => 'উপস্থিত', 'pending' => 'অপেক্ষমাণ', 'rejected' => 'বাতিল'];

    public const PAYMENT_LABELS = ['verified' => 'যাচাই হয়েছে', 'pending' => 'যাচাই বাকি', 'free' => 'ফ্রি', 'waived' => 'মওকুফ', 'refunded' => 'ফেরত', 'paid' => 'পরিশোধিত'];

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? (string) $this->status;
    }

    public function paymentLabel(): string
    {
        return self::PAYMENT_LABELS[$this->payment_status] ?? (string) $this->payment_status;
    }

    /** Who the list names: the library for a library's application, else the person. */
    public function displayName(): string
    {
        $library = $this->isLibrary() ? trim((string) ($this->institution_or_org ?: ($this->form_data['library_name'] ?? ''))) : '';

        return $library !== '' ? $library : (string) $this->name;
    }

    /** Address of the person's picture, wherever the form stored it, or null. */
    public function photoUrl(): ?string
    {
        $fd = $this->form_data ?? [];
        $path = $fd['student_photo'] ?? $fd['photo'] ?? $fd['author_photo'] ?? null;
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        return preg_match('#^https?://#i', $path) ? $path : asset('storage/' . preg_replace('#^/?(?:public/|storage/)*#', '', $path));
    }

    /** Has the admin already said yes (in any form)? */
    public function isApproved(): bool
    {
        return in_array($this->status, \App\Support\CampaignFilter::APPROVED, true);
    }

    protected static function booted(): void
    {
        $moved = fn (self $r) => \App\Support\CampaignAnalysis::touch($r->event_campaign_id);
        static::saved($moved);
        static::deleted($moved);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(EventCampaign::class, 'event_campaign_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Auto generate friendly registration number (Supports RSU sequential format RSU-2026-001)
     */
    public const SCHOLARSHIP_SESSION = '2027';

    /** Scholarship applications hold ID and payment details: their forms are never reachable by guessing a number. */
    public function isScholarship(): bool
    {
        return $this->campaign?->isScholarship() ?? false;
    }

    /** Time-limited signed link to this application's printable form or PDF. */
    public function scholarshipUrl(string $kind = 'pdf', int $minutes = 60 * 24 * 30): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute(
            $kind === 'print' ? 'event.registration.print' : 'event.registration.pdf',
            now()->addMinutes($minutes),
            ['registrationNumber' => $this->registration_number]
        );
    }

    /**
     * Short secret that unlocks this registration's public pages (card, coupon, slip, check-in). Numbers are
     * sequential, so the number alone must never be enough to open someone's card.
     */
    public function accessKey(): string
    {
        return substr(hash_hmac('sha256', 'reg-access|' . $this->registration_number, (string) config('app.key')), 0, 12);
    }

    public function hasAccessKey(mixed $key): bool
    {
        return is_string($key) && $key !== '' && hash_equals($this->accessKey(), $key);
    }

    /** Link to one of this registration's public pages, carrying its access key. */
    public function securedUrl(string $page = 'card'): string
    {
        $no = rawurlencode($this->registration_number);
        $path = match ($page) {
            'coupon' => '/coupon/' . $no,
            'pdf'    => '/event-registration/' . $no . '/pdf',
            'verify' => '/v/' . $no,
            'ack'    => '/pathagar/acknowledgment/' . $no,
            'slip'   => '/pathagar/slip/' . $no,
            default  => '/card/' . $no,
        };

        return url($path) . '?k=' . $this->accessKey();
    }

    /**
     * Reads an uploaded image from wherever this server keeps it and returns it as a data: URI, so the PDF engine
     * never depends on storage symlinks, document roots or remote fetching.
     */
    public static function imageDataUri(?string $relative): ?string
    {
        $relative = trim((string) $relative);
        if ($relative === '') {
            return null;
        }
        $rel = ltrim(preg_replace('#^/?(public/)?storage/#', '', $relative), '/');
        $candidates = [
            storage_path('app/public/' . $rel),
            public_path('storage/' . $rel),
            public_path($rel),
            base_path('storage/app/public/' . $rel),
        ];
        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                $mime = @mime_content_type($path) ?: 'image/jpeg';
                if (!str_starts_with($mime, 'image/')) {
                    continue;
                }

                return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($path));
            }
        }

        return null;
    }

    public static function generateRegNumber($slugOrCampaign = '', ?int $campaignId = null): string
    {
        // Always judge by the campaign itself; a bare slug is only for old callers and means "the campaign this address stood for".
        $campaign = $slugOrCampaign instanceof EventCampaign ? $slugOrCampaign : EventCampaign::resolve((string) $slugOrCampaign);
        $slug = $campaign?->slug ?? (string) $slugOrCampaign;
        $kind = $campaign?->kind() ?? EventCampaign::KIND_EVENT;
        $fs = is_array($campaign?->form_settings) ? $campaign->form_settings : [];

        // withTrashed: a soft-deleted entry still owns its number (the unique index covers deleted rows too)
        $nextInSequence = function (string $prefix) use ($campaign): int {
            $campId = $campaign?->id;

            // Ultra-fast indexed seek: find the most recently created registration number matching the prefix
            $query = static::withTrashed();
            if ($campId) {
                $query->where('event_campaign_id', $campId);
            }
            $latest = (clone $query)->where('registration_number', 'LIKE', $prefix . '%')
                ->latest('id')
                ->value('registration_number');

            if ($latest && preg_match('/' . preg_quote($prefix, '/') . '(\d+)$/', $latest, $m)) {
                return ((int) $m[1]) + 1;
            }

            // Fallback: MySQL max calculation with indexed prefix
            $fallbackQuery = static::withTrashed()->where('registration_number', 'LIKE', $prefix . '%');
            if (in_array($fallbackQuery->getConnection()->getDriverName(), ['mysql', 'mariadb'], true) && preg_match('/^[A-Za-z0-9-]+$/', $prefix)) {
                $max = (int) (clone $fallbackQuery)->whereRaw("registration_number REGEXP '^" . $prefix . "[0-9]+$'") // literal, not bound: a bound pattern can hit MySQL 8's utf8mb4-vs-binary error; $prefix is checked above
                    ->max(\Illuminate\Support\Facades\DB::raw('CAST(SUBSTRING(registration_number, ' . (strlen($prefix) + 1) . ') AS UNSIGNED)'));

                return $max + 1;
            }

            $max = (clone $fallbackQuery)->latest('id')->limit(100)->pluck('registration_number')
                ->map(fn ($n) => preg_match('/^' . preg_quote($prefix, '/') . '(\d+)$/', $n, $mm) ? (int) $mm[1] : 0)
                ->max() ?? 0;

            return $max + 1;
        };

        if ($kind === EventCampaign::KIND_WRITER) {
            $year = preg_match('/^\d{4}$/', (string) ($fs['number_year'] ?? '')) ? $fs['number_year'] : '2026';
            $prefix = 'RSU-' . $year . '-';

            return $prefix . str_pad((string) $nextInSequence($prefix), 3, '0', STR_PAD_LEFT);
        }

        // Scholarship applications: plain sequence per session - 2027-1, 2027-2, ...
        if ($kind === EventCampaign::KIND_SCHOLARSHIP) {
            $custom = (string) ($fs['number_prefix'] ?? '');
            $prefix = (preg_match('/^[A-Za-z0-9]{1,12}$/', $custom) ? $custom : self::SCHOLARSHIP_SESSION) . '-';

            return $prefix . $nextInSequence($prefix);
        }

        $prefix = strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $slug), 0, 4)) ?: 'EVT';
        do {
            $number = $prefix . '-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        } while (static::withTrashed()->where('registration_number', $number)->exists());

        return $number;
    }

    /**
     * Check if this registration belongs to a library grant campaign
     */
    public function isLibrary(): bool
    {
        return ($this->campaign?->isLibrary() ?? false)
            || !empty($this->form_data['library_name'])
            || !empty($this->form_data['is_library_grant']);
    }

    /**
     * Get allocated books count
     */
    public function getBooksAllocatedAttribute(): int
    {
        return intval($this->form_data['books_allocated'] ?? 0);
    }

    /**
     * Get dispatched date
     */
    public function getDispatchedDateAttribute(): ?string
    {
        return $this->form_data['dispatched_date'] ?? null;
    }

    /**
     * Get received books count
     */
    public function getReceivedBooksCountAttribute(): int
    {
        return intval($this->form_data['received_books_count'] ?? 0);
    }

    /**
     * Get received date
     */
    public function getReceivedDateAttribute(): ?string
    {
        return $this->form_data['received_date'] ?? null;
    }

    /**
     * Get receipt acknowledgment status
     */
    public function getAcknowledgmentStatusAttribute(): string
    {
        if (!empty($this->form_data['acknowledgment_status'])) {
            return $this->form_data['acknowledgment_status'];
        }
        if (!empty($this->form_data['received_date']) || !empty($this->form_data['received_books_count'])) {
            return 'acknowledged';
        }
        if (!empty($this->form_data['books_allocated']) || !empty($this->form_data['dispatched_date'])) {
            return 'dispatched';
        }
        return 'pending';
    }

    /**
     * Check if acknowledgment is completed
     */
    public function isAcknowledged(): bool
    {
        return $this->acknowledgment_status === 'acknowledged' || !empty($this->form_data['is_acknowledged']);
    }

    /**
     * Check if participant is a Little Magazine Editor (লিটিলম্যাগ সম্পাদক)
     */
    public function isLittleMagEditor(): bool
    {
        $singleCat = (string) ($this->form_data['author_category'] ?? '');
        $cats = (array) ($this->form_data['author_categories'] ?? []);
        $allCats = array_filter(array_merge([$singleCat], $cats));

        // Check if explicitly has editor category
        $hasEditorCategory = false;
        foreach ($allCats as $cat) {
            $catStr = (string) $cat;
            if (mb_strpos($catStr, 'লিটিলম্যাগ') !== false || mb_strpos($catStr, 'সম্পাদক') !== false) {
                $hasEditorCategory = true;
                break;
            }
        }

        // If author category is explicitly defined as non-editor (e.g. লেখক, কবি, কথাসাহিত্যিক etc.)
        if (!empty($singleCat) && !$hasEditorCategory) {
            return false;
        }

        if ($hasEditorCategory) {
            return true;
        }

        if (!empty($this->form_data['magazine_name'])) {
            return true;
        }

        $desig = (string) ($this->designation_or_class ?? '');
        if (mb_strpos($desig, 'লিটিলম্যাগ') !== false || mb_strpos($desig, 'সম্পাদক') !== false) {
            return true;
        }

        return false;
    }

    /**
     * Get Little Magazine name
     */
    public function getMagazineNameAttribute(): ?string
    {
        return !empty($this->form_data['magazine_name']) ? trim($this->form_data['magazine_name']) : null;
    }

    /**
     * Get Little Magazine issue/volume count
     */
    public function getMagazineIssueCountAttribute(): ?string
    {
        return !empty($this->form_data['magazine_issue_count']) ? trim($this->form_data['magazine_issue_count']) : null;
    }

    /**
     * Get resolved Category (canonical Bengali writer/attendee category)
     */
    public function getResolvedCategoryAttribute(): string
    {
        if ($this->isLittleMagEditor()) {
            return 'লিটিলম্যাগ সম্পাদক';
        }

        $authorCat = trim((string) ($this->form_data['author_category'] ?? ''));
        if (!empty($authorCat)) {
            return $authorCat;
        }

        $cats = (array) ($this->form_data['author_categories'] ?? []);
        if (!empty($cats[0])) {
            return trim((string) $cats[0]);
        }

        $desig = trim((string) ($this->designation_or_class ?? ''));
        if (!empty($desig)) {
            if (mb_strpos($desig, 'কবিতা') !== false || mb_strpos($desig, 'কবি') !== false) return 'কবি';
            if (mb_strpos($desig, 'ছড়া') !== false) return 'ছড়াকার';
            if (mb_strpos($desig, 'গল্প') !== false) return 'গল্পকার';
            if (mb_strpos($desig, 'উপন্যাস') !== false || mb_strpos($desig, 'কথাসাহিত্য') !== false) return 'কথাসাহিত্যিক';
            if (mb_strpos($desig, 'প্রবন্ধ') !== false) return 'প্রাবন্ধিক';
            if (mb_strpos($desig, 'গবেষণা') !== false) return 'গবেষক';
            if (mb_strpos($desig, 'অনুবাদ') !== false) return 'অনুবাদক';
            if (mb_strpos($desig, 'নাটক') !== false) return 'নাট্যকার';
            if (mb_strpos($desig, 'শিল্প') !== false || mb_strpos($desig, 'চিত্র') !== false) return 'শিল্পী';
            if (mb_strpos($desig, 'আবৃত্তি') !== false) return 'আবৃত্তিশিল্পী';
            return $desig;
        }

        $cat = trim((string) ($this->form_data['category'] ?? ''));
        if (!empty($cat)) {
            return $cat;
        }

        return 'সাধারণ অংশগ্রহণকারী';
    }

    /**
     * Get resolved District (always canonical Bengali, no English/Bengali duplicates)
     */
    public function getResolvedDistrictAttribute(): string
    {
        $dist = trim($this->district ?? '');
        if (empty($dist)) {
            $dist = trim($this->form_data['district'] ?? $this->form_data['perm_district'] ?? '');
        }
        $normalized = \App\Support\BangladeshGeo::normalizeDistrict($dist);
        return !empty($normalized) ? $normalized : (!empty($dist) ? $dist : 'অনির্ধারিত জেলা');
    }

    /**
     * Get resolved Division (always canonical Bengali, no English/Bengali duplicates)
     */
    public function getResolvedDivisionAttribute(): string
    {
        $div = trim($this->form_data['perm_division'] ?? $this->form_data['division'] ?? '');
        $normalized = \App\Support\BangladeshGeo::normalizeDivision($div);
        if (!empty($normalized)) {
            return $normalized;
        }

        $dist = $this->resolved_district;
        if ($dist && $dist !== 'অনির্ধারিত জেলা') {
            $inferred = \App\Support\BangladeshGeo::getDivisionForDistrict($dist);
            if (!empty($inferred)) {
                return $inferred;
            }
        }

        return 'অনির্ধারিত বিভাগ';
    }

    /**
     * Get resolved Thana / Upazila
     */
    public function getResolvedThanaAttribute(): ?string
    {
        $thana = trim($this->thana ?? '');
        if (empty($thana)) {
            $thana = trim($this->form_data['thana'] ?? $this->form_data['perm_thana'] ?? '');
        }
        return !empty($thana) ? $thana : null;
    }
}
