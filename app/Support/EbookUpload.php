<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Modules\Ebook\Models\Ebook;

/**
 * Files of an e-book on their way in (author portal and admin form).
 *
 *  - receive():  a file arrives in small pieces, so the size limit of the PHP installation does not matter and a lost
 *                connection continues where it stopped
 *  - restore():  the form then names the finished uploads; they become ordinary uploaded files of the request
 *  - inspect():  is it really a readable PDF / EPUB, and what does it say about itself
 */
final class EbookUpload
{
    public const MAX_MB = ['file_path' => 150, 'epub_file_path' => 150, 'sample_file_path' => 100, 'cover_image' => 25];
    private const TYPES = ['file_path' => ['pdf', 'epub'], 'epub_file_path' => ['epub'], 'sample_file_path' => ['pdf', 'epub'], 'cover_image' => ['jpg', 'jpeg', 'png', 'webp', 'avif', 'gif']];
    private const LABELS = ['file_path' => 'মূল ফাইল', 'epub_file_path' => 'EPUB ফাইল', 'sample_file_path' => 'নমুনা ফাইল', 'cover_image' => 'কভার'];

    /** Text of about one printed page. */
    public const PAGE_CHARS = 1200;
    private const MAX_ENTRIES = 10000;
    private const MAX_UNPACKED = 800 * 1048576;

    /** @var array<string, array> answers of inspect() in this request */
    private static array $seen = [];

    // ── rules ────────────────────────────────────────────────────────────────────────────────────────────────

    /** Validation rules of one file field; the same for authors and admins, for a new book and an edit. */
    public static function rules(string $field, bool $required = false): array
    {
        if ($field === 'cover_image') {
            return ['nullable', 'file', 'mimes:' . implode(',', self::TYPES[$field]), 'max:' . self::MAX_MB[$field] * 1024];
        }

        return [$required ? 'required' : 'nullable', 'file', 'max:' . self::MAX_MB[$field] * 1024, function ($attribute, $value, $fail) use ($field) {
            if ($value instanceof UploadedFile && ($why = self::refusal($field, $value->getRealPath(), $value->getClientOriginalName()))) {
                $fail($why);
            }
        }];
    }

    public static function messages(): array
    {
        $out = ['file_path.required' => 'বইয়ের মূল ফাইল (PDF বা EPUB) দিন।'];
        foreach (self::MAX_MB as $f => $mb) {
            $out["$f.max"] = self::LABELS[$f] . ' সর্বোচ্চ ' . Bn::num($mb) . ' MB হতে পারবে।';
            $out["$f.file"] = $out["$f.uploaded"] = self::LABELS[$f] . ' ঠিকমতো আসেনি। আবার দিন।';
        }
        $out['cover_image.mimes'] = 'কভার JPG, PNG, WebP, AVIF বা GIF ছবি হতে হবে।';

        return $out;
    }

