<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // a salary can be for the whole term, and ends with it
        if (!Schema::hasColumn('seller_pay_plans', 'salary_mode')) {
            Schema::table('seller_pay_plans', function (Blueprint $table) {
                $table->date('end_date')->nullable();                       // last day the salary runs
                $table->decimal('daily_allowance', 10, 2)->default(0);      // for each day worked
                $table->string('letter_code', 20)->nullable();              // the signed letter these figures came from
                $table->string('salary_mode', 10)->default('monthly');      // monthly | term: the figure is for start_date to end_date together
            });
        }
        if (!Schema::hasColumn('appointment_letter_versions', 'reason')) {
            Schema::table('appointment_letter_versions', function (Blueprint $table) {
                $table->string('reason', 12)->default('changed');           // changed | season | withdrawn
                $table->json('changes')->nullable();                        // names of the fields the next text changed
                $table->date('extended_to')->nullable();
                $table->decimal('extended_pay', 10, 2)->nullable();
                $table->unsignedBigInteger('issued_by')->nullable();
            });
        }
        // "edited_at" is added last: the site treats the update as done once it exists
        if (!Schema::hasColumn('appointment_letters', 'edited_at')) {
            Schema::table('appointment_letters', function (Blueprint $table) {
                $table->date('extended_to')->nullable();                    // the fair was lengthened
                $table->decimal('extended_pay', 10, 2)->nullable();        // pay for the days added, all together
                $table->json('requests')->nullable();                       // the candidate's questions and the answers
                $table->string('kept_signatory', 150)->nullable();          // whose signature the shared row keeps
                $table->timestamp('edited_at')->nullable();                 // last change of the text by an administrator
            });
            DB::table('appointment_letters')->whereNotNull('user_id')->update(['edited_at' => DB::raw('updated_at')]);
            $this->nameKeptSignature();
        }
    }

    /** The kept signature had no name: it is that of the letter it was last put on. */
    private function nameKeptSignature(): void
    {
        $kept = DB::table('appointment_letters')->whereNull('user_id')->whereNotNull('issuer_signature')->first();
        if (!$kept) {
            return;
        }
        $data = DB::table('appointment_letters')->whereNotNull('user_id')->where('issuer_signature', $kept->issuer_signature)->orderByDesc('issued_at')->value('data')
            ?? DB::table('appointment_letter_versions')->where('issuer_signature', $kept->issuer_signature)->orderByDesc('issued_at')->value('data');
        $name = json_decode((string) $data, true)['signatory'] ?? null;
        if ($name) {
            DB::table('appointment_letters')->where('id', $kept->id)->update(['kept_signatory' => $name]);
        }
    }

    public function down(): void
    {
        Schema::table('appointment_letters', fn (Blueprint $table) => $table->dropColumn(['extended_to', 'extended_pay', 'requests', 'kept_signatory', 'edited_at']));
        Schema::table('appointment_letter_versions', fn (Blueprint $table) => $table->dropColumn(['reason', 'changes', 'extended_to', 'extended_pay', 'issued_by']));
        Schema::table('seller_pay_plans', fn (Blueprint $table) => $table->dropColumn(['end_date', 'daily_allowance', 'letter_code', 'salary_mode']));
    }
};
