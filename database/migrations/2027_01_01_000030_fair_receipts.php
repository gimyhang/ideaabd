<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Books another publisher or a person hands over at a fair stall for us to sell as distributor: what came, at which price and
 * commission, and what went back. The sold copies become an ordinary supplier bill (publisher_purchases.fair_receipt_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('publisher_purchases', 'fair_receipt_id')) {
            Schema::table('publisher_purchases', fn (Blueprint $table) => $table->unsignedBigInteger('fair_receipt_id')->nullable()->index());
        }
        if (!Schema::hasTable('fair_receipt_items')) {
            Schema::create('fair_receipt_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('fair_receipt_id')->index();
                $table->unsignedBigInteger('book_id')->index();
                $table->string('title');
                $table->decimal('price', 10, 2);
                $table->decimal('net', 10, 2);   // what the giver gets for a sold copy
                $table->unsignedInteger('quantity');
                $table->unsignedInteger('returned')->default(0);
                $table->timestamps();
                $table->unique(['fair_receipt_id', 'book_id']);
            });
        }
        // last: the pages open once it is there
        if (!Schema::hasTable('fair_receipts')) {
            Schema::create('fair_receipts', function (Blueprint $table) {
                $table->id();
                $table->string('receipt_no', 40)->unique();
                $table->unsignedBigInteger('location_id')->index();
                $table->unsignedBigInteger('publisher_id')->nullable()->index();
                $table->string('giver_name', 150);
                $table->string('giver_phone', 30)->nullable();
                $table->decimal('commission', 5, 2)->default(0);
                $table->date('received_on');
                $table->string('note')->nullable();
                $table->string('submit_key', 64)->unique();   // a form sent twice is written once
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
        \App\Support\SchemaCache::flush();
    }

    public function down(): void
    {
        Schema::dropIfExists('fair_receipts');
        Schema::dropIfExists('fair_receipt_items');
        if (Schema::hasColumn('publisher_purchases', 'fair_receipt_id')) {
            Schema::table('publisher_purchases', function (Blueprint $table) {
                $table->dropIndex(['fair_receipt_id']);
                $table->dropColumn('fair_receipt_id');
            });
        }
        \App\Support\SchemaCache::flush();
    }
};
