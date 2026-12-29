<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\SavedCart;
use App\Services\EmailService;
use Illuminate\Console\Command;

/** One e-mail to a signed-in buyer who left things in the cart for a day; never a second one for the same cart. */
class RemindCarts extends Command
{
    protected $signature = 'carts:remind {--limit=40}';

    protected $description = 'E-mail buyers about the cart they left';

    public function handle(): int
    {
        $sent = 0;
        $rows = SavedCart::with('user')->whereNull('reminded_at')->whereBetween('updated_at', [now()->subDays(10), now()->subDay()])->limit((int) $this->option('limit'))->get();
        foreach ($rows as $cart) {
            SavedCart::whereKey($cart->id)->toBase()->update(['reminded_at' => now()]);     // first, so a crash never mails twice
            $user = $cart->user;
            $titles = array_filter(array_map(fn ($i) => (string) ($i['title'] ?? ''), (array) $cart->items));
            if (! $user || ! $user->is_active || ! $titles || ! filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $list = '• ' . implode("\n• ", array_slice($titles, 0, 6));
            $sent += (int) rescue(fn () => (bool) (EmailService::sendSingle($user->email, 'আপনার কার্টে কিছু রয়ে গেছে', "কার্টে রেখেছিলেন:\n{$list}\n\nচাইলে এখনই অর্ডার শেষ করতে পারেন।", 'কার্ট খুলুন', url('/cart'), $user->name)['success'] ?? false), false);
        }
        $this->info("sent {$sent}");

        return self::SUCCESS;
    }
}
