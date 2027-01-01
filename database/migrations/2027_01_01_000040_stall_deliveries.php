<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What was sent to a fair stall, and what the seller there counted and took over. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('stall_delivery_items')) {
            Schema::create('stall_delivery_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('stall_delivery_id');
                $table->unsignedBigInteger('book_id');
                $table->string('title');
                $table->unsignedInteger('sent');
                $table->unsignedInteger('got')->nullable();
                $table->unique(['stall_delivery_id', 'book_id']);
            });
        }
        // last: the pages use it once it is there
        if (!Schema::hasTable('stall_deliveries')) {
            Schema::create('stall_deliveries', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('location_id');
                $table->string('status', 12)->default('waiting');   // waiting, ok, differs, settled
                $table->string('note')->nullable();
                $table->unsignedBigInteger('sent_by')->nullable();
                $table->unsignedBigInteger('taken_by')->nullable();
                $table->timestamp('taken_at')->nullable();
                $table->unsignedBigInteger('settled_by')->nullable();
                $table->timestamps();
                $table->index(['location_id', 'status']);
            });
        }
        \App\Support\SchemaCache::flush();
    }

    public function down(): void
    {
        Schema::dropIfExists('stall_deliveries');
        Schema::dropIfExists('stall_delivery_items');
        \App\Support\SchemaCache::flush();
    }
};
