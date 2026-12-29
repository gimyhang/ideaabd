<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BookBundle;
use App\Models\Coupon;
use App\Models\CurrencyRate;
use App\Models\Order;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\SavedCart;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use App\Support\EbookShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Book\Models\Book;
use Modules\Ebook\Models\Ebook;
use Modules\Review\Models\Review;
use Tests\TestCase;

/** Coupons, packages, wholesale prices, reading club, product tools, reviews and the pages around them. */
class ShopFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    private function person(array $a = []): User
    {
        static $n = 0;
        $n++;

        return User::forceCreate($a + ['name' => "লোক {$n}", 'email' => "s{$n}@example.test", 'phone' => '0171000' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'password' => 'Zx9#Tq!mW4$vLr7',
            'role' => 'customer', 'reg_status' => 'approved', 'is_active' => true, 'phone_verified_at' => now(), 'email_verified_at' => now()]);
    }

    private function admin(): User
    {
        return $this->person(['role' => 'admin']);
    }

    private function book(array $more = []): Book
    {
        static $n = 0;
        $n++;

        return Book::create($more + ['title' => "গ্রন্থ {$n}", 'slug' => "gb-{$n}", 'price' => 300, 'stock_quantity' => 9, 'is_active' => true]);
    }

    private function product(array $more = []): Product
    {
        return Product::create($more + ['type' => 'grocery', 'title' => 'সুন্দরবনের মধু', 'price' => 500, 'stock' => 4, 'is_active' => true]);
    }

    private function order(array $items, array $more = [])
    {
        return $this->postJson(route('cart.checkout'), $more + ['customer_name' => 'ক্রেতা', 'customer_phone' => '01811000000', 'customer_address' => 'সেন্ট্রাল রোড, রংপুর',
            'district' => 'outside', 'cart_items' => json_encode($items)]);
    }

    public function test_a_package_is_sold_at_its_price_and_takes_every_book_from_stock(): void
    {
        [$a, $b] = [$this->book(), $this->book(['price' => 100])];
        $this->actingAs($this->admin())->post(route('admin.bundles.store'), ['title' => 'দুই বই', 'bundle_price' => 320, 'book_ids' => [$a->id, $b->id], 'is_active' => 1])->assertSessionHasNoErrors();
        $bundle = BookBundle::firstOrFail();
        auth()->logout();
        $this->get(route('bundles.index'))->assertOk()->assertSee('দুই বই');
        $this->order([['id' => 'bundle_' . $bundle->id, 'type' => 'bundle', 'title' => 'দুই বই', 'price' => 320, 'quantity' => 2]])->assertOk();
        $order = Order::firstOrFail();
        $this->assertEquals(640 + 120, (float) $order->total_amount);
        $this->assertSame([7, 7], [$a->fresh()->stock_quantity, $b->fresh()->stock_quantity]);
    }

    public function test_a_coupon_made_by_the_admin_works_until_its_limit(): void
    {
        $this->actingAs($this->admin())->post(route('admin.coupons.store'), ['code' => 'boi50', 'type' => 'fixed', 'value' => 50, 'min_order' => 0, 'usage_limit' => 1, 'applies_to' => 'all', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('BOI50', Coupon::firstOrFail()->code);
        auth()->logout();
        $b = $this->book();
        $this->order([['id' => $b->id, 'quantity' => 1]], ['coupon_code' => 'BOI50'])->assertOk();
        $this->assertEquals(50, (float) Order::firstOrFail()->discount_amount);
        $this->order([['id' => $b->id, 'quantity' => 1]], ['coupon_code' => 'BOI50', 'customer_phone' => '01811000009'])->assertStatus(422);
        $this->actingAs($this->admin())->get(route('admin.coupons.index'))->assertOk()->assertSee('BOI50');
        $staff = $this->person(['role' => 'sub_admin']);
        $this->actingAs($staff)->get(route('admin.coupons.index'))->assertForbidden();
    }

    public function test_a_wholesale_buyer_pays_the_tier_price_from_the_smallest_number_of_copies(): void
    {
        $tier = PriceTier::create(['name' => 'লাইব্রেরি', 'discount_percent' => 40, 'min_qty' => 5, 'is_active' => true, 'sort' => 1]);
        $buyer = $this->person();
        $this->actingAs($this->admin())->post(route('admin.price-tiers.assign'), ['member' => $buyer->phone, 'price_tier_id' => $tier->id])->assertSessionHas('success');
        $this->assertSame($tier->id, (int) $buyer->fresh()->price_tier_id);
        $this->get(route('admin.price-tiers.index'))->assertOk()->assertSee($buyer->name);
        $b = $this->book();
        $quote = fn (int $qty) => \App\Support\CartQuote::make([['id' => $b->id, 'quantity' => $qty, 'price' => 300]], ['area' => 'outside'], $buyer->fresh());
        $this->assertEquals(300, $quote(4)->lines[0]['price']);
        $this->assertEquals(180, $quote(5)->lines[0]['price']);
        $this->assertEquals(300, \App\Support\CartQuote::make([['id' => $b->id, 'quantity' => 5]], [], null)->lines[0]['price']);
    }

    public function test_club_membership_opens_e_books_only_after_the_admin_has_approved_it(): void
    {
        $plan = SubscriptionPlan::create(['name' => 'মাসিক', 'slug' => 'monthly', 'price_bdt' => 299, 'price_usd' => 3, 'duration_days' => 30, 'max_devices' => 3, 'unlimited_ebooks' => true, 'is_active' => true]);
        $e = Ebook::create(['title' => 'পাঠ', 'slug' => 'path', 'price' => 100, 'is_free' => false, 'is_active' => true]);
        $u = $this->person();
        $this->get(route('club'))->assertOk()->assertSee('মাসিক')->assertSee('লগইন');
        $this->post(route('club.join'), ['plan_id' => $plan->id])->assertRedirect();
        $this->assertSame(0, UserSubscription::count());

        $ask = ['plan_id' => $plan->id, 'payment_method' => 'bkash', 'transaction_id' => 'AB12CD34'];
        $this->actingAs($u)->post(route('club.join'), $ask)->assertRedirect(route('club'));
        $this->assertFalse(EbookShop::canReadFull($u, $e));
        $this->actingAs($this->person())->post(route('club.join'), $ask)->assertSessionHas('error');

        $sub = UserSubscription::firstOrFail();
        $this->actingAs($u)->post(route('admin.subscriptions.approve', $sub))->assertForbidden();
        $this->actingAs($this->admin())->get(route('admin.subscriptions.index', ['status' => 'pending']))->assertOk()->assertSee('AB12CD34');
        $this->post(route('admin.subscriptions.approve', $sub))->assertSessionHas('success');
        $end = $sub->fresh()->expires_at;
        $this->post(route('admin.subscriptions.approve', $sub))->assertSessionHas('error');
        $this->assertTrue($end->equalTo($sub->fresh()->expires_at));
        $this->assertTrue(EbookShop::canReadFull($u, $e));
        $this->assertFalse(EbookShop::owns($u, $e));          // reading only: no offline copy, no print
        $this->travel(31)->days();
        $this->assertFalse(EbookShop::canReadFull($u, $e));
    }

    public function test_reviews_wait_for_approval_and_then_count_in_the_rating(): void
    {
        $p = $this->product();
        $this->postJson(route('reviews.store'), ['product_id' => $p->id, 'reviewer_name' => 'পাঠক', 'reviewer_email' => 'r@example.test', 'reviewer_phone' => '01811000001', 'rating' => 4, 'comment' => 'মধুটা ভালো লেগেছে'])->assertOk()->assertJson(['pending' => true]);
        $r = Review::firstOrFail();
        $this->get(route('products.show', [$p->type, $p->slug]))->assertOk()->assertDontSee('মধুটা ভালো লেগেছে');
        $this->actingAs($this->admin())->get(route('admin.reviews.index'))->assertOk()->assertSee('মধুটা ভালো লেগেছে');
        $this->post(route('admin.reviews.decide'), ['ids' => [$r->id], 'action' => 'approve']);
        $this->assertEquals(4, (float) $p->fresh()->rating);
        $this->get(route('products.show', [$p->type, $p->slug]))->assertSee('মধুটা ভালো লেগেছে');
    }

    public function test_product_tools_change_many_products_and_bring_a_deleted_one_back(): void
    {
        $this->actingAs($this->admin());
        [$a, $b] = [$this->product(['sku' => 'A1']), $this->product(['title' => 'ঘি', 'sku' => 'B1'])];
        $this->post(route('admin.products.bulk'), ['ids' => [$a->id, $b->id], 'action' => 'price', 'value' => 10])->assertSessionHas('success');
        $this->assertEquals([550, 550], [(float) $a->fresh()->price, (float) $b->fresh()->price]);
        $this->post(route('admin.products.stock.move', $a->id), ['change' => -3, 'note' => 'ভাঙা'])->assertSessionHas('success');
        $this->assertSame(1, $a->fresh()->stock);
        $this->get(route('admin.products.stock', $a->id))->assertOk()->assertSee('ভাঙা');

        $this->delete(route('admin.products.destroy', $a->id));
        $this->assertSoftDeleted('products', ['id' => $a->id]);
        $this->get(route('admin.products.index', ['status' => 'trash']))->assertOk();
        $this->post(route('admin.products.restore', $a->id));
        $this->assertNotNull(Product::find($a->id));

        $csv = "id,title,price,type,stock\n{$b->id},ঘি নতুন,600,grocery,7\n,চাল,80,grocery,20\n,ভুল,abc,grocery,1\n";
        $this->post(route('admin.products.import'), ['sheet' => UploadedFile::fake()->createWithContent('p.csv', $csv)]);
        $this->assertSame(['ঘি নতুন', 7], [$b->fresh()->title, $b->fresh()->stock]);
        $this->assertDatabaseHas('products', ['title' => 'চাল', 'stock' => 20]);
        $this->assertDatabaseMissing('products', ['title' => 'ভুল']);
        $this->get(route('admin.products.export'))->assertOk();
    }

    public function test_products_are_found_by_search_sitemap_and_feed(): void
    {
        $p = $this->product(['cover_image' => 'products/m.webp']);
        $hidden = $this->product(['title' => 'লুকানো মধু', 'is_active' => false]);
        $found = $this->getJson(route('search.suggest', ['q' => 'মধু']))->assertOk()->json('products');
        $this->assertSame([$p->title], array_column($found, 'title'));
        $this->get(route('book.index', ['search' => 'মধু']))->assertOk()->assertSee('foundProducts', false);
        $this->get('/sitemaps/products.xml')->assertOk()->assertSee($p->slug)->assertDontSee($hidden->slug . '<');
        $this->assertStringContainsString('PRODUCT-' . $p->id, (new \App\Http\Controllers\GoogleMerchantController)->feedTsv()->getContent());
    }

    public function test_the_small_pages_open(): void
    {
        CurrencyRate::create(['code' => 'USD', 'name' => 'ডলার', 'symbol' => '$', 'exchange_rate_to_bdt' => 120, 'is_active' => true]);
        foreach (['book-request', 'wholesale', 'shipping.policy', 'club', 'bundles.index', 'products.compare'] as $r) {
            $this->get(route($r))->assertOk();
        }
        $this->get(route('shipping.policy'))->assertSee('৳১২০')->assertSee('siteCurrency', false);
        $this->get(route('kids'))->assertRedirect();
        $this->post(route('book-requests.store'), ['book_title' => 'হারানো বই', 'customer_phone' => '01811000002'])->assertSessionHas('success');
        $this->assertDatabaseHas('book_requests', ['book_title' => 'হারানো বই']);
    }

    public function test_an_article_is_liked_once_per_reader(): void
    {
        $id = DB::table('blog_posts')->insertGetId(['title' => 'লেখা', 'slug' => 'lekha', 'content' => 'কথা', 'author_id' => $this->person()->id, 'status' => 'published', 'mod_status' => 'approved', 'published_at' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson(route('blog.like', $id))->assertOk()->assertJson(['new' => true, 'count' => 1]);
        $this->postJson(route('blog.like', $id))->assertJson(['new' => false, 'count' => 1]);
    }

    public function test_reminders_go_out_once(): void
    {
        $u = $this->person();
        $cart = SavedCart::create(['user_id' => $u->id, 'items' => [['id' => 1, 'title' => 'বই']]]);
        SavedCart::whereKey($cart->id)->toBase()->update(['updated_at' => now()->subDays(2)]);
        $this->artisan('carts:remind')->assertSuccessful();
        $this->assertNotNull($cart->fresh()->reminded_at);

        $p = $this->product(['stock' => 0]);
        $this->postJson(route('stock.alert'), ['item_type' => 'product', 'item_id' => $p->id, 'phone' => '01811000003'])->assertOk();
        $this->artisan('stock:notify');
        $this->assertNull(DB::table('stock_requests')->value('notified_at'));
        $p->update(['stock' => 3]);
        $this->artisan('stock:notify');
        $this->assertNotNull(DB::table('stock_requests')->value('notified_at'));
    }

    public function test_the_log_page_filters_and_exports(): void
    {
        $admin = $this->admin();
        app(\App\Services\AdminAccessService::class);
        \App\Models\AdminActivityLog::create(['user_id' => $admin->id, 'action_type' => 'coupon_create', 'description' => '=কুপন তৈরি', 'ip_address' => '1.1.1.1']);
        \App\Models\AdminActivityLog::create(['user_id' => $admin->id, 'action_type' => 'login', 'description' => 'ঢুকেছেন', 'ip_address' => '1.1.1.1']);
        $this->actingAs($admin)->get('/admin/audit-logs?action=login')->assertRedirect(route('admin.activity-logs', ['action' => 'login']));
        $this->get(route('admin.activity-logs', ['action' => 'login', 'from' => today()->toDateString()]))->assertOk()->assertSee('ঢুকেছেন')->assertDontSee('=কুপন তৈরি');
        $this->assertStringContainsString("'=কুপন", $this->get(route('admin.activity-logs', ['export' => 1]))->streamedContent());
    }
}
