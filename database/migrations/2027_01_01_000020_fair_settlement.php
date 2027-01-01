<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Counter sales: who matched the bKash, Nagad or card money with the account, and when; commission waits for it.
 * Stalls: a target shared with another stall, and the day everybody was told it was reached.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'locations' => ['team_with' => 'unsignedBigInteger', 'team_told_on' => 'date'],
        'pos_sales' => ['online_ok_by' => 'unsignedBigInteger', 'online_ok_at' => 'timestamp'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $name => $columns) {
            foreach (Schema::hasTable($name) ? $columns : [] as $column => $type) {
                if (!Schema::hasColumn($name, $column)) {
                    Schema::table($name, fn (Blueprint $table) => $table->{$type}($column)->nullable());
                    if ($column === 'online_ok_at') {
                        // what was counted before stays counted
                        DB::table('pos_sales')->where('paid_online', '<>', 0)->update(['online_ok_at' => now()]);
                    }
                }
            }
        }
        \App\Support\SchemaCache::flush();
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $name => $columns) {
            foreach (array_keys($columns) as $column) {
                if (Schema::hasColumn($name, $column)) {
                    Schema::table($name, fn (Blueprint $table) => $table->dropColumn($column));
                }
            }
        }
        \App\Support\SchemaCache::flush();
    }
};
