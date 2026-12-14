<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - price_tiers: wholesale / library / agent prices as a discount off the printed price
 * - books.reorder_level: copies at which a book counts as "running low" (empty = the shop default)
 * - pos_registers.location_id: the stock place a counter sells from (a book-fair stall, a showroom)
 * - idea_invoices.price_tier_id: which tier a bill was priced at
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('price_tiers')) {
            Schema::create('price_tiers', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->decimal('discount_percent', 5, 2)->default(0);
                $table->unsignedInteger('min_qty')->default(0);   // copies on one bill needed for this tier
                $table->string('note', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort')->default(0);
                $table->timestamps();
            });

            $now = now();
            DB::table('price_tiers')->insert([
                ['name' => 'লাইব্রেরি / প্রতিষ্ঠান', 'discount_percent' => 25, 'min_qty' => 0, 'note' => null, 'is_active' => true, 'sort' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['name' => 'পাইকারি (হোলসেল)', 'discount_percent' => 30, 'min_qty' => 20, 'note' => null, 'is_active' => true, 'sort' => 2, 'created_at' => $now, 'updated_at' => $now],
                ['name' => 'এজেন্ট / পরিবেশক', 'discount_percent' => 40, 'min_qty' => 100, 'note' => null, 'is_active' => true, 'sort' => 3, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }

        if (Schema::hasTable('books') && !Schema::hasColumn('books', 'reorder_level')) {
            Schema::table('books', function (Blueprint $table) {
                $table->unsignedInteger('reorder_level')->nullable();
            });
        }

        if (Schema::hasTable('pos_registers') && !Schema::hasColumn('pos_registers', 'location_id')) {
            Schema::table('pos_registers', function (Blueprint $table) {
                $table->unsignedBigInteger('location_id')->nullable()->index();
            });
        }

        if (Schema::hasTable('idea_invoices') && !Schema::hasColumn('idea_invoices', 'price_tier_id')) {
            Schema::table('idea_invoices', function (Blueprint $table) {
                $table->unsignedBigInteger('price_tier_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach ([['idea_invoices', 'price_tier_id'], ['pos_registers', 'location_id'], ['books', 'reorder_level']] as [$t, $c]) {
            if (Schema::hasTable($t) && Schema::hasColumn($t, $c)) {
                Schema::table($t, fn (Blueprint $table) => $table->dropColumn($c));
            }
        }
        Schema::dropIfExists('price_tiers');
    }
};
