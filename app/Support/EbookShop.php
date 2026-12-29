<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserEbookLibrary;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Ebook\Models\Ebook;

/**
 * E-book shop rules shared by the shop pages, the reader and the file stream.
 *
 *  - who may read the whole book (free + claimed, bought and paid, author, admin)
 *  - where a book's files are on disk (never a different book's file)
 *  - the free sample: the uploaded sample file, or — for an EPUB without one — the first pages of the book,
 *    built once and kept outside the public folder; never the whole book
 */
class EbookShop
{
    /** An automatic sample is never more than this share of the text, whatever the page limit says. */
    private const SAMPLE_SHARE = 0.15;
    private const SAMPLE_BUILD = 'v3';

    /** Orders in these states give no access, whatever was paid before. */
    public const VOID_ORDERS = ['cancelled', 'returned'];

    /** Reading position and highlights for the library table (added from a web request: production artisan uses another database). */
    public static function ensureSchema(): void
    {
        if (Cache::get('ebookshop:schema:v3')) {
            return;
        }
        try {
            if (Schema::hasTable('user_ebook_library')) {
                $add = array_values(array_filter(['last_cfi', 'highlights_data', 'offline_devices', 'read_at', 'print_count'], fn ($c) => !Schema::hasColumn('user_ebook_library', $c)));
                if ($add) {
                    Schema::table('user_ebook_library', function (Blueprint $t) use ($add) {
                        if (in_array('last_cfi', $add, true)) $t->string('last_cfi', 500)->nullable();
                        if (in_array('highlights_data', $add, true)) $t->longText('highlights_data')->nullable();
                        if (in_array('offline_devices', $add, true)) $t->text('offline_devices')->nullable();
                        if (in_array('read_at', $add, true)) $t->unsignedBigInteger('read_at')->nullable();
                        if (in_array('print_count', $add, true)) $t->unsignedInteger('print_count')->default(0);
                    });
                }
            }
            if (Schema::hasTable('ebooks')) {
                $add = array_values(array_filter(['pending_changes', 'terms_agreed_at'], fn ($c) => !Schema::hasColumn('ebooks', $c)));
                if ($add) {
                    Schema::table('ebooks', function (Blueprint $t) use ($add) {
                        if (in_array('pending_changes', $add, true)) $t->longText('pending_changes')->nullable();       // an author's edit of a live book, until it is approved
                        if (in_array('terms_agreed_at', $add, true)) $t->timestamp('terms_agreed_at')->nullable();
                    });
                }
            }
            Cache::put('ebookshop:schema:v3', true, 86400);
        } catch (\Throwable $e) {
            Log::warning('EbookShop::ensureSchema: ' . $e->getMessage());
        }
    }

    // ── access ───────────────────────────────────────────────────────────────────────────────────────────────

    public static function isFree(Ebook $e): bool
    {
        return (bool) $e->is_free;
    }

    public static function price(Ebook $e): float
    {
        $p = (float) $e->price;
        $d = (float) $e->discount_price;

        return ($e->discount_price !== null && $d >= 0 && $d < $p) ? $d : $p;
    }

    public static function isStaff(?User $u, Ebook $e): bool
    {
        return $u && ($u->isAdmin() || $u->isSubAdmin() || ($e->author_user_id && (int) $e->author_user_id === (int) $u->id));
    }

