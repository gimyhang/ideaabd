<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Tables and columns behind the shop: product stock history, coupons, requests, subscribers, saved carts. */
return new class extends Migration
{
    private function column(string $table, string $column, Closure $define): void
    {
        if (Schema::hasTable($table) && ! Schema::hasColumn($table, $column)) {
            Schema::table($table, $define);
        }
    }

    private function table(string $name, Closure $define): void
    {
        if (! Schema::hasTable($name)) {
            Schema::create($name, $define);
        }
    }

    public function up(): void
    {
        $this->table('product_stock_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('product_id')->index();
            $t->string('type', 30);
            $t->integer('quantity_change');
            $t->integer('stock_after');
            $t->string('reference_type', 40)->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->string('note', 250)->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
        });

        $this->table('coupons', function (Blueprint $t) {
            $t->id();
            $t->string('code', 50)->unique();
            $t->string('note', 200)->nullable();
            $t->string('type', 10)->default('percent');              // percent | fixed
            $t->decimal('value', 10, 2);
            $t->decimal('max_discount', 10, 2)->nullable();
            $t->decimal('min_order', 10, 2)->default(0);
            $t->dateTime('starts_at')->nullable();
            $t->dateTime('ends_at')->nullable();
            $t->unsignedInteger('usage_limit')->nullable();
            $t->unsignedInteger('per_customer')->nullable();
            $t->string('applies_to', 20)->default('all');            // all | book | ebook | electronics | stationery | appliance | grocery
            $t->json('item_ids')->nullable();                        // only these books / products of that kind
            $t->string('customer_phone', 20)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        // "tell me when it is back"
        $this->table('stock_requests', function (Blueprint $t) {
            $t->id();
            $t->string('item_type', 10);                             // book | product
            $t->unsignedBigInteger('item_id');
            $t->string('phone', 20)->nullable();
            $t->string('email')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->dateTime('notified_at')->nullable();
            $t->timestamps();
            $t->index(['item_type', 'item_id', 'notified_at']);
        });

        $this->table('subscribers', function (Blueprint $t) {
            $t->id();
            $t->string('email')->unique();
            $t->string('name', 150)->nullable();
            $t->string('lists', 100)->default('newsletter');         // newsletter,webzine
            $t->string('token', 40)->index();
            $t->dateTime('unsubscribed_at')->nullable();
            $t->timestamps();
        });

        $this->table('product_wishlists', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('product_id');
            $t->timestamps();
            $t->unique(['user_id', 'product_id']);
        });

        $this->table('saved_carts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->unique();
            $t->json('items');
            $t->dateTime('reminded_at')->nullable();
            $t->timestamps();
        });

        $this->column('orders', 'return_reason', fn (Blueprint $t) => $t->string('return_reason', 500)->nullable());
        $this->column('orders', 'return_requested_at', fn (Blueprint $t) => $t->dateTime('return_requested_at')->nullable());
        $this->column('orders', 'return_status', fn (Blueprint $t) => $t->string('return_status', 15)->nullable());   // asked | approved | refused
        $this->column('orders', 'delivery_slot', fn (Blueprint $t) => $t->string('delivery_slot', 80)->nullable());

        $this->column('products', 'weight_grams', fn (Blueprint $t) => $t->unsignedInteger('weight_grams')->nullable());
        $this->column('products', 'expires_on', fn (Blueprint $t) => $t->date('expires_on')->nullable());
        $this->column('products', 'reorder_level', fn (Blueprint $t) => $t->unsignedInteger('reorder_level')->nullable());
        $this->column('products', 'sales_count', fn (Blueprint $t) => $t->unsignedInteger('sales_count')->default(0));
        $this->column('products', 'variant_group', fn (Blueprint $t) => $t->string('variant_group', 60)->nullable()->index());
        $this->column('products', 'variant_label', fn (Blueprint $t) => $t->string('variant_label', 60)->nullable());
        $this->column('products', 'deleted_at', fn (Blueprint $t) => $t->softDeletes());

        $this->column('users', 'price_tier_id', fn (Blueprint $t) => $t->unsignedBigInteger('price_tier_id')->nullable());   // wholesale buyer
        $this->column('blog_posts', 'like_count', fn (Blueprint $t) => $t->unsignedInteger('like_count')->default(0));
        $this->column('reviews', 'product_id', fn (Blueprint $t) => $t->unsignedBigInteger('product_id')->nullable()->index());
        // the model and the admin page have used these for long, the table never had them
        $this->column('book_requests', 'customer_email', fn (Blueprint $t) => $t->string('customer_email')->nullable());
        $this->column('book_requests', 'edition', fn (Blueprint $t) => $t->string('edition', 100)->nullable());
        $this->column('book_requests', 'admin_notes', fn (Blueprint $t) => $t->text('admin_notes')->nullable());

        // New products used to start with five stars nobody had given.
        if (Schema::hasColumn('products', 'rating')) {
            Schema::table('products', fn (Blueprint $t) => $t->decimal('rating', 3, 2)->default(0)->change());
            DB::table('products')->where('reviews_count', 0)->update(['rating' => 0]);
        }
    }

    public function down(): void
    {
        foreach (['product_stock_logs', 'coupons', 'stock_requests', 'subscribers', 'product_wishlists', 'saved_carts'] as $t) {
            Schema::dropIfExists($t);
        }
        $drop = [
            'orders' => ['return_reason', 'return_requested_at', 'return_status', 'delivery_slot'],
            'users' => ['price_tier_id'], 'blog_posts' => ['like_count'],
            'products' => ['weight_grams', 'expires_on', 'reorder_level', 'sales_count', 'variant_label', 'deleted_at'],
        ];
        foreach ($drop as $table => $columns) {
            $have = array_values(array_filter($columns, fn ($c) => Schema::hasColumn($table, $c)));
            if ($have) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($have));
            }
        }
        foreach (['products' => 'variant_group', 'reviews' => 'product_id'] as $table => $column) {
            if (Schema::hasColumn($table, $column)) {
                Schema::table($table, function (Blueprint $t) use ($column) {
                    $t->dropIndex([$column]);
                    $t->dropColumn($column);
                });
            }
        }
    }
};
