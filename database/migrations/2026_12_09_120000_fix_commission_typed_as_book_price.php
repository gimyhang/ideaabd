<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

/**
 * Books whose offer price is really the commission % that was typed in the price box (Tk 25 for a Tk 350 book):
 * the number becomes the discount it meant (25 % off → Tk 262.50). Same as running
 * "php artisan books:fix-percent-prices --apply"; the log in storage/app/percent-price-fixes/ can undo it
 * (php artisan books:fix-percent-prices --undo=<file>).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('books') || !Schema::hasColumn('books', 'hardcover_discount_price')) {
            return;
        }
        Artisan::call('books:fix-percent-prices', ['--apply' => true]);
    }

    public function down(): void
    {
        // undo with: php artisan books:fix-percent-prices --undo=<log file>
    }
};
