<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A bill or challan with books can take them out of stock. stock_moves remembers what it took
     * ({book_id: copies}) so an edit moves only the difference and a delete puts them back.
     * Older documents stay untracked: nothing changes for them.
     */
    public function up(): void
    {
        if (! Schema::hasTable('idea_invoices')) {
            return;
        }
        Schema::table('idea_invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('idea_invoices', 'stock_tracked')) {
                $table->boolean('stock_tracked')->default(false);
            }
            if (! Schema::hasColumn('idea_invoices', 'stock_moves')) {
                $table->json('stock_moves')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('idea_invoices')) {
            return;
        }
        Schema::table('idea_invoices', function (Blueprint $table) {
            foreach (['stock_tracked', 'stock_moves'] as $col) {
                if (Schema::hasColumn('idea_invoices', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
