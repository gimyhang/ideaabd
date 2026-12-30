<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts said two things at once ("buyer" here, "customer" there; a role not yet approved). One spelling for each, and
 * a column for portals an account keeps beside its main one. Nobody gains or loses access: approval and on/off stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'extra_roles')) {
            Schema::table('users', fn (Blueprint $t) => $t->string('extra_roles', 60)->nullable()->after('reg_type'));
        }
        \Illuminate\Support\Facades\Cache::forget('schema_col_users.extra_roles');

        DB::table('users')->where('role', 'buyer')->update(['role' => 'customer']);
        DB::table('users')->where('reg_type', 'customer')->update(['reg_type' => 'buyer']);
        // still waiting: a customer who asked for the portal, as the sign-up page itself records it
        DB::table('users')->where('reg_status', 'pending')->whereIn('role', ['seller', 'publisher', 'author'])->whereColumn('reg_type', 'role')->update(['role' => 'customer']);
        DB::table('users')->where('reg_status', '<>', 'approved')->whereNotNull('approved_at')->update(['approved_at' => null, 'approved_by' => null]);

        // the role window gave sellers a staff role number too, which made them count as staff
        if (Schema::hasTable('admin_roles')) {
            foreach (DB::table('admin_roles')->whereIn('slug', ['seller', 'publisher', 'author'])->pluck('id', 'slug') as $slug => $id) {
                DB::table('users')->where('role', $slug)->where('custom_role_id', $id)->update(['custom_role_id' => null]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'extra_roles')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('extra_roles'));
        }
    }
};
