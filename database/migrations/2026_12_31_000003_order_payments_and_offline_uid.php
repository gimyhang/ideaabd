<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * order_payments: one line for every time money came in (or went back) on an online order, so a second
 * instalment no longer hides the first one. Written by App\Support\OrderPayment, read by the accounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('order_payments')) {
            Schema::create('order_payments', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('order_id')->index();
                $t->decimal('amount', 12, 2);                 // less than zero: money given back
                $t->string('method', 50)->nullable();
                $t->string('transaction_id', 100)->nullable();
                $t->string('phone', 30)->nullable();
                $t->date('paid_on')->index();
                $t->string('note', 255)->nullable();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_payments');
    }
};
