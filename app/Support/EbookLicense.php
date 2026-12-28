<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Order;
use App\Models\User;
use App\Models\UserEbookLibrary;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Ebook\Models\Ebook;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What a reader may do with an e-book besides reading it on the site: keep it for offline reading, print it.
 *
 *  - ticket():   the reader page gets a short-lived ticket; the file leaves the server only scrambled with the
 *                ticket's key, so the address opened by hand or caught by a download manager is not a usable book
 *  - keep():     one device keeps an (again encrypted) copy inside the browser, for a limited time, renewed online
 *  - shelf():    the reader's own books with everything the dashboard shows about them
 *
 * This keeps a book from being saved as a file by ordinary means. It cannot stop a photo of the screen or
 * somebody who takes the browser apart, so every page and every print carries the buyer's name.
 */
final class EbookLicense
{
    private const TICKET_HOURS = 12;
    private const CHUNK = 1048576;      // a multiple of the AES block (16)

    /** @return array{print:bool,print_pages:int,offline:bool,devices:int,days:int} */
    public static function settings(): array
    {
        $s = SiteSetting::get('ebook_settings');
        $s = is_array($s) ? $s : [];

        return [
            'print'       => (bool) ($s['allow_print'] ?? true),
            'print_pages' => max(0, (int) ($s['print_pages'] ?? 20)),        // PDF pages in one print, 0 = no limit
            'offline'     => (bool) ($s['allow_offline'] ?? true),
            'devices'     => max(1, (int) ($s['offline_devices'] ?? 3)),
            'days'        => max(1, (int) ($s['offline_days'] ?? 30)),
        ];
    }

    // ── tickets and the scrambled file ───────────────────────────────────────────────────────────────────────

    /** @return array{url:string,key:string} */
    public static function ticket(?User $u, Ebook $e, bool $sample): array
    {
        $key = base64_encode(random_bytes(32));
        $t = Crypt::encryptString(json_encode(['e' => (int) $e->id, 'u' => (int) ($u?->id ?? 0), 's' => $sample, 'x' => time() + self::TICKET_HOURS * 3600, 'k' => $key]));

        return ['url' => route('ebook.stream', ['id' => $e->id, 't' => $t], false), 'key' => $key];
    }

    /** @return array{e:int,u:int,s:bool,x:int,k:string}|null */
    public static function openTicket(mixed $t, ?User $u, int $ebookId): ?array
    {
        if (!is_string($t) || $t === '') {
            return null;
        }
        try {
            $d = json_decode(Crypt::decryptString($t), true);
        } catch (\Throwable) {
            return null;
        }
        $mine = is_array($d) && ($d['e'] ?? 0) === $ebookId && ($d['x'] ?? 0) > now()->getTimestamp()
            // a guest's ticket (free book, sample) still works after signing in; a member's only for that member
            && (($d['u'] ?? -1) === 0 || $d['u'] === (int) ($u?->id ?? 0));

        return $mine ? $d : null;
    }

