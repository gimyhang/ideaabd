<?php

namespace Tests\Feature;

use App\Models\PosPosting;
use App\Models\PosRegister;
use App\Models\PosSale;
use App\Models\SellerPayPlan;
use App\Models\User;
use App\Support\SellerCommission;
use App\Support\SellerLedger;
use App\Support\SellerMoney;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Book\Models\Book;
use Modules\Inventory\Models\Inventory;
use Modules\Inventory\Models\Location;
use Tests\TestCase;

/** The pay of the fair's sellers by the rules of a large house: earned when delivered and received, taken back when undone, by the days worked. */
class FairSettlementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $a;
    private User $b;
    private Location $stall;
    private PosRegister $register;
    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-07 11:00:00');
        [$this->admin, $this->a, $this->b] = [$this->user('admin', 'প্রধান'), $this->user('seller', 'রুমানা'), $this->user('seller', 'শফিক')];
        $this->stall = Location::create(['name' => 'স্টল ২৪১', 'code' => 'ST-1', 'type' => 'showroom', 'is_central' => false, 'is_active' => true, 'open_from' => '2027-01-07', 'open_to' => '2027-02-06']);
        $this->register = PosRegister::create(['name' => 'স্টল ২৪১', 'location_id' => $this->stall->id, 'opening_cash' => 0, 'current_cash' => 5000, 'status' => 'open']);
        $this->book = Book::create(['title' => 'নদী', 'slug' => 'settle-book', 'price' => 1000, 'cost_price' => 400, 'is_active' => true, 'stock_quantity' => 100, 'format' => 'printed', 'author_name' => 'লেখক']);
        Inventory::create(['book_id' => $this->book->id, 'location_id' => $this->stall->id, 'quantity' => 100, 'min_alert_quantity' => 0]);
        foreach ([$this->a, $this->b] as $u) {
            PosPosting::create(['location_id' => $this->stall->id, 'user_id' => $u->id, 'from_on' => '2027-01-07', 'to_on' => '2027-03-31']);
            $this->plan($u);
        }
    }

    private function user(string $role, string $name): User
    {
        static $n = 0;
        $n++;

        return User::create(['name' => $name, 'email' => "se{$n}@example.test", 'phone' => '0178000' . (1000 + $n), 'password' => Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => $role, 'reg_type' => $role,
            'reg_status' => 'approved', 'approved_at' => now(), 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function plan(User $u, array $x = []): SellerPayPlan
    {
        return SellerPayPlan::updateOrCreate(['user_id' => $u->id, 'effective_month' => '2027-01'], $x + ['pay_type' => 'commission', 'monthly_salary' => 0, 'commission_percent' => 2, 'commission_base' => 'sales', 'monthly_target' => 0, 'target_rule' => 'bonus', 'target_bonus' => 0]);
    }

    private function sell(User $for, int $qty, array $x = []): PosSale
    {
        if (!$this->register->created_at->isToday()) {   // a drawer is opened each day
            $this->register->update(['status' => 'closed', 'closing_cash' => $this->register->fresh()->current_cash]);
            $this->register = PosRegister::create(['name' => 'স্টল ২৪১ ' . now()->format('d'), 'location_id' => $this->stall->id, 'opening_cash' => 0, 'current_cash' => 9000, 'status' => 'open']);
        }
        $this->actingAs($this->admin)->postJson(route('admin.pos.checkout'), $x + ['items' => [['id' => $this->book->id, 'qty' => $qty]], 'payment_method' => 'cash', 'seller_id' => $for->id])->assertOk();

        return PosSale::latest('id')->first();
    }

    private function void(PosSale $s): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.pos.void', $s->id), ['reason' => 'ফেরত'])->assertOk();
    }

    private function pay(User $u, string $month): array
    {
        return SellerPayPlan::history($u->id)[$month];
    }

    private function closeMonth(string $month): void
    {
        $this->actingAs($this->admin)->post(route('admin.seller-ledger.close'), ['month' => $month, 'skip_held' => 1])->assertSessionMissing('error');
        $this->assertNotNull(SellerLedger::closed($month));
    }

    public function test_a_sale_undone_after_its_month_was_closed_is_taken_back_with_the_bonus_it_brought(): void
    {
        $this->plan($this->a, ['monthly_target' => 8000, 'target_rule' => 'required', 'target_bonus' => 500]);
        $keep = $this->sell($this->a, 2);
        $gone = $this->sell($this->a, 7);
        $this->assertEquals([180, 500], [$this->pay($this->a, '2027-01')['commission'], $this->pay($this->a, '2027-01')['bonus']]);
        $this->travelTo('2027-02-10 11:00:00');
        $this->closeMonth('2027-01');
        $this->void($gone);
        $feb = $this->pay($this->a, '2027-02');
        // without that sale January missed its target: nothing was earned there
        $this->assertEquals([-680, -680, 0, 0], [$feb['clawback'], $feb['commission'], $feb['target_base'], $feb['held']]);
        $this->assertEquals(0, array_sum(array_column(SellerPayPlan::history($this->a->id), 'total')));
        $this->assertEquals([0, -7000], [SellerLedger::month($this->a->id, '2027-02')['cost'] + 2800, SellerLedger::month($this->a->id, '2027-02')['pos']]);

        // it does not make February's own target harder
        $this->sell($this->a, 8);
        $feb = $this->pay($this->a, '2027-02');
        $this->assertEquals([8000, true, -680 + 160, 500], [$feb['target_base'], $feb['met'], $feb['commission'], $feb['bonus']]);
        $this->travelTo('2027-03-05 11:00:00');
        $this->closeMonth('2027-02');
        $this->void($keep);
        $this->assertEquals(0, $this->pay($this->a, '2027-03')['clawback']);   // January's pay is all back already
        $this->actingAs($this->a)->get(route('subadmin.pay', ['month' => '2027-02']))->assertOk();
    }

    public function test_without_a_target_only_the_commission_of_the_undone_sale_comes_back(): void
    {
        $this->sell($this->a, 3);
        $gone = $this->sell($this->a, 2);
        $this->travelTo('2027-02-10 11:00:00');
        $this->closeMonth('2027-01');
        $this->void($gone);
        $this->assertEquals([-40, -40], [$this->pay($this->a, '2027-02')['clawback'], $this->pay($this->a, '2027-02')['commission']]);
    }

    public function test_only_sales_of_the_appointed_days_count_and_the_target_goes_by_those_days(): void
    {
        $this->plan($this->a, ['start_date' => '2027-01-07', 'end_date' => '2027-01-16', 'monthly_target' => 31000, 'target_rule' => 'required', 'target_bonus' => 310]);
        $this->sell($this->a, 10);
        $pay = $this->pay($this->a, '2027-01');
        $this->assertEquals([10000, 31000, true, 200, 100], [$pay['target'], $pay['full_target'], $pay['met'], $pay['commission'], $pay['bonus']]);
        $this->travelTo('2027-01-20 11:00:00');
        $this->sell($this->a, 21);
        $pay = $this->pay($this->a, '2027-01');
        $this->assertEquals([200, 21000, 10000], [$pay['commission'], $pay['outside'], $pay['target_base']]);

        // the whole target inside the days worked: the whole bonus
        $this->plan($this->a, ['start_date' => '2027-01-07', 'end_date' => '2027-01-31', 'monthly_target' => 31000, 'target_rule' => 'required', 'target_bonus' => 310]);
        $this->assertEquals([620, 310], [$this->pay($this->a, '2027-01')['commission'], $this->pay($this->a, '2027-01')['bonus']]);
    }

    public function test_a_new_percent_inside_the_month_leaves_the_days_before_alone(): void
    {
        $this->sell($this->a, 10);
        $this->travelTo('2027-01-15 11:00:00');
        $row = ['pay_type' => 'commission', 'commission_percent' => 5, 'commission_base' => 'sales', 'effective_month' => '2027-01'];
        $this->actingAs($this->admin)->post(route('admin.registrations.pay-plan', $this->a), $row)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->sell($this->a, 10);
        $this->assertEquals(200 + 500, $this->pay($this->a, '2027-01')['commission']);
        $this->post(route('admin.registrations.pay-plan', $this->a), $row)->assertSessionHasNoErrors();   // saved again: the same
        $this->assertEquals(700, $this->pay($this->a, '2027-01')['commission']);
        $this->post(route('admin.registrations.pay-plan', $this->a), $row + ['rate_from' => 'month'])->assertSessionHasNoErrors();
        $this->assertEquals(1000, $this->pay($this->a, '2027-01')['commission']);
    }

    public function test_a_pre_order_earns_when_the_books_are_handed_over(): void
    {
        $sale = $this->sell($this->a, 3, ['items' => [['id' => $this->book->id, 'qty' => 3, 'preorder' => true]], 'customer_name' => 'করিম', 'customer_phone' => '01711111111']);
        $pay = $this->pay($this->a, '2027-01');
        $this->assertEquals([0, 60, 3000], [$pay['commission'], $pay['expected'], $pay['pending']]);
        $this->assertEquals([3000, 0], [SellerLedger::month($this->a->id, '2027-01')['pos'], SellerLedger::month($this->a->id, '2027-01')['cost']]);
        $this->travelTo('2027-02-03 11:00:00');
        $this->closeMonth('2027-01');
        $this->postJson(route('admin.pos.deliver', $sale->id))->assertOk();
        $this->assertEquals([0, 60], [$this->pay($this->a, '2027-01')['commission'], $this->pay($this->a, '2027-02')['commission']]);
        $this->assertEquals(1200, SellerLedger::month($this->a->id, '2027-02')['cost']);
    }

    public function test_online_money_earns_once_the_office_has_found_it(): void
    {
        $sale = $this->sell($this->a, 2, ['payment_method' => 'bkash', 'trx_id' => 'A1B2']);
        $this->assertEquals([0, 40], [$this->pay($this->a, '2027-01')['commission'], $this->pay($this->a, '2027-01')['expected']]);
        $url = route('admin.pos.stalls.match', $this->stall);
        $this->actingAs($this->a)->post($url, ['sale_ids' => [$sale->id]]);
        $this->assertNull($sale->fresh()->online_ok_at);
        $this->actingAs($this->admin)->get(route('admin.pos.stalls.show', $this->stall))->assertOk()->assertSee('অনলাইন টাকা মেলানো')->assertSee('A1B2');
        $this->post($url, ['sale_ids' => [$sale->id]])->assertSessionHas('success');
        $this->assertEquals([40, 0], [$this->pay($this->a, '2027-01')['commission'], $this->pay($this->a, '2027-01')['expected']]);
        $this->void($sale->fresh());
        $this->assertEquals(0, $this->pay($this->a, '2027-01')['commission']);
    }

    public function test_books_exchanged_by_another_seller_go_off_the_first_ones_sale(): void
    {
        $first = $this->sell($this->a, 3);
        $swap = $this->sell($this->b, 2, ['exchange' => ['sale_id' => $first->id, 'returns' => [['i' => 0, 'qty' => 1]]]]);
        $this->assertEquals([40, 40], [$this->pay($this->a, '2027-01')['commission'], $this->pay($this->b, '2027-01')['commission']]);
        SellerMoney::syncPos($swap->fresh());
        $this->assertEquals([2000, 2000], [$this->pay($this->a, '2027-01')['base'], $this->pay($this->b, '2027-01')['base']]);
        $this->void($swap);
        $this->assertEquals([60, 0], [$this->pay($this->a, '2027-01')['commission'], $this->pay($this->b, '2027-01')['commission']]);
    }

    public function test_a_publishers_own_rate_and_items_typed_by_hand(): void
    {
        $this->plan($this->a, ['rates' => ['publishers' => [0 => 10], 'typed' => false]]);
        $this->sell($this->a, 1, ['items' => [['id' => $this->book->id, 'qty' => 1], ['title' => 'কলম', 'price' => 500, 'qty' => 2]]]);
        $this->assertEquals(100, $this->pay($this->a, '2027-01')['commission']);
        $this->plan($this->a, ['rates' => null, 'monthly_target' => 50000, 'target_rule' => 'required']);
        $this->assertTrue(SellerCommission::estimate($this->a->id, [[$this->book->id, 1000.0]])['waits']);
    }

    public function test_two_stalls_share_one_target_and_the_news_goes_out_once(): void
    {
        $this->stall->update(['team_target' => 5000]);
        $second = Location::create(['name' => 'স্টল ২৪২', 'code' => 'ST-2', 'type' => 'showroom', 'is_central' => false, 'is_active' => true, 'open_from' => '2027-01-07', 'open_to' => '2027-02-06', 'team_with' => $this->stall->id]);
        $drawer = PosRegister::create(['name' => 'স্টল ২৪২', 'location_id' => $second->id, 'opening_cash' => 0, 'current_cash' => 0, 'status' => 'open']);
        $this->plan($this->a, ['monthly_target' => 90000, 'target_rule' => 'required']);
        $this->sell($this->a, 2);
        $this->assertEquals([0, 40], [$this->pay($this->a, '2027-01')['commission'], $this->pay($this->a, '2027-01')['held']]);
        $other = PosSale::create(['receipt_no' => 'POS-T2', 'cashier_id' => $this->admin->id, 'register_id' => $drawer->id, 'subtotal' => 3000, 'discount' => 0, 'paid_online' => 0, 'total' => 3000, 'paid_cash' => 3000, 'payment_method' => 'cash', 'items_json' => [], 'status' => 'completed', 'seller_id' => $this->b->id]);
        $told = fn () => \App\Models\AdminNotice::where('message', 'like', '%টার্গেট%')->count();
        $before = $told();
        SellerMoney::syncPos($other);
        SellerMoney::syncPos($other->fresh());
        $this->assertSame($before + 1, $told());
        $this->assertEquals([40, 0], [$this->pay($this->a, '2027-01')['commission'], $this->pay($this->a, '2027-01')['held']]);
        $this->actingAs($this->admin)->get(route('admin.pos.stalls.show', $second))->assertOk();
        $other->update(['status' => 'voided']);
        SellerMoney::syncPos($other->fresh());
        $this->assertSame($before + 2, $told());
        $this->assertEquals([0, 40], [$this->pay($this->a, '2027-01')['commission'], $this->pay($this->a, '2027-01')['held']]);
    }

    public function test_closing_a_month_says_what_is_still_held(): void
    {
        $this->sell($this->a, 2, ['payment_method' => 'bkash', 'trx_id' => 'Q1']);
        $this->travelTo('2027-02-03 11:00:00');
        $this->actingAs($this->admin)->post(route('admin.seller-ledger.close'), ['month' => '2027-01'])->assertSessionHas('error');
        $this->assertNull(SellerLedger::closed('2027-01'));
        $this->closeMonth('2027-01');
    }

    public function test_the_fairs_settlement_and_the_report_are_the_offices_only(): void
    {
        $this->stall->update(['team_target' => 50000]);
        $this->sell($this->a, 2);
        $this->travelTo('2027-01-08 11:00:00');
        $this->sell($this->b, 1);
        $url = route('admin.pos.stalls.settlement', $this->stall);
        $this->actingAs($this->a)->get($url)->assertDontSee('শফিক');
        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('রুমানা')->assertSee('শফিক')->assertSee('৩,০০০');
        $csv = $this->get($url . '?export=csv')->assertOk();
        $this->assertStringContainsString('রুমানা', $csv->streamedContent());
        // two days, two names on the drawer, one stall in the report
        foreach (['L' . $this->stall->id, 'স্টল ২৪১', 'স্টল ২৪১ 08'] as $key) {
            $page = $this->get(route('admin.pos.stall-report', ['stall' => $key]))->assertOk()->assertSee('সবার মিলে টার্গেট')->assertSee('৩,০০০');
            $this->assertSame(1, substr_count($page->getContent(), '<option value="L' . $this->stall->id . '"'));
        }
        $this->get(route('admin.pos.index'))->assertOk()->assertSee('ps-goal');
    }

    public function test_the_sellers_pages_count_the_counter(): void
    {
        $this->plan($this->a, ['monthly_target' => 50000, 'target_rule' => 'required']);
        $this->sell($this->a, 2);
        $this->actingAs($this->a)->get(route('subadmin.dashboard'))->assertOk()->assertSee('আজ আদায় <b>৳২,০০০</b>', false)->assertSee('রেজিস্টারে')->assertSee('টার্গেটের অপেক্ষায়')->assertSee('নদী');
        $this->get(route('subadmin.pay'))->assertOk()->assertSee('টার্গেটের অপেক্ষায়');
        $this->get(route('subadmin.goals'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.registrations.show', $this->a))->assertOk()->assertSee('নিয়োগের শেষ দিন')->assertSee('publisher_rates', false);
        $row = ['pay_type' => 'commission', 'commission_percent' => 2, 'commission_base' => 'sales', 'effective_month' => '2027-01', 'typed_known' => 1, 'publisher_rates' => [['id' => 0, 'percent' => 10]]];
        $this->post(route('admin.registrations.pay-plan', $this->a), $row)->assertSessionHasNoErrors();
        $rates = SellerPayPlan::where('user_id', $this->a->id)->first()->rates;
        $this->assertEquals([[0 => 10], false], [$rates['publishers'], $rates['typed']]);
        $this->post(route('admin.registrations.pay-plan', $this->a), ['publisher_rates' => [['id' => 999, 'percent' => 10]]] + $row)->assertSessionHasErrors();
    }
}
