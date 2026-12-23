<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The dashboard's old "Complete" button saved orders as "completed", a status nothing else knows: such orders
 * vanished from every status filter on the orders page and had no label. That button meant "delivered and paid",
 * which is what they become here. Reversing is not possible (the real "delivered" orders cannot be told apart),
 * so down() does nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('orders')) {
            DB::table('orders')->where('status', 'completed')->update(['status' => 'delivered']);
        }
    }

    public function down(): void
    {
    }
};
