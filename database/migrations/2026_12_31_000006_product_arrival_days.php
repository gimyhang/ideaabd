<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A pre-order product can say "3 to 4 days after the order" instead of one fixed date. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('products')) {
            return;
        }
        foreach (['lead_min', 'lead_max'] as $column) {
            if (! Schema::hasColumn('products', $column)) {
                Schema::table('products', fn (Blueprint $t) => $t->unsignedTinyInteger($column)->nullable());
            }
        }
        // asked for by the shop: the fish comes 3 to 4 days after the order
        DB::table('products')->where('type', 'grocery')->where('slug', 'hlde-datina-mach')->whereNull('lead_min')->update(['lead_min' => 3, 'lead_max' => 4]);
    }

    public function down(): void
    {
        foreach (['lead_min', 'lead_max'] as $column) {
            if (Schema::hasColumn('products', $column)) {
                Schema::table('products', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};
