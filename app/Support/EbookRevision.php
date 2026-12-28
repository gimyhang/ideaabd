<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use App\Models\UserEbookLibrary;
use App\Services\EmailService;
use App\Services\OrderAlertService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Ebook\Models\Ebook;

/**
 * An author's e-book on its way to the shop.
 *
 * A new book is simply not on sale until an admin approves it. An edit of a book that readers already have is kept
 * apart (ebooks.pending_changes): the approved version stays on sale and in the readers' libraries until the admin
 * accepts the change.
 */
final class EbookRevision
{
    public const FILES = ['file_path', 'epub_file_path', 'sample_file_path', 'cover_image'];
    public const LABELS = [
        'title' => 'নাম', 'subtitle' => 'উপশিরোনাম', 'isbn' => 'ISBN', 'category_id' => 'বিষয়', 'publisher_id' => 'প্রকাশক', 'description' => 'বিবরণ',
        'price' => 'দাম', 'discount_price' => 'ছাড়ের দাম', 'pages' => 'পৃষ্ঠা', 'preview_page_limit' => 'নমুনার পৃষ্ঠা', 'cover_image' => 'কভার',
        'file_path' => 'মূল ফাইল', 'epub_file_path' => 'EPUB ফাইল', 'sample_file_path' => 'নমুনা ফাইল',
    ];

    /** Has the public (or a buyer) already got this book? Then an author's edit waits. */
    public static function guarded(Ebook $e): bool
    {
        return $e->is_active || $e->mod_status === 'approved' || $e->pending_changes || $e->sales_count > 0
            || UserEbookLibrary::where('ebook_id', $e->id)->where('access_type', '!=', 'staff')->exists();
    }

    /** May the author remove it? Only what never reached a reader. */
    public static function deletable(Ebook $e): bool
    {
        return !self::guarded($e);
    }

    /** Save an author's edit. True when it waits beside a live version. */
    public static function submit(Ebook $e, array $data): bool
    {
        $wait = self::guarded($e);
        $old = $wait ? (array) $e->pending_changes : $e->only(self::FILES);
        if ($wait) {
            $now = $e->replicate()->setRawAttributes($e->getAttributes());
            $now->forceFill($data);
            // only what differs from the live book
            $changes = array_filter($data, fn ($v, $k) => (string) $now->getAttribute($k) !== (string) $e->getAttribute($k), ARRAY_FILTER_USE_BOTH);
            $e->forceFill(['pending_changes' => $changes ?: null, 'mod_status' => 'pending', 'rejection_reason' => null])->save();
        } else {
            $e->forceFill($data + ['mod_status' => 'pending', 'rejection_reason' => null])->save();
        }
        self::sweep($old);
        self::tellAdmins($e, $wait ? 'বইয়ের বদল জমা পড়েছে' : 'ই-বুক আবার জমা পড়েছে');

        return $wait;
    }

    /** Why its files cannot be sold, or null. */
    public static function fileProblem(Ebook $new): ?string
    {
        foreach (['file_path', 'epub_file_path', 'sample_file_path'] as $f) {
            if (!$new->{$f}) {
                continue;
            }
            $p = EbookShop::path($new->{$f});
            if (!$p) {
                return self::LABELS[$f] . ' সার্ভারে পাওয়া যাচ্ছে না। লেখককে আবার দিতে বলুন।';
            }
            if ($why = EbookUpload::inspect($p)['errors'][0] ?? null) {
                return self::LABELS[$f] . ': ' . $why;
            }
        }
        if (!EbookShop::fullFile($new)) {
            return 'বইটির কোনো ফাইল নেই, তাই প্রকাশ করা গেল না।';
        }

        return null;
    }

    /** Put the book (or the waiting change) on sale. Returns why not, or null when done. */
    public static function approve(Ebook $e, ?int $by): ?string
    {
        EbookShop::ensureSchema();
        if ($why = self::fileProblem($e->draft())) {
            return $why;
        }
        $old = $e->only(self::FILES);
        $e->forceFill((array) $e->pending_changes + ['pending_changes' => null, 'mod_status' => 'approved', 'is_active' => true, 'rejection_reason' => null, 'reviewed_by' => $by, 'reviewed_at' => now()])->save();
        self::sweep($old);
        self::refresh();
        self::tellAuthor($e, 'ই-বুক প্রকাশ হয়েছে: ' . $e->title, "আপনার ই-বুক “{$e->title}” অনুমোদন হয়েছে। এখন এটি ই-বুক স্টোরে আছে।", 'বইটি দেখুন', route('ebook.show', $e->slug ?: $e->id));

        return null;
    }

