<?php

namespace App\Console\Commands;

use App\Services\ImageOptimizerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Brings images uploaded before the optimiser existed up to the same standard (upright, framed,
 * sized, WebP) without disturbing the live site:
 *
 *  - the original file is never deleted or overwritten, so cached pages and shared links keep working;
 *  - the database only points at the new file after it has been written and read back as a valid image,
 *    and only when it is clearly smaller;
 *  - a row is updated only if it still holds the value read a moment ago (an admin edit in between wins);
 *  - updates go through the query builder: no model events (nothing deleted, no "updated_at" bump);
 *  - small batches with a pause between images; every change is logged and can be undone with --rollback.
 */
class OptimizeExistingImages extends Command
{
    protected $signature = 'images:optimize-existing
        {--limit=40 : Most images to convert in this run}
        {--pause=250 : Milliseconds to wait between images}
        {--dry-run : Only list what would be converted}
        {--rollback= : Undo a batch id, or "all"}';

    protected $description = 'Optimise already-uploaded images (originals kept, reversible, small batches)';

    /** table => [column => optimiser folder]. Columns holding a JSON list are marked with a "[]" suffix. */
    public const COLUMNS = [
        'books'              => ['cover_image' => 'books/covers', 'look_inside_images[]' => 'books/look_inside'],
        'ebooks'             => ['cover_image' => 'ebooks/covers'],
        'authors'            => ['avatar' => 'authors'],
        'users'              => ['avatar' => 'avatars'],
        'publishers'         => ['logo' => 'publishers/logos'],
        'blog_posts'         => ['featured_image' => 'blog'],
        'blog_categories'    => ['image' => 'blog'],
        'webzines'           => ['cover_image' => 'webzines'],
        'webzine_articles'   => ['featured_image' => 'blog'],
        'event_campaigns'    => ['banner_image' => 'campaigns'],
        'hot_deals'          => ['banner_image' => 'images/banners'],
        'kids_zones'         => ['banner_image' => 'images/banners'],
        'promotions'         => ['banner_image' => 'images/banners'],
        'book_bundles'       => ['banner_image' => 'images/banners'],
        'products'           => ['cover_image' => 'products'],
        'product_categories' => ['image' => 'products'],
    ];

    private const CONVERTIBLE = ['jpg', 'jpeg', 'png', 'bmp'];

    /** The new file must save at least this share of the original's size, or the row is left alone. */
    private const MIN_SAVING = 0.10;

    public function handle(): int
    {
        if (!Schema::hasTable('image_optimizations')) {
            $this->error('Run "php artisan migrate" first (image_optimizations table is missing).');
            return self::FAILURE;
        }
        if ($this->option('rollback') !== null) {
            return $this->rollback((string) $this->option('rollback'));
        }

        @ini_set('memory_limit', '512M');
        $limit = max(1, (int) $this->option('limit'));
        $pause = max(0, (int) $this->option('pause'));
        $dry = (bool) $this->option('dry-run');
        $batch = now()->format('YmdHis') . Str::lower(Str::random(4));

        $done = $skipped = 0;
        $saved = 0;

        foreach ($this->candidates() as [$table, $column, $folder, $isList, $row]) {
            if ($done >= $limit) {
                break;
            }
            $raw = (string) $row->{$column};

            if ($dry) {
                $paths = $isList ? array_filter($this->decodeList($raw), fn ($p) => $this->resolve($p) !== null) : [$raw];
                foreach ($paths as $p) {
                    $this->line("would convert  {$table}.{$column}#{$row->id}  {$p}");
                }
                $done++;
                continue;
            }

            $result = $isList ? $this->convertList($raw, $folder) : $this->convertOne($raw, $folder);

            if ($result['value'] === null) {
                $this->log($batch, $table, $column, $row->id, $raw, null, $result['old'], $result['new'], 'skipped', $result['note']);
                $skipped++;
                continue;
            }

            // Only if nobody changed the row since it was read.
            $changed = DB::table($table)->where('id', $row->id)->where($column, $raw)->update([$column => $result['value']]);
            if ($changed) {
                $this->log($batch, $table, $column, $row->id, $raw, $result['value'], $result['old'], $result['new'], 'done', null);
                $saved += $result['old'] - $result['new'];
                $done++;
                $this->line(sprintf('converted  %s.%s#%d  %s → %s', $table, $column, $row->id, $this->kb($result['old']), $this->kb($result['new'])));
            }
            if ($pause) {
                usleep($pause * 1000);
            }
        }

        if ($dry) {
            $this->info("Dry run: {$done} row(s) would be converted.");
        } else {
            $this->info("Batch {$batch}: {$done} converted, {$skipped} skipped, " . $this->kb($saved) . ' saved. Undo: php artisan images:optimize-existing --rollback=' . $batch);
        }

        return self::SUCCESS;
    }

