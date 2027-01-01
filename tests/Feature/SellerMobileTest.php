<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\SellerAssistant;
use App\Models\SellerPayPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Sellers work on a phone: every page carries the row of keys below, and only keys the person may use. */
class SellerMobileTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->admin, $this->seller] = [$this->user('admin'), $this->user('seller')];
    }

    private function user(string $role): User
    {
        static $n = 0;
        $n++;

        return User::create(['name' => "মানুষ {$n}", 'email' => "mob{$n}@example.test", 'phone' => '0178000' . (1000 + $n), 'password' => Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => $role,
            'reg_type' => $role === 'seller' ? 'seller' : null, 'reg_status' => 'approved', 'approved_at' => now(), 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function bill(): Bill
    {
        $this->actingAs($this->seller)->post(route('subadmin.bills.store'), ['customer_name' => 'রহিম', 'customer_phone' => '01711111111', 'payment_method' => 'cash', 'payment_status' => 'paid',
            'items' => [['title' => 'পথের পাঁচালী', 'qty' => 2, 'price' => 300, 'discount' => 0]]])->assertSessionHasNoErrors();

        return Bill::latest('id')->firstOrFail();
    }

    /** The row of keys at the bottom of a page, without the rest of the page. */
    private function keys(User $who, string $route, array $with = []): string
    {
        $html = $this->actingAs($who)->get(route($route, $with))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, '<nav class="sp-tabs"'), $route);
        $this->assertSame(1, substr_count($html, 'id="spMenuKey"'), $route);
        $this->assertSame(1, substr_count($html, 'id="spMenu"'), $route);
        $this->assertStringContainsString('css/seller-mobile.css', $html, $route);
        $this->assertStringContainsString('js/seller-mobile.js', $html, $route);
        $this->assertStringContainsString('name="viewport"', $html, $route);
        preg_match('~<nav class="sp-tabs".*?</nav>~s', $html, $m);

        return $m[0];
    }

    public function test_every_page_has_the_keys_below_for_the_seller_and_for_the_admin(): void
    {
        $bill = $this->bill();
        $pages = ['subadmin.dashboard', 'subadmin.quick', 'subadmin.books', 'subadmin.bills.index', 'subadmin.bills.create', 'subadmin.customers', 'subadmin.stock', 'subadmin.money', 'subadmin.shop',
            'subadmin.goals', 'subadmin.reports', 'subadmin.field', 'subadmin.office', 'subadmin.accounts'];
        foreach ($pages as $page) {
            $this->assertStringContainsString(route('admin.pos.index'), $this->keys($this->seller, $page), $page);
            $this->keys($this->admin, $page, ['seller_id' => $this->seller->id]);
        }
        foreach (['subadmin.pay', 'subadmin.ledger'] as $page) {
            $this->keys($this->seller, $page);
        }
        $this->keys($this->seller, 'subadmin.bills.show', [$bill]);
        $this->keys($this->seller, 'subadmin.bills.edit', [$bill]);
        $this->assertTrue(is_file(public_path('css/seller-mobile.css')) && is_file(public_path('js/seller-mobile.js')));
    }

    public function test_the_page_in_use_is_marked_and_the_admin_keeps_the_chosen_seller(): void
    {
        $this->assertSame(1, substr_count($keys = $this->keys($this->seller, 'subadmin.money'), 'aria-current="page"'));
        $this->assertMatchesRegularExpression('~href="[^"]*/seller/money"[^>]*aria-current="page"~', $keys);
        $this->assertSame(3, substr_count($this->keys($this->admin, 'subadmin.dashboard', ['seller_id' => $this->seller->id]), 'seller_id=' . $this->seller->id));
    }

    public function test_an_applicant_gets_no_keys_and_a_helper_only_those_opened_for_them(): void
    {
        $this->seller->forceFill(['reg_status' => 'pending', 'approved_at' => null])->save();
        $this->assertStringNotContainsString('sp-tab-main', $this->actingAs($this->seller->fresh())->get(route('subadmin.dashboard'))->getContent());

        $this->seller->forceFill(['reg_status' => 'approved', 'approved_at' => now()])->save();
        $this->actingAs($this->seller->fresh())->post(route('subadmin.office.assistant'), ['name' => 'সহায়ক', 'phone' => '01911111111', 'password' => 'Helper#2026x', 'abilities' => ['bill']])->assertSessionHasNoErrors();
        $help = SellerAssistant::firstOrFail();
        $this->actingAs($this->admin)->post(route('admin.seller-control.assistant', $help), ['action' => 'approve'])->assertSessionHasNoErrors();
        $keys = $this->keys($help->user->fresh(), 'subadmin.quick');
        $this->assertStringNotContainsString(route('admin.pos.index'), $keys);
        $this->assertStringNotContainsString('/seller/money', $keys);
        $this->assertStringNotContainsString('/seller/customers', $keys);
    }

    public function test_the_menu_is_short_and_every_page_is_still_one_or_two_taps_away(): void
    {
        $open = function (string $route): array {
            $html = $this->actingAs($this->seller)->get(route($route))->assertOk()->getContent();
            preg_match('~<nav class="sp-drop.*?</nav>~s', $html, $menu);
            preg_match('~<nav class="sp-kin".*?</nav>~s', $html, $tabs);

            return [$menu[0], $tabs[0] ?? '', $html];
        };
        [$menu, $tabs, $home] = $open('subadmin.dashboard');
        $this->assertSame(8, substr_count($menu, '<a '));
        $this->assertSame('', $tabs);
        $families = [['bills.index', 'customers'], ['books', 'stock', 'shop'], ['money', 'accounts', 'pay', 'ledger'], ['goals', 'reports', 'field', 'office']];
        foreach ($families as $family) {
            foreach ($family as $page) {
                $this->assertStringContainsString('"' . route("subadmin.{$page}") . '"', $home, "the dashboard opens {$page}");
                [, $tabs] = $open("subadmin.{$page}");
                $this->assertSame(1, substr_count($tabs, 'aria-current="page"'), $page);
                foreach ($family as $beside) {
                    $this->assertStringContainsString('"' . route("subadmin.{$beside}") . '"', $tabs, "{$beside} beside {$page}");
                }
            }
        }
    }

    public function test_tables_turn_into_cards_with_a_name_on_every_figure(): void
    {
        $bill = $this->bill();
        $this->get(route('subadmin.bills.show', $bill))->assertSee('sp-cards', false)->assertSee('data-label="Qty"', false)->assertSee('data-label="Total"', false);
        SellerPayPlan::create(['user_id' => $this->seller->id, 'effective_month' => now()->format('Y-m'), 'pay_type' => 'commission', 'monthly_salary' => 0, 'commission_percent' => 2, 'commission_base' => 'sales', 'monthly_target' => 0]);
        $this->get(route('subadmin.pay'))->assertSee('sp-cards', false)->assertSee('data-label="বাকি"', false);
        $this->get(route('subadmin.customers'))->assertSee('data-label="মোট"', false);
    }

    public function test_only_one_range_is_marked_when_two_are_the_same_days(): void
    {
        $this->travelTo('2027-01-01 12:00:00');
        $html = $this->actingAs($this->seller)->get(route('subadmin.reports', ['from' => '2027-01-01', 'to' => '2027-01-01']))->assertOk()->getContent();
        preg_match_all('~<div class="sb-pills".*?</div>~s', $html, $rows);
        $this->assertSame(1, preg_match_all('~class="active"~', $rows[0][1]));
    }
}
