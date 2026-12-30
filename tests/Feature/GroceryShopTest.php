<?php

namespace Tests\Feature;

use App\Models\AdminDashboardSetting;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PublisherPurchase;
use App\Models\User;
use App\Support\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Book\Models\Book;
use Tests\TestCase;

/** The grocery family: daily needs, organic, seasonal and imported food, next to electronics and stationery. */
class GroceryShopTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        SiteSetting::clearCache();
    }

    private function item(string $title = 'সুগন্ধি চাল', array $extra = []): Product
    {
        return Product::create($extra + ['type' => 'grocery', 'title' => $title, 'price' => 150, 'stock' => 20, 'is_active' => true]);
    }

    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'grocery-admin@example.test', 'phone' => '01750009999', 'password' => 'Zx9#Tq!mW4$vLr7', 'role' => 'admin',
            'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    public function test_the_menu_leads_to_the_shop_with_its_categories_and_products(): void
    {
        $this->assertSame(11, ProductCategory::where('type', 'grocery')->count(), 'the update itself makes the categories');
        $this->get('/grocery')->assertOk()->assertSee('এখনো পণ্য তোলা হয়নি')->assertSee('href="' . route('products.grocery') . '"', false);

        $organic = ProductCategory::where('slug', 'grocery-organic')->firstOrFail();
        $honey = $this->item('সুন্দরবনের মধু', ['category_id' => $organic->id]);
        $this->item();
        Product::create(['type' => 'stationery', 'title' => 'নীল কলম', 'price' => 10, 'stock' => 5, 'is_active' => true]);

        $this->get('/grocery')->assertOk()->assertSee('অর্গানিক খাবার')->assertSee('সুন্দরবনের মধু')->assertSee('সুগন্ধি চাল')->assertDontSee('নীল কলম');
        $this->get(route('products.grocery', ['category' => 'grocery-organic']))->assertSee('সুন্দরবনের মধু')->assertDontSee('সুগন্ধি চাল');
        $this->get(route('products.show', ['grocery', $honey->slug]))->assertOk()->assertSee('সুন্দরবনের মধু')->assertDontSee('রিপ্লেসমেন্ট');
        $this->get('/grocery/' . $honey->slug)->assertRedirect(route('products.show', ['grocery', $honey->slug]));
        $this->get('/')->assertOk()->assertSee('id="grocerySlider"', false);
    }

    public function test_the_update_adds_the_link_to_a_menu_the_admin_has_saved(): void
    {
        $menu = fn () => AdminDashboardSetting::where('key', 'header_menu_items')->first()->value;
        AdminDashboardSetting::create(['key' => 'header_menu_items', 'value' => [
            ['id' => '1', 'label' => 'হোম', 'route' => 'home'], ['id' => '4', 'label' => 'কাগজ-কলম', 'route' => 'products.stationery'], ['id' => '9', 'label' => 'যোগাযোগ', 'route' => 'contact'],
        ]]);
        $migration = require database_path('migrations/2026_12_30_000002_add_grocery_shop.php');
        $migration->up();
        $migration->up();
        $this->assertSame(['home', 'products.stationery', 'products.grocery', 'contact'], array_column($menu(), 'route'));
        $this->assertSame(['কাগজ-কলম', '10'], [$menu()[1]['label'], $menu()[2]['id']]);
        $this->assertSame(11, ProductCategory::where('type', 'grocery')->count());
    }

    public function test_an_order_is_charged_for_the_product_and_never_for_a_book_with_the_same_number(): void
    {
        foreach (['grocery' => 'চিনিগুঁড়া', 'appliance' => 'ব্লেন্ডার'] as $type => $title) {
            $product = $this->item($title, ['type' => $type, 'discount_price' => 120]);
            Book::forceCreate(['id' => $product->id, 'title' => "অন্য বই {$type}", 'slug' => "same-number-{$type}", 'price' => 900, 'is_active' => true, 'stock_quantity' => 5]);
            $this->checkout([['id' => $product->id, 'type' => $type, 'title' => 'x', 'price' => 1, 'qty' => 2]])->assertSessionHasNoErrors();
            $order = Order::latest('id')->firstOrFail();
            $line = $order->items[0];
            $this->assertSame(['product', $title, 2, 120.0], [$line['type'], $line['title'], (int) $line['qty'], (float) $line['price']]);

            // gone from the shop: refused, not swapped for the book
            $before = Order::count();
            $product->delete();
            $this->checkout([['id' => $product->id, 'type' => $type, 'title' => 'x', 'price' => 1, 'qty' => 1]])->assertSessionHas('error');
            $this->assertSame($before, Order::count());
        }
    }

    private function checkout(array $items)
    {
        return $this->post(route('cart.checkout'), ['customer_name' => 'ক্রেতা', 'customer_phone' => '01811000000', 'customer_address' => 'রংপুর সদর, রংপুর', 'district' => 'outside',
            'payment_method' => 'cod', 'cart_items' => json_encode($items)]);
    }

    public function test_the_admin_adds_edits_and_buys_grocery(): void
    {
        $this->actingAs($this->admin());
        $this->get(route('admin.products.index'))->assertOk()->assertSee('গ্রোসারি');
        $this->get(route('admin.products.grocery'))->assertOk()->assertSee('মসলা');
        $this->get(route('admin.products.create', ['type' => 'grocery']))->assertOk()->assertSee('name="unit_amount"', false)->assertSee('বিদেশি খাবার');

        $imported = ProductCategory::where('slug', 'grocery-imported')->firstOrFail();
        $form = ['type' => 'grocery', 'title' => 'চকলেট', 'category_id' => $imported->id, 'price' => 300, 'stock' => 4, 'stock_status' => 'in_stock', 'is_active' => 1,
            'unit' => 'g', 'unit_amount' => 200, 'spec_x_country' => 'Malaysia'];
        $this->post(route('admin.products.store'), $form)->assertSessionHasNoErrors();
        $sweet = Product::where('title', 'চকলেট')->firstOrFail();
        $this->assertStringStartsWith('GRC-', $sweet->sku);
        $this->assertEquals([['Made in' => 'Malaysia'], '২০০ গ্রাম', '৳১,৫০০/কেজি'], [$sweet->specifications, $sweet->pack_label, $sweet->unit_price_label]);
        $this->put(route('admin.products.update', $sweet->id), ['price' => 320] + $form)->assertSessionHasNoErrors();
        $this->post(route('admin.products.store'), ['type' => 'weapons'] + $form)->assertSessionHasErrors('type');
        $this->post(route('admin.products.categories.store'), ['name' => 'মাছ ও মাংস', 'type' => 'grocery'])->assertSessionHasNoErrors();

        $this->get(route('admin.purchases.grocery'))->assertOk()->assertSee('GRC-')->assertSee('চকলেট');
        $this->post(route('admin.purchases.items.store'), ['type' => 'grocery', 'purchase_no' => 'GRC-T-1', 'purchase_date' => now()->toDateString(), 'vendor_name' => 'আড়ত',
            'items' => [['product_id' => $sweet->id, 'quantity' => 6, 'cost_price' => 250], ['title' => 'লবণ', 'quantity' => 10, 'cost_price' => 30, 'sale_price' => 40]]])->assertSessionHasNoErrors();
        $this->assertSame([10, 'grocery'], [(int) $sweet->fresh()->stock, Product::where('title', 'লবণ')->value('type')]);
        $purchase = PublisherPurchase::where('purchase_no', 'GRC-T-1')->firstOrFail();
        $this->get(route('admin.purchases.index', ['category' => 'grocery']))->assertOk()->assertSee('GRC-T-1')->assertSee('গ্রোসারি (১)');
        $this->get(route('admin.purchases.monthly-report'))->assertOk()->assertSee('গ্রোসারি');
        $this->get(route('admin.purchases.items.stock', ['type' => 'grocery']))->assertOk()->assertSee('লবণ');
        $this->get(route('admin.purchases.edit', $purchase))->assertRedirect(route('admin.purchases.show', $purchase->id));
    }
}