    /** Library row of this user for this book (null when none). */
    public static function entry(?User $u, Ebook $e): ?UserEbookLibrary
    {
        if (!$u) {
            return null;
        }
        try {
            return UserEbookLibrary::where('user_id', $u->id)->where('ebook_id', $e->id)->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /** May this visitor read the whole book online? Free books: anyone. Paid: bought and paid, author or staff. */
    public static function canReadFull(?User $u, Ebook $e): bool
    {
        if (!self::released($e) && !self::isStaff($u, $e)) {
            return false;                                         // pre-order: nobody reads it before its day
        }

        return self::isFree($e) || self::owns($u, $e) || ($e->is_active && self::clubMember($u));
    }

    /** Has a paid-up club membership whose plan opens the e-books (online reading; no offline copy, no print). */
    public static function clubMember(?User $u): bool
    {
        return $u && (bool) rescue(fn () => \App\Models\UserSubscription::where('user_id', $u->id)->where('status', 'active')
            ->where('starts_at', '<=', now())->where('expires_at', '>', now())->whereHas('plan', fn ($q) => $q->where('unlimited_ebooks', true))->exists(), false, false);
    }

    /** Is the book out? A pre-order opens on its release date (with no date: when "pre-order" is switched off). */
    public static function released(Ebook $e): bool
    {
        return !$e->is_preorder || ($e->preorder_release_date && $e->preorder_release_date->lte(today()));
    }

    /** Why this buyer cannot order the e-book now (null = they can). The checkout asks this for every e-book line. */
    public static function refusal(?User $u, Ebook $e): ?string
    {
        return match (true) {
            !$u                                          => 'ই-বুক আপনার অ্যাকাউন্টের লাইব্রেরিতে খোলে, তাই কিনতে আগে লগইন করুন। কার্টের বই থেকে যাবে।',
            !$e->is_active                               => "“{$e->title}” ই-বুকটি এখন বিক্রি হচ্ছে না। কার্ট থেকে সরিয়ে আবার চেষ্টা করুন।",
            self::released($e) && !self::fullFile($e)    => "“{$e->title}” ই-বুকের ফাইল এখনো যুক্ত হয়নি। কার্ট থেকে সরিয়ে আবার চেষ্টা করুন।",
            !self::isStaff($u, $e) && self::owns($u, $e) => "“{$e->title}” আগেই আপনার লাইব্রেরিতে আছে, আবার কিনতে হবে না। কার্ট থেকে সরিয়ে দিন।",
            default                                      => null,
        };
    }

    /**
     * Does the user own the book (it is in their library)? Free: claimed. Paid: a paid order.
     * A paid order found here (payment confirmed but library row missing) is added to the library.
     */
    public static function owns(?User $u, Ebook $e): bool
    {
        if (!$u) {
            return false;
        }
        if (self::isStaff($u, $e)) {
            return true;
        }
        $entry = self::entry($u, $e);
        if ($entry && !$entry->is_active) {
            return false;                                         // taken back by the admin: an old order does not reopen it
        }
        if ($entry && (self::isFree($e) || ($entry->access_type === 'purchased' && !self::orderVoid($entry)))) {
            return true;
        }
        if (self::isFree($e)) {
            return false;
        }
        if (self::hasPaidOrder($u, $e)) {
            UserEbookLibrary::updateOrCreate(['user_id' => $u->id, 'ebook_id' => $e->id], ['access_type' => 'purchased', 'is_active' => true, 'order_id' => null]);

            return true;
        }

        return false;
    }

    /** Was the order that gave this book cancelled or returned? */
    private static function orderVoid(UserEbookLibrary $entry): bool
    {
        return $entry->order_id && in_array(\App\Models\Order::whereKey($entry->order_id)->value('status'), self::VOID_ORDERS, true);
    }

    /** May this visitor open the book's pages? A book taken off sale stays open for those who have it. */
    public static function reachable(?User $u, Ebook $e): bool
    {
        return $e->is_active || self::owns($u, $e);
    }

    /** A paid / completed order of this user that contains this e-book (tag in the notes or a line in `items`). */
    public static function hasPaidOrder(User $u, Ebook $e): bool
    {
        try {
            $orders = \App\Models\Order::where('user_id', $u->id)->whereNotIn('status', self::VOID_ORDERS)
                ->where(fn ($q) => $q->where('payment_status', 'paid')->orWhereIn('status', ['completed', 'delivered']))
                ->where(fn ($q) => $q->where('admin_notes', 'like', '%[EBOOK_ID:' . $e->id . ']%')
                    ->orWhere('items', 'like', '%"ebook"%'))
                ->latest('id')->limit(50)->get(['id', 'admin_notes', 'items']);
            foreach ($orders as $o) {
                if (str_contains((string) $o->admin_notes, '[EBOOK_ID:' . $e->id . ']')) {
                    return true;
                }
                foreach ((array) ($o->items ?? []) as $line) {
                    if (($line['type'] ?? '') === 'ebook' && (int) ($line['id'] ?? 0) === (int) $e->id) {
                        return true;
                    }
                }
            }
        } catch (\Throwable $ex) {
            Log::warning('EbookShop::hasPaidOrder: ' . $ex->getMessage());
        }

        return false;
    }

    // ── files ────────────────────────────────────────────────────────────────────────────────────────────────

    /** Absolute path of a stored file value (path, /storage/… or a full URL to our storage), or null. */
    public static function path(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || str_contains($value, '..')) {
            return null;
        }
        $clean = ltrim(preg_replace(['#^https?://[^/]+/storage/#', '#^/?storage/#'], '', $value), '/');
        foreach ([storage_path('app/public/' . $clean), storage_path('app/' . $clean), public_path('storage/' . $clean), public_path($clean)] as $p) {
            if (is_file($p) && filesize($p) > 100) {
                return $p;
            }
        }

        return null;
    }

    public static function kind(?string $path): ?string
    {
        if (!$path) {
            return null;
        }
        $fh = @fopen($path, 'rb');
        $head = $fh ? (string) fread($fh, 4) : '';
        if ($fh) fclose($fh);
        if (str_starts_with($head, '%PDF')) return 'pdf';
        if (str_starts_with($head, "PK")) return 'epub';

        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) { 'pdf' => 'pdf', 'epub' => 'epub', default => null };
    }

