<?php

declare(strict_types=1);

namespace Modules\Ebook\Models;

use App\Models\Concerns\Moderatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Modules\Author\Models\Author;
use Modules\Book\Models\Category;
use Modules\Review\Models\Review;
use Modules\Tag\Models\Tag;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Vendor\Models\Vendor;
use Modules\SEO\Traits\HasSeo;

class Ebook extends Model
{
    use HasFactory, Moderatable, SoftDeletes, HasSeo;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'ebooks';

    /**
     * Mass assignable attributes.
     *
     * @var array<int, string>
     */
    /**
     * Mass assignable attributes.
     *
     * @var array<int, string>
     */
    /** Where the book files sit is never part of a JSON answer: readers get them only through the access check. */
    protected $hidden = ['file_path', 'epub_file_path', 'sample_file_path', 'owner_name', 'owner_phone', 'submitted_by', 'reviewed_by', 'rejection_reason', 'pending_changes', 'terms_agreed_at'];

    protected $fillable = [
        'vendor_id',
        'category_id',
        'author_id',
        'publisher_id',
        'title',
        'subtitle',
        'author_name',
        'editor_name',
        'rewriter_name',
        'translator_name',
        'author_role',
        'author_link_id',
        'slug',
        'isbn',
        'description',
        'price',
        'discount_price',
        'cover_image',
        'file_path',
        'epub_file_path',
        'sample_file_path',
        'file_type', // pdf, epub, mobi, etc.
        'file_size',
        'pages',
        'preview_pages',
        'format',
        'sales_count',
        'download_count',
        'read_count',
        'is_active',
        'mod_status',
        'author_user_id',
        'royalty_percentage',
        'is_royalty_free',
        'drm_enabled',
        'is_preorder',
        'preorder_release_date',
        'preview_page_limit',
        'owner_name',
        'owner_phone',
        'submitted_by',
        'reviewed_by',
        'reviewed_at',
    ];

    /**
     * Attribute Type Casting
     *
     * @var array<string, string>
     */
    protected $casts = [
        'price'                 => 'decimal:2',
        'discount_price'        => 'decimal:2',
        'royalty_percentage'    => 'decimal:2',
        'is_royalty_free'       => 'boolean',
        'pages'                 => 'integer',
        'preview_pages'         => 'integer',
        'preview_page_limit'    => 'integer',
        'sales_count'           => 'integer',
        'download_count'        => 'integer',
        'read_count'            => 'integer',
        'is_active'             => 'boolean',
        'drm_enabled'           => 'boolean',
        'is_preorder'           => 'boolean',
        'preorder_release_date' => 'date',
        'pending_changes'       => 'array',
        'terms_agreed_at'       => 'datetime',
    ];

    /**
     * Check if this e-book is marked as royalty-free.
     */
    public function isRoyaltyFree(): bool
    {
        if ((bool) ($this->is_royalty_free ?? false)) {
            return true;
        }

        if ($this->royalty_percentage !== null && (float) $this->royalty_percentage <= 0.0) {
            return true;
        }

        return false;
    }

    /**
     * Get author royalty percentage.
     */
    public function getRoyaltyPercentage(): float
    {
        if ($this->isRoyaltyFree()) {
            return 0.0;
        }
        return $this->royalty_percentage !== null ? (float) $this->royalty_percentage : 50.0;
    }

    protected static function booted()
    {
        static::saving(function ($ebook) {
            $ebook->describeFiles();
            // Auto resolve or unify author if author_name is provided but author_id/author_link_id is missing
            if (empty($ebook->author_id) && empty($ebook->author_link_id) && !empty($ebook->author_name)) {
                $author = \Modules\Author\Models\Author::findOrCreateUnified([
                    'name'      => trim((string) $ebook->author_name),
                    'is_active' => true,
                ]);
                $ebook->author_id = $author->id;
                $ebook->author_link_id = $author->id;
                $ebook->author_name = $author->name;
            } elseif (!empty($ebook->author_id) && empty($ebook->author_name)) {
                $ebook->author_name = \Modules\Author\Models\Author::where('id', $ebook->author_id)->value('name');
            }
        });
    }

    /** Format, type and size follow the files that are really there: 'pdf', 'epub' or 'both'; the size in bytes. */
    private function describeFiles(): void
    {
        if (!$this->isDirty(['file_path', 'epub_file_path', 'file_type', 'file_size', 'format'])) {
            return;
        }
        $main = \App\Support\EbookShop::path($this->file_path);
        $epub = \App\Support\EbookShop::path($this->epub_file_path);
        if (!$main && !$epub) {
            return;
        }
        $kind = \App\Support\EbookShop::kind($main);
        $this->file_type = $kind ?: 'epub';
        $this->file_size = (string) filesize($main ?: $epub);
        $this->format = $epub || $kind === 'epub' ? ($kind === 'pdf' ? 'both' : 'epub') : 'pdf';
    }

    /** The book as it will be once the author's waiting change is approved (not saved). */
    public function draft(): self
    {
        $d = clone $this;

        return $d->forceFill((array) $this->pending_changes);
    }

    /**
     * E-books of this author account. Names prove nothing (two authors may share one): only the account, its author
     * profile, or a phone number the account has verified.
     */
    public function scopeOwnedBy($query, \App\Models\User $user, ?Author $author)
    {
        return $query->where(function ($q) use ($user, $author) {
            $q->where('author_user_id', $user->id)->orWhere('submitted_by', $user->id);
            if ($author) {
                $q->orWhere('author_id', $author->id)->orWhere('author_link_id', $author->id);
            }
            if ($user->phone && $user->phone_verified_at) {
                $q->orWhere(fn ($w) => $w->whereNull('author_user_id')->where('owner_phone', $user->phone));
            }
        });
    }

