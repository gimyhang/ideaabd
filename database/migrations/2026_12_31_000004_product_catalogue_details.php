<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a grocery shelf needs to know about its goods: pack size, cost, barcode, dated offers, batches with their own
 * expiry, plus the history of every change (App\Support\ProductLog), old addresses, and buyers' shopping lists.
 */
return new class extends Migration
{
    public function up(): void
    {
        $new = [
            'unit'             => fn (Blueprint $t) => $t->string('unit', 12)->nullable(),                  // kg g l ml pcs pack
            'unit_amount'      => fn (Blueprint $t) => $t->decimal('unit_amount', 10, 3)->nullable(),
            'cost_price'       => fn (Blueprint $t) => $t->decimal('cost_price', 10, 2)->nullable(),
            'barcode'          => fn (Blueprint $t) => $t->string('barcode', 60)->nullable()->index(),
            'supplier'         => fn (Blueprint $t) => $t->string('supplier', 150)->nullable(),
            'vat_percent'      => fn (Blueprint $t) => $t->decimal('vat_percent', 5, 2)->nullable(),
            'min_qty'          => fn (Blueprint $t) => $t->unsignedSmallInteger('min_qty')->nullable(),
            'max_qty'          => fn (Blueprint $t) => $t->unsignedSmallInteger('max_qty')->nullable(),
            'offer_from'       => fn (Blueprint $t) => $t->date('offer_from')->nullable(),
            'offer_until'      => fn (Blueprint $t) => $t->date('offer_until')->nullable(),
            'deal_qty'         => fn (Blueprint $t) => $t->unsignedSmallInteger('deal_qty')->nullable(),    // buy this many …
            'deal_percent'     => fn (Blueprint $t) => $t->decimal('deal_percent', 5, 2)->nullable(),       // … and get this much off them
            'marks'            => fn (Blueprint $t) => $t->string('marks', 120)->nullable(),                // ",organic,halal,"
            'areas'            => fn (Blueprint $t) => $t->string('areas', 60)->nullable(),                 // ",dhaka,"; empty = everywhere
            'available_on'     => fn (Blueprint $t) => $t->date('available_on')->nullable(),
            'meta_title'       => fn (Blueprint $t) => $t->string('meta_title', 160)->nullable(),
            'meta_description' => fn (Blueprint $t) => $t->string('meta_description', 300)->nullable(),
            'cover_alt'        => fn (Blueprint $t) => $t->string('cover_alt', 200)->nullable(),
            'is_draft'         => fn (Blueprint $t) => $t->boolean('is_draft')->default(false),
            'revision'         => fn (Blueprint $t) => $t->unsignedInteger('revision')->default(0),         // two people saving the same form
        ];
        foreach ($new as $column => $add) {
            if (! Schema::hasColumn('products', $column)) {
                Schema::table('products', $add);
            }
        }
        if (! Schema::hasColumn('product_categories', 'parent_id')) {
            Schema::table('product_categories', fn (Blueprint $t) => $t->unsignedBigInteger('parent_id')->nullable()->index());
        }
        if (! Schema::hasColumn('orders', 'substitute')) {
            Schema::table('orders', fn (Blueprint $t) => $t->string('substitute', 20)->nullable());
        }

        if (! Schema::hasTable('product_logs')) {
            Schema::create('product_logs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('product_id')->index();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('action', 20);
                $t->text('changes')->nullable();                 // {"price":[old,new]}
                $t->string('batch', 24)->nullable()->index();     // one change made to many products at once
                $t->timestamp('undone_at')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('product_slugs')) {
            Schema::create('product_slugs', function (Blueprint $t) {
                $t->id();
                $t->string('slug', 255)->unique();
                $t->unsignedBigInteger('product_id')->index();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('product_batches')) {
            Schema::create('product_batches', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('product_id')->index();
                $t->string('code', 60)->nullable();
                $t->unsignedInteger('quantity');
                $t->unsignedInteger('left_qty');
                $t->date('expires_on')->nullable();
                $t->decimal('cost_price', 10, 2)->nullable();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('shopping_lists')) {
            Schema::create('shopping_lists', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->index();
                $t->string('name', 80);
                $t->text('items');
                $t->unsignedSmallInteger('every_days')->nullable();
                $t->date('next_on')->nullable()->index();
                $t->timestamps();
            });
        }

        $this->packSizes();
    }

    /** "1 kg" and "500 ml" were typed as text: read the clear ones into the new columns, leave the rest alone. */
    private function packSizes(): void
    {
        $words = ['kg' => 'kg', 'কেজি' => 'kg', 'g' => 'g', 'gm' => 'g', 'gram' => 'g', 'গ্রাম' => 'g', 'l' => 'l', 'ltr' => 'l', 'litre' => 'l', 'liter' => 'l', 'লিটার' => 'l', 'ml' => 'ml', 'মিলি' => 'ml', 'pcs' => 'pcs', 'pc' => 'pcs', 'পিস' => 'pcs'];
        foreach (DB::table('products')->where('type', 'grocery')->whereNull('unit')->get(['id', 'specifications', 'variant_label']) as $p) {
            $specs = (array) json_decode((string) $p->specifications, true);
            $set = [];
            foreach ([$specs['Net weight'] ?? null, $p->variant_label] as $text) {
                $text = is_scalar($text) ? strtr((string) $text, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']) : '';
                if (preg_match('/^\s*(\d+(?:\.\d+)?)\s*(\p{L}[\p{L}\p{M}]*)\.?\s*$/u', $text, $m) && ($unit = $words[mb_strtolower($m[2])] ?? null) && (float) $m[1] > 0) {
                    $set = ['unit' => $unit, 'unit_amount' => (float) $m[1]];
                    break;
                }
            }
            $origin = is_scalar($specs['Origin'] ?? null) ? mb_strtolower(trim((string) $specs['Origin'])) : '';
            if ($origin !== '') {
                $set['marks'] = in_array($origin, ['bangladesh', 'বাংলাদেশ'], true) ? ',local,' : ',imported,';
            }
            if ($set) {
                DB::table('products')->where('id', $p->id)->update($set);
            }
        }
    }

    public function down(): void
    {
        foreach (['shopping_lists', 'product_batches', 'product_slugs', 'product_logs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
