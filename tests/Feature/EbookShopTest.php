<?php

namespace Tests\Feature;

use App\Http\Middleware\GuestPageCache;
use App\Models\Order;
use App\Models\User;
use App\Models\UserEbookLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Author\Models\Author;
use Modules\Book\Models\Category;
use Modules\Ebook\Models\Ebook;
use Modules\Review\Models\Review;
use Tests\TestCase;

/** /ebooks: filters, search, prices, the order rules of e-books, and reader reviews. */
class EbookShopTest extends TestCase
{
    use RefreshDatabase;

    private const FILE = 'ebook-test/book.pdf';

    /** Data of the last catalogue page. */
    private array $data = [];

    protected function setUp(): void
    {
        parent::setUp();
        $path = storage_path('app/' . self::FILE);
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, "%PDF-1.4\n" . str_repeat('x', 400));
        $this->withoutMiddleware(GuestPageCache::class);
        // the page is minified on its way out, so its data is picked up when the view is made
        \Illuminate\Support\Facades\View::composer('ebook::frontend.index', function ($v) { $this->data = $v->getData(); });
        \Illuminate\Support\Facades\Cache::flush();
    }

    protected function tearDown(): void
    {
        @unlink(storage_path('app/' . self::FILE));
        @rmdir(storage_path('app/ebook-test'));
        parent::tearDown();
    }

    private function ebook(string $title, array $over = []): Ebook
    {
        return Ebook::forceCreate(array_merge([
            'title' => $title, 'slug' => \Illuminate\Support\Str::slug($title) ?: 'eb-' . md5($title), 'price' => 100, 'is_active' => true,
            'file_path' => self::FILE, 'file_type' => 'pdf', 'author_name' => 'Karim Uddin',
        ], $over));
    }

    private function user(string $role = 'user'): User
    {
        $n = User::count() + 1;

        return User::create([
            'name' => "U$n", 'email' => "u$n@eb.test", 'phone' => '0171000' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'password' => 'Zx9#Tq!mW4$vLr7', 'role' => $role, 'reg_type' => $role, 'reg_status' => 'approved', 'is_active' => true,
            'email_verified_at' => now(), 'phone_verified_at' => now(),
        ]);
    }

    private function titles(string $url): array
    {
        $this->get($url)->assertOk();

        return $this->data['ebooks']->pluck('title')->all();
    }

    private function buy(array $ids, array $over = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('cart.checkout'), array_merge([
            'customer_name' => 'Reader', 'customer_phone' => '01712345678', 'payment_method' => 'bkash',
            'bkash_trx_id' => 'TRX12345AB', 'sender_number' => '01712345678', 'transaction_id' => 'TRX12345AB',
            'cart_items' => json_encode(array_map(fn ($id) => ['id' => is_int($id) ? 'ebook_' . $id : $id, 'title' => 'x', 'price' => 1, 'quantity' => 5, 'type' => 'ebook'], $ids)),
        ], $over));
    }

    // ── catalogue ──

    public function test_addresses_with_arrays_do_not_break_the_page(): void
    {
        $this->ebook('One');
        $this->get('/ebooks?search[]=a')->assertOk();
        $this->get('/ebooks?category[]=a&sort[]=x&price[]=free')->assertOk();
    }

    public function test_price_and_format_are_separate_filters_and_old_addresses_still_work(): void
    {
        $this->ebook('Free Pdf', ['price' => 0]);
        $this->ebook('Paid Pdf');
        $this->ebook('Sale Epub', ['discount_price' => 60, 'file_type' => 'epub']);
        $this->ebook('Given Away', ['discount_price' => 0]);

        $this->assertEqualsCanonicalizing(['Free Pdf', 'Given Away'], $this->titles('/ebooks?price=free'));
        $this->assertEqualsCanonicalizing(['Free Pdf', 'Given Away'], $this->titles('/ebooks?format=free'));
        $this->assertSame(['Sale Epub'], $this->titles('/ebooks?price=sale'));
        $this->assertSame(['Sale Epub'], $this->titles('/ebooks?discount_min=1'));
        $this->assertSame(['Paid Pdf'], $this->titles('/ebooks?price=paid&format=pdf&search=paid'));
    }

    public function test_menu_numbers_follow_the_other_filters_and_name_every_category_and_author(): void
    {
        $top = Category::forceCreate(['name' => 'Fiction', 'slug' => 'fiction', 'is_active' => true]);
        $mid = Category::forceCreate(['name' => 'Novel', 'slug' => 'novel', 'parent_id' => $top->id, 'is_active' => true]);
        $deep = Category::forceCreate(['name' => 'Psychological', 'slug' => 'psychological', 'parent_id' => $mid->id, 'is_active' => true]);
        $writer = Author::forceCreate(['name' => 'Linked Writer', 'slug' => 'linked-writer']);
        $this->ebook('Deep Free', ['category_id' => $deep->id, 'price' => 0, 'author_name' => 'Typed Only']);
        $this->ebook('Top Paid', ['category_id' => $top->id, 'author_id' => $writer->id, 'author_name' => null]);

        $res = $this->get('/ebooks?category=psychological')->assertOk();
        $menus = collect($this->data['menus'])->keyBy('key');
        $this->assertSame('Psychological', $menus['category']['value']);
        $this->assertContains('Psychological', array_column($menus['category']['items'], 'name'));
        $this->assertSame(['Typed Only' => 1], collect($menus['author']['items'])->where('val', '!=', '')->pluck('count', 'name')->all());
        $price = collect($menus['price']['items'])->pluck('count', 'val');
        $this->assertSame([1, 0], [$price['free'], $price['paid']]);

        $this->assertEqualsCanonicalizing(['Deep Free', 'Top Paid'], $this->titles('/ebooks?category=fiction'));
        $this->get('/ebooks')->assertOk();
        $names = array_column(collect($this->data['menus'])->firstWhere('key', 'author')['items'], 'name');
        $this->assertContains('Linked Writer', $names);
        $this->assertContains('Typed Only', $names);
        $this->assertSame(['Deep Free'], $this->titles('/ebooks?author=' . urlencode('Typed Only')));
    }

    public function test_search_reads_both_spellings_other_people_and_treats_percent_as_a_letter(): void
    {
        $this->ebook("\u{09AA}\u{09DC}\u{09BE}", ['slug' => 'pora']);                     // পড়া, one-piece ড়
        $this->ebook('Other', ['translator_name' => 'Anika Translator', 'description' => 'about rivers']);

        $this->assertCount(1, $this->titles('/ebooks?search=' . urlencode("\u{09AA}\u{09A1}\u{09BC}\u{09BE}")));   // two-piece ড়
        $this->assertSame(['Other'], $this->titles('/ebooks?search=anika'));
        $this->assertSame(['Other'], $this->titles('/ebooks?search=rivers'));
        $this->assertSame([], $this->titles('/ebooks?search=' . urlencode('%')));
        $this->titles('/ebooks?search=' . urlencode('anika zzzz'));
        $this->assertNotEmpty($this->data['near']);
    }

    public function test_price_order_uses_what_the_reader_pays(): void
    {
        $this->ebook('Mid', ['price' => 80]);
        $this->ebook('Free By Discount', ['price' => 500, 'discount_price' => 0]);
        $this->ebook('Cut', ['price' => 300, 'discount_price' => 50]);

        $this->assertSame(['Free By Discount', 'Cut', 'Mid'], $this->titles('/ebooks?sort=price_low'));
        $this->assertSame(['Mid', 'Cut', 'Free By Discount'], $this->titles('/ebooks?sort=price_high'));
    }

    public function test_the_shop_front_shows_each_book_once(): void
    {
        $url = fn ($e) => 'href="' . route('ebook.show', $e->slug) . '"';
        $few = collect(range(1, 3))->map(fn ($i) => $this->ebook("Few $i"));
        $this->get('/ebooks')->assertOk();
        $this->assertCount(3, $this->data['wide']);

        $all = $few->concat(collect(range(1, 27))->map(fn ($i) => $this->ebook("Many $i", ['sales_count' => $i, 'price' => $i % 5 ? 100 : 0])));
        $res = $this->get('/ebooks')->assertOk();
        $ids = collect($this->data['shelves'])->flatMap(fn ($s) => $s['books']->pluck('id'))->push($this->data['spotlight']->id);
        $this->assertSame($ids->count(), $ids->unique()->count());
        $best = collect($this->data['shelves'])->firstWhere('label', 'বেশি বিক্রি');
        $this->assertTrue($best['books']->every(fn ($b) => $b->sales_count > 0 && !$b->is_free));
        $this->assertStringContainsString($url($all->last()), $res->getContent());
    }

    public function test_pages_past_the_end_and_unknown_categories(): void
    {
        $this->ebook('Only');
        $this->get('/ebooks?sort=latest&page=9')->assertRedirect();
        $this->get('/ebooks?category=no-such')->assertNotFound();
        $this->get('/ebooks?publisher=no-such')->assertNotFound();
        $this->get('/ebooks/no-such-book')->assertNotFound();
    }

    public function test_search_engines_get_one_address_per_filter_and_none_for_mixes(): void
    {
        Category::forceCreate(['name' => 'Poetry', 'slug' => 'poetry', 'is_active' => true]);
        $this->ebook('Poem', ['category_id' => Category::first()->id, 'price' => 0]);

        $one = $this->get('/ebooks?category=poetry')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<title>[^<]*Poetry#', $one);
        $this->assertMatchesRegularExpression('#rel="canonical" href="[^"]*/ebooks\?category=poetry"#', $one);
        $this->assertSame(1, substr_count($one, '<main'));

        $mix = $this->get('/ebooks?category=poetry&price=free')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#name="robots"[^>]*noindex#', $mix);
    }

    public function test_suggestions_are_answered_as_json(): void
    {
        $this->ebook('River Book');
        $this->getJson('/ebooks?search=river')->assertOk()->assertJsonPath('results.0.title', 'River Book')->assertJsonPath('results.0.price_text', '৳১০০');
        $this->getJson('/ebooks?search=r')->assertOk()->assertJsonCount(0, 'results');
    }

    // ── book page ──

    public function test_a_pre_order_cannot_be_read_before_its_day(): void
    {
        $e = $this->ebook('Soon', ['price' => 0, 'is_preorder' => true, 'preorder_release_date' => now()->addWeek()]);
        $user = $this->user();
        $this->actingAs($user)->get(route('ebook.show', $e->slug))->assertOk()->assertSee('প্রি-অর্ডার');
        $this->get(route('ebook.read', $e->slug))->assertRedirect();

        $e->update(['preorder_release_date' => now()->subDay()]);
        $this->get(route('ebook.read', $e->slug))->assertOk();
    }

    public function test_the_book_page_without_cover_pages_or_sample(): void
    {
        $e = $this->ebook('Plain Book');
        $html = $this->get(route('ebook.show', $e->slug))->assertOk()
            ->assertSee('/ebooks/plain-book/share.png"', false)->assertSee('ebook-shop.js', false)
            ->assertSee('এই বইয়ের নমুনা এখনো দেওয়া হয়নি')->assertDontSee('<span>পৃষ্ঠা</span>', false)->getContent();
        $this->assertDoesNotMatchRegularExpression('/name="rating"[^>]*checked/', $html);
        $this->assertStringContainsString('eb-board', $html);

        if (function_exists('imagettftext')) {
            $this->get(route('ebook.share-image', $e->slug))->assertOk()->assertHeader('Content-Type', 'image/png');
        }
    }

    // ── ordering ──

    public function test_a_guest_is_asked_to_sign_in_before_buying_an_ebook(): void
    {
        $e = $this->ebook('Buy Me');
        $this->buy([$e->id])->assertUnauthorized()->assertJsonPath('login', route('login'));
        $this->assertSame(0, Order::count());

        $this->get(route('login', ['redirect_to' => '/ebooks/buy-me']))->assertOk();
        $this->assertStringEndsWith('/ebooks/buy-me', (string) session('url.intended'));
        session()->forget('url.intended');
        $this->get(route('login', ['redirect_to' => 'https://evil.example/x']))->assertOk();
        $this->assertStringNotContainsString('evil.example', (string) session('url.intended'));
    }

    public function test_an_ebook_order_needs_no_address_and_is_one_copy_without_delivery_charge(): void
    {
        $e = $this->ebook('Buy Me', ['discount_price' => 70]);
        $res = $this->actingAs($this->user())->buy([$e->id, $e->id])->assertOk();
        $this->get($res->json('redirect'))->assertOk()->assertSee('tab=digitalServices', false);

        $o = Order::sole();
        $this->assertSame([1, 70.0], [(int) $o->quantity, (float) $o->total_amount]);
        $this->assertNotSame('paid', $o->payment_status);
        $this->assertFalse(\App\Support\EbookShop::owns(User::find($o->user_id), $e));      // not before the admin has checked the payment
    }

    public function test_orders_that_cannot_be_fulfilled_are_refused(): void
    {
        $user = $this->user();
        $this->actingAs($user);
        $off = $this->ebook('Switched Off', ['is_active' => false]);
        $none = $this->ebook('No File', ['file_path' => 'ebook-test/missing.pdf']);
        $mine = $this->ebook('Mine');
        UserEbookLibrary::create(['user_id' => $user->id, 'ebook_id' => $mine->id, 'access_type' => 'purchased', 'is_active' => true]);
        $ok = $this->ebook('Fine');

        foreach ([$off, $none, $mine] as $e) {
            $this->buy([$e->id])->assertUnprocessable();
        }
        $this->buy([$ok->id], ['payment_method' => 'cod'])->assertUnprocessable();
        $this->assertSame(0, Order::count());
    }

    // ── reviews ──

    public function test_a_review_waits_for_the_admin_and_each_reader_writes_one(): void
    {
        $e = $this->ebook('Reviewed');
        $user = $this->user();
        $this->actingAs($user);
        $send = fn (array $d = []) => $this->postJson(route('reviews.store'), $d + ['ebook_id' => $e->id, 'comment' => 'A thoughtful line', 'rating' => 4]);

        $this->postJson(route('reviews.store'), ['ebook_id' => $e->id, 'comment' => 'No stars'])->assertJsonValidationErrors('rating');
        $send()->assertOk()->assertJson(['success' => true, 'pending' => true]);
        $send()->assertUnprocessable();
        $review = Review::sole();
        $this->assertFalse((bool) $review->is_approved);
        $this->get(route('ebook.show', $e->slug))->assertDontSee('A thoughtful line');

        $this->post(route('admin.ebooks.review', $review->id), ['do' => 'approve']);        // a reader cannot approve their own
        $this->assertFalse((bool) $review->fresh()->is_approved);

        $admin = $this->user('admin');
        $this->actingAs($admin)->get(route('admin.ebooks'))->assertOk()->assertSee('A thoughtful line')->assertSee('নমুনা নেই');
        $this->post(route('admin.ebooks.review', $review->id), ['do' => 'approve'])->assertRedirect();
        $this->assertTrue((bool) $review->fresh()->is_approved);

        UserEbookLibrary::create(['user_id' => $user->id, 'ebook_id' => $e->id, 'access_type' => 'purchased', 'is_active' => true]);
        $this->get(route('ebook.show', $e->slug))->assertSee('A thoughtful line')->assertSee('বইটি নিয়েছেন');
    }

    public function test_a_guest_review_keeps_the_name_and_waits_too(): void
    {
        $e = $this->ebook('Guest Reviewed');
        $send = fn () => $this->postJson(route('reviews.store'), ['ebook_id' => $e->id, 'comment' => 'From a guest', 'rating' => 5, 'reviewer_name' => 'Rafi']);
        $send()->assertOk()->assertJson(['pending' => true]);
        $send()->assertUnprocessable();
        $this->assertSame(['Rafi', false], [Review::sole()->reviewer_name, (bool) Review::sole()->is_approved]);
    }

    public function test_the_reader_offers_the_next_books_and_the_ways_through_the_book(): void
    {
        $open = $this->ebook('Open Book', ['price' => 0]);
        $this->ebook('Next Book');
        $this->ebook('Hidden Book', ['is_active' => false]);
        $page = $this->actingAs($this->user())->get(route('ebook.read', $open->slug))->assertOk();
        $page->assertSee('Next Book')->assertDontSee('Hidden Book');
        foreach (['btn-back-jump', 'jumpForm', 'hit-bar', 'zen-out', 'endModal', 'page-tip', 'hl-tools', 'noteForm'] as $id) {
            $page->assertSee('id="' . $id . '"', false);
        }
        foreach (['ebook-nav.js', 'ebook-highlights.js', 'ebook-listen.js'] as $js) {
            $page->assertSee($js, false);
        }
    }
}
