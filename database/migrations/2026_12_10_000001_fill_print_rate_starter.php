<?php

use App\Models\PrintRate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The rate sheet held only nine paper rates, under names the calculator never looked up
     * ("80 White" vs "80 Offset White"), so every line came out at ৳0. Rename those and add
     * starter rates for every group. Rates already set are left as they are.
     */
    public function up(): void
    {
        if (Schema::hasTable('print_rates')) {
            PrintRate::addMissingStarter();
        }
    }

    public function down(): void
    {
        // rates may have been edited since: nothing to undo safely
    }
};
