<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Automatic backups: runs only when the schedule saved in /admin/backup is due (needs the server cron: * * * * * php artisan schedule:run)
Illuminate\Support\Facades\Schedule::command('backup:run --scheduled')
    ->everyMinute()
    ->when(fn () => app(App\Services\Backup\BackupService::class)->isDue())
    ->withoutOverlapping(120);

// Shows on /admin/backup whether the server cron is running the scheduler at all
Illuminate\Support\Facades\Schedule::call(function () {
    Illuminate\Support\Facades\Cache::put('backup:scheduler_heartbeat', time(), 3600);
    // lets /admin/backup warn when the cron talks to a different database than the site
    Illuminate\Support\Facades\Cache::put('backup:scheduler_db', App\Services\Backup\BackupService::databaseFingerprint(), 3600);
})->everyMinute()->name('backup-scheduler-heartbeat');

// Keeps the admin dashboard's cached figures warm, so the first click on "Admin" never waits for dozens
// of queries (needs the same server cron as above).
Illuminate\Support\Facades\Schedule::command('dashboard:warm')
    ->everyThreeMinutes()
    ->withoutOverlapping(10)
    ->runInBackground();


// Bulk SMS campaigns left unfinished (browser closed, PHP stopped): continue them from the saved position.
Illuminate\Support\Facades\Schedule::call(fn () => App\Services\SmsCampaignRunner::runDue(45))
    ->everyMinute()
    ->name('sms-campaigns')
    ->withoutOverlapping(5);

// Older uploads → optimised WebP, a small batch each night while the site is quiet. Originals are kept
// (cached pages keep working) and every change can be undone: php artisan images:optimize-existing --rollback=all
Illuminate\Support\Facades\Schedule::command('images:optimize-existing --limit=60')
    ->dailyAt('03:40')
    ->withoutOverlapping(60)
    ->runInBackground();

// Privacy: visitor IPs older than 90 days are cut to their network, so old logs no longer identify anyone
Illuminate\Support\Facades\Schedule::command('privacy:anonymise-visitors')->dailyAt('03:30')->withoutOverlapping()->name('privacy-anonymise-visitors');

// Cloudflare: keep the list of its server addresses current (a failed download keeps the old list)
Illuminate\Support\Facades\Schedule::command('cloudflare:refresh-ips')->weeklyOn(1, '04:10')->withoutOverlapping()->name('cloudflare-refresh-ips');


// A cart left for a day gets one e-mail; people waiting for an item get one SMS when it is back (daytime only)
Illuminate\Support\Facades\Schedule::command('carts:remind')->hourly()->between('10:00', '21:00')->withoutOverlapping()->name('carts-remind');
Illuminate\Support\Facades\Schedule::command('stock:notify')->everyFifteenMinutes()->between('9:00', '21:00')->withoutOverlapping()->name('stock-notify');

// Sellers: last month's best, contests that ended, papers running out, reminders to customers, reports by e-mail
// a counter register nobody closed yesterday closes itself, and the administrator is told
Illuminate\Support\Facades\Schedule::call(fn () => App\Support\FairStall::closeStale())->hourlyAt(5)->name('pos-close-stale')->withoutOverlapping();

Illuminate\Support\Facades\Schedule::command('sellers:daily')->dailyAt('10:10')->withoutOverlapping()->name('sellers-daily');

// Monthly shopping lists: one e-mail on the day the buyer chose (App\Http\Controllers\ShoppingListController)
Illuminate\Support\Facades\Schedule::command('lists:remind')->dailyAt('10:30')->withoutOverlapping()->name('lists-remind');