    /** The whole book: the EPUB when there is one (reflows on phones), otherwise the main file. */
    public static function fullFile(Ebook $e): ?string
    {
        return self::path($e->epub_file_path) ?: self::path($e->file_path);
    }

    /** The free sample: uploaded sample file, else the first pages of the EPUB, else null (no sample). */
    public static function sampleFile(Ebook $e): ?string
    {
        if ($p = self::uploadedSample($e)) {
            return self::readerCopy($p, 's' . $e->id);
        }
        $full = self::fullFile($e);
        if ($full && self::kind($full) === 'epub') {
            return self::buildEpubSample($e, self::readerCopy($full, 'f' . $e->id));
        }

        return null;
    }

    /** The sample somebody chose. The whole book in the sample field (older uploads did that) is not a sample. */
    private static function uploadedSample(Ebook $e): ?string
    {
        $p = self::path($e->sample_file_path);
        if (!$p) {
            return null;
        }
        foreach ([self::path($e->file_path), self::path($e->epub_file_path)] as $book) {
            if ($book && (realpath($book) === realpath($p) || (filesize($book) === filesize($p)
                && Cache::remember('ebookshop:same:' . md5($book . filemtime($book) . $p . filemtime($p)), 604800, fn () => md5_file($book) === md5_file($p) ? 1 : 0)))) {
                return null;
            }
        }

        return $p;
    }

