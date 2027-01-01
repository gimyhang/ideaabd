<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Book-fair stalls: a stall is a stock place (locations), a posting says which seller stands there on which days.
 * A counter sale carries the device's own number (never written twice), may be a pre-order or an exchange.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pos_postings')) {
            Schema::create('pos_postings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('location_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->date('from_on');
                $table->date('to_on');
                $table->string('note', 150)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('pos_devices')) {
            Schema::create('pos_devices', function (Blueprint $table) {
                $table->id();
                $table->string('device', 40);
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('register_id')->nullable()->index();
                $table->unsignedInteger('unsent')->default(0);
                $table->decimal('amount', 12, 2)->default(0);
                $table->timestamp('oldest_at')->nullable();
                $table->timestamp('seen_at')->nullable();
                $table->unique(['device', 'user_id']);
            });
        }
        if (!Schema::hasTable('admin_notices')) {
            Schema::create('admin_notices', function (Blueprint $table) {
                $table->id();
                $table->string('type', 30);
                $table->string('message', 500);
                $table->string('link')->nullable();
                $table->string('mark', 120)->nullable()->unique();   // the same news is told once
                $table->timestamp('read_at')->nullable()->index();
                $table->timestamps();
            });
        }
        $this->add('locations', ['open_from' => fn ($t) => $t->date('open_from')->nullable(), 'open_to' => fn ($t) => $t->date('open_to')->nullable()]);
        $this->add('pos_registers', ['auto_closed' => fn ($t) => $t->boolean('auto_closed')->default(false)]);
        // client_uid last: the counter treats the update as done once it is there
        $this->add('pos_sales', [
            'is_preorder'  => fn ($t) => $t->boolean('is_preorder')->nullable()->index(),
            'expected_on'  => fn ($t) => $t->date('expected_on')->nullable(),
            'delivered_on' => fn ($t) => $t->date('delivered_on')->nullable(),
            'exchange_of'  => fn ($t) => $t->unsignedBigInteger('exchange_of')->nullable()->index(),
            'client_uid'   => fn ($t) => $t->string('client_uid', 64)->nullable()->unique(),
        ]);
        \App\Support\SchemaCache::flush();
    }

    private function add(string $name, array $columns): void
    {
        foreach (Schema::hasTable($name) ? $columns : [] as $column => $make) {
            if (!Schema::hasColumn($name, $column)) {
                Schema::table($name, fn (Blueprint $table) => $make($table));
            }
        }
    }

    public function down(): void
    {
        foreach (['pos_sales' => [['dropUnique', 'client_uid'], ['dropIndex', 'is_preorder'], ['dropIndex', 'exchange_of']]] as $name => $keys) {
            foreach ($keys as [$drop, $column]) {
                if (Schema::hasColumn($name, $column)) {
                    Schema::table($name, fn (Blueprint $table) => $table->{$drop}([$column]));
                }
            }
        }
        foreach (['pos_sales' => ['is_preorder', 'expected_on', 'delivered_on', 'exchange_of', 'client_uid'], 'pos_registers' => ['auto_closed'], 'locations' => ['open_from', 'open_to']] as $name => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($name, $column)) {
                    Schema::table($name, fn (Blueprint $table) => $table->dropColumn($column));
                }
            }
        }
        foreach (['pos_postings', 'pos_devices', 'admin_notices'] as $name) {
            Schema::dropIfExists($name);
        }
        \App\Support\SchemaCache::flush();
    }
};
