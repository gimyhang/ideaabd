<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per already-uploaded image that images:optimize-existing looked at.
 * Keeps the old path so the change can be undone, and so the image cleanup still sees the
 * original file as "in use" (cached pages may point at it for a while).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('image_optimizations')) {
            return;
        }
        Schema::create('image_optimizations', function (Blueprint $table) {
            $table->id();
            $table->string('batch', 32)->index();
            $table->string('table_name', 64);
            $table->string('column_name', 64);
            $table->unsignedBigInteger('row_id');
            $table->text('old_path');
            $table->text('new_path')->nullable();
            $table->unsignedInteger('old_bytes')->default(0);
            $table->unsignedInteger('new_bytes')->default(0);
            $table->string('status', 16);            // done | skipped | rolled_back
            $table->string('note', 191)->nullable();
            $table->timestamps();
            $table->index(['table_name', 'column_name', 'row_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('image_optimizations');
    }
};