    /**
     * Category Relationship
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Vendor Relationship
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * Author Direct Link Relationship
     */
    public function authorLink(): BelongsTo
    {
        return $this->belongsTo(\Modules\Author\Models\Author::class, 'author_link_id');
    }

    /**
     * Author Relationship
     */
    public function authors(): BelongsToMany
    {
        return $this->belongsToMany(Author::class, 'ebook_author', 'ebook_id', 'author_id');
    }

    /**
     * Primary author (the `author_id` column), alongside the many-to-many above.
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class, 'author_id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(\Modules\Publisher\Models\Publisher::class, 'publisher_id');
    }

    /**
     * Reviews Relationship
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'ebook_id');
    }

    /**
     * Tags Relationship
     */
    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable', 'taggables', 'taggable_id', 'tag_id', 'id', 'id');
    }

    /**
     * Scope to get active ebooks
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Get discount percentage
     */
    public function getDiscountPercentageAttribute(): float
    {
        if ($this->price <= 0 || !$this->discount_price) return 0;
        return round((($this->price - $this->discount_price) / $this->price) * 100);
    }

    /** Price the buyer pays now (the discount price when it is lower). */
    public function getEffectivePriceAttribute(): float
    {
        return \App\Support\EbookShop::price($this);
    }

    /**
     * Whether this ebook is free
     */
    public function getIsFreeAttribute(): bool
    {
        return (float) $this->price <= 0 || ((float) $this->discount_price === 0.0 && $this->discount_price !== null);
    }

    /**
     * Resolved Cover URL with converted WebP/AVIF auto-detection
     */
    public function getCoverUrlAttribute(): ?string
    {
        if (!$this->cover_image) return null;
        $cover = trim((string) $this->cover_image);
        if (str_starts_with($cover, 'http://') || str_starts_with($cover, 'https://')) {
            return $cover;
        }

        $relPath = ltrim(str_replace(['storage/', '/storage/'], '', $cover), '/');
        if (!file_exists(storage_path('app/public/' . $relPath)) && !file_exists(public_path($cover))) {
            $baseNoExt = preg_replace('/\.[^.]+$/', '', $relPath);
            if (file_exists(storage_path('app/public/' . $baseNoExt . '.svg'))) {
                return asset('storage/' . $baseNoExt . '.svg');
            }
            if (file_exists(storage_path('app/public/' . $baseNoExt . '.webp'))) {
                return asset('storage/' . $baseNoExt . '.webp');
            }
            if (file_exists(storage_path('app/public/' . $baseNoExt . '.avif'))) {
                return asset('storage/' . $baseNoExt . '.avif');
            }
            if (file_exists(public_path($baseNoExt . '.svg'))) {
                return asset($baseNoExt . '.svg');
            }
            if (file_exists(public_path($baseNoExt . '.webp'))) {
                return asset($baseNoExt . '.webp');
            }
        }

        return asset('storage/' . $relPath);
    }

    /**
     * Resolved Primary File URL
     */
    public function getFileUrlAttribute(): ?string
    {
        if (!$this->file_path) return null;
        if (str_starts_with($this->file_path, 'http://') || str_starts_with($this->file_path, 'https://')) {
            return $this->file_path;
        }
        return asset('storage/' . ltrim($this->file_path, '/'));
    }

    /**
     * Resolved EPUB URL
     */
    public function getEpubUrlAttribute(): ?string
    {
        $path = $this->epub_file_path ?: ($this->file_type === 'epub' || str_ends_with(strtolower($this->file_path ?? ''), '.epub') ? $this->file_path : null);
        if (!$path) return null;
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }
        if (str_starts_with($path, 'storage/')) {
            return asset($path);
        }
        return asset('storage/' . ltrim($path, '/'));
    }

    /**
     * Resolved Sample URL
     */
    public function getSampleUrlAttribute(): ?string
    {
        $path = $this->sample_file_path ?: null;
        if (!$path) return null;
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }
        if (str_starts_with($path, 'storage/')) {
            return asset($path);
        }
        return asset('storage/' . ltrim($path, '/'));
    }

    /**
     * Formatted File Size
     */
    public function getFormattedFileSizeAttribute(): string
    {
        if (!$this->file_size) return '';
        if (is_numeric($this->file_size)) {
            $bytes = (int) $this->file_size;
            if ($bytes >= 1048576) {
                return round($bytes / 1048576, 1) . ' MB';
            }
            return round($bytes / 1024) . ' KB';
        }
        return (string) $this->file_size;
    }

    /**
     * Display Format (PDF, EPUB, or BOTH)
     */
    public function getFormatBadgeAttribute(): string
    {
        $hasEpub = !empty($this->epub_file_path) || strtolower((string)$this->file_type) === 'epub' || str_ends_with(strtolower((string)$this->file_path), '.epub');
        $hasPdf = !empty($this->file_path) && (strtolower((string)$this->file_type) === 'pdf' || str_ends_with(strtolower((string)$this->file_path), '.pdf'));

        if ($hasEpub && $hasPdf) return 'EPUB + PDF';
        if ($hasEpub) return 'EPUB';
        return 'PDF';
    }

    public function authorUser()
    {
        return $this->belongsTo(\App\Models\User::class, 'author_user_id');
    }

    public function royalties()
    {
        return $this->hasMany(\App\Models\AuthorRoyalty::class, 'ebook_id');
    }

    public function libraryEntries()
    {
        return $this->hasMany(\App\Models\UserEbookLibrary::class, 'ebook_id');
    }

    public function readers()
    {
        return $this->belongsToMany(\App\Models\User::class, 'user_ebook_library', 'ebook_id', 'user_id');
    }
}
