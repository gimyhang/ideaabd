<?php

namespace Tests\Feature;

use App\Models\AdminDashboardSetting;
use App\Models\Order;
use App\Models\OrderAttempt;
use App\Models\User;
use App\Support\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Book\Models\Book;
use Tests\TestCase;

/** What kept orders from coming: hidden payment methods, silent refusals, and pages that did not say why. */
class OrderPathTest extends TestCase
{
    use RefreshDatabase;

    private function book(array $over = []): Book
    {
        return Book::forceCreate($over + ['title' => 'Path Book', 'slug' => 'path-book-' . uniqid(), 'price' => 300, 'is_active' => true, 'stock_quantity' => 10]);
    }

    private function user(string $role, string $status = 'approved', array $over = []): User
    {
        static $n = 0;
        $n++;

        return User::create($over + ['name' => "Path {$n}", 'email' => "path{$n}@example.test", 'phone' => '0177000' . (1000 + $n), 'password' => \Illuminate\Support\Facades\Hash::make('Zx9#Tq!mW4$vLr7'),
            'role' => $role, 'reg_type' => $role, 'reg_status' => $status, 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function order(array $over = []): \Illuminate\Testing\TestResponse
    {
        $book = Book::first() ?? $this->book();

        return $this->postJson(route('cart.checkout'), $over + ['customer_name' => 'Buyer', 'customer_phone' => '01712345678', 'customer_address' => 'Station Road, Rangpur', 'district' => 'outside',
            'payment_method' => 'cod', 'cart_items' => json_encode([['id' => $book->id, 'title' => $book->title, 'price' => 300, 'quantity' => 1]])]);
    }

    private function codOff(): void
    {
        AdminDashboardSetting::updateOrCreate(['key' => 'payment_gateways'], ['value' => ['cod' => ['enabled' => false], 'bkash' => ['enabled' => true, 'number' => '01700000000']]]);
        SiteSetting::clearCache();
    }

    public function test_the_quick_order_form_offers_only_what_the_shop_takes(): void
    {
        $on = $this->get(route('cart'))->assertOk()->getContent();
        $this->assertStringContainsString('data-pay-row="cod"', $on);
        $this->codOff();
        $off = $this->get(route('cart'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-pay-row="cod"', $off);
        $this->assertStringContainsString('data-pay-row="bkash"', $off);
        $this->order()->assertStatus(422);
        $this->order(['payment_method' => 'bkash', 'transaction_id' => 'AB12CD34'])->assertOk();
    }

    public function test_bkash_is_picked_when_cash_on_delivery_is_off(): void
    {
        $picked = fn (string $html) => preg_match_all('/name="payment_method" value="(\w+)"[^>]*\bchecked\b/', $html, $m) ? array_values(array_unique($m[1])) : [];
        $this->assertSame(['cod'], $picked($this->get(route('cart'))->getContent()));
        $this->codOff();
        $this->assertSame(['bkash'], $picked($this->get(route('cart'))->getContent()));
        $this->order(['payment_method' => 'bkash'])->assertStatus(422);   // still not without the TrxID
    }

    public function test_the_admin_is_told_of_books_without_a_price_or_with_blanks(): void
    {
        $full = ['cover_image' => 'c.jpg', 'author_name' => 'Writer', 'description' => 'About', 'page_count' => 90, 'category_id' => \Modules\Book\Models\Category::create(['name' => 'C', 'slug' => 'c-gap', 'is_active' => true])->id];
        $this->book($full + ['title' => 'Complete One']);
        $free = $this->book($full + ['title' => 'Priceless One', 'price' => 0]);
        $this->book($full + ['title' => 'Hard Only', 'price' => 0, 'hardcover_price' => 400]);
        $bare = $this->book(['title' => 'Bare One']);
        $this->book(['title' => 'Hidden One', 'price' => 0, 'is_active' => false]);
        $this->assertSame(['price' => 1, 'info' => 1], \App\Support\ShopGaps::bookCounts());
        $this->assertSame(['প্রচ্ছদ', 'লেখক', 'বইয়ের পরিচিতি', 'বিভাগ', 'পৃষ্ঠাসংখ্যা'], \App\Support\ShopGaps::lacks($bare->fresh()));

        $this->actingAs($this->user('admin'));
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('দাম ছাড়া বই')->assertSee('তথ্য কম থাকা বই')->assertSee('id="dashboardBookGaps"', false);
        $titles = fn (string $what) => $this->get(route('admin.books', ['missing' => $what, 'is_active' => 1]))->assertOk()->viewData('books')->pluck('title')->sort()->values()->all();
        $this->assertSame(['Priceless One'], $titles('price'));
        $this->assertSame(['Bare One'], $titles('info'));
        foreach (['cover', 'author', 'about', 'category', 'pages'] as $k) {
            $this->assertSame(['Bare One'], $titles($k), $k);
        }

        $free->update(['price' => 250]);   // the notice goes as soon as the price is there
        $this->assertSame(0, \App\Support\ShopGaps::bookCounts()['price']);
    }

    public function test_a_new_order_is_on_the_dashboard_at_the_very_first_look(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();      // leaves an older copy, in the cache and on disk
        auth()->logout();
        $this->book(['title' => 'Coming Soon', 'stock_quantity' => 0, 'stock_status' => 'pre_order']);
        $this->order()->assertOk();
        $number = Order::sole()->order_number;
        \Illuminate\Support\Facades\Cache::flush();                             // hours later: only the copy on disk could be left
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee($number);
        $this->assertSame(1, app(\App\Services\AdminDashboardService::class)->getPendingAlerts()['orders']);
    }

    public function test_a_pre_order_says_how_many_days_after_the_order_it_comes(): void
    {
        $this->travelTo('2026-12-30 10:00:00');
        $fish = \App\Models\Product::forceCreate(['title' => 'Fish', 'slug' => 'fish', 'type' => 'grocery', 'price' => 550, 'stock' => 0, 'stock_status' => 'pre_order', 'is_active' => true, 'lead_min' => 3, 'lead_max' => 4]);
        $this->get('/grocery')->assertOk()->assertSee('অর্ডারের ৩-৪ দিন পর আসবে');
        $this->get(route('products.show', ['type' => 'grocery', 'slug' => 'fish']))->assertOk()->assertSee('অর্ডারের ৩-৪ দিন পর');
        $this->order(['cart_items' => json_encode([['id' => $fish->id, 'type' => 'grocery', 'title' => 'Fish', 'price' => 550, 'quantity' => 1]])])->assertOk();
        $due = '২ জানুয়ারি ২০২৭ থেকে ৩ জানুয়ারি ২০২৭';
        $this->assertSame($due, Order::sole()->lineItems()[0]['arrives']);

        $this->actingAs($this->user('admin'));
        $this->get(route('admin.ecommerce-orders'))->assertOk()->assertSee($due);
        $this->get(route('admin.products.edit', $fish->id))->assertOk()->assertSee('name="lead_min"', false);
        $fish->update(['available_on' => '2027-02-01']);      // a day that is still ahead goes first
        $this->assertSame('১ ফেব্রুয়ারি ২০২৭', $fish->fresh()->arrivalText());
    }

    public function test_a_refused_order_is_left_for_the_shop_to_call_back(): void
    {
        $this->order(['customer_address' => 'Rangpur'])->assertStatus(422);
        $this->order(['district' => 'dhaka'])->assertStatus(422)->assertJsonPath('area', 'outside');
        $try = OrderAttempt::sole();
        $this->assertSame([2, '01712345678', 'Path Book'], [$try->tries, $try->phone, $try->items[0]['title']]);

        $admin = $this->user('admin');
        $this->actingAs($admin)->get(route('admin.ecommerce-orders'))->assertOk()->assertSee('অর্ডার করতে গিয়ে আটকেছেন')->assertSee('01712345678');
        $this->post(route('admin.ecommerce-orders.attempt', $try))->assertSessionHas('success');
        $this->assertNotNull($try->fresh()->handled_at);
        auth()->logout();

        // whoever gets through later needs no call
        $this->order(['customer_address' => 'x'])->assertStatus(422);
        $this->order()->assertOk();
        $this->assertSame([0, Order::sole()->id], [OrderAttempt::open()->count(), (int) OrderAttempt::latest('id')->first()->order_id]);
    }

    public function test_someone_waiting_for_approval_as_a_seller_may_buy_but_gets_no_dashboard(): void
    {
        $waiting = $this->user('seller', 'pending');
        $this->actingAs($waiting);
        $this->order()->assertOk();
        $this->assertNotSame(200, $this->get('/seller/dashboard')->status());
        $this->actingAs($this->user('seller', 'approved', ['is_active' => false]));
        $this->assertNotSame(200, $this->order(['customer_phone' => '01799999999'])->status());
    }

    public function test_the_admin_sees_that_cash_on_delivery_is_off_and_what_has_no_price(): void
    {
        $this->book(['title' => 'No Price', 'price' => 0]);
        $this->codOff();
        $this->actingAs($this->user('admin'))->get(route('admin.ecommerce-orders'))->assertOk()->assertSee('ক্যাশ অন ডেলিভারি')->assertSee('দাম ছাড়া বই')->assertSee('No Price');
    }

    public function test_a_book_without_a_price_asks_for_a_call_instead_of_failing_at_the_checkout(): void
    {
        $book = $this->book(['price' => 0]);
        $this->get('/books/' . $book->slug)->assertOk()->assertSee('দাম জানতে ফোন করুন')->assertDontSee('btn-lg flex-fill rounded-3 fw-semibold', false);
    }

    public function test_an_error_inside_the_seller_part_does_not_take_the_registration_page_down(): void
    {
        $seller = $this->user('seller', 'approved', ['approved_at' => now()]);
        \Illuminate\Support\Facades\Schema::dropIfExists('seller_pay_plans');
        $this->actingAs($this->user('admin'))->get(route('admin.registrations.show', $seller))->assertOk()->assertSee($seller->name);
    }
}