    /** Send back. A change of a live book is refused without taking the book off sale. */
    public static function reject(Ebook $e, ?string $reason, ?int $by): void
    {
        EbookShop::ensureSchema();
        $change = (bool) $e->pending_changes;
        $e->forceFill(['mod_status' => 'rejected', 'rejection_reason' => $reason, 'reviewed_by' => $by, 'reviewed_at' => now()] + ($change ? [] : ['is_active' => false]))->save();
        self::refresh();
        self::tellAuthor($e, 'সংশোধন দরকার: ' . $e->title,
            ($change ? "“{$e->title}” বইয়ে আপনার করা বদলটি নেওয়া যায়নি। আগের সংস্করণটি আগের মতোই চলছে।" : "আপনার ই-বুক “{$e->title}” এখনই প্রকাশ করা যায়নি।")
            . ($reason ? "\n\nকারণ: {$reason}" : '') . "\n\nঠিক করে আবার জমা দিন।", 'বইটি ঠিক করুন', route('author.ebooks.edit', $e->id));
    }

    /** What the waiting change would alter: [label, now, new, is a file]. */
    public static function changes(Ebook $e): array
    {
        $new = $e->draft();
        $out = [];
        foreach ((array) $e->pending_changes as $k => $v) {
            $show = fn (Ebook $b) => match (true) {
                $k === 'category_id'           => (string) $b->category()->value('name'),
                $k === 'publisher_id'          => (string) $b->publisher()->value('name'),
                in_array($k, self::FILES, true) => $b->{$k} ? basename((string) $b->{$k}) : '',
                default                        => \Illuminate\Support\Str::limit(trim(strip_tags((string) $b->{$k})), 160),
            };
            $out[$k] = ['label' => self::LABELS[$k] ?? $k, 'now' => $show($e) ?: 'নেই', 'new' => $show($new) ?: 'নেই', 'file' => in_array($k, ['file_path', 'epub_file_path', 'sample_file_path'], true) && $v];
        }

        return $out;
    }

    /** Delete stored files that no e-book (deleted ones may come back) uses any more. */
    public static function sweep(array $values): void
    {
        foreach (self::FILES as $k) {
            $v = (string) ($values[$k] ?? '');
            if (!str_starts_with($v, 'ebooks/') || str_contains($v, '..')) {
                continue;                                            // only our own folder; links and older layouts stay
            }
            try {
                $used = Ebook::withTrashed()->where(function ($q) use ($v) {
                    foreach (self::FILES as $c) $q->orWhere($c, $v);
                    $q->orWhere('pending_changes', 'like', '%' . basename($v) . '%');
                })->exists();
                if (!$used) Storage::disk('public')->delete($v);
            } catch (\Throwable $ex) {
                Log::warning('EbookRevision::sweep: ' . $ex->getMessage());
            }
        }
    }

    // ── news ─────────────────────────────────────────────────────────────────────────────────────────────────

    public static function tellAdmins(Ebook $e, string $what): void
    {
        self::refresh();
        $body = "{$what}।\n\nবই: {$e->title}\nলেখক: {$e->author_name}\n\nদেখে অনুমোদন দিন বা ফেরত পাঠান।";
        self::later(fn () => array_map(fn ($to) => EmailService::sendSingle($to, "{$what}: {$e->title}", $body, 'দেখুন', route('admin.ebooks', ['mod_status' => 'pending']), 'Admin'), OrderAlertService::adminEmails()));
    }

    private static function tellAuthor(Ebook $e, string $subject, string $body, string $button, string $url): void
    {
        $id = $e->author_user_id ?: $e->author?->user_id;
        $u = $id ? User::find($id) : null;
        // accounts made by the site itself carry an address nobody reads
        if (!$u || !$u->email || preg_match('/@buyer\.ideaabd\.com$|^author_\d+@ideaabd\.com$/', $u->email)) {
            return;
        }
        self::later(fn () => EmailService::sendSingle($u->email, $subject, $body, $button, $url, $u->name));
    }

    /** After the answer has gone out: a slow mail server must not hold the page. */
    private static function later(\Closure $job): void
    {
        app()->terminating(function () use ($job) {
            try {
                $job();
            } catch (\Throwable $ex) {
                Log::warning('EbookRevision mail: ' . $ex->getMessage());
            }
        });
    }

    private static function refresh(): void
    {
        Cache::forget('admin_dash_pending_alerts');
        try {
            \App\Http\Middleware\GuestPageCache::flush();
        } catch (\Throwable $ex) {
            Log::warning('EbookRevision::refresh: ' . $ex->getMessage());
        }
    }
}
