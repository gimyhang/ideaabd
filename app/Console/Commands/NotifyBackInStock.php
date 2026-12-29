<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\SmsService;
use App\Support\CartQuote;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Book\Models\Book;

/** One SMS to everyone who asked to be told when a book or product is back. */
class NotifyBackInStock extends Command
{
    protected $signature = 'stock:notify {--limit=60}';

    protected $description = 'Text the people waiting for an item that is in stock again';

    public function handle(): int
    {
        $sent = 0;
        foreach (DB::table('stock_requests')->whereNull('notified_at')->where('created_at', '>', now()->subDays(180))->orderBy('id')->limit(1000)->get()->groupBy(fn ($r) => $r->item_type . ':' . $r->item_id) as $rows) {
            $first = $rows->first();
            $item = $first->item_type === 'book' ? Book::find($first->item_id) : Product::find($first->item_id);
            if (! $item || ! $item->is_active || CartQuote::left($item) === 0) {
                continue;
            }
            $url = $item instanceof Book ? route('book.show', $item->slug ?: $item->id) : route('products.show', [$item->type, $item->slug ?: $item->id]);
            foreach ($rows as $r) {
                if ($sent >= (int) $this->option('limit')) {
                    break 2;
                }
                if (! $r->phone || ! DB::table('stock_requests')->where('id', $r->id)->whereNull('notified_at')->update(['notified_at' => now(), 'updated_at' => now()])) {
                    continue;
                }
                rescue(fn () => SmsService::send($r->phone, '“' . Str::limit((string) $item->title, 40) . '” আবার স্টকে এসেছে। ' . $url));
                $sent++;
            }
        }
        $this->info("sent {$sent}");

        return self::SUCCESS;
    }
}
