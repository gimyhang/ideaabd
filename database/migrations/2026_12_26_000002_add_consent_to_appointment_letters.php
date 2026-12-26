<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('appointment_letters', 'consented_at')) {
            Schema::table('appointment_letters', function (Blueprint $table) {
                $table->timestamp('consented_at')->nullable();
                $table->string('consent_ip', 45)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('appointment_letters', 'consented_at')) {
            Schema::table('appointment_letters', fn (Blueprint $table) => $table->dropColumn(['consented_at', 'consent_ip']));
        }
    }
};
