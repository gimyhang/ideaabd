<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Support\SiteMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Book\Models\Book;
use Modules\Book\Models\Category;
use Tests\TestCase;

/** The "বিষয়" menu: what it lists, and that every number and link in it is true on the page behind it. */
class SubjectMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutMiddleware(\App\Http\Middleware\GuestPageCache::class); // the lists are read again after each change
        Category::query()->forceDelete();
    }

    private function subject(string $name, array $a = []): Category
    {
        static $n = 0;

        return Category::create($a + ['name' => $name, 'slug' => 'subject-' . (++$n), 'is_active' => true]);
    }

    private function book(?Category $c, array $a = []): Book
    {
        static $n = 0;
        $n++;

        return Book::create($a + ['title' => "বই {$n}", 'slug' => "menu-book-{$n}", 'price' => 200, 'category_id' => $c?->id, 'is_active' => true, 'stock_quantity' => 5]);
    }

    private function total(array $query): int
    {
        $html = $this->get(route('book.index', $query))->assertOk()->getContent();
        $this->assertSame(1, preg_match('~([০-৯]+)টি বই</span>~u', $html, $m), 'the list says how many books it has');

        return (int) \App\Support\Bn::latin($m[1]);
    }

    public function test_menu_lists_book_subjects_and_the_categories_of_every_shop(): void
    {
        $this->book($this->subject('উপন্যাস'));
        ProductCategory::query()->delete();
        foreach (Product::TYPES as $type => $x) {
            Product::ensureStarterCategories($type);
        }
        $page = $this->get('/books')->assertOk()->assertSee('data-subject-menu', false)->assertSee('data-subject-menu-mobile', false);
        foreach (['উপন্যাস', 'মোবাইল', 'কলম', 'রান্নাঘর', 'মসলা'] as $name) {
            $page->assertSee($name);
        }
        $page->assertSee(route('products.stationery', ['category' => 'stationery-pen']), false)
            ->assertSee(route('products.grocery', ['category' => 'grocery-spices']), false)
            ->assertDontSee('Loading...')->assertDontSee('>Pen<', false);
        $this->get(route('products.stationery', ['category' => 'stationery-pen']))->assertOk()->assertSee('কলম');
    }

    public function test_every_number_in_the_menu_is_the_number_on_its_page(): void
    {
        $novel = $this->subject('উপন্যাস');
        $old = $this->subject('চিরায়ত উপন্যাস', ['parent_id' => $novel->id]);
        $twice = $this->subject('উপন্যাস ');
        $essay = $this->subject('প্রবন্ধ-নিবন্ধ');
        $essay2 = $this->subject('প্রবন্ধ');
        $this->subject('খালি বিষয়');
        foreach ([$novel, $novel, $old, $twice, $essay, $essay2, $essay2] as $c) {
            $this->book($c);
        }
        $this->book($novel, ['is_active' => false]);
        $this->book($essay, ['sub_category_name' => 'উপন্যাস']); // a word elsewhere on the book does not move it

        $menu = collect(SiteMenu::data()['subjects']);
        $this->assertSame(['উপন্যাস', 'প্রবন্ধ-নিবন্ধ'], $menu->pluck('name')->sort()->values()->all());
        $this->assertSame([4, 4], $menu->pluck('count')->all());
        $this->assertSame('চিরায়ত উপন্যাস', $menu->firstWhere('slug', $novel->slug)['children'][0]['name']);
        foreach ($menu as $s) {
            foreach ([$s, ...$s['children']] as $row) {
                $this->assertSame($row['count'], $this->total(['category' => $row['slug']]), $row['name']);
            }
        }
        $this->assertSame(4, $this->total(['category' => $essay2->slug]), 'the other spelling opens the same list');
    }

    public function test_a_subject_whose_parent_is_hidden_stays_in_the_menu(): void
    {
        $parent = $this->subject('লুকানো', ['is_active' => false]);
        $this->book($this->subject('ভ্রমণ', ['parent_id' => $parent->id]));
        $this->assertSame(['ভ্রমণ'], array_column(SiteMenu::data()['subjects'], 'name'));
    }

    public function test_admin_order_comes_first_and_a_change_shows_at_once(): void
    {
        $a = $this->subject('কবিতা', ['sort_order' => 2]);
        $b = $this->subject('নাটক', ['sort_order' => 1]);
        $this->book($a);
        $this->book($a);
        $this->book($b);
        $this->assertSame(['নাটক', 'কবিতা'], array_column(SiteMenu::data()['subjects'], 'name'));
        $a->update(['name' => 'ছড়া', 'sort_order' => 0]);
        $this->assertSame(['ছড়া', 'নাটক'], array_column(SiteMenu::data()['subjects'], 'name'));
    }

    public function test_an_empty_shop_still_shows_its_subjects(): void
    {
        $this->subject('বিবিধ');
        $this->assertSame(['বিবিধ'], array_column(SiteMenu::data()['subjects'], 'name'));
    }

    public function test_a_database_error_is_not_remembered(): void
    {
        $this->book($this->subject('দর্শন'));
        $this->assertCount(1, SiteMenu::data()['subjects']);
        SiteMenu::flush();
        $down = true;
        DB::connection()->beforeExecuting(function () use (&$down) {
            if ($down) {
                throw new \RuntimeException('database is away');
            }
        });
        $this->assertSame(['দর্শন'], array_column(SiteMenu::data()['subjects'], 'name'), 'the last good menu is shown');
        $this->assertNull(Cache::get(SiteMenu::CACHE_KEY));
        $down = false;
    }

    public function test_unknown_subject_and_unknown_offer_are_missing_pages(): void
    {
        $this->get('/books?category=nei-emon-bishoy')->assertNotFound();
        $this->get('/books?filter=kichu-na')->assertNotFound();
        $this->get('/books?category=pshcimbnger-bi')->assertRedirect(route('book.index', ['filter' => 'west-bengal']));
        $this->book(null, ['sub_category_name' => 'ভূতের গল্প']);
        $this->assertSame(1, $this->total(['category' => 'ভূতের গল্প']));
    }

    public function test_bindings_and_offers_open_the_right_books(): void
    {
        $c = $this->subject('গল্প');
        $this->book($c, ['cover_type' => 'paperback']);
        $this->book($c, ['cover_type' => 'hardcover', 'ekushey_category' => 'boimela_2026']);
        $this->book($c, ['cover_type' => 'both', 'price' => 100, 'discount_price' => 70]);
        $this->book($c, ['cover_type' => 'hardcover', 'price' => 100, 'discount_price' => 95, 'country' => 'India', 'language' => 'Bengali']);
        $this->book($c, ['cover_type' => 'hardcover', 'price' => 2000]);
        $this->assertSame(2, $this->total(['format' => 'paperback']));
        $this->assertSame(4, $this->total(['format' => 'hardcover']));
        $want = ['boimela-2026' => 1, 'mega-discount' => 1, 'discounted' => 2, 'west-bengal' => 1, 'free-shipping' => 1];
        $menu = SiteMenu::data();
        $this->assertSame($want, array_column($menu['offers'], 'count', 'filter'));
        $this->assertSame(['paperback' => 2, 'hardcover' => 4], array_column($menu['bindings'], 'count', 'format'));
        foreach ($want as $filter => $n) {
            $this->assertSame($n, $this->total(['filter' => $filter]), $filter);
        }
        $this->get('/books?filter=boimela-2026')->assertSee('বইমেলা ২০২৬ এর বই');
        $this->get('/')->assertDontSee('pshcimbnger-bi')->assertDontSee('filter=pre_order');
    }

    public function test_each_list_has_its_own_heading_title_and_canonical(): void
    {
        $c = $this->subject('ভৌগলিক ইতিহাস');
        $twin = $this->subject('ভৌগোলিক ইতিহাস');
        $this->book($c);
        $html = $this->get(route('book.index', ['category' => $twin->slug]))->assertOk()->getContent();
        $this->assertStringContainsString('<title>ভৌগোলিক ইতিহাস বিষয়ের বই', $html);
        $this->assertMatchesRegularExpression('~rel="canonical" href="[^"]*/books\?category=' . $c->slug . '"~', $html);
        $this->assertStringContainsString('১টি বই এক জায়গায়', $html);
        $best = $this->get('/books?sort=bestselling')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~<h1[^>]*>\s*বেস্টসেলার বই~u', $best);
        $this->assertStringContainsString('/books?sort=bestselling"', $best);
        $this->assertMatchesRegularExpression('~rel="canonical" href="[^"?]*/books"~', $this->get('/books?sort=price_low&category=' . $c->slug)->getContent());
    }

    public function test_on_a_subject_page_only_the_subjects_key_is_active(): void
    {
        $c = $this->subject('বিজ্ঞান');
        $this->book($c);
        $bar = fn (string $url) => preg_match_all('~<a class="nav-link site-nav__link([^"]*)"~', $this->get($url)->getContent(), $m) ? count(array_filter($m[1], fn ($x) => str_contains($x, 'is-active'))) : 0;
        $this->assertSame(1, $bar('/books'));
        $this->assertSame(1, $bar('/books?category=' . $c->slug));
    }

    public function test_names_are_put_right_in_the_database_without_changing_addresses(): void
    {
        ProductCategory::query()->delete();
        ProductCategory::create(['type' => 'stationery', 'name' => 'Pen', 'slug' => 'stationery-pen', 'is_active' => true]);
        ProductCategory::create(['type' => 'stationery', 'name' => 'My Bags', 'slug' => 'stationery-bag', 'is_active' => true]);
        $c = $this->subject('উঠতি বয়সীদের গনিত');
        (require database_path('migrations/2026_12_31_000002_menu_names_in_bangla.php'))->up();
        $this->assertSame(['stationery-bag' => 'My Bags', 'stationery-pen' => 'কলম'], ProductCategory::orderBy('slug')->pluck('name', 'slug')->all());
        $this->assertSame('উঠতি বয়সীদের গণিত', $c->fresh()->name);
        $this->assertSame($c->slug, $c->fresh()->slug);
    }
}