    /** Rows still holding an unconverted image that was never tried before. */
    private function candidates(): \Generator
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $spec => $folder) {
                $isList = str_ends_with($spec, '[]');
                $column = $isList ? substr($spec, 0, -2) : $spec;
                if (!Schema::hasColumn($table, $column)) {
                    continue;
                }
                $tried = DB::table('image_optimizations')
                    ->where('table_name', $table)->where('column_name', $column)
                    ->pluck('old_path', 'row_id');

                $query = DB::table($table)->select(['id', $column])->whereNotNull($column)->where($column, '!=', '')->orderBy('id');
                if (!$isList) {
                    $query->where(function ($q) use ($column) {
                        foreach (self::CONVERTIBLE as $ext) {
                            $q->orWhere($column, 'like', '%.' . $ext);
                        }
                    });
                }
                foreach ($query->lazyById(200, 'id') as $row) {
                    $raw = (string) $row->{$column};
                    // Tried already with this very value (converted then undone, or not worth it).
                    if (isset($tried[$row->id]) && $tried[$row->id] === $raw) {
                        continue;
                    }
                    if ($isList ? !$this->listHasWork($raw) : $this->resolve($raw) === null) {
                        continue;
                    }
                    yield [$table, $column, $folder, $isList, $row];
                }
            }
        }
    }

    /**
     * ['value' => new column value|null, 'old' => bytes, 'new' => bytes, 'note' => why skipped]
     */
    private function convertOne(string $value, string $folder): array
    {
        $src = $this->resolve($value);
        if ($src === null) {
            return ['value' => null, 'old' => 0, 'new' => 0, 'note' => 'not a local image'];
        }
        $oldBytes = (int) @filesize($src['file']);

        try {
            $newRel = ImageOptimizerService::convertAndStore($src['file'], $folder, 'public');
        } catch (\Throwable $e) {
            return ['value' => null, 'old' => $oldBytes, 'new' => 0, 'note' => Str::limit($e->getMessage(), 180)];
        }

        if (!str_ends_with(strtolower($newRel), '.webp') || !Storage::disk('public')->exists($newRel)) {
            return ['value' => null, 'old' => $oldBytes, 'new' => 0, 'note' => 'could not be read as an image'];
        }
        $bytes = Storage::disk('public')->get($newRel);
        $info = @getimagesizefromstring($bytes);
        if (!$info || $info[0] < 16 || $info[1] < 16) {
            return ['value' => null, 'old' => $oldBytes, 'new' => strlen($bytes), 'note' => 'result failed the check'];
        }
        if (strlen($bytes) > $oldBytes * (1 - self::MIN_SAVING)) {
            return ['value' => null, 'old' => $oldBytes, 'new' => strlen($bytes), 'note' => 'already small'];
        }

        return ['value' => $src['prefix'] . $newRel, 'old' => $oldBytes, 'new' => strlen($bytes), 'note' => null];
    }

    /** A JSON list (look-inside pages): every convertible entry is converted, the rest kept as they are. */
    private function convertList(string $raw, string $folder): array
    {
        $list = $this->decodeList($raw);
        $old = $new = 0;
        $any = false;
        foreach ($list as $i => $p) {
            if (!is_string($p) || $this->resolve($p) === null) {
                continue;
            }
            $r = $this->convertOne($p, $folder);
            if ($r['value'] !== null) {
                $list[$i] = $r['value'];
                $old += $r['old'];
                $new += $r['new'];
                $any = true;
            }
        }

        return $any
            ? ['value' => json_encode(array_values($list), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'old' => $old, 'new' => $new, 'note' => null]
            : ['value' => null, 'old' => 0, 'new' => 0, 'note' => 'nothing to convert'];
    }

    private function decodeList(string $raw): array
    {
        $list = json_decode($raw, true);

        return is_array($list) ? array_values($list) : [];
    }

    private function listHasWork(string $raw): bool
    {
        foreach ($this->decodeList($raw) as $p) {
            if (is_string($p) && $this->resolve($p) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * A stored value → ['file' => absolute path, 'prefix' => what came before the storage path].
     * Only files on this site's public disk; links to other sites, data URLs and anything odd are left alone.
     */
    private function resolve(string $value): ?array
    {
        $value = trim($value);
        if ($value === '' || str_starts_with($value, 'data:') || str_contains($value, '..') || str_contains($value, '?')) {
            return null;
        }
        $ext = strtolower(pathinfo($value, PATHINFO_EXTENSION));
        if (!in_array($ext, self::CONVERTIBLE, true)) {
            return null;
        }

        $prefix = '';
        $rel = $value;
        if (preg_match('#^https?://#i', $value)) {
            $host = parse_url($value, PHP_URL_HOST);
            $own = parse_url((string) config('app.url'), PHP_URL_HOST);
            if (!$host || !$own || strcasecmp(preg_replace('/^www\./i', '', $host), preg_replace('/^www\./i', '', $own)) !== 0) {
                return null;
            }
            $path = (string) parse_url($value, PHP_URL_PATH);
            if (!preg_match('#^/storage/(.+)$#', $path, $m)) {
                return null;
            }
            $prefix = substr($value, 0, strlen($value) - strlen($m[1]));
            $rel = $m[1];
        } elseif (preg_match('#^(/?storage/)(.+)$#', $value, $m)) {
            [$prefix, $rel] = [$m[1], $m[2]];
        } elseif (str_starts_with($value, '/')) {
            return null;                                      // a file under public/ (site artwork), not an upload
        }

        $rel = ltrim($rel, '/');
        if (Storage::disk('public')->exists($rel)) {
            return ['file' => Storage::disk('public')->path($rel), 'prefix' => $prefix];
        }
        $mirror = public_path('storage/' . $rel);
        if (is_file($mirror)) {
            return ['file' => $mirror, 'prefix' => $prefix];
        }

        return null;
    }

    private function rollback(string $batch): int
    {
        $rows = DB::table('image_optimizations')->where('status', 'done')
            ->when($batch !== 'all', fn ($q) => $q->where('batch', $batch))
            ->orderByDesc('id')->get();
        if ($rows->isEmpty()) {
            $this->warn('Nothing to undo for "' . $batch . '".');
            return self::SUCCESS;
        }

        $restored = $kept = 0;
        foreach ($rows as $r) {
            // Only where the row still shows our file; a newer upload by an admin is never overwritten.
            $n = Schema::hasTable($r->table_name)
                ? DB::table($r->table_name)->where('id', $r->row_id)->where($r->column_name, $r->new_path)->update([$r->column_name => $r->old_path])
                : 0;
            $n ? $restored++ : $kept++;
            DB::table('image_optimizations')->where('id', $r->id)->update([
                'status' => 'rolled_back',
                'note' => $n ? null : 'changed since; left as it is',
                'updated_at' => now(),
            ]);
        }
        $this->info("Restored {$restored} image(s)" . ($kept ? ", {$kept} changed since and left alone" : '') . '.');

        return self::SUCCESS;
    }

    private function log(string $batch, string $table, string $column, int $id, string $old, ?string $new, int $oldBytes, int $newBytes, string $status, ?string $note): void
    {
        DB::table('image_optimizations')->insert([
            'batch' => $batch, 'table_name' => $table, 'column_name' => $column, 'row_id' => $id,
            'old_path' => $old, 'new_path' => $new, 'old_bytes' => min($oldBytes, 4294967295), 'new_bytes' => min($newBytes, 4294967295),
            'status' => $status, 'note' => $note, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function kb(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : round($bytes / 1024) . ' KB';
    }
}
