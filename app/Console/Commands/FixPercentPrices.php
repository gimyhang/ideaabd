<?php

namespace App\Console\Commands;

use App\Support\BookPricing;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Books whose offer price is really the commission % typed in the price box (Tk 25 for a Tk 600 book).
 * Lists them by default; --apply turns the number into what it meant (25 % off → Tk 450).
 * Every change is written to storage/app/percent-price-fixes/<time>.json; --undo=<file> puts it back.
 */
class FixPercentPrices extends Command
{
    protected $signature = 'books:fix-percent-prices
        {--apply : Change the prices (without it only the list is shown)}
        {--undo= : Put back the prices from a log file name}';

    protected $description = 'Find (and fix) book offer prices that are really a commission percentage';

    private const PAIRS = ['price' => 'discount_price', 'hardcover_price' => 'hardcover_discount_price'];

    public function handle(): int
    {
        if ($this->option('undo')) {
            return $this->undo((string) $this->option('undo'));
        }

        $rows = [];
        DB::table('books')->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereBetween('discount_price', [0.01, 100])->orWhereBetween('hardcover_discount_price', [0.01, 100]))
            ->orderBy('id')
            ->each(function ($b) use (&$rows) {
                $set = [];
                foreach (self::PAIRS as $mrpCol => $offerCol) {
                    if (BookPricing::looksLikePercent($b->{$mrpCol}, $b->{$offerCol})) {
                        $set[$offerCol] = BookPricing::asPercentOf($b->{$mrpCol}, $b->{$offerCol});
                    }
                }
                if ($set) {
                    $rows[] = ['id' => $b->id, 'title' => $b->title, 'before' => array_intersect_key((array) $b, $set + array_flip(array_keys(self::PAIRS))), 'after' => $set];
                }
            });

        if (!$rows) {
            $this->info('No book has a commission % in its price box.');
            return self::SUCCESS;
        }

        $table = [];
        foreach ($rows as $r) {
            foreach ($r['after'] as $col => $new) {
                $mrpCol = array_search($col, self::PAIRS, true);
                $table[] = [$r['id'], mb_strimwidth((string) $r['title'], 0, 40, '…') . ($col === 'hardcover_discount_price' ? ' [HC]' : ''),
                    (float) $r['before'][$mrpCol], (float) $r['before'][$col], $new];
            }
        }
        $this->table(['ID', 'Book', 'MRP', 'Saved price (a %?)', 'Will be'], $table);

        if (!$this->option('apply')) {
            $this->warn(count($rows) . ' book(s). Nothing changed. Check the list, then run again with --apply.');
            return self::SUCCESS;
        }

        $dir = storage_path('app/percent-price-fixes');
        File::ensureDirectoryExists($dir);
        $file = now()->format('Y-m-d_His') . '.json';
        File::put($dir . '/' . $file, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        foreach ($rows as $r) {
            DB::table('books')->where('id', $r['id'])->update($r['after'] + ['updated_at' => now()]);
        }
        $this->info(count($rows) . " book(s) fixed. Undo: php artisan books:fix-percent-prices --undo={$file}");

        return self::SUCCESS;
    }

    private function undo(string $file): int
    {
        $path = storage_path('app/percent-price-fixes/' . basename($file));
        if (!is_file($path)) {
            $this->error('No such log: ' . $path);
            return self::FAILURE;
        }
        $rows = json_decode((string) file_get_contents($path), true) ?: [];
        $n = 0;
        foreach ($rows as $r) {
            $back = array_intersect_key($r['before'], $r['after']);
            // only where the price is still the one this command set
            $q = DB::table('books')->where('id', $r['id']);
            foreach ($r['after'] as $col => $v) {
                $q->where($col, $v);
            }
            $n += $q->update($back + ['updated_at' => now()]);
        }
        $this->info("{$n} book(s) put back.");

        return self::SUCCESS;
    }
}
