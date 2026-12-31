<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['bills', 'idea_invoices', 'orders'];   // orders last: the site treats the update as done once it has the columns

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && !Schema::hasColumn($name, 'is_preorder')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->boolean('is_preorder')->nullable()->index();   // null: nobody has said yet
                    $table->date('expected_on')->nullable();                // promised to the customer
                    $table->date('delivered_on')->nullable();
                });
            }
        }
        // goods ordered before they arrive have carried their promised day on the line for some time: those are certain
        if (Schema::hasColumn('orders', 'items')) {
            DB::table('orders')->whereNull('is_preorder')->where('items', 'like', '%"arrives":"%')->update(['is_preorder' => true]);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasColumn($name, 'is_preorder')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->dropIndex(['is_preorder']);
                    $table->dropColumn(['is_preorder', 'expected_on', 'delivered_on']);
                });
            }
        }
    }
};
