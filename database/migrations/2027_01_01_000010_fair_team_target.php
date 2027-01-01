<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One sales target for everybody working at a book-fair stall, over all the days of the fair. Empty: each seller has only their own. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('locations') && !Schema::hasColumn('locations', 'team_target')) {
            Schema::table('locations', fn (Blueprint $table) => $table->decimal('team_target', 12, 2)->nullable());
        }
        \App\Support\SchemaCache::flush();
    }

    public function down(): void
    {
        if (Schema::hasColumn('locations', 'team_target')) {
            Schema::table('locations', fn (Blueprint $table) => $table->dropColumn('team_target'));
        }
        \App\Support\SchemaCache::flush();
    }
};
