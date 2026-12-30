<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Supplier ledger: one payout that covers several bills is one voucher (batch_no), the same form cannot be saved
 * twice (submit_key), a receipt can be kept (attachment), and a removed payment leaves a record of who, when and why.
 * Paying and removing get their own permissions; everyone who could do both until now keeps both.
 */
return new class extends Migration
{
    private const NEW = [
        'purchases.pay'    => ['সরবরাহকারীকে টাকা দেওয়া', 'সরবরাহকারীর বিলের টাকা দেওয়া ও লেখা'],
        'purchases.delete' => ['ক্রয় বিল ও পরিশোধ মোছা', 'ক্রয় বিল বা সরবরাহকারীর পরিশোধ মুছে ফেলা'],
    ];

    public function up(): void
    {
        if (Schema::hasTable('publisher_payments')) {
            Schema::table('publisher_payments', function (Blueprint $t) {
                if (! Schema::hasColumn('publisher_payments', 'batch_no')) {
                    $t->string('batch_no', 50)->nullable()->index();
                }
                if (! Schema::hasColumn('publisher_payments', 'submit_key')) {
                    $t->string('submit_key', 64)->nullable()->unique();
                }
                if (! Schema::hasColumn('publisher_payments', 'attachment')) {
                    $t->string('attachment')->nullable();
                }
            });
        }

        if (! Schema::hasTable('supplier_payment_voids')) {
            Schema::create('supplier_payment_voids', function (Blueprint $t) {
                $t->id();
                $t->string('payment_no', 50)->index();
                $t->unsignedBigInteger('publisher_id')->nullable()->index();
                $t->string('vendor_name')->nullable()->index();
                $t->string('bills')->nullable();
                $t->date('payment_date')->nullable();
                $t->decimal('amount', 12, 2);
                $t->string('payment_method', 50)->nullable();
                $t->string('reason')->nullable();
                $t->json('data')->nullable();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('admin_permissions') || ! ($old = DB::table('admin_permissions')->where('key', 'purchases.manage')->first())) {
            return;
        }
        foreach (self::NEW as $key => [$name, $about]) {
            if (DB::table('admin_permissions')->where('key', $key)->exists()) {
                continue;
            }
            $id = DB::table('admin_permissions')->insertGetId(['key' => $key, 'name' => $name, 'module' => $old->module, 'description' => $about, 'created_at' => now(), 'updated_at' => now()]);
            foreach (['role_has_permissions', 'user_has_permissions'] as $table) {
                foreach (DB::table($table)->where('permission_id', $old->id)->get() as $row) {
                    $row = (array) $row;
                    unset($row['id']);
                    DB::table($table)->insert(['permission_id' => $id] + $row);
                }
            }
        }
    }

    public function down(): void
    {
        $ids = Schema::hasTable('admin_permissions') ? DB::table('admin_permissions')->whereIn('key', array_keys(self::NEW))->pluck('id') : collect();
        foreach (['role_has_permissions', 'user_has_permissions'] as $table) {
            if ($ids->isNotEmpty() && Schema::hasTable($table)) {
                DB::table($table)->whereIn('permission_id', $ids)->delete();
            }
        }
        if ($ids->isNotEmpty()) {
            DB::table('admin_permissions')->whereIn('id', $ids)->delete();
        }
        Schema::dropIfExists('supplier_payment_voids');
        Schema::table('publisher_payments', function (Blueprint $t) {
            $t->dropIndex(['batch_no']);
            $t->dropUnique(['submit_key']);
        });
        Schema::table('publisher_payments', fn (Blueprint $t) => $t->dropColumn(['batch_no', 'submit_key', 'attachment']));
    }
};
