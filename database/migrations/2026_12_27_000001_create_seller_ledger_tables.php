<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // no foreign keys: money records stay even if an account is removed
        if (!Schema::hasTable('seller_entries')) {
            Schema::create('seller_entries', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('kind', 20);                 // expense | handover | advance | deduction
                $table->string('category', 40)->nullable();
                $table->char('month', 7)->index();
                $table->date('entry_date');
                $table->decimal('amount', 12, 2);
                $table->string('source', 10)->nullable();   // expense paid from: sales | own
                $table->string('method', 20)->nullable();
                $table->string('note', 500)->nullable();
                $table->string('receipt_path')->nullable();
                $table->string('status', 10)->default('pending')->index();
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->string('review_note', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('seller_stock_entries')) {
            Schema::create('seller_stock_entries', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('book_id')->index();
                $table->string('title');
                $table->string('type', 10);                 // issue | return | lost
                $table->unsignedInteger('quantity');
                $table->date('entry_date');
                $table->string('note', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('voided_at')->nullable();
                $table->unsignedBigInteger('voided_by')->nullable();
                $table->string('void_reason', 255)->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('seller_attendances')) {
            Schema::create('seller_attendances', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->date('date');
                $table->string('status', 10);               // present | late | absent
                $table->string('note', 255)->nullable();
                $table->unsignedBigInteger('marked_by')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'date']);
            });
        }
        if (!Schema::hasTable('seller_month_closes')) {
            Schema::create('seller_month_closes', function (Blueprint $table) {
                $table->id();
                $table->char('month', 7)->unique();
                $table->json('snapshot');
                $table->unsignedBigInteger('closed_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_month_closes');
        Schema::dropIfExists('seller_attendances');
        Schema::dropIfExists('seller_stock_entries');
        Schema::dropIfExists('seller_entries');
    }
};
