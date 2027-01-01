<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\User;
use App\Support\Bn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SellerDashboardTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, string $name): User
    {
        $this->seq++;

        return User::create([
            'name' => $name, 'email' => "u{$this->seq}@example.test", 'phone' => '0170000' . str_pad((string) (100 + $this->seq), 4, '0', STR_PAD_LEFT),
            'password' => Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => $role, 'reg_type' => $role,
            'reg_status' => User::STATUS_APPROVED, 'is_active' => true,
            'email_verified_at' => now(), 'phone_verified_at' => now(),
            'reg_data' => $role === 'seller' ? ['shop_name' => "{$name} বুকশপ", 'address' => 'রংপুর'] : null,
        ]);
    }

    private function bill(User $seller, float $total, float $paid, string $status, array $extra = []): Bill
    {
        $when = $extra['created_at'] ?? null;
        unset($extra['created_at']);

        $bill = Bill::create($extra + [
            'seller_id' => $seller->id, 'customer_name' => 'গ্রাহক', 'items' => [['title' => 'বই', 'quantity' => 2, 'price' => $total / 2]],
            'subtotal' => $total, 'total' => $total, 'paid_amount' => $paid, 'due_amount' => $total - $paid, 'payment_status' => $status,
        ]);
        if ($when) {
            DB::table('bills')->where('id', $bill->id)->update(['created_at' => $when, 'bill_date' => substr($when, 0, 10)]); // created_at is not mass-assignable
        }

        return $bill;
    }

    private function page(User $as, string $query = ''): string
    {
        return $this->actingAs($as)->get('/seller/dashboard' . $query)->assertOk()->getContent();
    }

    /** The big number and the small line under a tile, e.g. tile($html, 'আদায়') → ['৳১,২০০', '১টি পরিশোধিত বিল']. */
    private function tile(string $html, string $label): array
    {
        $found = preg_match('#<span class="sp-label">' . preg_quote($label, '#') . '</span>\s*<span class="sp-value[^"]*">(.*?)</span>\s*<span class="sp-sub">(.*?)</span>#su', $html, $m);
        if (!$found) {
            $this->fail("tile \"{$label}\" is not on the page"); // short message: PHPUnit would otherwise print the whole page
        }

        return [trim($m[1]), trim($m[2])];
    }

    private function taka(float $n): string
    {
        return '৳' . Bn::num($n);
    }

    public function test_the_numbers_use_what_was_actually_paid_not_the_bill_total(): void
    {
        $seller = $this->user('seller', 'রহিম');
        $this->bill($seller, 1000, 1000, 'paid');
        $this->bill($seller, 600, 200, 'partial');   // 400 still owed
        $this->bill($seller, 300, 0, 'unpaid');

        $html = $this->page($seller);

        $this->assertSame([$this->taka(1900), Bn::num(3) . 'টি বিল'], $this->tile($html, 'মোট বিক্রি'));
        $this->assertSame([$this->taka(1200), Bn::num(1) . 'টি পরিশোধিত বিল'], $this->tile($html, 'আদায়'));   // money received, not the total of "paid" bills
        $this->assertSame([$this->taka(700), Bn::num(2) . 'টি অপরিশোধিত বিল'], $this->tile($html, 'বকেয়া'));
    }

    public function test_it_adds_up_the_same_way_as_the_billing_pages(): void
    {
        $seller = $this->user('seller', 'রহিম');
        $this->bill($seller, 1000, 400, 'partial');
        $this->bill($seller, 500, 500, 'paid');

        $html = $this->page($seller);

        // the same sums the bills page and the accounts page print
        $this->assertSame($this->taka((float) Bill::sum('paid_amount')), $this->tile($html, 'আদায়')[0]);
        $this->assertSame($this->taka((float) Bill::sum('due_amount')), $this->tile($html, 'বকেয়া')[0]);
        $this->assertSame($this->taka((float) Bill::sum('total')), $this->tile($html, 'মোট বিক্রি')[0]);
    }

    public function test_a_seller_only_sees_their_own_bills_and_cannot_pick_another_seller(): void
    {
        $mine  = $this->user('seller', 'আমি');
        $other = $this->user('seller', 'অন্যজন');
        $this->bill($mine, 100, 100, 'paid');
        $this->bill($other, 9000, 9000, 'paid');

        $html = $this->page($mine, '?seller_id=' . $other->id);

        $this->assertSame($this->taka(100), $this->tile($html, 'মোট বিক্রি')[0]);
        $this->assertFalse(str_contains($html, 'অন্যজন'), "unexpected: " . 'অন্যজন');
        $this->assertFalse(str_contains($html, 'id="sellerFilter"'), "unexpected: " . 'id="sellerFilter"');
    }

    public function test_today_and_month_are_counted_by_date(): void
    {
        Carbon::setTestNow('2026-10-15 12:00:00');
        $seller = $this->user('seller', 'রহিম');
        $this->bill($seller, 100, 100, 'paid');                                              // today
        $this->bill($seller, 200, 200, 'paid', ['created_at' => '2026-10-02 09:00:00']);     // this month
        $this->bill($seller, 400, 400, 'paid', ['created_at' => '2026-09-20 09:00:00']);     // last month

        $html = $this->page($seller);

        $this->assertSame([$this->taka(100), Bn::num(1) . 'টি বিল'], $this->tile($html, 'আজ'));
        $this->assertStringContainsString('<small>এ মাসে মোট বিক্রি</small><b>' . $this->taka(300) . '</b>', $html);
        $this->assertSame($this->taka(700), $this->tile($html, 'মোট বিক্রি')[0]);
    }

    public function test_copies_sold_adds_up_the_items(): void
    {
        $seller = $this->user('seller', 'রহিম');
        $this->bill($seller, 100, 100, 'paid');                                                                // 2 copies
        $this->bill($seller, 50, 50, 'paid', ['items' => [['title' => 'a', 'qty' => 3], ['title' => 'b']]]);  // 3 + 1 (a line with no quantity is one copy)
        $this->bill($seller, 10, 10, 'paid', ['items' => []]);

        $this->assertSame(Bn::num(6), $this->tile($this->page($seller), 'বিক্রিত কপি')[0]);
    }

    public function test_the_admin_sees_everyone_or_one_seller_and_a_bad_id_is_ignored(): void
    {
        $admin = $this->user('admin', 'অ্যাডমিন');
        $a = $this->user('seller', 'ক');
        $b = $this->user('seller', 'খ');
        $this->bill($a, 100, 100, 'paid');
        $this->bill($b, 250, 0, 'unpaid');

        $all = $this->page($admin);
        $this->assertSame($this->taka(350), $this->tile($all, 'মোট বিক্রি')[0]);
        $this->assertTrue(str_contains($all, 'সকল বিক্রেতা'), "missing: " . 'সকল বিক্রেতা');
        $this->assertTrue(str_contains($all, 'id="sellerFilter"'), "missing: " . 'id="sellerFilter"');

        $one = $this->page($admin, '?seller_id=' . $b->id);
        $this->assertSame($this->taka(250), $this->tile($one, 'মোট বিক্রি')[0]);
        $this->assertTrue(str_contains($one, 'খ বুকশপ'), "missing: " . 'খ বুকশপ');
        preg_match('#<header class="sp-head">.*?</header>#su', $one, $banner);
        $this->assertNotEmpty($banner);
        $this->assertFalse(str_contains($banner[0], $admin->email) || str_contains($banner[0], $admin->phone), "the banner shows the picked seller, not the admin's own contact");

        $customer = $this->user('customer', 'পাঠক');
        foreach ([99999, $customer->id] as $bad) {
            $this->assertSame($this->taka(350), $this->tile($this->page($admin, '?seller_id=' . $bad), 'মোট বিক্রি')[0], "seller_id {$bad} is ignored");
        }
        $this->actingAs($admin)->get('/seller/dashboard?seller_id=abc')->assertSessionHasErrors('seller_id');
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_bills(): void
    {
        $seller = $this->user('seller', 'রহিম');
        $queries = function () use ($seller): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->actingAs($seller)->get('/seller/dashboard')->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        for ($i = 0; $i < 2; $i++) {
            $this->bill($seller, 100, 100, 'paid');
        }
        $few = $queries();

        for ($i = 0; $i < 600; $i++) {   // more than one chunk of 500
            $this->bill($seller, 100, 100, 'paid');
        }
        $many = $queries();

        $this->assertLessThanOrEqual($few + 1, $many, "2 bills = {$few} queries, 602 bills = {$many}"); // +1: the second chunk of the copies counter
    }

    public function test_an_empty_dashboard_and_the_other_billing_pages_render_with_the_shared_header(): void
    {
        $seller = $this->user('seller', 'রহিম');
        $bill   = $this->bill($seller, 100, 100, 'paid');

        $this->actingAs($seller)->get('/seller/dashboard')->assertOk()->assertSee('রহিম বুকশপ');
        foreach (['/seller/bills', '/seller/bills/create', '/seller/accounts', "/seller/bills/{$bill->id}"] as $url) {
            $this->actingAs($seller)->get($url)->assertOk()->assertSee('বিক্রেতার মেনু', false);
        }

        $empty = $this->user('seller', 'নতুন');
        $this->actingAs($empty)->get('/seller/dashboard')->assertOk()->assertSee('এখনো কোনো বিল নেই');
    }

    public function test_quick_pay_from_the_dashboard_marks_the_bill_paid_and_only_for_the_owner(): void
    {
        $owner = $this->user('seller', 'মালিক');
        $other = $this->user('seller', 'অন্যজন');
        $bill  = $this->bill($owner, 500, 100, 'partial');

        $this->actingAs($other)->post("/seller/bills/{$bill->id}/quick-pay")->assertForbidden();
        $this->actingAs($owner)->post("/seller/bills/{$bill->id}/quick-pay")->assertRedirect();

        $bill->refresh();
        $this->assertSame('paid', $bill->payment_status);
        $this->assertEquals(500, $bill->paid_amount);
        $this->assertEquals(0, $bill->due_amount);
    }

    public function test_customers_and_guests_cannot_open_it(): void
    {
        $this->get('/seller/dashboard')->assertRedirect(route('login'));

        $customer = $this->user('customer', 'পাঠক');
        $this->actingAs($customer)->get('/seller/dashboard')->assertStatus(403);
    }

    public function test_new_panels_show_own_best_sellers_who_owes_and_the_seller_board(): void
    {
        Carbon::setTestNow('2026-10-15 12:00:00');
        $seller = $this->user('seller', 'রহিম');
        $other  = $this->user('seller', 'করিম');
        $book = \Modules\Book\Models\Book::forceCreate(['title' => 'কম স্টকের বই', 'slug' => 'low-1', 'price' => 200, 'is_active' => true, 'stock_quantity' => 6]);
        $this->bill($seller, 600, 0, 'unpaid', ['customer_name' => 'বকেয়া সাহেব', 'customer_phone' => '01811111111',
            'items' => [['book_id' => $book->id, 'title' => $book->title, 'qty' => 3, 'price' => 200, 'line_total' => 600]]]);
        $this->bill($seller, 200, 200, 'paid', ['created_at' => '2026-10-14 10:00:00', 'items' => [['title' => 'অন্য বই', 'qty' => 1, 'price' => 200]]]);
        $this->bill($other, 5000, 5000, 'paid', ['items' => [['title' => 'করিমের বই', 'qty' => 9, 'price' => 555]]]);

        $html = $this->page($seller);
        $this->assertStringContainsString('আপনার সেরা বই', $html);
        $this->assertStringContainsString('কম স্টকের বই', $html);
        $this->assertStringContainsString('স্টক ' . Bn::num(3), $html);                 // 6 less the 3 sold; low stock is flagged
        $this->assertStringNotContainsString('করিমের বই', $html);                      // only own bills
        $this->assertStringContainsString('বকেয়া সাহেব', $html);
        $this->assertStringContainsString('tel:01811111111', $html);
        $this->assertSame(30, substr_count($html, 'class="sd-hit"'), 'one hover target per day');
        $this->assertStringContainsString('৳' . Bn::num(800), $html);                   // 30-day total
        $this->assertStringNotContainsString('বিক্রেতাদের অবস্থা', $html);             // sellers never see the board

        $admin = $this->user('admin', 'অ্যাডমিন');
        $all = $this->page($admin);
        $this->assertStringContainsString('বিক্রেতাদের অবস্থা', $all);
        $this->assertLessThan(strpos($all, 'রহিম</span>'), strpos($all, 'করিম</span>'), 'biggest seller first');
    }

    public function test_the_admin_keeps_the_chosen_seller_on_every_page(): void
    {
        $rahim = $this->user('seller', 'রহিম');
        $karim = $this->user('seller', 'করিম');
        $admin = $this->user('admin', 'অ্যাডমিন');
        $bill = $this->bill($rahim, 500, 200, 'partial', ['bill_no' => 'R-500', 'customer_name' => 'রহিমের ক্রেতা', 'customer_phone' => '01811111111']);
        $this->bill($karim, 900, 900, 'paid', ['bill_no' => 'K-900', 'customer_name' => 'করিমের ক্রেতা', 'customer_phone' => '01822222222']);
        $of = '?seller_id=' . $rahim->id;

        foreach (['/seller/dashboard' . $of, '/seller/bills' . $of, '/seller/customers' . $of, '/seller/accounts' . $of, '/seller/bills/create' . $of, '/seller/bills/' . $bill->id] as $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('রহিম বুকশপ', $html, $url);
            // pages of one kind are tabs of each other: customers beside the bills, accounts beside the money
            $beside = str_contains($url, 'accounts') ? ['/seller/accounts'] : (preg_match('~/seller/(bills|customers)(\?|/\d)~', $url) ? ['/seller/customers'] : []);
            foreach (['/seller/bills', '/seller/money', '/seller/bills/create', '/seller/dashboard', ...$beside] as $menu) {
                $this->assertStringContainsString($menu . '?seller_id=' . $rahim->id . '"', $html, "$url: menu $menu lost the seller");
            }
            foreach (["/admin/registrations/{$rahim->id}/pay", "/admin/seller-ledger/{$rahim->id}", "/admin/registrations/{$rahim->id}"] as $link) {
                $this->assertStringContainsString($link . '"', $html, "$url: $link");
            }
            $this->assertStringNotContainsString('করিমের ক্রেতা', $html, $url);
            $this->assertStringNotContainsString('K-900', $html, $url);
        }
        $this->actingAs($admin)->get('/seller/bills/create' . $of)->assertSee('value="' . $rahim->id . '" selected', false);

        // no seller chosen: everybody together, not the administrator's own empty accounts
        $this->actingAs($admin)->get('/seller/accounts')->assertOk()->assertSee('R-500')->assertSee('K-900')->assertSee('সব সেলার');
        // a seller cannot look at another one this way
        foreach (['bills', 'customers', 'accounts', 'dashboard'] as $page) {
            $this->actingAs($karim)->get("/seller/{$page}{$of}")->assertOk()->assertDontSee('R-500')->assertDontSee('রহিমের ক্রেতা')->assertDontSee('সকল বিক্রেতা');
        }
    }

    public function test_the_admin_sees_the_sales_of_every_seller_and_their_online_orders(): void
    {
        $rahim = $this->user('seller', 'রহিম');
        $karim = $this->user('seller', 'করিম');
        $this->user('seller', 'নতুন সেলার');
        $this->bill($rahim, 500, 200, 'partial');
        $order = \App\Models\Order::forceCreate(['order_number' => 'WEB-1', 'customer_address' => 'ঢাকা', 'seller_id' => $karim->id, 'customer_name' => 'গোপন ক্রেতা', 'customer_phone' => '01899999999', 'items' => [], 'total_amount' => 750, 'status' => 'delivered', 'payment_status' => 'paid', 'payment_method' => 'cod']);
        \App\Models\Order::forceCreate(['order_number' => 'WEB-2', 'customer_address' => 'ঢাকা', 'seller_id' => $karim->id, 'customer_name' => 'x', 'customer_phone' => '01899999998', 'items' => [], 'total_amount' => 60, 'status' => 'cancelled', 'payment_status' => 'unpaid', 'payment_method' => 'cod']);
        \App\Models\Order::forceCreate(['order_number' => 'WEB-3', 'customer_address' => 'ঢাকা', 'customer_name' => 'x', 'customer_phone' => '01899999997', 'items' => [], 'total_amount' => 70, 'status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => 'cod']);

        $all = $this->page($this->user('admin', 'অ্যাডমিন'));
        foreach (['রহিম</span>', 'করিম</span>', 'নতুন সেলার</span>', $this->taka(500), $this->taka(750), 'WEB-1'] as $text) {
            $this->assertStringContainsString($text, $all);
        }
        $this->assertStringNotContainsString('WEB-2', $all);
        $this->assertStringNotContainsString('WEB-3', $all);

        $own = $this->page($karim);
        $this->assertStringContainsString('WEB-1', $own);
        $this->assertStringNotContainsString('গোপন ক্রেতা', $own);
        $this->assertStringNotContainsString('01899999999', $own);
        $this->assertStringNotContainsString('WEB-1', $this->page($rahim));
    }
}
