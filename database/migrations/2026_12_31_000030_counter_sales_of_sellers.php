<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A sale at the counter can be a seller's; their commission line points back to it. */
return new class extends Migration
{
    // pos_sales last: the counter treats the update as done once it has the column
    private const COLUMNS = ['seller_collections' => 'pos_sale_id', 'pos_sales' => 'seller_id'];

    public function up(): void
    {
        foreach (self::COLUMNS as $name => $column) {
            if (Schema::hasTable($name) && !Schema::hasColumn($name, $column)) {
                Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger($column)->nullable()->index());
            }
        }
        \App\Support\SchemaCache::flush();
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $name => $column) {
            if (Schema::hasColumn($name, $column)) {
                Schema::table($name, function (Blueprint $table) use ($column) {
                    $table->dropIndex([$column]);
                    $table->dropColumn($column);
                });
            }
        }
        \App\Support\SchemaCache::flush();
    }
};
