<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'products';

    /** Product families managed from the admin catalog. */
    public const TYPES = [
        'electronics' => 'Electronics',
        'stationery'  => 'Stationery',
        'appliance'   => 'Appliance',
        'grocery'     => 'Grocery',
    ];

    /** Shown to customers and written on order lines. */
    public const TYPE_LABELS_BN = [
        'electronics' => 'ইলেকট্রনিক্স',
        'stationery'  => 'স্টেশনারি',
        'appliance'   => 'যন্ত্রপাতি',
        'grocery'     => 'গ্রোসারি',
    ];

    public const SKU_PREFIX = ['electronics' => 'ELC', 'stationery' => 'STN', 'appliance' => 'APL', 'grocery' => 'GRC'];

    /**
     * Type-specific specification inputs: field => [stored label, placeholder].
     * The form renders these and collectSpecs() stores them under the label.
     */
    public const SPEC_FIELDS = [
        'electronics' => [
            'wattage'   => ['Power',    '45W'],
            'voltage'   => ['Voltage',  '100-240V'],
            'battery'   => ['Battery',  '5000mAh'],
            'ports'     => ['Ports',    'USB-C, HDMI'],
            'guarantee' => ['Warranty', '1 year'],
            'color'     => ['Color',    'Black'],
        ],
        'stationery' => [
            'paper_gsm'  => ['GSM',     '80 GSM'],
            'pages'      => ['Pages',   '200'],
            'dimensions' => ['Size',    'A4'],
            'binding'    => ['Binding', 'Spiral'],
            'pack_unit'  => ['Pack',    '12 pcs'],
            'ink_color'  => ['Ink',     'Blue'],
        ],
        'appliance' => [
            'wattage'    => ['Power',        '1200W'],
            'voltage'    => ['Voltage',      '220V / 50Hz'],
            'capacity'   => ['Capacity',     '1.5 L / 7 kg / 12000 BTU'],
            'energy'     => ['Energy rating','5 Star'],
            'dimensions' => ['Dimensions',   '30 x 25 x 40 cm'],
            'weight'     => ['Weight',       '3.2 kg'],
            'color'      => ['Color',        'Silver'],
            'install'    => ['Installation', 'Free / Self'],
        ],
        'grocery' => [
            'pack_unit'   => ['Pack',         'যেমন ১২ পিসের বাক্স'],
            'origin'      => ['Origin',       'যেমন দিনাজপুর'],
            'best_before' => ['Best before',  'যেমন প্যাকেটের তারিখ থেকে ৬ মাস'],
            'storage'     => ['Storage',      'যেমন ঠান্ডা ও শুকনা জায়গায়'],
            'ingredients' => ['Ingredients',  'প্যাকেটে যা লেখা আছে'],
            'approval'    => ['Approval no.', 'BSTI বা আমদানির নম্বর'],
        ],
    ];


    /**
     * Extra inputs shown only for matching categories: type => [ 'keyword,keyword' => [field => [label, placeholder]] ].
     * A category matches when its lower-cased name contains any keyword.
     */
    public const CATEGORY_SPECS = [
        'electronics' => [
            'mobile,phone,tablet' => [
                'ram'     => ['RAM', '8 GB'],
                'storage' => ['Storage', '128 GB'],
                'display' => ['Display', '6.5" AMOLED'],
                'camera'  => ['Camera', '50 MP'],
                'os'      => ['OS', 'Android 14'],
            ],
            'laptop,computer,pc' => [
                'cpu'     => ['Processor', 'Core i5 12th Gen'],
                'ram'     => ['RAM', '16 GB'],
                'storage' => ['Storage', '512 GB SSD'],
                'display' => ['Display', '15.6" FHD'],
                'gpu'     => ['Graphics', 'Integrated'],
            ],
            'audio,headphone,earphone,speaker,earbud' => [
                'driver'    => ['Driver', '40 mm'],
                'bluetooth' => ['Bluetooth', '5.3'],
                'playtime'  => ['Playtime', '30 hours'],
                'mic'       => ['Mic', 'Built-in'],
            ],
            'power,charger,cable,adapter' => [
                'output'   => ['Output', '65W PD'],
                'capacity' => ['Capacity', '20000 mAh'],
                'length'   => ['Cable length', '1.5 m'],
            ],
        ],
        'stationery' => [
            'pen,pencil,marker,highlighter' => [
                'tip'      => ['Tip size', '0.7 mm'],
                'ink_type' => ['Ink type', 'Gel'],
                'refill'   => ['Refillable', 'Yes'],
            ],
            'notebook,diary,register,copy,paper' => [
                'ruling'   => ['Ruling', 'Ruled'],
                'cover'    => ['Cover', 'Hardbound'],
                'sheets'   => ['Sheets', '100'],
            ],
            'art,craft,paint,color,colour,sketch' => [
                'medium'   => ['Medium', 'Watercolor'],
                'shades'   => ['Shades', '24'],
                'surface'  => ['Surface', 'Paper'],
            ],
            'bag,box,file,folder,organizer' => [
                'material' => ['Material', 'Polyester'],
                'compart'  => ['Compartments', '3'],
                'capacity' => ['Capacity', '20 L'],
            ],
        ],
        'appliance' => [
            'cool,ac,air,fridge,refrigerator,freezer,fan' => [
                'cooling'  => ['Cooling capacity', '1.5 Ton / 12000 BTU'],
                'inverter' => ['Inverter', 'Yes'],
                'gas'      => ['Refrigerant', 'R32'],
                'noise'    => ['Noise level', '38 dB'],
            ],
            'laundry,wash,dryer' => [
                'load'     => ['Load capacity', '7 kg'],
                'spin'     => ['Spin speed', '1200 RPM'],
                'wtype'    => ['Machine type', 'Front load'],
                'programs' => ['Programs', '15'],
            ],
            'kitchen,cook,oven,blender,fryer,rice,microwave,toaster,kettle,juicer,mixer' => [
                'volume'   => ['Volume', '1.5 L'],
                'programs' => ['Programs', '8'],
                'material' => ['Material', 'Stainless steel'],
                'coating'  => ['Coating', 'Non-stick'],
            ],
            'clean,vacuum,iron,steam' => [
                'suction'  => ['Suction power', '18 kPa'],
                'dustcap'  => ['Dust capacity', '1.2 L'],
                'cordless' => ['Cordless', 'Yes'],
                'attach'   => ['Attachments', '5'],
            ],
            'care,hair,shaver,trimmer,dryer,groom' => [
                'heat'     => ['Heat settings', '3'],
                'attach'   => ['Attachments', '4'],
                'cordless' => ['Cordless', 'Yes'],
            ],
            'light,lamp,led,bulb' => [
                'lumens'   => ['Lumens', '1200 lm'],
                'ctemp'    => ['Color temperature', '4000K'],
                'lifespan' => ['Lifespan', '25000 hours'],
            ],
            'heat,heater,geyser,water' => [
                'heat'     => ['Heat settings', '3'],
                'tank'     => ['Tank size', '30 L'],
                'safety'   => ['Safety', 'Auto cut-off'],
            ],
        ],
        'grocery' => [
            'অর্গানিক,organic' => [
                'certified' => ['Certified by', ''],
                'grown'     => ['Grown in', 'Rangpur'],
            ],
            'সিজনাল,মৌসুমি,seasonal,ফল,fruit' => [
                'season'    => ['Season', 'May to July'],
                'harvest'   => ['Harvested', ''],
                'variety'   => ['Variety', 'Himsagar'],
            ],
            'বিদেশি,import,foreign' => [
                'country'   => ['Made in', 'Malaysia'],
                'importer'  => ['Imported by', ''],
                'halal'     => ['Halal', 'Yes'],
            ],
            'চাল,ডাল,আটা,rice,flour' => [
                'variety'   => ['Variety', 'Miniket / Nazirshail'],
            ],
        ],
    ];

    /** Specs are kept under their English name (old products already are); shoppers and the form see this. */
    private const SPEC_BN = [
        'Power' => 'বিদ্যুৎ খরচ', 'Voltage' => 'ভোল্টেজ', 'Battery' => 'ব্যাটারি', 'Ports' => 'পোর্ট', 'Warranty' => 'ওয়ারেন্টি',
        'Color' => 'রঙ', 'GSM' => 'জিএসএম', 'Pages' => 'পৃষ্ঠা', 'Size' => 'মাপ', 'Binding' => 'বাঁধাই',
        'Pack' => 'প্যাকে আছে', 'Ink' => 'কালি', 'Capacity' => 'ধারণক্ষমতা', 'Energy rating' => 'এনার্জি রেটিং', 'Dimensions' => 'মাপ',
        'Weight' => 'ওজন', 'Installation' => 'স্থাপন', 'Net weight' => 'নিট ওজন', 'Origin' => 'কোথাকার', 'Best before' => 'কত দিন ভালো থাকে',
        'Storage' => 'সংরক্ষণ', 'Ingredients' => 'উপাদান', 'Approval no.' => 'অনুমোদন নম্বর', 'RAM' => 'র‍্যাম', 'Display' => 'ডিসপ্লে',
        'Camera' => 'ক্যামেরা', 'OS' => 'অপারেটিং সিস্টেম', 'Processor' => 'প্রসেসর', 'Graphics' => 'গ্রাফিক্স', 'Driver' => 'ড্রাইভার',
        'Bluetooth' => 'ব্লুটুথ', 'Playtime' => 'কতক্ষণ চলে', 'Mic' => 'মাইক', 'Output' => 'আউটপুট', 'Cable length' => 'তারের দৈর্ঘ্য',
        'Tip size' => 'নিবের মাপ', 'Ink type' => 'কালির ধরন', 'Refillable' => 'রিফিল করা যায়', 'Ruling' => 'দাগটানা', 'Cover' => 'মলাট',
        'Sheets' => 'পাতা', 'Medium' => 'মাধ্যম', 'Shades' => 'রঙের সংখ্যা', 'Surface' => 'কোথায় আঁকা যায়', 'Material' => 'কী দিয়ে তৈরি',
        'Compartments' => 'খোপ', 'Cooling capacity' => 'ঠান্ডা করার ক্ষমতা', 'Inverter' => 'ইনভার্টার', 'Refrigerant' => 'গ্যাস', 'Noise level' => 'শব্দ',
        'Load capacity' => 'কাপড় ধরে', 'Spin speed' => 'ঘূর্ণন গতি', 'Machine type' => 'মেশিনের ধরন', 'Programs' => 'প্রোগ্রাম', 'Volume' => 'আয়তন',
        'Coating' => 'প্রলেপ', 'Suction power' => 'টানার ক্ষমতা', 'Dust capacity' => 'ধুলা ধরে', 'Cordless' => 'তারবিহীন', 'Attachments' => 'সঙ্গে যা আছে',
        'Heat settings' => 'তাপের ধাপ', 'Lumens' => 'আলো', 'Color temperature' => 'আলোর রঙ', 'Lifespan' => 'আয়ু', 'Tank size' => 'ট্যাংকের মাপ',
        'Safety' => 'নিরাপত্তা', 'Certified by' => 'সনদ দিয়েছে', 'Grown in' => 'কোথায় ফলানো', 'Season' => 'মৌসুম', 'Harvested' => 'কবে তোলা',
        'Variety' => 'জাত', 'Made in' => 'তৈরি', 'Imported by' => 'আমদানিকারক', 'Halal' => 'হালাল', 'Connectivity' => 'সংযোগ',
        'Quantity' => 'পরিমাণ', 'Frequency' => 'ফ্রিকোয়েন্সি', 'Cord length' => 'তারের দৈর্ঘ্য', 'Speed settings' => 'গতির ধাপ', 'Package' => 'বাক্সে যা আছে',
        'Flavour' => 'স্বাদ', 'Calories' => 'ক্যালরি', 'Allergens' => 'অ্যালার্জির উপাদান', 'How to use' => 'ব্যবহার', 'Packed on' => 'প্যাকেট করা',
    ];

    public static function specLabel(string $label): string
    {
        return self::SPEC_BN[$label] ?? $label;
    }

    /** Flat [field => [label, placeholder]] of every category extra for a type. */
    public static function extraFields(string $type): array
    {
        $all = [];
        foreach (self::CATEGORY_SPECS[$type] ?? [] as $fields) {
            foreach ($fields as $k => $def) { $all['x_' . $k] = $def; }
        }
        return $all;
    }

    /** Starter categories created the first time a type is opened in admin. A text key is the address used in links. */
    public const STARTER_CATEGORIES = [
        'electronics' => ['mobile' => 'মোবাইল', 'laptop' => 'ল্যাপটপ', 'audio' => 'হেডফোন ও স্পিকার', 'power' => 'চার্জার ও পাওয়ার ব্যাংক', 'smart-home' => 'স্মার্ট হোম', 'accessories' => 'এক্সেসরিজ'],
        'stationery'  => ['pen' => 'কলম', 'notebook' => 'খাতা ও নোটবুক', 'paper' => 'কাগজ', 'art' => 'ছবি আঁকার সামগ্রী', 'office' => 'অফিস সামগ্রী', 'bag' => 'ব্যাগ'],
        'appliance'   => ['kitchen' => 'রান্নাঘর', 'cooling' => 'ফ্যান ও কুলার', 'laundry' => 'কাপড় ধোয়া ও ইস্ত্রি', 'cleaning' => 'পরিষ্কারের যন্ত্র', 'personal-care' => 'ব্যক্তিগত যত্ন', 'lighting' => 'বাতি', 'heating' => 'হিটার ও গিজার', 'small-appliance' => 'ছোট যন্ত্রপাতি'],
        'grocery'     => [
            'rice-lentils'  => 'চাল ও ডাল',
            'flour-sugar'   => 'আটা, চিনি ও লবণ',
            'oil-ghee'      => 'তেল ও ঘি',
            'spices'        => 'মসলা',
            'dairy-eggs'    => 'দুধ ও ডিম',
            'tea-drinks'    => 'চা, কফি ও পানীয়',
            'snacks'        => 'বিস্কুট ও নাশতা',
            'honey-nuts'    => 'মধু, বাদাম ও খেজুর',
            'organic'       => 'অর্গানিক খাবার',
            'seasonal'      => 'সিজনাল ফল ও খাবার',
            'imported'      => 'বিদেশি খাবার',
        ],
    ];

    /** Creates the starter categories of a family that has none yet. */
    public static function ensureStarterCategories(string $type): void
    {
        if (ProductCategory::where('type', $type)->exists()) {
            return;
        }
        $order = 0;
        foreach (self::STARTER_CATEGORIES[$type] ?? [] as $key => $name) {
            ProductCategory::firstOrCreate(
                ['slug' => $type . '-' . (is_string($key) ? $key : Str::slug($name))],
                ['type' => $type, 'name' => $name, 'icon' => 'fas fa-tag', 'sort_order' => $order++, 'is_active' => true]
            );
        }
    }

    public function getShopRouteAttribute(): string
    {
        return self::shopRoute((string) $this->type);
    }

    /** The shop page of a family: products.grocery, products.stationery, … */
    public static function shopRoute(string $type): string
    {
        return 'products.' . (isset(self::TYPES[$type]) ? $type : 'electronics');
    }

    public function getTypeLabelBnAttribute(): string
    {
        return self::TYPE_LABELS_BN[$this->type] ?? 'পণ্য';
    }

    public static function skuPrefix(string $type): string
    {
        return self::SKU_PREFIX[$type] ?? 'PRD';
    }

    /** Build the specifications array from a request's spec_* inputs. */
    public static function collectSpecs(string $type, \Illuminate\Http\Request $request): array
    {
        $specs = [];
        foreach (self::SPEC_FIELDS[$type] ?? [] as $field => [$label]) {
            $v = trim((string) $request->input('spec_' . $field));
            if ($v !== '') {
                $specs[$label] = $v;
            }
        }
        foreach (self::extraFields($type) as $field => [$label]) {
            $v = trim((string) $request->input('spec_' . $field));
            if ($v !== '') {
                $specs[$label] = $v;
            }
        }
        return $specs;
    }

    public function scopeAppliance($query)
    {
        return $query->where('type', 'appliance');
    }

    protected $fillable = [
        'type',
        'category_id',
        'title',
        'slug',
        'sku',
        'brand',
        'model',
        'summary',
        'description',
        'specifications',
        'price',
        'discount_price',
        'stock',
        'stock_status',
        'cover_image',
        'gallery_images',
        'warranty',
        'badge',
        'rating',
        'reviews_count',
        'is_featured',
        'is_active',
        'sort_order',
        'weight_grams',
        'expires_on',
        'reorder_level',
        'variant_group',
        'variant_label',
        'unit', 'unit_amount', 'cost_price', 'barcode', 'supplier', 'vat_percent', 'min_qty', 'max_qty', 'offer_from', 'offer_until', 'deal_qty', 'deal_percent',
        'marks', 'areas', 'available_on', 'lead_min', 'lead_max', 'meta_title', 'meta_description', 'cover_alt', 'is_draft',
    ];

    /** What the shop paid and from whom is nobody else's business: these never go out with toArray() / toJson(). */
    protected $hidden = ['cost_price', 'supplier'];

    protected $casts = [
        'specifications' => 'array',
        'gallery_images' => 'array',
        'price' => 'decimal:2',
        'discount_price' => 'decimal:2',
        'stock' => 'integer',
        'rating' => 'decimal:2',
        'reviews_count' => 'integer',
        'is_featured' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'weight_grams' => 'integer',
        'expires_on' => 'date',
        'reorder_level' => 'integer',
        'sales_count' => 'integer',
        'unit_amount' => 'float', 'cost_price' => 'decimal:2', 'vat_percent' => 'float', 'min_qty' => 'integer', 'max_qty' => 'integer',
        'offer_from' => 'date', 'offer_until' => 'date', 'deal_qty' => 'integer', 'deal_percent' => 'float', 'available_on' => 'date', 'lead_min' => 'integer', 'lead_max' => 'integer', 'is_draft' => 'boolean', 'revision' => 'integer',
    ];

    protected $appends = [
        'final_price',
        'discount_percent',
        'image_url',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($product) {
            if (empty($product->slug)) {
                $baseSlug = Str::slug($product->title);
                $product->slug = $baseSlug ?: 'item-' . time();
            }
            if (empty($product->sku)) {
                $prefix = self::skuPrefix((string) $product->type);
                $product->sku = $prefix . '-' . strtoupper(Str::random(6));
            }
        });

        // the history writes itself, whichever screen the change came from (App\Support\ProductLog)
        static::updating(function ($product) {
            if (array_intersect_key($product->getDirty(), \App\Support\ProductLog::FIELDS) && \App\Support\SchemaCache::hasColumn('products', 'revision')) {
                $product->revision = (int) $product->revision + 1;
            }
            if ($product->isDirty('slug') && $product->getRawOriginal('slug') && \App\Support\SchemaCache::has('product_slugs')) {
                \Illuminate\Support\Facades\DB::table('product_slugs')->where('slug', $product->slug)->delete();
                \Illuminate\Support\Facades\DB::table('product_slugs')->updateOrInsert(['slug' => $product->getRawOriginal('slug')], ['product_id' => $product->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            $changes = [];
            foreach (array_intersect_key($product->getDirty(), \App\Support\ProductLog::FIELDS) as $field => $new) {
                [$old, $new] = [\App\Support\ProductLog::plain($field, $product->getRawOriginal($field)), \App\Support\ProductLog::plain($field, $new)];
                if ($field !== 'stock' && $old !== $new && ! (in_array($field, ['specifications', 'gallery_images'], true) && json_decode((string) $old, true) == json_decode((string) $new, true))) {
                    $changes[$field] = [$old, $new];                              // stock has a history of its own
                }
            }
            \App\Support\ProductLog::write($product, 'update', $changes);
        });
        static::created(fn ($product) => \App\Support\ProductLog::write($product, 'create'));
        static::deleted(fn ($product) => \App\Support\ProductLog::write($product, $product->isForceDeleting() ? 'forever' : 'delete'));
        static::restored(fn ($product) => \App\Support\ProductLog::write($product, 'restore'));
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /** At or under its own reorder level, or the shop's default from Stock alerts. */
    public function scopeLow($query)
    {
        return $query->whereRaw('products.stock <= COALESCE(products.reorder_level, ?)', [\App\Support\StockAlerts::settings()['level']]);
    }

    /** Dated goods whose date falls within the coming days (or has already gone by). */
    public function scopeExpiring($query, int $days = 30)
    {
        return $query->whereNotNull('expires_on')->whereDate('expires_on', '<=', now()->addDays($days)->toDateString());
    }

    public function isLow(): bool
    {
        static $level = null;
        $level ??= \App\Support\StockAlerts::settings()['level'];

        return $this->stock <= ($this->reorder_level ?? $level);
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->endOfDay()->isPast();
    }

    /** Can a visitor buy it now? Pre-order goods can be ordered before they arrive. */
    public function isBuyable(): bool
    {
        return $this->is_active && ! $this->isExpired()
            && ($this->stock_status === 'pre_order' || ($this->stock > 0 && $this->stock_status !== 'out_of_stock'));
    }

    /** The other sizes / colours of the same thing. */
    public function variants()
    {
        return $this->variant_group
            ? self::active()->where('type', $this->type)->where('variant_group', $this->variant_group)->orderBy('sort_order')->orderBy('price')->get()
            : collect();
    }

    public function reviews()
    {
        return $this->hasMany(\Modules\Review\Models\Review::class, 'product_id')->where('is_approved', true);
    }

    /** Stars and review count, from the approved reviews only. */
    public function refreshRating(): void
    {
        $row = $this->reviews()->selectRaw('COUNT(*) AS n, AVG(rating) AS r')->first();
        $this->forceFill(['reviews_count' => (int) ($row->n ?? 0), 'rating' => round((float) ($row->r ?? 0), 2)])->saveQuietly();
    }

    public function scopeElectronics($query)
    {
        return $query->where('type', 'electronics');
    }

    public function scopeStationery($query)
    {
        return $query->where('type', 'stationery');
    }

    /** Shop products that carry every word of the search, or a word that means the same. */
    public function scopeMatching($query, string $text)
    {
        return \App\Support\ProductSearch::apply($query, $text);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    /** Is there a lower price today? An offer may have a first and a last day. */
    public function onOffer(): bool
    {
        $today = now()->toDateString();

        return $this->discount_price > 0 && $this->discount_price < $this->price
            && (! $this->offer_from || $this->offer_from->toDateString() <= $today)
            && (! $this->offer_until || $this->offer_until->toDateString() >= $today);
    }

    /** What a buyer pays, for the database to sort and filter by. The same rule as onOffer(). */
    public static function priceSql(string $t = 'products'): string
    {
        $today = "'" . now()->toDateString() . "'";
        $dates = \App\Support\SchemaCache::hasColumn('products', 'offer_until')
            ? " AND ({$t}.offer_from IS NULL OR {$t}.offer_from <= {$today}) AND ({$t}.offer_until IS NULL OR {$t}.offer_until >= {$today})" : '';

        return "(CASE WHEN {$t}.discount_price > 0 AND {$t}.discount_price < {$t}.price{$dates} THEN {$t}.discount_price ELSE {$t}.price END)";
    }

    public function getFinalPriceAttribute(): float
    {
        return (float) ($this->onOffer() ? $this->discount_price : $this->price);
    }

    public function getDiscountPercentAttribute(): int
    {
        return $this->onOffer() ? (int) round((($this->price - $this->discount_price) / $this->price) * 100) : 0;
    }

    /** Pack sizes: unit => [word, how many of it make the unit the price is compared by, that unit's word]. */
    public const UNITS = [
        'kg' => ['কেজি', 1, 'কেজি'], 'g' => ['গ্রাম', 1000, 'কেজি'], 'l' => ['লিটার', 1, 'লিটার'], 'ml' => ['মিলি', 1000, 'লিটার'],
        'pcs' => ['পিস', 1, 'পিস'], 'pack' => ['প্যাকেট', 1, 'প্যাকেট'],
    ];

    /** What buyers look for on a food packet. Ticked by the admin only when it is true of the goods. */
    public const MARKS = ['organic' => 'অর্গানিক', 'halal' => 'হালাল', 'bsti' => 'BSTI অনুমোদিত', 'local' => 'দেশি', 'imported' => 'আমদানি করা', 'cold' => 'ঠান্ডায় রাখতে হয়', 'fragile' => 'ভঙ্গুর'];

    /** "৫ কেজি", or '' when the size is not known. */
    public function getPackLabelAttribute(): string
    {
        return $this->unit && $this->unit_amount > 0 && isset(self::UNITS[$this->unit])
            ? \App\Support\Bn::digits(rtrim(rtrim(number_format((float) $this->unit_amount, 3, '.', ''), '0'), '.')) . ' ' . self::UNITS[$this->unit][0] : '';
    }

    /** "৳৬৮/কেজি": what a kilo, litre or piece comes to. '' when it would only repeat the price. */
    public function getUnitPriceLabelAttribute(): string
    {
        if ($this->pack_label === '' || $this->final_price <= 0) {
            return '';
        }
        [, $per, $word] = self::UNITS[$this->unit];
        if ($per === 1 && (float) $this->unit_amount === 1.0) {
            return '';
        }

        return \App\Support\Bn::tk(round($this->final_price * $per / (float) $this->unit_amount, 2)) . '/' . $word;
    }

    /** The same figure for ORDER BY. Goods without a size come last. */
    public static function unitPriceSql(): string
    {
        return '(CASE WHEN products.unit_amount > 0 THEN ' . self::priceSql() . " * (CASE WHEN products.unit IN ('g', 'ml') THEN 1000.0 ELSE 1.0 END) / products.unit_amount ELSE 999999999 END)";
    }

    /** @return string[] keys of MARKS this product carries */
    public function getMarkListAttribute(): array
    {
        return array_values(array_intersect(array_keys(self::MARKS), explode(',', (string) $this->marks)));
    }

    /** @return string[] delivery areas it can go to; empty = everywhere */
    public function getAreaListAttribute(): array
    {
        return array_values(array_filter(explode(',', (string) $this->areas)));
    }

    /** "in 6 days": the date is close enough that a buyer should know before buying. */
    public function expiresSoon(int $days = 30): bool
    {
        return $this->expires_on !== null && ! $this->isExpired() && $this->expires_on->lte(now()->addDays($days)->endOfDay());
    }

    /** The most one buyer can take now; null = no limit of its own. */
    public function mostPerOrder(): ?int
    {
        $left = $this->stock_status === 'pre_order' ? null : ($this->stock_status === 'out_of_stock' ? 0 : max(0, (int) $this->stock));

        return $this->max_qty ? ($left === null ? (int) $this->max_qty : min($left, (int) $this->max_qty)) : $left;
    }

    /** When a pre-order comes, in words: a day that is still ahead, else so many days after the order; null = not said. */
    public function arrivalText(): ?string
    {
        if ($this->available_on && ! $this->available_on->endOfDay()->isPast()) {
            return \App\Support\Bn::date($this->available_on);
        }
        [$from, $to] = $this->leadDays();

        return $from ? 'অর্ডারের ' . \App\Support\Bn::num($from) . ($to > $from ? '-' . \App\Support\Bn::num($to) : '') . ' দিন পর' : null;
    }

    /** The same for an order placed on this day: "২ জানুয়ারি ২০২৭ থেকে ৩ জানুয়ারি ২০২৭". */
    public function arrivalFor(\DateTimeInterface $ordered): ?string
    {
        if ($this->available_on && ! $this->available_on->endOfDay()->isPast()) {
            return \App\Support\Bn::date($this->available_on);
        }
        [$from, $to] = $this->leadDays();
        $day = fn (int $n) => \App\Support\Bn::date(\Illuminate\Support\Carbon::instance($ordered)->addDays($n));

        return $from ? $day($from) . ($to > $from ? ' থেকে ' . $day($to) : '') : null;
    }

    /** The last day it was promised for, as a date. */
    public function arrivalDay(\DateTimeInterface $ordered): ?string
    {
        if ($this->available_on && ! $this->available_on->endOfDay()->isPast()) {
            return $this->available_on->toDateString();
        }
        [$from, $to] = $this->leadDays();

        return $from ? \Illuminate\Support\Carbon::instance($ordered)->addDays(max($from, $to))->toDateString() : null;
    }

    /** @return array{0: int, 1: int} */
    private function leadDays(): array
    {
        $from = (int) ($this->lead_min ?: $this->lead_max);

        return [$from, max($from, (int) $this->lead_max)];
    }

    /** One word for where the product stands: [key, label, tone]. The admin list and its filters use the same keys. */
    public function state(): array
    {
        return match (true) {
            $this->isExpired() => ['expired', 'মেয়াদ শেষ', 'danger'],
            $this->stock_status === 'pre_order' => ['pre_order', 'প্রি-অর্ডার', 'info'],
            $this->stock_status === 'out_of_stock' || $this->stock <= 0 => ['out', 'স্টক নেই', 'danger'],
            $this->isLow() => ['low', 'কম আছে', 'warning'],
            default => ['ok', 'আছে', 'success'],
        };
    }

    /** Not past its date. */
    public function scopeFresh($query)
    {
        return $query->where(fn ($q) => $q->whereNull('products.expires_on')->orWhereDate('products.expires_on', '>=', now()->toDateString()));
    }

    /** What a visitor can put in the cart now; the same rule as isBuyable(). */
    public function scopeBuyable($query)
    {
        return $query->active()->fresh()->where(fn ($q) => $q->where('products.stock_status', 'pre_order')
            ->orWhere(fn ($i) => $i->where('products.stock', '>', 0)->where('products.stock_status', '!=', 'out_of_stock')));
    }

    /** One spelling for one brand: "PRAN", "Pran" and "প্রাণ" would otherwise be three rows in the filter. */
    public static function cleanBrand(?string $brand, string $type): ?string
    {
        $brand = trim(preg_replace('/\s+/u', ' ', (string) $brand));
        if ($brand === '') {
            return null;
        }
        $same = array_map(mb_strtolower(...), \App\Support\ProductSearch::same($brand));
        foreach (self::where('type', $type)->whereNotNull('brand')->groupBy('brand')->orderByRaw('COUNT(*) DESC, MIN(id)')->pluck('brand') as $known) {
            if (in_array(mb_strtolower(trim($known)), $same, true)) {
                return trim($known);
            }
        }

        return $brand;
    }
    public function getImageUrlAttribute(): string
    {
        if (!empty($this->cover_image)) {
            if (str_starts_with($this->cover_image, 'http://') || str_starts_with($this->cover_image, 'https://')) {
                return $this->cover_image;
            }
            if (str_starts_with($this->cover_image, 'storage/')) {
                return asset($this->cover_image);
            }
            if (str_starts_with($this->cover_image, 'assets/')) {
                return asset($this->cover_image);
            }
            return asset('storage/' . ltrim($this->cover_image, '/'));
        }

        // Elegant default placeholder depending on type
        return asset('assets/images/placeholder-product.svg');
    }

    public function getGalleryListAttribute(): array
    {
        $gallery = is_array($this->gallery_images) ? $this->gallery_images : [];
        $urls = [];
        foreach ($gallery as $img) {
            if (empty($img)) continue;
            if (str_starts_with($img, 'http://') || str_starts_with($img, 'https://') || str_starts_with($img, 'assets/')) {
                $urls[] = $img;
            } else {
                $urls[] = asset('storage/' . ltrim($img, '/'));
            }
        }
        return $urls;
    }
}
