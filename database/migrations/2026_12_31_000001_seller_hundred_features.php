<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Everything the seller panel needs beyond bills, money and pay: customers, drafts, goals, field work, messages, limits. */
return new class extends Migration
{
    public function up(): void
    {
        // the ticket form has offered "payments" and "technical" all along, but the column refused them
        if (Schema::hasColumn('support_tickets', 'department')) {
            Schema::table('support_tickets', fn (Blueprint $t) => $t->string('department', 40)->default('general')->change());
        }
        $columns = [
            'bills' => [
                'public_token'   => fn (Blueprint $t) => $t->string('public_token', 40)->nullable()->unique(),   // the customer's own link
                'client_uid'     => fn (Blueprint $t) => $t->string('client_uid', 64)->nullable()->unique(),     // a bill written offline is saved once
                'source_bill_id' => fn (Blueprint $t) => $t->unsignedBigInteger('source_bill_id')->nullable()->index(),
                'fair_id'        => fn (Blueprint $t) => $t->unsignedBigInteger('fair_id')->nullable()->index(),
                'coupon_code'    => fn (Blueprint $t) => $t->string('coupon_code', 50)->nullable()->index(),
                'points_used'    => fn (Blueprint $t) => $t->unsignedInteger('points_used')->default(0),
                'allowed_off'    => fn (Blueprint $t) => $t->decimal('allowed_off', 12, 2)->default(0),          // coupon and points: not the seller's own discount
            ],
            'seller_requests'      => ['data' => fn (Blueprint $t) => $t->json('data')->nullable()],
            'seller_stock_entries' => ['received_at' => fn (Blueprint $t) => $t->timestamp('received_at')->nullable()],
            'seller_attendances'   => [
                'checked_at' => fn (Blueprint $t) => $t->timestamp('checked_at')->nullable(),
                'place'      => fn (Blueprint $t) => $t->string('place', 60)->nullable(),                        // "lat,lng"
            ],
            'seller_entries' => ['fair_id' => fn (Blueprint $t) => $t->unsignedBigInteger('fair_id')->nullable()->index()],
            'seller_notices' => ['batch' => fn (Blueprint $t) => $t->string('batch', 20)->nullable()->index()],
            'coupons'        => ['seller_id' => fn (Blueprint $t) => $t->unsignedBigInteger('seller_id')->nullable()->index()],
        ];
        foreach ($columns as $table => $list) {
            foreach ($list as $column => $add) {
                if (Schema::hasTable($table) && !Schema::hasColumn($table, $column)) {
                    Schema::table($table, fn (Blueprint $t) => $add($t));
                    if ($column === 'received_at') {
                        \Illuminate\Support\Facades\DB::table($table)->update(['received_at' => now()]);   // given out before this existed: nobody has to confirm them
                    }
                }
            }
        }

        $tables = [
            // one row per seller; user_id 0 holds what applies to everyone
            'seller_settings' => function (Blueprint $t) {
                $t->unsignedBigInteger('user_id')->unique();
                $t->json('data');
            },
            'seller_customers' => function (Blueprint $t) {
                $t->unsignedBigInteger('seller_id');
                $t->string('ckey', 191);                       // the phone, or the name when there is none: as on the bills
                $t->string('name', 191)->nullable();
                $t->string('phone', 20)->nullable();
                $t->string('org', 191)->nullable();
                $t->string('group', 20)->default('person');
                $t->string('area', 60)->nullable();
                $t->string('address', 500)->nullable();
                $t->decimal('credit_limit', 12, 2)->nullable();
                $t->date('promise_on')->nullable();
                $t->date('contact_on')->nullable();
                $t->text('note')->nullable();
                $t->boolean('auto_remind')->default(false);
                $t->timestamp('reminded_at')->nullable();
                $t->unique(['seller_id', 'ckey']);
            },
            'seller_feedbacks' => function (Blueprint $t) {
                $t->unsignedBigInteger('bill_id')->unique();
                $t->unsignedBigInteger('seller_id')->index();
                $t->unsignedTinyInteger('rating');
                $t->string('comment', 1000)->nullable();
            },
            'seller_drafts' => function (Blueprint $t) {
                $t->unsignedBigInteger('seller_id')->index();
                $t->string('title', 191);
                $t->json('data');
            },
            'seller_goals' => function (Blueprint $t) {
                $t->unsignedBigInteger('user_id')->index();
                $t->string('kind', 10);                        // day | week | book
                $t->unsignedBigInteger('book_id')->nullable();
                $t->string('title', 191)->nullable();
                $t->decimal('target', 12, 2);                  // taka; copies for a book
                $t->date('from_on')->nullable();
                $t->date('to_on')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
            },
            'seller_contests' => function (Blueprint $t) {
                $t->string('title', 191);
                $t->string('metric', 10);                      // sales | copies | collected
                $t->unsignedBigInteger('book_id')->nullable();
                $t->date('from_on');
                $t->date('to_on');
                $t->string('prize', 255)->nullable();
                $t->unsignedBigInteger('winner_id')->nullable();
                $t->timestamp('closed_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
            },
            'seller_badges' => function (Blueprint $t) {
                $t->unsignedBigInteger('user_id')->index();
                $t->string('kind', 20);                        // month_best | contest | custom
                $t->string('title', 191);
                $t->string('period', 20)->nullable();
                $t->string('reason', 255)->nullable();
                $t->unsignedBigInteger('given_by')->nullable();
            },
            'seller_visits' => function (Blueprint $t) {
                $t->unsignedBigInteger('user_id')->index();
                $t->date('visit_on')->index();
                $t->unsignedSmallInteger('sort')->default(0);
                $t->string('place', 191);
                $t->string('phone', 20)->nullable();
                $t->string('address', 255)->nullable();
                $t->string('status', 10)->default('planned');  // planned | done | missed
                $t->string('note', 1000)->nullable();
                $t->string('photo_path', 255)->nullable();
                $t->string('location', 60)->nullable();
                $t->timestamp('done_at')->nullable();
            },
            'seller_tasks' => function (Blueprint $t) {
                $t->unsignedBigInteger('user_id')->index();
                $t->string('title', 255);
                $t->date('due_on')->nullable();
                $t->timestamp('done_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
            },
            'seller_fairs' => function (Blueprint $t) {
                $t->unsignedBigInteger('user_id')->index();
                $t->string('name', 191);
                $t->string('place', 191)->nullable();
                $t->string('stall', 60)->nullable();
                $t->date('from_on');
                $t->date('to_on');
                $t->decimal('rent', 12, 2)->default(0);
            },
            'seller_messages' => function (Blueprint $t) {
                $t->unsignedBigInteger('seller_id')->index();  // whose conversation it is
                $t->unsignedBigInteger('sender_id');
                $t->boolean('from_office')->default(false);
                $t->text('body');
                $t->timestamp('read_at')->nullable();
            },
            'seller_guides' => function (Blueprint $t) {
                $t->string('title', 191);
                $t->string('video_url', 500)->nullable();
                $t->text('body')->nullable();
                $t->unsignedSmallInteger('sort')->default(0);
                $t->boolean('is_active')->default(true);
            },
            'seller_assistants' => function (Blueprint $t) {
                $t->unsignedBigInteger('seller_id')->index();
                $t->unsignedBigInteger('user_id')->unique();
                $t->json('abilities')->nullable();
                $t->boolean('is_active')->default(true);       // the seller's own switch
                $t->timestamp('approved_at')->nullable();      // the administrator's
                $t->unsignedBigInteger('approved_by')->nullable();
            },
            'seller_devices' => function (Blueprint $t) {
                $t->unsignedBigInteger('user_id')->index();
                $t->string('ip', 45)->nullable();
                $t->string('agent', 255)->nullable();
                $t->timestamp('seen_at')->nullable();
                $t->timestamp('ended_at')->nullable();
            },
            'seller_documents' => function (Blueprint $t) {
                $t->unsignedBigInteger('user_id')->index();
                $t->string('name', 191);
                $t->string('number', 100)->nullable();
                $t->date('expires_on')->index();
                $t->timestamp('warned_at')->nullable();
            },
            'seller_day_closes' => function (Blueprint $t) {
                $t->unsignedBigInteger('user_id');
                $t->date('day');
                $t->decimal('expected', 12, 2);
                $t->decimal('counted', 12, 2);
                $t->json('notes')->nullable();                 // how many of each banknote
                $t->string('note', 255)->nullable();
                $t->unique(['user_id', 'day']);
            },
            'seller_clearances' => function (Blueprint $t) {
                $t->unsignedBigInteger('user_id')->index();
                $t->string('number', 30)->unique();
                $t->date('left_on');
                $t->json('figures');
                $t->string('note', 500)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
            },
            'seller_link_hits' => function (Blueprint $t) {
                $t->unsignedBigInteger('seller_id');
                $t->date('day');
                $t->unsignedBigInteger('book_id')->default(0);
                $t->unsignedInteger('hits')->default(0);
                $t->unique(['seller_id', 'day', 'book_id']);
            },
            'seller_push_keys' => function (Blueprint $t) {
                $t->unsignedBigInteger('user_id')->index();
                $t->string('endpoint_hash', 64)->unique();
                $t->text('endpoint');
            },
        ];
        foreach ($tables as $name => $build) {
            if (!Schema::hasTable($name)) {
                Schema::create($name, function (Blueprint $t) use ($build) {
                    $t->id();
                    $build($t);
                    $t->timestamps();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['settings', 'customers', 'feedbacks', 'drafts', 'goals', 'contests', 'badges', 'visits', 'tasks', 'fairs', 'messages', 'guides',
            'assistants', 'devices', 'documents', 'day_closes', 'clearances', 'link_hits', 'push_keys'] as $name) {
            Schema::dropIfExists('seller_' . $name);
        }
        $drop = ['bills' => ['public_token', 'client_uid', 'source_bill_id', 'fair_id', 'coupon_code', 'points_used', 'allowed_off'], 'seller_requests' => ['data'],
            'seller_stock_entries' => ['received_at'], 'seller_attendances' => ['checked_at', 'place'], 'seller_entries' => ['fair_id'], 'seller_notices' => ['batch'], 'coupons' => ['seller_id']];
        $indexed = ['bills' => ['source_bill_id', 'fair_id', 'coupon_code'], 'seller_entries' => ['fair_id'], 'seller_notices' => ['batch'], 'coupons' => ['seller_id']];
        foreach ($drop as $table => $list) {
            Schema::table($table, function (Blueprint $t) use ($table, $indexed) {
                foreach ($indexed[$table] ?? [] as $c) {
                    $t->dropIndex([$c]);
                }
                if ($table === 'bills') {
                    $t->dropUnique(['public_token']);
                    $t->dropUnique(['client_uid']);
                }
            });
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($list));
        }
    }
};
