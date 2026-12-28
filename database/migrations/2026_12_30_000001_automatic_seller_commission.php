<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every taka received, with its own date and method. Commission is counted on these lines, in the month they
        // are confirmed for. No foreign keys: money records stay even if a bill or an account is removed.
        if (!Schema::hasTable('seller_collections')) {
            Schema::create('seller_collections', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('seller_id');
                $table->unsignedBigInteger('bill_id')->nullable()->index();
                $table->unsignedBigInteger('order_id')->nullable()->index();
                $table->string('kind', 20)->default('payment');   // payment | order | sales_back | sale_drop
                $table->string('method', 20)->nullable();
                $table->decimal('amount', 14, 2);                 // below zero: money given back
                $table->date('paid_on');
                $table->string('note', 255)->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->unsignedBigInteger('confirmed_by')->nullable();   // empty: confirmed by the cash handed over
                $table->char('commission_month', 7)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['seller_id', 'paid_on']);
                $table->index(['seller_id', 'commission_month']);
            });
        }
        if (!Schema::hasTable('bill_logs')) {
            Schema::create('bill_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('bill_id')->index();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('action', 30);
                $table->string('detail', 1000)->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('bill_returns')) {
            Schema::create('bill_returns', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('bill_id')->index();
                $table->unsignedBigInteger('seller_id')->index();
                $table->json('items');
                $table->decimal('amount', 14, 2);             // taken off the bill
                $table->decimal('refund', 14, 2)->default(0); // given back to the customer
                $table->string('reason', 255);
                $table->date('returned_on');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('seller_requests')) {
            Schema::create('seller_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('type', 20);                   // payout | objection
                $table->char('month', 7);
                $table->decimal('amount', 12, 2)->nullable();
                $table->string('message', 1000)->nullable();
                $table->string('status', 10)->default('open')->index();   // open | done | rejected
                $table->string('reply', 500)->nullable();
                $table->unsignedBigInteger('handled_by')->nullable();
                $table->timestamp('handled_at')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('seller_notices')) {
            Schema::create('seller_notices', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('message', 500);
                $table->string('link', 255)->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'read_at']);
            });
        }

        $this->add('bills', 'stock_taken', fn (Blueprint $t) => $t->json('stock_taken')->nullable());   // {book: copies}; empty on older bills, whose stock is left alone
        $this->add('bills', 'special_discount_type', fn (Blueprint $t) => $t->string('special_discount_type', 10)->nullable());
        $this->add('bills', 'special_discount_value', fn (Blueprint $t) => $t->decimal('special_discount_value', 12, 2)->nullable());
        $this->add('bills', 'created_by', fn (Blueprint $t) => $t->unsignedBigInteger('created_by')->nullable());
        $this->add('bills', 'commission_month', fn (Blueprint $t) => $t->char('commission_month', 7)->nullable());
        $this->add('seller_pay_plans', 'rates', fn (Blueprint $t) => $t->json('rates')->nullable());
        $this->add('seller_pay_plans', 'start_date', fn (Blueprint $t) => $t->date('start_date')->nullable());
        if (Schema::hasTable('orders')) {
            $this->add('orders', 'seller_id', fn (Blueprint $t) => $t->unsignedBigInteger('seller_id')->nullable()->index());
        }

        $this->moveOldBills();
    }

    private function add(string $table, string $column, callable $define): void
    {
        if (!Schema::hasColumn($table, $column)) {
            Schema::table($table, $define);
        }
    }

    /** What older bills have received becomes one line each: checked money stays checked, the rest waits. Safe to run twice. */
    private function moveOldBills(): void
    {
        DB::table('bills')->whereNull('bill_date')->update(['bill_date' => DB::raw('DATE(created_at)')]);

        DB::table('bills')->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('type', 'invoice')->orWhereNull('type'))
            ->orderBy('id')->chunkById(500, function ($bills) {
                $have = DB::table('seller_collections')->whereIn('bill_id', $bills->pluck('id'))->pluck('bill_id')->flip();
                $rows = [];
                foreach ($bills as $bill) {
                    $day = substr((string) ($bill->bill_date ?: $bill->created_at ?: now()), 0, 10);
                    if ($bill->verified_at && !$bill->commission_month) {
                        DB::table('bills')->where('id', $bill->id)->update(['commission_month' => substr($day, 0, 7)]);
                    }
                    $paid = round((float) $bill->paid_amount, 2);
                    if ($paid <= 0 || isset($have[$bill->id])) {
                        continue;
                    }
                    $checked = $bill->verified_at ? min($paid, round((float) $bill->verified_paid, 2)) : 0.0;
                    $line = ['seller_id' => $bill->seller_id, 'bill_id' => $bill->id, 'kind' => 'payment', 'method' => $bill->payment_method ?: 'cash',
                        'paid_on' => $day, 'created_by' => $bill->seller_id, 'created_at' => now(), 'updated_at' => now()];
                    if ($checked > 0) {
                        $rows[] = $line + ['amount' => $checked, 'confirmed_at' => $bill->verified_at, 'confirmed_by' => $bill->verified_by, 'commission_month' => substr($day, 0, 7)];
                    }
                    if ($paid - $checked > 0.004) {
                        $rows[] = $line + ['amount' => round($paid - $checked, 2), 'confirmed_at' => null, 'confirmed_by' => null, 'commission_month' => null];
                    }
                }
                foreach (array_chunk($rows, 200) as $part) {
                    DB::table('seller_collections')->insert($part);
                }
            });
    }

    public function down(): void
    {
        foreach (['seller_notices', 'seller_requests', 'bill_returns', 'bill_logs', 'seller_collections'] as $table) {
            Schema::dropIfExists($table);
        }
        foreach (['bills' => ['stock_taken', 'special_discount_type', 'special_discount_value', 'created_by', 'commission_month'], 'seller_pay_plans' => ['rates', 'start_date']] as $table => $columns) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($columns));
        }
        if (Schema::hasColumn('orders', 'seller_id')) {
            Schema::table('orders', function (Blueprint $t) {
                $t->dropIndex(['seller_id']);
                $t->dropColumn('seller_id');
            });
        }
    }
};
