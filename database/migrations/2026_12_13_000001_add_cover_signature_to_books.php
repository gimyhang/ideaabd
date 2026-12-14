<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Cover fingerprint for "find a book from a photo of its cover" (see App\Support\CoverSignature). */
    public function up(): void
    {
        if (! Schema::hasTable('books')) {
            return;
        }
        Schema::table('books', function (Blueprint $table) {
            if (! Schema::hasColumn('books', 'cover_sig')) {
                $table->string('cover_sig', 400)->nullable();
            }
            if (! Schema::hasColumn('books', 'cover_sig_of')) {
                $table->string('cover_sig_of', 500)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('books')) {
            return;
        }
        Schema::table('books', function (Blueprint $table) {
            foreach (['cover_sig', 'cover_sig_of'] as $col) {
                if (Schema::hasColumn('books', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
