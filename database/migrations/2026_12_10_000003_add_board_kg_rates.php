<?php

use App\Models\PrintRate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Per-kg rates for cover board / card (the calculator weighs each sheet by size and GSM). Only adds what is missing. */
    public function up(): void
    {
        if (Schema::hasTable('print_rates')) {
            PrintRate::addMissingStarter();
        }
    }

    public function down(): void
    {
    }
};
