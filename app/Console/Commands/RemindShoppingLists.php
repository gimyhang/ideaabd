<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\User;
use App\Services\EmailService;
use App\Support\SchemaCache;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** "Time for the monthly shopping": one e-mail on the day a buyer asked for. It never places an order. */
class RemindShoppingLists extends Command
{
    protected $signature = 'lists:remind {--limit=60}';

    protected $description = 'E-mail buyers whose shopping list is due';

    public function handle(): int
    {
        if (! SchemaCache::has('shopping_lists')) {
            return self::SUCCESS;
        }
        $sent = 0;
        foreach (DB::table('shopping_lists')->whereNotNull('every_days')->where('next_on', '<=', now()->toDateString())->orderBy('id')->limit((int) $this->option('limit'))->get() as $list) {
            // the next day is set first, so a crash never mails twice
            DB::table('shopping_lists')->where('id', $list->id)->update(['next_on' => now()->addDays((int) $list->every_days)->toDateString()]);
            $user = User::find($list->user_id);
            $products = Product::whereIn('id', array_column(json_decode((string) $list->items, true) ?: [], 'id'))->get()->filter->isBuyable();
            if (! $user || ! $user->is_active || $products->isEmpty() || ! filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $titles = '• ' . $products->take(10)->pluck('title')->implode("\n• ");
            $sent += (int) rescue(fn () => (bool) (EmailService::sendSingle($user->email, "“{$list->name}” কেনার সময় হয়েছে", "আপনার তালিকায় আছে:\n{$titles}\n\nদাম এখনকার দরে হিসাব হবে। না লাগলে কিছু করতে হবে না, নিজে থেকে অর্ডার যায় না।", 'তালিকা খুলুন', route(Product::shopRoute((string) $products->first()->type), ['list' => $list->id]), $user->name)['success'] ?? false), false);
        }
        $this->info("sent {$sent}");

        return self::SUCCESS;
    }
}
