<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // earlier texts of a letter, with the signatures that were given to them
        if (!Schema::hasTable('appointment_letter_versions')) {
            Schema::create('appointment_letter_versions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('appointment_letter_id')->constrained('appointment_letters')->cascadeOnDelete();
                $table->unsignedInteger('revision');
                $table->json('data');
                $table->mediumText('signature')->nullable();
                $table->mediumText('issuer_signature')->nullable();
                $table->timestamp('issued_at')->nullable();
                $table->timestamp('consented_at')->nullable();
                $table->string('consent_ip', 45)->nullable();
                $table->string('consent_agent')->nullable();
                $table->string('verify_token', 64)->nullable()->index();
                $table->unsignedBigInteger('replaced_by')->nullable();      // who changed the letter
                $table->timestamps();
            });
        }
        // "revision" is added last: the site treats the update as done once it exists
        if (!Schema::hasColumn('appointment_letters', 'revision')) {
            Schema::table('appointment_letters', function (Blueprint $table) {
                $table->mediumText('issuer_signature')->nullable();         // the authority's signature, PNG data URI
                $table->timestamp('issued_at')->nullable();
                $table->unsignedBigInteger('issued_by')->nullable();
                $table->timestamp('viewed_at')->nullable();                 // first time the candidate opened this text
                $table->string('consent_agent')->nullable();
                $table->string('request_note', 1000)->nullable();           // the candidate asks for a correction
                $table->timestamp('request_at')->nullable();
                $table->unsignedInteger('revision')->default(1);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_letter_versions');
        if (Schema::hasColumn('appointment_letters', 'revision')) {
            Schema::table('appointment_letters', fn (Blueprint $table) => $table->dropColumn(
                ['issuer_signature', 'issued_at', 'issued_by', 'viewed_at', 'consent_agent', 'request_note', 'request_at', 'revision']));
        }
    }
};
