<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('seller_pay_plans')) {
            Schema::create('seller_pay_plans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->char('effective_month', 7);   // Y-m: the plan applies from this month until a newer one
                $table->string('pay_type', 20);
                $table->decimal('monthly_salary', 12, 2)->default(0);
                $table->decimal('commission_percent', 5, 2)->default(0);
                $table->string('commission_base', 20)->default('collected');
                $table->decimal('monthly_target', 14, 2)->default(0);
                $table->string('target_rule', 20)->default('bonus');
                $table->decimal('target_bonus', 12, 2)->default(0);
                $table->string('note', 500)->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'effective_month']);
            });
        }

        // Money actually paid. Kept even if the account is removed; a wrong entry is voided, never deleted.
        if (!Schema::hasTable('seller_payouts')) {
            Schema::create('seller_payouts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('seller_name');
                $table->char('month', 7);
                $table->decimal('amount', 12, 2);
                $table->decimal('earned', 12, 2);     // what the month came to when this was paid
                $table->string('method', 20);
                $table->string('reference', 100)->nullable();
                $table->string('note', 500)->nullable();
                $table->date('paid_on');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('voided_at')->nullable();
                $table->unsignedBigInteger('voided_by')->nullable();
                $table->string('void_reason', 255)->nullable();
                $table->timestamps();
                $table->index(['user_id', 'month']);
            });
        }

        // What the administrator has checked on a bill. Commission is counted on these figures only.
        if (!Schema::hasColumn('bills', 'verified_at')) {
            Schema::table('bills', function (Blueprint $table) {
                $table->timestamp('verified_at')->nullable();
                $table->unsignedBigInteger('verified_by')->nullable();
                $table->decimal('verified_total', 14, 2)->nullable();
                $table->decimal('verified_paid', 14, 2)->nullable();
            });
        }

        // Seller applicants who signed up through the old form could not sign in until approved. They now sign in as
        // customers and can finish their profile; the seller portal still opens only on approval. Never-reviewed
        // applications only: anything an admin approved or rejected is left as it is.
        DB::table('users')
            ->where('role', 'seller')->where('reg_type', 'seller')->where('reg_status', 'pending')
            ->whereNull('approved_at')->whereNull('rejection_reason')
            ->update(['role' => 'customer', 'is_active' => true]);
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_payouts');
        Schema::dropIfExists('seller_pay_plans');
        if (Schema::hasColumn('bills', 'verified_at')) {
            Schema::table('bills', fn (Blueprint $table) => $table->dropColumn(['verified_at', 'verified_by', 'verified_total', 'verified_paid']));
        }
    }
};
