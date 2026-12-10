<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How much of an online order has been received (bKash / Nagad / cash). With it the order list shows the
 * amount still due, and a part payment is a real number instead of only the word "partial".
 * Orders already marked paid start as fully received.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('orders') || Schema::hasColumn('orders', 'paid_amount')) {
            return;
        }
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('paid_amount', 12, 2)->default(0)->after('payment_status');
        });
        DB::table('orders')->where('payment_status', 'paid')->update(['paid_amount' => DB::raw('total_amount')]);
    }

    public function down(): void
    {
        if (Schema::hasTable('orders') && Schema::hasColumn('orders', 'paid_amount')) {
            Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('paid_amount'));
        }
    }
};