    /** Why this file cannot be used in this field (null = it can). */
    public static function refusal(string $field, string $path, string $name): ?string
    {
        $label = self::LABELS[$field] ?? 'ফাইল';
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, self::TYPES[$field] ?? [], true)) {
            return $label . ' ' . match ($field) { 'epub_file_path' => 'EPUB', 'cover_image' => 'ছবি (JPG, PNG, WebP)', default => 'PDF বা EPUB' } . ' হতে হবে।';
        }
        if ($field === 'cover_image') {
            return @getimagesize($path) ? null : 'কভারের ছবিটি খোলা যাচ্ছে না।';
        }
        $r = self::inspect($path);
        if (!$r['errors'] && $r['kind'] !== $ext) {
            return $label . ': নামের শেষে .' . $ext . ', কিন্তু ভেতরে ' . strtoupper((string) $r['kind']) . '। ঠিক নামে সেভ করে দিন।';
        }

        return $r['errors'] ? $label . ': ' . $r['errors'][0] : null;
    }

    // ── what is in the file ──────────────────────────────────────────────────────────────────────────────────

    /** @return array{kind:?string,errors:list<string>,warnings:list<string>,meta:array<string,mixed>} */
    public static function inspect(string $path): array
    {
        clearstatcache(true, $path);
        $key = $path . '|' . @filesize($path) . '|' . @filemtime($path);

        return self::$seen[$key] ??= self::look($path);
    }

    private static function look(string $path): array
    {
        $out = ['kind' => null, 'errors' => [], 'warnings' => [], 'meta' => []];
        $head = is_file($path) ? (string) file_get_contents($path, false, null, 0, 1024) : '';
        if (str_contains($head, '%PDF-')) {
            return self::lookPdf($path, ['kind' => 'pdf'] + $out);
        }
        if (str_starts_with($head, "PK\x03\x04")) {
            return self::lookEpub($path, ['kind' => 'epub'] + $out);
        }
        $out['errors'][] = 'এটি PDF বা EPUB ফাইল নয়, শুধু নাম বদলানো হয়েছে।';

        return $out;
    }

    private static function lookPdf(string $path, array $out): array
    {
        $size = (int) filesize($path);
        $fh = fopen($path, 'rb');
        fseek($fh, max(0, $size - 4096));
        $end = (string) fread($fh, 4096);
        if (!str_contains($end, '%%EOF') && !str_contains($end, 'startxref')) {
            $out['errors'][] = 'PDF ফাইলটি অসম্পূর্ণ, শেষের অংশ নেই। আবার সেভ করে দিন।';
        }
        rewind($fh);
        $locked = $script = false;
        $pages = 0;
        $rest = '';
        while (!feof($fh)) {
            $part = $rest . fread($fh, 1048576);
            $locked = $locked || preg_match('#/Encrypt\s*(\d+\s+\d+\s+R|<<)#', $part);
            $script = $script || preg_match('#/(JavaScript|JS|Launch)\s*[(<\d/]#', $part);
            if (preg_match_all('#/Count\s+(\d{1,5})\b#', $part, $m)) {
                $pages = max($pages, ...array_map('intval', $m[1]));
            }
            $rest = substr($part, -64);
        }
        fclose($fh);
        if ($locked) {
            $out['errors'][] = 'PDF-এ পাসওয়ার্ড বা লক দেওয়া আছে। লক তুলে আবার দিন।';
        }
        if ($script) {
            $out['warnings'][] = 'PDF-এর ভেতরে স্ক্রিপ্ট আছে। রিডারে সেটি চলবে না।';
        }
        if ($pages > 0) {
            $out['meta']['pages'] = $pages;
        }

        return $out;
    }

    private static function lookEpub(string $path, array $out): array
    {
        $stop = function (string $why) use (&$out) {
            $out['errors'][] = $why;

            return $out;
        };
        if (!class_exists(\ZipArchive::class)) {
            Log::error('EbookUpload: the zip extension is missing, EPUB files cannot be checked');

            return $stop('সার্ভারে EPUB যাচাই করা যাচ্ছে না (zip অংশটি বন্ধ)।');
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return $stop('EPUB ফাইলটি ভাঙা, খোলা যাচ্ছে না। আবার তৈরি করে দিন।');
        }
        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                return $stop('EPUB-এর ভেতরে অস্বাভাবিক বেশি ফাইল আছে।');
            }
            $unpacked = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $s = $zip->statIndex($i);
                $unpacked += $s['size'];
                // text shrinks 5–20 times; hundreds of times is a trap that fills the memory when opened
                if ($unpacked > self::MAX_UNPACKED || ($s['size'] > 20 * 1048576 && $s['size'] > 200 * max(1, $s['comp_size']))) {
                    return $stop('ফাইলটি খুললে অস্বাভাবিক বড় হয়ে যায়, তাই নেওয়া গেল না।');
                }
            }
            $container = $zip->getFromName('META-INF/container.xml');
            if ($container === false || !preg_match('/full-path\s*=\s*["\']([^"\']+)["\']/', $container, $m)) {
                return $stop($zip->locateName('[Content_Types].xml') !== false ? 'এটি Word বা Excel ফাইল, EPUB নয়।' : 'এটি EPUB নয়: ভেতরে container.xml নেই।');
            }
            $opfPath = rawurldecode($m[1]);
            $opf = $zip->getFromName($opfPath);
            if ($opf === false) {
                return $stop('EPUB-এর মূল তালিকার ফাইলটি (OPF) নেই।');
            }
            $enc = (string) $zip->getFromName('META-INF/encryption.xml');
            preg_match_all('#<(?:\w+:)?EncryptionMethod\b[^>]*Algorithm\s*=\s*["\']([^"\']+)#', $enc, $alg);
            $real = array_filter($alg[1], fn ($a) => !str_contains($a, 'idpf.org/2008/embedding') && !str_contains($a, 'ns.adobe.com/pdf/enc#RC'));
            if ($real || $zip->locateName('META-INF/rights.xml') !== false || $zip->locateName('META-INF/sinf.xml') !== false) {
                return $stop('EPUB-টি অন্য দোকানের DRM দিয়ে লক করা, এখানে খুলবে না। লক ছাড়া মূল ফাইলটি দিন।');
            }

            $book = self::spine($opf, $opfPath);
            $docs = array_values(array_filter($book['spine'], fn ($n) => $zip->locateName($n) !== false));
            if (!$docs) {
                return $stop('EPUB-এ পড়ার মতো কোনো অধ্যায় নেই।');
            }
            if (count($docs) < count($book['spine'])) {
                $out['warnings'][] = 'তালিকায় আছে, কিন্তু ফাইলে নেই: ' . Bn::num(count($book['spine']) - count($docs)) . 'টি অধ্যায়।';
            }
            if (trim((string) $zip->getFromName('mimetype')) !== 'application/epub+zip') {
                $out['warnings'][] = 'EPUB-এর mimetype অংশটি ঠিক নেই। এখানে চলবে, অন্য রিডারে নাও চলতে পারে।';
            }
            if (!$book['toc']) {
                $out['warnings'][] = 'সূচিপত্র নেই। পাঠক অধ্যায় ধরে যেতে পারবেন না।';
            }
            $chars = 0;
            $script = $remote = $image = false;
            foreach ($docs as $name) {
                $html = (string) $zip->getFromName($name);
                $chars += self::length($html);
                $script = $script || preg_match('#<script\b|\son\w+\s*=\s*["\']#i', $html);
                $remote = $remote || preg_match('#<(?:img|script|iframe|audio|video|source|link|object|embed)\b[^>]*(?:src|href|data)\s*=\s*["\']https?://#i', $html);
                $image = $image || preg_match('#<(?:img|image|svg)\b#i', $html);
            }
            if ($chars < 50 && !$image) {
                return $stop('EPUB-এর অধ্যায়গুলো খালি।');
            }
            if ($script) $out['warnings'][] = 'ভেতরে স্ক্রিপ্ট আছে। রিডারে সেটি চলবে না।';
            if ($remote) $out['warnings'][] = 'কিছু ছবি বা ফাইল অন্য ওয়েবসাইট থেকে আসে। অফলাইনে সেগুলো দেখা যাবে না।';

            $out['meta'] = array_filter([
                'title'    => self::tag($opf, 'title'),
                'author'   => self::tag($opf, 'creator'),
                'language' => self::tag($opf, 'language'),
                'isbn'     => self::isbn($opf),
                'chapters' => count($docs),
                'pages'    => max(1, (int) round($chars / self::PAGE_CHARS)),
                'cover'    => $book['cover'] && $zip->locateName($book['cover']) !== false ? $book['cover'] : null,
            ]);

            return $out;
        } finally {
            $zip->close();
        }
    }

    /**
     * Reading order and landmarks of an EPUB package document, as paths inside the archive.
     *
     * @return array{spine:list<string>,toc:?string,cover:?string,items:array<string,array{path:string,type:string}>}
     */
    public static function spine(string $opf, string $opfPath): array
    {
        $dir = str_contains($opfPath, '/') ? substr($opfPath, 0, strrpos($opfPath, '/') + 1) : '';
        $attr = fn (string $tag, string $name) => preg_match('/[\s"\']' . $name . '\s*=\s*(["\'])(.*?)\1/s', $tag, $m) ? html_entity_decode($m[2], ENT_QUOTES | ENT_XML1, 'UTF-8') : '';
        preg_match_all('/<(?:\w+:)?item\b[^>]*>/i', $opf, $tags);
        $items = [];
        $toc = $cover = null;
        foreach ($tags[0] as $tag) {
            $id = $attr($tag, 'id');
            $href = $attr($tag, 'href');
            if ($id === '' || $href === '') {
                continue;
            }
            $path = self::resolve($dir, $href);
            $items[$id] = ['path' => $path, 'type' => strtolower($attr($tag, 'media-type'))];
            $props = preg_split('/\s+/', $attr($tag, 'properties')) ?: [];
            if (in_array('nav', $props, true)) $toc = $path;
            if (in_array('cover-image', $props, true)) $cover = $path;
            if (!$toc && $items[$id]['type'] === 'application/x-dtbncx+xml') $toc = $path;
        }
        if (!$cover && preg_match('/<(?:\w+:)?meta\b(?=[^>]*name\s*=\s*["\']cover["\'])[^>]*>/i', $opf, $m)) {
            $cover = $items[$attr($m[0], 'content')]['path'] ?? null;
        }
        preg_match_all('/<(?:\w+:)?itemref\b[^>]*>/i', $opf, $refs);
        $spine = [];
        foreach ($refs[0] as $ref) {
            if ($p = $items[$attr($ref, 'idref')]['path'] ?? null) $spine[] = $p;
        }

        return ['spine' => array_values(array_unique($spine)), 'toc' => $toc, 'cover' => $cover, 'items' => $items];
    }

    /** "OEBPS/Text/" + "../Images/a.jpg#x" → "OEBPS/Images/a.jpg" */
    public static function resolve(string $dir, string $href): string
    {
        $parts = [];
        foreach (explode('/', $dir . rawurldecode(preg_replace('/[?#].*$/s', '', $href))) as $p) {
            if ($p === '..') array_pop($parts);
            elseif ($p !== '' && $p !== '.') $parts[] = $p;
        }

        return implode('/', $parts);
    }

    /** Letters of a chapter as the reader sees them. */
    public static function length(string $html): int
    {
        $text = strip_tags((string) preg_replace('#<(head|script|style)\b.*?</\1>#is', ' ', $html));

        return mb_strlen(trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
    }

    private static function tag(string $opf, string $name): ?string
    {
        if (!preg_match('#<(?:dc:)?' . $name . '\b[^>]*>(.*?)</#s', $opf, $m)) {
            return null;
        }
        $v = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_XML1, 'UTF-8'));

        return $v !== '' && mb_check_encoding($v, 'UTF-8') ? mb_substr($v, 0, 255) : null;
    }

    private static function isbn(string $opf): ?string
    {
        preg_match_all('#<(?:dc:)?identifier\b[^>]*>(.*?)</#s', $opf, $m);
        foreach ($m[1] as $v) {
            $n = strtoupper((string) preg_replace('/[^0-9X]/i', '', (string) preg_replace('/^.*isbn:?/i', '', trim($v))));
            if (preg_match('/^97[89]\d{10}$/', $n)) {
                return $n;
            }
        }

        return null;
    }

    /** The cover picture inside an EPUB as an uploaded file, or null. */
    public static function coverOf(string $epub): ?UploadedFile
    {
        $name = self::inspect($epub)['meta']['cover'] ?? null;
        $ext = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));
        $zip = new \ZipArchive();
        if (!$name || !in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) || $zip->open($epub) !== true) {
            return null;
        }
        $data = $zip->getFromName($name);
        $zip->close();
        $tmp = tempnam(sys_get_temp_dir(), 'cov');
        if (!$data || !$tmp || file_put_contents($tmp, $data) === false || !@getimagesize($tmp)) {
            if ($tmp) @unlink($tmp);
            return null;
        }
        register_shutdown_function(static fn () => @unlink($tmp));

        return new UploadedFile($tmp, 'cover.' . $ext, null, null, true);
    }

    /** Another book that already has this very file. */
    public static function twin(string $path, ?int $exceptId): ?Ebook
    {
        $size = (int) filesize($path);
        $hash = null;
        foreach (Ebook::when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->get(['id', 'title', 'slug', 'file_path', 'epub_file_path', 'author_user_id', 'submitted_by']) as $e) {
            foreach (array_unique(array_filter([$e->file_path, $e->epub_file_path])) as $v) {
                $p = EbookShop::path($v);
                if ($p && filesize($p) === $size && md5_file($p) === ($hash ??= md5_file($path))) {
                    return $e;
                }
            }
        }

        return null;
    }

    public static function same(?string $a, ?string $b): bool
    {
        return $a && $b && ($a === $b || (filesize($a) === filesize($b) && md5_file($a) === md5_file($b)));
    }

    // ── pieces ───────────────────────────────────────────────────────────────────────────────────────────────

    private static function dir(User $u): string
    {
        $dir = storage_path('app/temp_epub/u' . (int) $u->id);
        if (!is_dir($dir)) @mkdir($dir, 0755, true);

        return $dir;
    }

    /** “৫১৬ KB”, “১২.৪ MB” */
    public static function size(int $bytes): string
    {
        return $bytes >= 1048576 ? Bn::num($bytes / 1048576, 1) . ' MB' : Bn::num(max(1, (int) round($bytes / 1024))) . ' KB';
    }

    /** Bytes one piece may have here: well under what this PHP accepts in one request. */
    public static function pieceSize(): int
    {
        $limits = array_filter([ini_parse_quantity((string) ini_get('upload_max_filesize')), ini_parse_quantity((string) ini_get('post_max_size'))]);

        return (int) max(262144, min(4194304, $limits ? min($limits) * 0.7 : 4194304));
    }

    /**
     * Take one piece. Without a piece: tell where to continue.
     *
     * @param  array{id:string,field:string,name:string,size:int,offset?:int}  $v
     * @return array{0:array<string,mixed>,1:int}  answer and status
     */
    public static function receive(User $u, array $v, ?UploadedFile $piece): array
    {
        $dir = self::dir($u);
        foreach (glob($dir . '/*') ?: [] as $old) {
            if (@filemtime($old) < time() - 2 * 86400) @unlink($old);
        }
        $label = self::LABELS[$v['field']];
        $ext = strtolower(pathinfo($v['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, self::TYPES[$v['field']], true)) {
            return [['message' => self::refusal($v['field'], '', $v['name'])], 422];
        }
        if ($v['size'] > self::MAX_MB[$v['field']] * 1048576) {
            return [['message' => $label . ' সর্বোচ্চ ' . Bn::num(self::MAX_MB[$v['field']]) . ' MB হতে পারবে।'], 422];
        }
        $part = $dir . '/' . $v['id'] . '.part';
        clearstatcache();
        $has = is_file($part) ? (int) filesize($part) : 0;
        if ($has > $v['size']) {
            @unlink($part);
            $has = 0;
        }
        if ($piece) {
            if ((int) ($v['offset'] ?? 0) !== $has) {
                return [['offset' => $has], 409];
            }
            $used = array_sum(array_map(fn ($f) => (int) @filesize($f), glob($dir . '/*.part') ?: []));
            if ($has + $piece->getSize() > $v['size'] || $used + $piece->getSize() > 700 * 1048576) {
                return [['message' => 'একসঙ্গে অনেক ফাইল জমে আছে। কিছুক্ষণ পর আবার চেষ্টা করুন।'], 422];
            }
            $in = fopen($piece->getRealPath(), 'rb');
            $out = fopen($part, 'ab');
            $ok = $in && $out && flock($out, LOCK_EX) && stream_copy_to_stream($in, $out) === $piece->getSize();
            if ($in) fclose($in);
            if ($out) fclose($out);
            clearstatcache();
            if (!$ok) {
                Log::error('EbookUpload: a piece could not be written', ['free' => @disk_free_space($dir)]);

                return [['message' => 'সার্ভারে ফাইল রাখা যাচ্ছে না। আমাদের জানান।'], 507];
            }
            $has = (int) filesize($part);
        }
        if ($has < $v['size']) {
            return [['offset' => $has, 'piece' => self::pieceSize()], 200];
        }

        // all here: is it a book?
        if ($why = self::refusal($v['field'], $part, $v['name'])) {
            @unlink($part);

            return [['message' => $why], 422];
        }
        file_put_contents($dir . '/' . $v['id'] . '.json', json_encode(['field' => $v['field'], 'name' => mb_substr(basename($v['name']), -180), 'size' => $has], JSON_UNESCAPED_UNICODE));
        $r = $v['field'] === 'cover_image' ? ['warnings' => [], 'meta' => []] : self::inspect($part);
        unset($r['meta']['cover']);

        return [['done' => true, 'token' => $v['id'], 'warnings' => $r['warnings'], 'meta' => (object) $r['meta']], 200];
    }

    public static function forget(User $u, string $id): void
    {
        foreach (['.part', '.json'] as $x) @unlink(self::dir($u) . '/' . $id . $x);
    }

    /** A finished upload of this user: name, size, path. */
    public static function waiting(User $u, string $field, mixed $token): ?array
    {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }
        $base = self::dir($u) . '/' . $token;
        $d = is_file($base . '.json') ? json_decode((string) file_get_contents($base . '.json'), true) : null;

        return is_array($d) && $d['field'] === $field && is_file($base . '.part') && filesize($base . '.part') === $d['size'] ? $d + ['path' => $base . '.part'] : null;
    }

    /** Turn "{field}_token" of a form into the uploaded file it stands for. */
    public static function restore(Request $request): void
    {
        $changed = false;
        foreach (array_keys(self::MAX_MB) as $field) {
            if (!$request->files->has($field) && $request->user() && ($w = self::waiting($request->user(), $field, $request->input($field . '_token')))) {
                $request->files->set($field, new UploadedFile($w['path'], $w['name'], null, null, true));
                $changed = true;
            }
        }
        if ($changed) {
            (function () { $this->convertedFiles = null; })->call($request);       // Laravel keeps the list it read before
        }
    }

    /** The book is saved: the waiting copies are no longer needed. */
    public static function done(Request $request): void
    {
        foreach (array_keys(self::MAX_MB) as $field) {
            $t = $request->input($field . '_token');
            if (is_string($t) && preg_match('/^[a-f0-9]{32}$/', $t) && $request->user()) {
                self::forget($request->user(), $t);
            }
        }
    }
}
