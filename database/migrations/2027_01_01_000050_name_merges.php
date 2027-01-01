<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Publishers and categories written twice under one name become one; what was moved is kept, so it can be undone. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('name_merges')) {
            Schema::create('name_merges', function (Blueprint $table) {
                $table->id();
                $table->string('kind', 12);          // publisher, category
                $table->unsignedBigInteger('from_id');
                $table->string('from_name');
                $table->string('from_slug')->index();
                $table->unsignedBigInteger('to_id');
                $table->longText('moved');           // {"table.column": [ids]}
                $table->json('filled')->nullable();  // what the kept entry took over, with what it had
                $table->unsignedBigInteger('merged_by')->nullable();
                $table->timestamp('undone_at')->nullable();
                $table->timestamps();
            });
        }
        \App\Support\SchemaCache::flush();
        rescue(fn () => \App\Support\SameNames::mergeAll());
    }

    public function down(): void
    {
        Schema::dropIfExists('name_merges');
        \App\Support\SchemaCache::flush();
    }
};