    /** The file, AES-256-CTR with the ticket's key, a piece at a time. */
    public static function send(string $path, string $key): StreamedResponse
    {
        $key = (string) base64_decode($key);

        return response()->stream(function () use ($path, $key) {
            $fh = fopen($path, 'rb');
            for ($block = 0; $fh && !feof($fh); $block += self::CHUNK / 16) {
                $part = '';
                while (strlen($part) < self::CHUNK && !feof($fh)) {
                    $part .= (string) fread($fh, self::CHUNK - strlen($part));
                }
                echo openssl_encrypt($part, 'aes-256-ctr', $key, OPENSSL_RAW_DATA, pack('J', 0) . pack('J', $block));
                flush();
            }
            if ($fh) fclose($fh);
        }, 200, [
            'Content-Type'           => 'application/vnd.idea.book',
            'Content-Length'         => (string) filesize($path),
            'Cache-Control'          => 'private, no-store, no-transform',
            'X-Robots-Tag'           => 'noindex',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Changes when the publisher uploads a new file: a kept copy then knows it is old. */
    public static function version(?string $path): string
    {
        return $path ? substr(md5(filesize($path) . '|' . filemtime($path)), 0, 12) : '';
    }

    /** Changes with any file of the offline shelf, so browsers renew the page they keep. */
    public static function shell(): string
    {
        $sum = '';
        foreach (['ebook-sw.js', 'css/idea-epub-reader.css', 'css/ebook-shelf.css', 'js/ebook-vault.js', 'js/ebook-print.js', 'js/ebook-shelf.js', 'js/idea-epub-reader-engine.js', 'js/ebook-bookmarks.js', 'js/ebook-highlights.js', 'js/ebook-nav.js', 'vendor/reader/epub.min.js', 'vendor/reader/pdf.min.js'] as $f) {
            $sum .= @filemtime(public_path($f)) . '|';
        }
        foreach (['offline', 'partials/reader-ui', 'partials/reader-head', 'partials/reader-scripts'] as $v) {
            $sum .= @filemtime(base_path('Modules/Ebook/Resources/views/frontend/' . $v . '.blade.php')) . '|';
        }

        return substr(md5($sum), 0, 10);
    }

    // ── permissions ──────────────────────────────────────────────────────────────────────────────────────────

    /** Print and offline are for people who have the book: bought, or free and added to the library. */
    public static function canPrint(?User $u, Ebook $e): bool
    {
        return $u && self::settings()['print'] && EbookShop::owns($u, $e) && EbookShop::canReadFull($u, $e);
    }

    public static function canKeep(?User $u, Ebook $e): bool
    {
        return $u && self::settings()['offline'] && EbookShop::owns($u, $e) && EbookShop::canReadFull($u, $e) && EbookShop::fullFile($e);
    }

    public static function watermark(?User $u): string
    {
        return ($u ? $u->name . ' • ' . ($u->phone ?: $u->email) : 'আইডিয়া প্রকাশন') . ' • ' . now()->format('d-m-Y');
    }

    // ── offline copies ───────────────────────────────────────────────────────────────────────────────────────

    /** Devices that still hold a valid copy. */
    private static function devices(UserEbookLibrary $entry): array
    {
        $old = time() - self::settings()['days'] * 86400;

        return array_filter((array) ($entry->offline_devices ?? []), fn ($d) => is_array($d) && ($d['seen'] ?? 0) >= $old);
    }

    /**
     * Let this device keep the book. Returns what the browser needs, or a message why not.
     *
     * @return array<string, mixed>|string
     */
    public static function keep(User $u, Ebook $e, string $device, string $name): array|string
    {
        if (!self::settings()['offline']) {
            return 'অফলাইনে রাখা এখন বন্ধ আছে।';
        }
        if (!self::canKeep($u, $e)) {
            return EbookShop::isFree($e) ? 'আগে বইটি লাইব্রেরিতে যুক্ত করুন।' : 'বইটি আপনার লাইব্রেরিতে নেই, বা এখনো পড়ার জন্য খোলেনি।';
        }
        EbookShop::ensureSchema();
        $limit = self::settings()['devices'];
        $full = DB::transaction(function () use ($u, $e, $device, $name, $limit) {
            $entry = self::entryFor($u, $e);
            $entry = UserEbookLibrary::whereKey($entry->id)->lockForUpdate()->first();
            $devices = self::devices($entry);
            if (!isset($devices[$device]) && count($devices) >= $limit) {
                return true;
            }
            $devices[$device] = ['name' => mb_substr($name, 0, 60), 'at' => $devices[$device]['at'] ?? time(), 'seen' => time()];
            self::quiet($entry, ['offline_devices' => $devices]);

            return false;
        });
        if ($full) {
            return 'এই বই ' . Bn::num($limit) . 'টি ডিভাইসে রাখা আছে, এর বেশি রাখা যায় না। অন্য একটি ডিভাইস থেকে সরিয়ে আবার চেষ্টা করুন।';
        }

        return ['ticket' => self::ticket($u, $e, false)] + self::bookFor($u, $e);
    }

    /** Forget one device, or all of them. */
    public static function drop(User $u, int $ebookId, ?string $device): void
    {
        $entry = UserEbookLibrary::where('user_id', $u->id)->where('ebook_id', $ebookId)->first();
        if ($entry && $entry->offline_devices) {
            $left = $device === null ? [] : array_diff_key((array) $entry->offline_devices, [$device => 1]);
            self::quiet($entry, ['offline_devices' => $left ?: null]);
        }
    }

    /**
     * What this device's kept books may still do. A book missing from the answer is removed from the device:
     * order cancelled, device forgotten, offline reading switched off.
     */
    public static function renew(User $u, string $device): array
    {
        EbookShop::ensureSchema();
        $out = [];
        $rows = UserEbookLibrary::where('user_id', $u->id)->where('is_active', true)->whereNotNull('offline_devices')->with('ebook')->get();
        foreach ($rows as $entry) {
            $devices = self::devices($entry);
            if (!$entry->ebook || !isset($devices[$device]) || !self::canKeep($u, $entry->ebook)) {
                continue;
            }
            if ($devices[$device]['seen'] < time() - 3600) {
                $devices[$device]['seen'] = time();
                self::quiet($entry, ['offline_devices' => $devices]);
            }
            $out[$entry->ebook_id] = self::bookFor($u, $entry->ebook, $entry);
        }

        return $out;
    }

    /** Everything a kept copy carries besides the text. */
    private static function bookFor(User $u, Ebook $e, ?UserEbookLibrary $entry = null): array
    {
        $entry ??= EbookShop::entry($u, $e);
        $path = EbookShop::readerCopy(EbookShop::fullFile($e), 'f' . $e->id);
        $s = self::settings();

        return [
            'id'         => (int) $e->id,
            'title'      => (string) $e->title,
            'author'     => (string) ($e->author?->name ?: ($e->author_name ?: 'আইডিয়া প্রকাশন')),
            'cover'      => $e->cover_url,
            'kind'       => EbookShop::kind($path) ?? 'epub',
            'size'       => $path ? (int) filesize($path) : 0,
            'version'    => self::version($path),
            'until'      => time() + $s['days'] * 86400,
            'print'      => self::canPrint($u, $e),
            'printPages' => $s['print_pages'],
            'watermark'  => self::watermark($u),
            'place'      => $entry ? self::place($entry) : null,
            'bookmarks'  => EbookBookmarks::of($entry),
            'highlights' => $entry?->highlights_data ?? [],
        ];
    }

    public static function place(UserEbookLibrary $entry): array
    {
        return ['cfi' => $entry->last_cfi, 'page' => (int) $entry->last_read_page, 'percent' => (int) $entry->progress_percent, 'at' => (int) ($entry->read_at ?? 0)];
    }

    /** The library row; staff reading a book they did not buy get a row that never counts as a purchase. */
    public static function entryFor(User $u, Ebook $e): UserEbookLibrary
    {
        return UserEbookLibrary::firstOrCreate(
            ['user_id' => $u->id, 'ebook_id' => $e->id],
            ['access_type' => EbookShop::isFree($e) ? 'free' : (EbookShop::isStaff($u, $e) ? 'staff' : 'purchased'), 'is_active' => true]
        );
    }

    /** Save without touching updated_at (it says when the book was last read). */
    public static function quiet(UserEbookLibrary $entry, array $data): void
    {
        $entry->timestamps = false;
        $entry->forceFill($data)->saveQuietly();
        $entry->timestamps = true;
    }

    // ── the reader's shelf ───────────────────────────────────────────────────────────────────────────────────

    /**
     * The reader's books, last read first. A paid order whose book is not in the library yet is put right here.
     *
     * @return Collection<int, object>  entry, ebook, state (read|soon|nofile), kind, percent, keep, print, devices
     */
    public static function shelf(User $u): Collection
    {
        EbookShop::ensureSchema();
        $has = UserEbookLibrary::where('user_id', $u->id)->where('is_active', true)->pluck('ebook_id')->flip();
        foreach (Ebook::whereIn('id', self::orderedIds($u, true)->reject(fn ($id) => $has->has($id)))->get() as $e) {
            EbookShop::owns($u, $e);
        }

        return UserEbookLibrary::where('user_id', $u->id)->where('is_active', true)->with(['ebook.author', 'ebook.category'])
            ->orderByDesc('updated_at')->orderByDesc('id')->get()
            ->filter(fn ($row) => $row->ebook && EbookShop::owns($u, $row->ebook) && $row->access_type !== 'staff')
            ->map(function ($row) use ($u) {
                $e = $row->ebook;
                $file = EbookShop::fullFile($e);

                return (object) [
                    'entry'   => $row,
                    'ebook'   => $e,
                    'state'   => !EbookShop::canReadFull($u, $e) ? 'soon' : ($file ? 'read' : 'nofile'),
                    'kind'    => EbookShop::kind($file),
                    'percent' => min(100, (int) $row->progress_percent),
                    'keep'    => self::canKeep($u, $e),
                    'print'   => self::canPrint($u, $e),
                    'devices' => self::devices($row),
                    'marks'   => EbookBookmarks::of($row),
                ];
            })->values();
    }

    /** E-books ordered but not paid (or not checked) yet. */
    public static function waiting(User $u): Collection
    {
        $ids = self::orderedIds($u, false);

        return $ids->isEmpty() ? collect() : Ebook::with('author')->whereIn('id', $ids)->get()->reject(fn ($e) => EbookShop::owns($u, $e))->values();
    }

    /** @return Collection<int, int> ids of the e-books in this user's paid (or unpaid) orders */
    private static function orderedIds(User $u, bool $paid): Collection
    {
        try {
            $q = Order::where('user_id', $u->id)->whereNotIn('status', EbookShop::VOID_ORDERS)
                ->where(fn ($w) => $w->where('admin_notes', 'like', '%[EBOOK_ID:%')->orWhere('items', 'like', '%"ebook"%'));
            $paid
                ? $q->where(fn ($w) => $w->where('payment_status', 'paid')->orWhereIn('status', ['completed', 'delivered']))
                : $q->where('payment_status', '!=', 'paid')->whereNotIn('status', ['completed', 'delivered']);

            return $q->latest('id')->limit(100)->get(['id', 'admin_notes', 'items'])->flatMap(function ($o) {
                preg_match_all('/\[EBOOK_ID:(\d+)\]/', (string) $o->admin_notes, $m);
                $lines = collect((array) $o->items)->filter(fn ($l) => is_array($l) && ($l['type'] ?? '') === 'ebook')->pluck('id');

                return $lines->concat($m[1])->map(fn ($id) => (int) preg_replace('/\D/', '', (string) $id));
            })->filter()->unique()->values();
        } catch (\Throwable $ex) {
            Log::warning('EbookLicense::orderedIds: ' . $ex->getMessage());

            return collect();
        }
    }
}
