<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an online order has already moved (App\Support\OrderEffects): copies out of stock, copies counted as
 * sold, loyalty points and affiliate commission. Kept on the order so a change moves only the difference,
 * and a cancelled or refunded order gives back exactly what it took.
 *
 * Orders placed before this keep stock_taken empty: they never took any stock, so they never return any.
 */
return new class extends Migration
{
    public function up(): void
    {
        $add = function (string $column, Closure $define) {
            if (! Schema::hasColumn('orders', $column)) {
                Schema::table('orders', $define);
            }
        };
        $add('customer_email', fn (Blueprint $t) => $t->string('customer_email')->nullable());
        $add('stock_taken', fn (Blueprint $t) => $t->json('stock_taken')->nullable());
        $add('sold_counted', fn (Blueprint $t) => $t->json('sold_counted')->nullable());
        $add('points_given', fn (Blueprint $t) => $t->integer('points_given')->default(0));
        $add('commission_given', fn (Blueprint $t) => $t->decimal('commission_given', 12, 2)->default(0));
        $add('cancel_reason', fn (Blueprint $t) => $t->string('cancel_reason', 300)->nullable());
        $add('coupon_code', fn (Blueprint $t) => $t->string('coupon_code', 50)->nullable()->index());
        $add('deleted_at', fn (Blueprint $t) => $t->softDeletes());

        // Until now points and commission were credited the moment an order was placed, paid or not.
        DB::table('orders')->whereNotNull('user_id')->where('points_given', 0)->update(['points_given' => DB::raw('points_earned')]);
        DB::table('orders')->whereNotNull('affiliate_id')->where('commission_given', 0)->update(['commission_given' => DB::raw('commission_amount')]);
        // … and every copy of a paid order was counted on its first book.
        DB::table('orders')->where('payment_status', 'paid')->whereNotNull('book_id')->whereNull('sold_counted')
            ->orderBy('id')->select(['id', 'book_id', 'quantity'])->chunkById(300, function ($rows) {
                foreach ($rows as $r) {
                    DB::table('orders')->where('id', $r->id)->update(['sold_counted' => json_encode((object) [$r->book_id => max(1, (int) $r->quantity)])]);
                }
            });

        // The admin page read the partners' own balance while the checkout credited users.affiliate_balance:
        // the money already earned is moved to where it can be seen and paid.
        if (Schema::hasTable('affiliates') && Schema::hasColumn('users', 'affiliate_balance')) {
            foreach (DB::table('users')->where('affiliate_balance', '>', 0)->get(['id', 'affiliate_balance']) as $u) {
                $row = DB::table('affiliates')->where('user_id', $u->id)->first();
                if ($row) {
                    $gap = round((float) $u->affiliate_balance - (float) $row->balance, 2);
                    if ($gap > 0) {
                        DB::table('affiliates')->where('id', $row->id)->update([
                            'balance' => (float) $row->balance + $gap, 'total_earned' => (float) $row->total_earned + $gap, 'updated_at' => now(),
                        ]);
                    }
                } else {
                    DB::table('affiliates')->insert([
                        'user_id' => $u->id, 'affiliate_code' => 'IDEA' . $u->id, 'commission_rate' => 5, 'balance' => $u->affiliate_balance,
                        'total_earned' => $u->affiliate_balance, 'total_paid' => 0, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        $have = array_values(array_filter(
            ['customer_email', 'stock_taken', 'sold_counted', 'points_given', 'commission_given', 'cancel_reason', 'deleted_at'],
            fn ($c) => Schema::hasColumn('orders', $c)
        ));
        if ($have) {
            Schema::table('orders', fn (Blueprint $t) => $t->dropColumn($have));
        }
        if (Schema::hasColumn('orders', 'coupon_code')) {
            Schema::table('orders', function (Blueprint $t) {
                $t->dropIndex(['coupon_code']);
                $t->dropColumn('coupon_code');
            });
        }
    }
};
