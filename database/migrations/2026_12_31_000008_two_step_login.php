<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A second step at login: the key shared with the phone app and the spare codes (both encrypted by the model). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['two_step_secret' => 'text', 'two_step_codes' => 'text', 'two_step_at' => 'timestamp'] as $column => $type) {
            if (! Schema::hasColumn('users', $column)) {
                Schema::table('users', fn (Blueprint $t) => $t->{$type}($column)->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (['two_step_secret', 'two_step_codes', 'two_step_at'] as $column) {
            if (Schema::hasColumn('users', $column)) {
                Schema::table('users', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};
