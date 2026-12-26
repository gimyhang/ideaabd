<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('appointment_letters', 'released_at')) {
            Schema::table('appointment_letters', function (Blueprint $table) {
                $table->timestamp('released_at')->nullable();      // preliminary approval: the candidate may read it
                $table->mediumText('signature')->nullable();        // PNG data URI drawn by the candidate
                $table->string('verify_token', 64)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('appointment_letters', 'released_at')) {
            Schema::table('appointment_letters', function (Blueprint $table) {
                $table->dropUnique(['verify_token']);
                $table->dropColumn(['released_at', 'signature', 'verify_token']);
            });
        }
    }
};
