<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Orders that did not go through (App\Support\CheckoutLog), and what the seller payments need to be written once only. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('order_attempts')) {
            Schema::create('order_attempts', function (Blueprint $t) {
                $t->id();
                $t->string('phone', 30)->nullable()->index();
                $t->string('name', 255)->nullable();
                $t->string('address', 500)->nullable();
                $t->string('area', 20)->nullable();
                $t->string('method', 20)->nullable();
                $t->text('items')->nullable();              // [{title, qty}]
                $t->string('reason', 500);
                $t->unsignedSmallInteger('tries')->default(1);
                $t->unsignedBigInteger('user_id')->nullable();
                $t->unsignedBigInteger('order_id')->nullable();   // the order they managed to place afterwards
                $t->timestamp('handled_at')->nullable();
                $t->unsignedBigInteger('handled_by')->nullable();
                $t->timestamps();
                $t->index(['handled_at', 'updated_at']);
            });
        }
        $this->add('seller_payouts', 'client_uid', fn (Blueprint $t) => $t->string('client_uid', 40)->nullable()->unique());
        $this->add('seller_payouts', 'receipt_code', fn (Blueprint $t) => $t->string('receipt_code', 30)->nullable()->index());   // empty: receipts numbered PAY-… before
        $this->add('seller_requests', 'payout_id', fn (Blueprint $t) => $t->unsignedBigInteger('payout_id')->nullable());

        $this->paidWithoutAmount();
    }

    /** Old bills marked "paid" with ৳0 written as received: one page counted them, the other did not. Safe to run twice. */
    private function paidWithoutAmount(): void
    {
        if (! Schema::hasTable('bills') || ! Schema::hasTable('seller_collections')) {
            return;
        }
        DB::table('bills')->whereNull('deleted_at')->where(fn ($q) => $q->where('type', 'invoice')->orWhereNull('type'))
            ->where('payment_status', 'paid')->where('total', '>', 0)->where(fn ($q) => $q->whereNull('paid_amount')->orWhere('paid_amount', '<=', 0))
            ->orderBy('id')->chunkById(300, function ($bills) {
                foreach ($bills as $b) {
                    DB::transaction(function () use ($b) {
                        DB::table('bills')->where('id', $b->id)->update(['paid_amount' => $b->total, 'due_amount' => 0]);
                        if ($b->seller_id && ! DB::table('seller_collections')->where('bill_id', $b->id)->exists()) {
                            $day = substr((string) ($b->bill_date ?: $b->created_at ?: now()), 0, 10);
                            DB::table('seller_collections')->insert(['seller_id' => $b->seller_id, 'bill_id' => $b->id, 'kind' => 'payment', 'method' => $b->payment_method ?: 'cash',
                                'amount' => $b->total, 'paid_on' => $day, 'note' => 'পুরোনো পরিশোধিত বিল', 'created_at' => now(), 'updated_at' => now()]);
                        }
                    });
                }
            });
    }

    private function add(string $table, string $column, callable $define): void
    {
        if (Schema::hasTable($table) && ! Schema::hasColumn($table, $column)) {
            Schema::table($table, $define);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_attempts');
        foreach (['seller_payouts' => ['client_uid', 'receipt_code'], 'seller_requests' => ['payout_id']] as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    Schema::table($table, function (Blueprint $t) use ($column) {
                        if ($column === 'client_uid') {
                            $t->dropUnique(['client_uid']);
                        }
                        if ($column === 'receipt_code') {
                            $t->dropIndex(['receipt_code']);
                        }
                        $t->dropColumn($column);
                    });
                }
            }
        }
    }
};
