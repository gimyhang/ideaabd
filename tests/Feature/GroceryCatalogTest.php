<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Support\CartQuote;
use App\Support\ShopCatalog;
use App\Support\ShopNotes;
use App\Support\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The shop page, the product form and the admin list behind it: what may be seen, bought, changed and undone. */
class GroceryCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        SiteSetting::clearCache();
    }

    private function item(string $title, array $x = []): Product
    {
        return Product::create($x + ['type' => 'grocery', 'title' => $title, 'price' => 150, 'stock' => 20, 'stock_status' => 'in_stock', 'is_active' => true]);
    }

    private function person(string $role = 'admin', array $x = []): User
    {
        return User::create($x + ['name' => $role, 'email' => $role . '@example.test', 'phone' => '0175000' . random_int(1000, 9999), 'password' => 'Zx9#Tq!mW4$vLr7', 'role' => $role, 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    /** @return string[] titles of the cards this address shows */
    private function shows(array $q): array
    {
        $r = Request::create('/grocery', 'GET', $q);

        return (new ShopCatalog('grocery', $r))->page($r)['list']->pluck('title')->all();
    }

    public function test_only_what_can_be_sold_is_shown_and_counted(): void
    {
        $this->item('পুরোনো দুধ', ['expires_on' => now()->subDay()]);
        $this->item('আজকের দুধ', ['expires_on' => now()]);
        $this->item('ফুরানো ডাল', ['stock' => 0]);
        $this->item('বন্ধ ডাল', ['stock_status' => 'out_of_stock']);
        $this->item('আগাম আম', ['stock' => 0, 'stock_status' => 'pre_order']);
        $this->get('/grocery')->assertOk()->assertDontSee('পুরোনো দুধ')->assertSee('ফুরানো ডাল')->assertSee('৪টি পণ্য');
        $this->assertEqualsCanonicalizing(['আজকের দুধ', 'আগাম আম'], $this->shows(['in_stock' => '1']));
    }

    public function test_wrong_addresses_are_404_and_odd_input_does_no_harm(): void
    {
        $cat = ProductCategory::where('slug', 'grocery-spices')->firstOrFail();
        $a = $this->item('হলুদ', ['category_id' => $cat->id, 'price' => 200, 'discount_price' => 120]);
        $this->item('মরিচ', ['price' => 300]);
        foreach (['page=2', 'category=nosuch', "category={$cat->id}abc"] as $q) {
            $this->get('/grocery?' . $q)->assertNotFound();
        }
        $this->get('/grocery?category[]=1&q[]=x&sort[]=y&page[]=2&min_price[]=1&brand=a')->assertOk();
        $this->get("/grocery?category={$cat->slug}")->assertOk()->assertSee('হলুদ')->assertDontSee('মরিচ')->assertSee('BreadcrumbList', false);
        $this->assertSame([], $this->shows(['q' => '%']));
        $this->assertSame(['হলুদ'], $this->shows(['min_price' => '১৩০', 'max_price' => '100']));      // the price paid; turned round when the wrong way about
        $this->assertCount(2, $this->shows(['min_price' => 'abc']));
        // a hidden category does not hide its goods
        $cat->update(['is_active' => false]);
        $this->get('/grocery?category=others')->assertOk()->assertSee('হলুদ');
        // the old address of a renamed product still leads to it
        $old = $a->slug;
        $a->update(['slug' => 'holud-new']);
        $this->get("/products/grocery/{$old}")->assertStatus(301)->assertRedirect(route('products.show', ['grocery', 'holud-new']));
    }

    public function test_search_understands_other_words_and_small_slips(): void
    {
        $this->item('মিনিকেট চাল', ['barcode' => '8901234567890']);
        $this->item('সয়াবিন তেল');
        $this->assertSame(['মিনিকেট চাল'], $this->shows(['q' => 'rice']));
        $this->assertSame(['মিনিকেট চাল'], $this->shows(['q' => '8901234567890']));
        $this->get('/grocery?q=' . urlencode('মিনিকেড'))->assertOk()->assertSee('sf-meant', false)->assertSee('মিনিকেট চাল');
        $this->get('/grocery?q=qqqqqq')->assertOk()->assertSee('পাওয়া যায়নি')->assertSee('এগুলো দেখতে পারেন');
        $this->getJson('/products/find/grocery?q=chal')->assertOk()->assertJsonPath('items.0.title', 'মিনিকেট চাল');
        $this->getJson('/products/count/grocery?q=' . urlencode('তেল'))->assertOk()->assertJson(['count' => 1]);
    }

    public function test_sizes_share_a_card_and_filters_read_pack_and_marks(): void
    {
        foreach ([[1, 80], [5, 380], [10, 700]] as [$n, $price]) {
            $this->item("চাল {$n}", ['variant_group' => 'rice', 'variant_label' => "{$n} কেজি", 'unit' => 'kg', 'unit_amount' => $n, 'price' => $price, 'marks' => ',organic,']);
        }
        $this->item('চিনি', ['unit' => 'g', 'unit_amount' => 500, 'price' => 60]);
        $this->assertCount(2, $this->shows([]));
        $this->assertSame(['চাল 5'], $this->shows(['pack' => ['5-kg']]));
        $this->assertSame(['চাল 10', 'চিনি'], $this->shows(['sort' => 'unit_price']));       // 70 a kilo before 120 a kilo
        $this->assertCount(1, $this->shows(['mark' => 'organic']));
        $this->get('/grocery')->assertSee('৳৭০/কেজি')->assertSee('data-dz-size', false);
    }

    public function test_an_offer_begins_and_ends_on_its_days(): void
    {
        $p = $this->item('ঘি', ['price' => 500, 'discount_price' => 400, 'offer_from' => now()->addDay(), 'offer_until' => now()->addDays(3)]);
        $this->assertSame(500.0, $p->fresh()->final_price);
        $this->travel(2)->days();
        $this->assertSame(400.0, $p->fresh()->final_price);
        $this->assertSame(['ঘি'], $this->shows(['discount' => '1']));
        $this->travel(3)->days();
        $this->assertSame([500.0, []], [$p->fresh()->final_price, $this->shows(['discount' => '1'])]);
    }

    public function test_the_cart_keeps_the_limits_areas_and_quantity_deal(): void
    {
        $p = $this->item('ডিম', ['price' => 100, 'min_qty' => 2, 'max_qty' => 6, 'areas' => ',dhaka,', 'deal_qty' => 3, 'deal_percent' => 10]);
        $ask = fn (int $n, string $area = 'dhaka', array $x = []) => CartQuote::make([['id' => $p->id, 'type' => 'grocery', 'price' => 100, 'qty' => $n]], ['area' => $area] + $x);
        $this->assertStringContainsString('অন্তত', $ask(1)->problem()['message']);
        $this->assertSame(6, $ask(7)->problem()['max']);
        $this->assertStringContainsString('এলাকায়', $ask(2, 'outside')->problem()['message']);
        $this->assertNull($ask(1, 'outside', ['hidden' => true])->problem(), 'the desk decides for itself');
        $this->assertSame([0.0, 30.0], [$ask(2)->discount(), $ask(3)->discount()]);

        $form = ['customer_name' => 'ক্রেতা', 'customer_phone' => '01811000000', 'customer_address' => 'মিরপুর, ঢাকা', 'district' => 'dhaka', 'payment_method' => 'cod', 'substitute' => 'similar',
            'cart_items' => json_encode([['id' => $p->id, 'type' => 'grocery', 'price' => 100, 'qty' => 3]])];
        $this->post(route('cart.checkout'), $form)->assertSessionHasNoErrors();
        $order = Order::latest('id')->firstOrFail();
        $this->assertSame(['similar', 30.0], [$order->substitute, (float) $order->discount_amount]);
        $this->post(route('cart.checkout'), ['substitute' => 'x'] + $form)->assertSessionHasErrors('substitute');
    }

    public function test_monthly_lists_belong_to_their_buyer_and_only_remind(): void
    {
        $p = $this->item('লবণ');
        $me = $this->person('user');
        $row = ['name' => 'মাসের বাজার', 'every_days' => 30, 'items' => json_encode([['id' => $p->id, 'type' => 'grocery', 'quantity' => 2], ['id' => 999, 'type' => 'grocery'], ['id' => $p->id, 'type' => 'book']])];
        $this->post(route('lists.store'), $row)->assertRedirect(route('login'));
        $this->actingAs($me)->post(route('lists.store'), $row)->assertSessionHas('success');
        $list = DB::table('shopping_lists')->first();
        $this->assertSame([['id' => $p->id, 'qty' => 2]], json_decode($list->items, true));
        $this->get('/grocery')->assertOk()->assertSee('মাসের বাজার')->assertSee('সব কার্টে নিন');
        $other = $this->person('author');
        $this->actingAs($other)->delete(route('lists.destroy', $list->id))->assertNotFound();
        $this->actingAs($other)->put(route('lists.update', $list->id), ['every_days' => 7])->assertNotFound();
        $this->travel(31)->days();
        $this->artisan('lists:remind')->assertSuccessful();
        $this->assertSame([0, now()->addDays(30)->toDateString()], [Order::count(), substr((string) DB::table('shopping_lists')->value('next_on'), 0, 10)]);
    }

    public function test_the_form_refuses_slips_and_asks_before_doubtful_ones(): void
    {
        $p = $this->item('আটা');
        $put = fn (array $x) => $this->actingAs($this->admin ??= $this->person())->put(route('admin.products.update', $p->id), $x + ['title' => 'আটা', 'price' => 100, 'stock' => 20, 'stock_was' => 20, 'stock_status' => 'in_stock', 'is_active' => 1]);
        foreach ([['price' => 0], ['price' => '99999999999'], ['stock' => '99999999999'], ['sort_order' => '99999999999'], ['expires_on' => '9999-12-31'], ['cover_image_url' => 'http://169.254.169.254/latest'], ['cover_image_url' => 'http://127.0.0.1/a.jpg'], ['category_id' => ProductCategory::where('type', 'stationery')->value('id') ?? 9999]] as $bad) {
            $put($bad)->assertSessionHasErrors();
        }
        $put(['discount_price' => 1])->assertSessionHasErrors();
        $this->assertSame(150.0, (float) $p->fresh()->price, 'nothing was saved so far');
        $put(['discount_price' => 1, 'sure' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1.0, $p->fresh()->final_price);
        // two were sold while the page was open: the sale is not written over
        Product::whereKey($p->id)->update(['stock' => 18]);
        $put(['price' => '১২০'])->assertSessionHasNoErrors();
        $this->assertSame([18, 120.0], [(int) $p->fresh()->stock, (float) $p->fresh()->price]);
        $this->get(route('admin.products.history', $p->id))->assertOk();
    }

    private ?User $admin = null;

    public function test_a_change_to_many_products_is_shown_first_and_can_be_undone(): void
    {
        [$a, $b] = [$this->item('ক', ['price' => 100]), $this->item('খ', ['price' => 200])];
        $this->actingAs($this->person());
        $ask = ['ids' => [$a->id, $b->id], 'action' => 'price', 'value' => '10'];
        $this->post(route('admin.products.bulk'), $ask + ['preview' => 1])->assertOk()->assertSee('৳১১০');
        $this->assertSame(100.0, (float) $a->fresh()->price);
        $this->post(route('admin.products.bulk'), $ask)->assertSessionHas('success');
        $this->assertSame([110.0, 220.0], [(float) $a->fresh()->price, (float) $b->fresh()->price]);
        $batch = DB::table('product_logs')->whereNotNull('batch')->value('batch');
        $this->post(route('admin.products.undo'), ['batch' => $batch])->assertRedirect();
        $this->assertSame([100.0, 200.0], [(float) $a->fresh()->price, (float) $b->fresh()->price]);
    }

    public function test_the_admin_writes_the_banner_and_an_old_one_goes_away(): void
    {
        $this->item('চা');
        $this->actingAs($this->person());
        $this->post(route('admin.products.shop-text.save', 'grocery'), ['banner' => 'ঈদের বাজার', 'banner_link' => 'javascript:alert(1)'])->assertSessionHasErrors('banner_link');
        $this->post(route('admin.products.shop-text.save', 'grocery'), ['banner' => 'ঈদের বাজার', 'banner_until' => now()->addDay()->toDateString(), 'faq' => [['q' => 'কবে?', 'a' => 'কাল']]])->assertSessionHas('success');
        $this->get('/grocery')->assertSee('ঈদের বাজার')->assertSee('কবে?');
        $this->travel(3)->days();
        $this->get('/grocery')->assertDontSee('ঈদের বাজার');
        $this->assertSame('', ShopNotes::of('stationery')['banner']);
        // someone who may only look cannot write it
        $this->actingAs($this->person('user', ['email' => 'u@example.test']))->post(route('admin.products.shop-text.save', 'grocery'), ['banner' => 'x']);
        $this->assertSame('ঈদের বাজার', ShopNotes::of('grocery')['banner']);
    }

    public function test_the_shop_page_asks_the_database_only_a_few_times(): void
    {
        $cats = ProductCategory::where('type', 'grocery')->pluck('id');
        foreach (range(1, 60) as $i) {
            $this->item("পণ্য {$i}", ['category_id' => $cats[$i % 5], 'variant_group' => $i % 6 ? null : 'g' . ($i % 12), 'variant_label' => (string) $i]);
        }
        $this->get('/grocery');
        DB::enableQueryLog();
        $this->get('/grocery')->assertOk();
        $this->assertLessThan(30, count(DB::getQueryLog()));
    }
}
