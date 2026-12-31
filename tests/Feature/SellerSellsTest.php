<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Book\Models\Book;
use Tests\TestCase;

/** An appointed seller finds the books and sells them. */
class SellerSellsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, array $extra = []): User
    {
        static $n = 0;
        $n++;

        return User::create($extra + ['name' => "ব্যক্তি {$n}", 'email' => "sell{$n}@example.test", 'phone' => '0174000' . (1000 + $n), 'password' => Hash::make('Zx9#Tq!mW4$vLr7'),
            'role' => $role, 'reg_type' => $role, 'reg_status' => 'approved', 'approved_at' => now(), 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function book(string $title, float $price, array $extra = []): Book
    {
        static $n = 0;
        $n++;

        return Book::create($extra + ['title' => $title, 'slug' => 'sell-book-' . $n, 'price' => $price, 'stock_quantity' => 10, 'is_active' => true, 'format' => 'printed', 'author_name' => 'লেখক', 'isbn' => '97898411000' . $n]);
    }

    private function sale(Book $book): array
    {
        return ['type' => 'invoice', 'bill_date' => today()->toDateString(), 'customer_name' => 'রহিম', 'payment_method' => 'cash', 'payment_status' => 'paid', 'paid_amount' => 200,
            'items' => [['book_id' => $book->id, 'title' => $book->title, 'qty' => 1, 'price' => 200, 'discount_pct' => 0]]];
    }

    public function test_the_list_is_there_before_anything_is_typed(): void
    {
        $march = $this->book('৭ই মার্চের গল্প', 200);
        $free = $this->book('দাম ছাড়া বই', 0);
        $hidden = $this->book('বন্ধ রাখা বই', 100, ['is_active' => false]);
        $seller = $this->user('seller');

        $this->actingAs($seller)->get(route('subadmin.books'))->assertOk()->assertSee($march->title)->assertSee('৳২০০')->assertSee($free->title)->assertSee('দাম বসানো হয়নি')->assertDontSee($hidden->title)
            ->assertSee('add=' . $march->id, false)->assertDontSee('add=' . $free->id, false);
        $this->get(route('subadmin.books', ['q' => '7ই মার্চ']))->assertOk()->assertSee($march->title)->assertDontSee($free->title);
        $this->get(route('subadmin.books', ['q' => 'নেই এমন']))->assertOk()->assertSee('সব বই দেখুন');

        $first = $this->getJson(route('subadmin.books.search'))->assertOk()->json();
        $this->assertSame([$march->id], array_column($first, 'id'));   // only what can be put on a bill
        // a Bangla or an English digit, and words of the title and the author together
        foreach (['৭ই মার্চ', '7ই মার্চ', 'মার্চ লেখক'] as $q) {
            $this->getJson(route('subadmin.books.search', ['q' => $q]))->assertOk()->assertJsonPath('0.id', $march->id)->assertJsonCount(1);
        }
        $this->get(route('subadmin.quick'))->assertOk()->assertSee('id="qAgain"', false)->assertSee(route('subadmin.books'), false);
    }

    public function test_an_approved_seller_whose_role_column_was_left_behind_can_sell(): void
    {
        $admin = $this->user('admin');
        $book = $this->book('নদী', 200);
        $seller = $this->user('customer', ['reg_type' => 'seller', 'approved_by' => $admin->id]);
        $this->actingAs($seller)->get(route('my-account'))->assertOk()->assertSee(route('subadmin.quick'), false);
        $this->get(route('subadmin.dashboard'))->assertOk();
        $this->assertSame('seller', $seller->fresh()->role);
        $this->actingAs($seller->fresh())->postJson(route('subadmin.bills.store'), $this->sale($book))->assertOk()->assertJsonPath('ok', true);
        $this->assertSame($seller->id, (int) Bill::firstOrFail()->seller_id);
    }

    /** 330 sold for 240 is 27.27…%: the rounded percent used to make it 239.91 and the discount limit refused the bill */
    public function test_a_book_on_offer_sells_at_exactly_the_offer_price(): void
    {
        \Illuminate\Support\Facades\DB::table('admin_dashboard_settings')->updateOrInsert(['key' => 'seller_max_discount'], ['value' => '10']);
        \App\Support\SiteSetting::clearCache();
        $seller = $this->user('seller');
        foreach ([[330, 240], [1450, 1199], [270, 200], [99, 65]] as [$list, $offer]) {
            $book = $this->book("ছাড়ের বই {$list}", $list, ['discount_price' => $offer]);
            $off = collect($this->actingAs($seller)->getJson(route('subadmin.books.offline'))->json())->firstWhere('i', $book->id)['d'];
            $this->assertEquals($off, $this->getJson(route('subadmin.books.search', ['ids' => $book->id]))->json('0.discount_pct'));
            $sale = $this->sale($book);
            $sale['items'][0] = ['qty' => 7, 'price' => $list, 'discount_pct' => $off] + $sale['items'][0];
            $this->postJson(route('subadmin.bills.store'), ['paid_amount' => 7 * $offer] + $sale)->assertOk()->assertJsonPath('total', 7 * $offer);
        }
        // more than the offer and the limit is still refused
        $sale['items'][0]['discount_pct'] = 60;
        $this->postJson(route('subadmin.bills.store'), $sale)->assertStatus(422);
    }

    public function test_nothing_opens_without_an_administrators_approval(): void
    {
        $admin = $this->user('admin');
        $book = $this->book('নদী', 200);
        foreach ([
            ['reg_type' => 'seller', 'reg_status' => 'pending', 'approved_by' => $admin->id],
            ['reg_type' => 'seller', 'reg_status' => 'rejected', 'approved_by' => $admin->id],
            ['reg_type' => 'seller', 'approved_by' => $admin->id, 'is_active' => false],
            ['reg_type' => 'seller'],                              // no administrator behind it
            ['reg_type' => 'buyer', 'approved_by' => $admin->id],
        ] as $state) {
            $person = $this->user('customer', $state);
            foreach (['subadmin.dashboard', 'subadmin.quick', 'subadmin.books', 'subadmin.books.offline', 'subadmin.books.search'] as $page) {
                $this->assertNotSame(200, $this->actingAs($person->fresh())->get(route($page))->status(), $page);
            }
            $this->actingAs($person->fresh())->postJson(route('subadmin.bills.store'), $this->sale($book));
            $this->assertSame('customer', $person->fresh()->role);
        }
        $this->assertSame(0, Bill::count());
    }

    public function test_the_account_page_leads_a_seller_to_selling_and_a_buyer_not(): void
    {
        $this->actingAs($this->user('seller'))->get(route('my-account', ['tab' => 'orders']))->assertOk()->assertSee('বই বিক্রি করুন')->assertSee('নিজের কেনা অর্ডার');
        $this->actingAs($this->user('customer', ['reg_type' => 'seller', 'reg_status' => 'pending']))->get(route('my-account'))->assertOk()->assertDontSee('বই বিক্রি করুন');
        $this->actingAs($this->user('customer', ['reg_type' => 'buyer']))->get(route('my-account'))->assertOk()->assertDontSee('বই বিক্রি করুন');
    }
}
