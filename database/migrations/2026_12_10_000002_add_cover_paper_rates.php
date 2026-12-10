<?php

use App\Models\PrintRate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Glossy art paper covers (130 / 150 / 170 GSM, per ream) and soft-touch lamination per sheet. Only adds what is missing. */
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