    /**
     * The file the online reader gets. EPUBs made with InDesign, Sigil, Vellum… often "obfuscate" their embedded
     * fonts (META-INF/encryption.xml). Real e-readers undo that; the browser reader cannot, so the book's own fonts
     * fail and symbol characters (Wingdings bullets, icons) become empty boxes. This returns a copy with the fonts
     * restored (IDPF and Adobe methods), built once and kept outside the public folder. Other files are returned
     * as they are. The download keeps the original file.
     */
    public static function readerCopy(?string $path, string $tag): ?string
    {
        if (!$path || self::kind($path) !== 'epub' || !class_exists(\ZipArchive::class)) {
            return $path;
        }
        $dir = storage_path('app/ebook-reader');
        $target = $dir . '/' . $tag . '-' . substr(md5($path . '|' . filemtime($path) . '|' . filesize($path)), 0, 12) . '.epub';
        if (is_file($target)) {
            return $target;
        }
        try {
            $zip = new \ZipArchive();
            if ($zip->open($path) !== true) {
                return $path;
            }
            $enc = $zip->getFromName('META-INF/encryption.xml');
            $zip->close();
            if ($enc === false || !preg_match('#idpf\.org/2008/embedding|ns\.adobe\.com/pdf/enc\#RC#', $enc)) {
                return $path;                                    // nothing to undo: serve the original
            }
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                return $path;
            }
            $tmp = $target . '.' . getmypid() . '.tmp';
            if (!@copy($path, $tmp) || $zip->open($tmp) !== true) {
                @unlink($tmp);
                return $path;
            }
            [$idpfKey, $adobeKey] = self::obfuscationKeys($zip);
            $restored = 0;
            // each <EncryptedData> names one method and one file
            preg_match_all('#<(?:\w+:)?EncryptedData\b.*?</(?:\w+:)?EncryptedData>#s', $enc, $blocks);
            $left = $enc;
            foreach ($blocks[0] as $block) {
                if (!preg_match('#Algorithm="([^"]+)"#', $block, $alg) || !preg_match('#URI="([^"]+)"#', $block, $uri)) {
                    continue;
                }
                $name = rawurldecode($uri[1]);
                $isIdpf = str_contains($alg[1], 'idpf.org/2008/embedding');
                $isAdobe = str_contains($alg[1], 'ns.adobe.com/pdf/enc#RC');
                $key = $isIdpf ? $idpfKey : ($isAdobe ? $adobeKey : null);
                $data = $key ? $zip->getFromName($name) : false;
                if ($data === false) {
                    continue;
                }
                $n = min(strlen($data), $isIdpf ? 1040 : 1024);
                $k = strlen($key);
                for ($i = 0; $i < $n; $i++) {
                    $data[$i] = $data[$i] ^ $key[$i % $k];
                }
                $zip->addFromString($name, $data);
                $left = str_replace($block, '', $left);
                $restored++;
            }
            // what is left of encryption.xml (real DRM, if any) stays; an empty one is removed
            if (!preg_match('#EncryptedData#', $left)) {
                $zip->deleteName('META-INF/encryption.xml');
            } else {
                $zip->addFromString('META-INF/encryption.xml', $left);
            }
            $zip->close();
            if (!$restored || !@rename($tmp, $target)) {
                @unlink($tmp);
                return $path;
            }
            foreach (glob($dir . '/' . $tag . '-*.epub') ?: [] as $old) {
                if ($old !== $target) @unlink($old);
            }

            return $target;
        } catch (\Throwable $ex) {
            Log::warning('EbookShop::readerCopy ' . $tag . ': ' . $ex->getMessage());

            return $path;
        }
    }

    /**
     * Keys for font obfuscation: IDPF = SHA-1 of the book's unique identifier (white space removed);
     * Adobe = the 16 bytes of the UUID in that identifier.
     */
    private static function obfuscationKeys(\ZipArchive $zip): array
    {
        $container = (string) $zip->getFromName('META-INF/container.xml');
        $opf = preg_match('/full-path="([^"]+)"/', $container, $m) ? (string) $zip->getFromName($m[1]) : '';
        $uidId = preg_match('/<package\b[^>]*unique-identifier="([^"]+)"/', $opf, $u) ? $u[1] : null;
        $uid = '';
        if ($uidId && preg_match('#<(?:\w+:)?identifier\b[^>]*\bid="' . preg_quote($uidId, '#') . '"[^>]*>(.*?)</#s', $opf, $v)) {
            $uid = html_entity_decode(trim($v[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
        } elseif (preg_match('#<(?:\w+:)?identifier\b[^>]*>(.*?)</#s', $opf, $v)) {
            $uid = html_entity_decode(trim($v[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
        }
        $idpf = $uid !== '' ? sha1(preg_replace('/[\x20\x09\x0D\x0A]/', '', $uid), true) : null;
        $hex = preg_replace('/[^0-9a-f]/i', '', preg_replace('/^urn:uuid:/i', '', $uid));
        $adobe = strlen($hex) === 32 ? hex2bin($hex) : null;

        return [$idpf, $adobe];
    }

    public static function hasSample(Ebook $e): bool
    {
        if (self::uploadedSample($e)) {
            return true;
        }
        $full = self::fullFile($e);

        return $full && self::kind($full) === 'epub' && class_exists(\ZipArchive::class);
    }

    /** How many pages of this book are free to read. */
    public static function sampleLimit(Ebook $e): int
    {
        return max(1, min(100, (int) ($e->preview_page_limit ?: SiteSetting::ebookPreviewLimit())));
    }

    /**
     * A copy of the EPUB that stops after the free pages. The table of contents stays, so the sample reads like the
     * book; later chapters are a short "sample ended" page and their pictures are not in the file at all.
     * Cached under storage/app/ebook-samples.
     */
    public static function buildEpubSample(Ebook $e, string $full): ?string
    {
        $dir = storage_path('app/ebook-samples');
        $limit = self::sampleLimit($e);
        $target = $dir . '/' . $e->id . '-' . substr(md5(self::SAMPLE_BUILD . '|' . $limit . '|' . $full . '|' . filemtime($full) . '|' . filesize($full)), 0, 12) . '.epub';
        if (is_file($target)) {
            return $target;
        }
        if (!class_exists(\ZipArchive::class)) {
            return null;
        }
        $tmp = $target . '.' . getmypid() . '.tmp';
        $zip = new \ZipArchive();
        $open = false;
        try {
            if ((!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) || !@copy($full, $tmp) || !($open = $zip->open($tmp) === true)) {
                return null;
            }
            if (!preg_match('/full-path\s*=\s*["\']([^"\']+)["\']/', (string) $zip->getFromName('META-INF/container.xml'), $m)) {
                return null;
            }
            $opfPath = rawurldecode($m[1]);
            $opf = (string) $zip->getFromName($opfPath);
            $book = EbookUpload::spine($opf, $opfPath);
            $docs = [];
            foreach ($book['spine'] as $name) {
                $html = $zip->getFromName($name);
                if ($html !== false) $docs[$name] = $html;
            }
            $length = array_map([EbookUpload::class, 'length'], $docs);
            unset($length[$book['toc']]);
            $left = (int) min($limit * EbookUpload::PAGE_CHARS, max(EbookUpload::PAGE_CHARS / 2, array_sum($length) * self::SAMPLE_SHARE));
            if (array_sum($length) < 100) {
                return null;                                         // a book of pictures: nothing to measure, so no automatic sample
            }

            $note = '<h2 style="text-align:center;margin-top:2em">নমুনা অংশ এখানেই শেষ</h2><p style="text-align:center">«' . e($e->title) . '» বইটির বাকি অংশ পড়তে আইডিয়া প্রকাশনের ই-বুকশপ থেকে বইটি সংগ্রহ করুন।</p>';
            $stub = '<?xml version="1.0" encoding="utf-8"?><!DOCTYPE html><html xmlns="http://www.w3.org/1999/xhtml" lang="bn"><head><title>' . e($e->title) . '</title></head><body>' . $note . '</body></html>';
            $kept = '';                                              // text of everything that stays: tells which pictures are used
            $over = false;
            $put = [];
            foreach ($docs as $name => $html) {
                if ($name === $book['toc']) {
                    $kept .= $html;
                } elseif (!$over && $length[$name] <= $left) {
                    $left -= $length[$name];
                    $kept .= $html;
                } else {
                    $put[$name] = $over ? $stub : (self::cutChapter($html, $left, $note) ?? $stub);
                    $over = true;
                    $kept .= $put[$name] === $stub ? '' : $put[$name];
                }
            }
            if (!$over) {
                return null;
            }
            $stay = ['mimetype' => 1, $opfPath => 1];
            foreach ($book['items'] as $id => $item) {
                $name = $item['path'];
                $media = preg_match('#^(image|audio|video)/#', $item['type']);
                $page = !isset($docs[$name]) && $name !== $book['toc'] && str_contains($item['type'], 'html');
                if ($page) {
                    $put[$name] = $stub;                             // notes and other pages outside the reading order
                } elseif ($media && $name !== $book['cover'] && !str_contains($kept, basename($name)) && !str_contains($kept, rawurlencode(basename($name)))) {
                    $opf = (string) preg_replace('#<(?:\w+:)?item\b(?=[^>]*\sid\s*=\s*["\']' . preg_quote(htmlspecialchars((string) $id, ENT_QUOTES | ENT_XML1), '#') . '["\'])[^>]*?(?:/>|>\s*</(?:\w+:)?item>)#s', '', $opf);
                    continue;
                }
                $stay[$name] = 1;
            }
            $names = [];
            for ($i = 0; $i < $zip->numFiles; $i++) $names[] = $zip->getNameIndex($i);
            foreach ($names as $name) {
                if (!isset($stay[$name]) && !str_starts_with($name, 'META-INF/')) $zip->deleteName($name);
            }
            foreach ($put as $name => $html) {
                if ($zip->locateName($name) !== false) $zip->addFromString($name, $html);
            }
            $zip->addFromString($opfPath, $opf);
            $open = false;
            if (!$zip->close() || !@rename($tmp, $target)) {
                return null;
            }
            foreach (glob($dir . '/' . $e->id . '-*.epub') ?: [] as $old) {
                if ($old !== $target) @unlink($old);
            }

            return $target;
        } catch (\Throwable $ex) {
            Log::warning('EbookShop::buildEpubSample #' . $e->id . ': ' . $ex->getMessage());

            return null;
        } finally {
            if ($open) $zip->close();
            @unlink($tmp);
        }
    }

    /** The beginning of a chapter, about $chars letters, then the note. Null when it cannot be cut cleanly. */
    private static function cutChapter(string $html, int $chars, string $note): ?string
    {
        if ($chars < 200) {
            return null;
        }
        // &nbsp; and friends are unknown to XML; the five of XML itself stay
        $html = (string) preg_replace_callback('/&(?!(?:amp|lt|gt|quot|apos);)[a-zA-Z][a-zA-Z0-9]*;/', fn ($m) => html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $html);
        $doc = new \DOMDocument();
        $was = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($was);
        $body = $ok ? $doc->getElementsByTagName('body')->item(0) : null;
        if (!$body) {
            return null;
        }
        $left = $chars;
        $walk = function (\DOMNode $n) use (&$walk, &$left) {
            foreach (iterator_to_array($n->childNodes) as $c) {
                if ($left <= 0) {
                    $n->removeChild($c);
                } elseif ($c instanceof \DOMText) {
                    $len = mb_strlen(trim((string) preg_replace('/\s+/u', ' ', $c->data)));
                    if ($len > $left) {
                        $c->data = (string) preg_replace('/\s+\S*$/u', '', mb_substr($c->data, 0, $left)) . '…';
                    }
                    $left -= $len;
                } elseif ($c instanceof \DOMElement) {
                    $walk($c);
                }
            }
        };
        $walk($body);
        $end = $doc->createDocumentFragment();
        if (!$end->appendXML('<div xmlns="http://www.w3.org/1999/xhtml">' . $note . '</div>')) {
            return null;
        }
        $body->appendChild($end);
        $doc->encoding = 'UTF-8';

        return $doc->saveXML() ?: null;
    }
}
