<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Consignment: books left with a shop that pays only for what it sells.
     * Sending takes the copies out of our stock; a sale report bills the shop (an invoice, so the due
     * shows in the customer ledger); a return puts the copies back.
     */
    public function up(): void
    {
        if (! Schema::hasTable('consignments')) {
            Schema::create('consignments', function (Blueprint $table) {
                $table->id();
                $table->string('consignment_no', 40)->unique();
                $table->string('party_name');
                $table->string('party_phone', 40)->nullable();
                $table->string('party_address')->nullable();
                $table->date('sent_date');
                $table->decimal('commission_percent', 5, 2)->default(0);
                $table->string('status', 20)->default('open'); // open | closed
                $table->text('note')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['status', 'sent_date']);
                $table->index('party_phone');
            });
        }

        if (! Schema::hasTable('consignment_items')) {
            Schema::create('consignment_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('consignment_id')->constrained('consignments')->cascadeOnDelete();
                $table->unsignedBigInteger('book_id')->nullable()->index();
                $table->string('title');
                $table->decimal('unit_price', 10, 2)->default(0);   // list price per copy
                $table->unsignedInteger('qty_sent')->default(0);
                $table->unsignedInteger('qty_sold')->default(0);
                $table->unsignedInteger('qty_returned')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('consignment_events')) {
            Schema::create('consignment_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('consignment_id')->constrained('consignments')->cascadeOnDelete();
                $table->string('type', 20);                 // sent | sold | returned
                $table->date('event_date');
                $table->json('lines');                      // [{item_id, title, qty, price}]
                $table->decimal('amount', 12, 2)->default(0);
                $table->unsignedBigInteger('invoice_id')->nullable();
                $table->string('note', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('consignment_events');
        Schema::dropIfExists('consignment_items');
        Schema::dropIfExists('consignments');
    }
};
