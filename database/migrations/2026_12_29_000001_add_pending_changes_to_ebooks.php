<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The site also adds these by itself (App\Support\EbookShop::ensureSchema). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ebooks', function (Blueprint $t) {
            if (!Schema::hasColumn('ebooks', 'pending_changes')) $t->longText('pending_changes')->nullable();
            if (!Schema::hasColumn('ebooks', 'terms_agreed_at')) $t->timestamp('terms_agreed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ebooks', fn (Blueprint $t) => $t->dropColumn(['pending_changes', 'terms_agreed_at']));
    }
};
