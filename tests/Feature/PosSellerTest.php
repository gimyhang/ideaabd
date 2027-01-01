<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\PosRegister;
use App\Models\PosSale;
use App\Models\SellerCollection;
use App\Models\SellerMonthClose;
use App\Models\SellerPayPlan;
use App\Models\User;
use App\Support\CashFigures;
use App\Support\SellerLedger;
use App\Support\SellerScore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Book\Models\Book;
use Tests\TestCase;

/** A counter sale in a seller's name: counted for them once, and never twice in the main account. */
class PosSellerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;
    private User $other;
    private Book $book;
    private PosRegister $register;
    private \Modules\Inventory\Models\Location $stall;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 11:00:00');
        $this->admin = $this->user('admin', 'অ্যাডমিন');
        $this->seller = $this->user('seller', 'সেলার এক');
        $this->other = $this->user('seller', 'সেলার দুই');
        $this->book = Book::create(['title' => 'নদী', 'slug' => 'pos-seller-book', 'price' => 300, 'cost_price' => 100, 'is_active' => true, 'stock_quantity' => 50, 'format' => 'printed', 'author_name' => 'লেখক']);
        $this->stall = \Modules\Inventory\Models\Location::create(['name' => 'মেলার স্টল', 'code' => 'ST-77', 'type' => 'showroom', 'is_central' => false, 'is_active' => true]);
        \Modules\Inventory\Models\Inventory::create(['book_id' => $this->book->id, 'location_id' => $this->stall->id, 'quantity' => 50, 'min_alert_quantity' => 0]);
        $this->register = PosRegister::create(['name' => 'স্টল', 'location_id' => $this->stall->id, 'opening_cash' => 0, 'current_cash' => 0, 'status' => 'open']);
        foreach ([$this->seller, $this->other] as $s) {
            \App\Models\PosPosting::create(['location_id' => $this->stall->id, 'user_id' => $s->id, 'from_on' => '2026-11-01', 'to_on' => '2026-12-31']);
        }
        foreach ([$this->seller, $this->other] as $s) {
            SellerPayPlan::create(['user_id' => $s->id, 'effective_month' => '2026-11', 'pay_type' => 'commission', 'monthly_salary' => 0, 'commission_percent' => 10, 'commission_base' => 'collected']);
        }
    }

    private function user(string $role, string $name, array $extra = []): User
    {
        static $n = 0;
        $n++;

        return User::create($extra + ['name' => $name, 'email' => "ps{$n}@example.test", 'phone' => '0175000' . (1000 + $n), 'password' => Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => $role, 'reg_type' => $role,
            'reg_status' => 'approved', 'approved_at' => now(), 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function sell(?User $for, int $qty = 1, array $extra = [])
    {
        return $this->actingAs($this->admin)->postJson(route('admin.pos.checkout'), $extra + ['items' => [['id' => $this->book->id, 'qty' => $qty]], 'payment_method' => 'cash', 'seller_id' => $for?->id]);
    }

    private function month(User $u, string $m = '2026-12'): array
    {
        return SellerLedger::month($u->id, $m);
    }

    public function test_a_counter_sale_counts_for_the_seller_and_once_for_the_shop(): void
    {
        $answer = $this->sell($this->seller, 2)->assertOk();
        $this->assertStringContainsString('সেলার এক', $answer->json('rows'));
        $this->assertStringContainsString('সেলার এক', $answer->json('people'));
        $this->sell(null)->assertOk();
        $this->assertSame([$this->seller->id, null], PosSale::orderBy('id')->pluck('seller_id')->map(fn ($v) => $v ? (int) $v : null)->all());

        $m = $this->month($this->seller);
        $this->assertEquals([600, 0, 0, 60, 200], [$m['pos'], $m['sales'], $m['collected'], $m['commission'], $m['cost']]);
        $this->assertEquals(0, $this->month($this->other)['pos']);
        // the drawer has the money: none of it is in the seller's hands, and the main account has each sale once
        $this->assertEquals(0, SellerLedger::cashInHand($this->seller->id));
        $cash = CashFigures::totals(CashFigures::daily('2026-12-01', '2026-12-31'));
        $this->assertEquals(900, $cash['in_by']['pos']);
        $this->assertEquals(0, $cash['in_by']['bills'] ?? 0);
        $this->assertEquals(600, SellerScore::sales($this->seller->id, '2026-12-15', '2026-12-15'));
        $this->assertSame($this->seller->id, SellerScore::ranking('2026-12')[0]['id']);

        // the same receipt cannot be written again as the seller's own bill
        $no = PosSale::first()->receipt_no;
        $this->actingAs($this->seller)->postJson(route('subadmin.bills.store'), ['type' => 'invoice', 'bill_date' => '2026-12-15', 'customer_name' => 'রহিম', 'reference_no' => $no, 'payment_method' => 'cash', 'payment_status' => 'paid', 'paid_amount' => 300,
            'items' => [['book_id' => $this->book->id, 'title' => 'নদী', 'qty' => 1, 'price' => 300]]])->assertStatus(422);
        $this->assertSame(0, Bill::count());
    }

    public function test_changing_the_seller_moves_the_sale_and_cancelling_takes_it_back(): void
    {
        $this->sell(null)->assertOk();
        $sale = PosSale::first();
        $to = fn ($id) => $this->actingAs($this->admin)->postJson(route('admin.pos.seller', $sale->id), ['seller_id' => $id]);
        $to($this->seller->id)->assertOk();
        $to($this->seller->id)->assertOk();
        $this->assertEquals([300, 0], [$this->month($this->seller)['pos'], $this->month($this->other)['pos']]);
        $to($this->other->id)->assertOk();
        $this->assertEquals([0, 300], [$this->month($this->seller)['pos'], $this->month($this->other)['pos']]);
        $this->assertEquals(300, SellerCollection::sum('amount'));
        $this->postJson(route('admin.pos.void', $sale->id), ['reason' => 'ফেরত'])->assertOk();
        $this->assertEquals(0, $this->month($this->other)['pos']);
        $this->assertEquals(0, $this->month($this->other)['commission']);
        $to($this->seller->id)->assertStatus(422);
    }

    public function test_a_closed_month_is_not_touched(): void
    {
        $this->travelTo('2026-11-20 11:00:00');
        $this->sell($this->seller)->assertOk();
        $this->travelTo('2026-12-15 11:00:00');
        $this->actingAs($this->admin)->post(route('admin.seller-ledger.close'), ['month' => '2026-11']);
        $this->assertSame(1, SellerMonthClose::count());
        $this->postJson(route('admin.pos.void', PosSale::first()->id))->assertOk();
        $this->assertEquals(300, $this->month($this->seller, '2026-11')['pos']);
        $this->assertEquals([-300, -30], [$this->month($this->seller)['pos'], $this->month($this->seller)['commission']]);
    }

    public function test_only_an_approved_active_seller_can_be_chosen(): void
    {
        $waiting = $this->user('customer', 'কুদ্দুস মোল্লা', ['reg_type' => 'seller', 'reg_status' => 'pending']);
        $off = $this->user('seller', 'মফিজ আলী', ['is_active' => false]);
        foreach ([$waiting, $off, $this->admin] as $no) {
            $this->sell($no)->assertStatus(422);
        }
        $this->assertSame(0, PosSale::count());
        $this->assertSame(50, (int) $this->book->fresh()->stock_quantity);
        $this->get(route('admin.pos.index'))->assertOk()->assertSee('id="psSeller"', false)->assertSee('সেলার দুই')->assertDontSee('কুদ্দুস মোল্লা')->assertDontSee('মফিজ আলী');
    }

    public function test_offline_bills_keep_their_seller_and_are_counted_once(): void
    {
        $off = $this->user('seller', 'বন্ধ', ['is_active' => false]);
        $bill = fn ($no, $who) => ['receipt_no' => $no, 'items' => [['id' => $this->book->id, 'qty' => 1, 'price' => 300]], 'payment_method' => 'cash', 'total' => 300, 'seller_id' => $who->id, 'timestamp' => now()->subHour()->toIso8601String()];
        foreach ([1, 2] as $_) {
            $this->actingAs($this->admin)->postJson(route('admin.pos.offline-sync'), ['sales' => [$bill('POS-OFF-1', $this->seller), $bill('POS-OFF-2', $off)]])->assertOk();
        }
        $this->assertSame(2, PosSale::count());
        $this->assertEquals(300, $this->month($this->seller)['pos']);
        $this->assertNull(PosSale::where('receipt_no', 'POS-OFF-2')->first()->seller_id);
    }

    public function test_a_seller_at_the_counter_sells_in_their_own_name_only(): void
    {
        $this->permission(true);
        $this->sell($this->other)->assertOk();
        $this->actingAs($this->seller)->get(route('admin.pos.index'))->assertOk()->assertDontSee('id="psSeller"', false)->assertDontSee('নিজের বিলে');
        $this->postJson(route('admin.pos.checkout'), ['items' => [['id' => $this->book->id, 'qty' => 1]], 'payment_method' => 'cash', 'seller_id' => $this->other->id])->assertOk();
        $this->assertSame($this->seller->id, (int) PosSale::latest('id')->first()->seller_id);
        $this->postJson(route('admin.pos.seller', PosSale::first()->id), ['seller_id' => $this->seller->id])->assertForbidden();
    }

    private function permission(bool $on): void
    {
        $key = DB::table('admin_permissions')->where('key', 'pos.operate')->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['key' => 'pos.operate', 'name' => 'POS', 'module' => 'pos', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_has_permissions')->where('user_id', $this->seller->id)->where('permission_id', $key)->delete();
        DB::table('user_has_permissions')->insert(['user_id' => $this->seller->id, 'permission_id' => $key, 'is_granted' => $on]);
    }

    private function own(array $extra = [])
    {
        return $this->actingAs($this->seller->fresh())->postJson(route('admin.pos.checkout'), $extra + ['items' => [['id' => $this->book->id, 'qty' => 1]], 'payment_method' => 'cash']);
    }

    public function test_a_seller_at_the_counter_has_no_office_powers(): void
    {
        $this->permission(true);
        $this->sell($this->other)->assertOk();
        $theirs = PosSale::first();
        $mine = $this->own()->assertOk();
        $this->assertStringNotContainsString($theirs->receipt_no, $mine->json('rows'));
        $this->assertEquals([300, 1], [$mine->json('today.sales'), $mine->json('today.bills')]);
        $id = $mine->json('sale.id');

        $this->get(route('admin.pos.index'))->assertOk()->assertDontSee($theirs->receipt_no)->assertDontSee('title="POS সেটিংস"', false)->assertDontSee(route('admin.pos.stall-report'), false);
        $this->getJson(route('admin.pos.shift-report'))->assertOk()->assertJsonPath('sellers', []);
        $this->postJson(route('admin.pos.settings'), ['sell_without_stock' => true, 'edit_price' => true, 'presets' => '0, 90'])->assertForbidden();
        $this->get(route('admin.pos.stall-report'))->assertForbidden();
        $this->get(route('admin.pos.receipt', $theirs->id))->assertNotFound();
        $this->get(route('admin.pos.receipt', $id))->assertOk();
        $this->postJson(route('admin.pos.void', $theirs->id))->assertNotFound();
        $this->assertFalse($theirs->fresh()->isVoided());
        // a seller asks, the administrator cancels
        $this->postJson(route('admin.pos.void', $id))->assertStatus(422);
        $this->postJson(route('admin.pos.void', $id), ['reason' => 'গ্রাহক ফেরত দিয়েছেন'])->assertOk();
        $this->postJson(route('admin.pos.void', $id), ['reason' => 'গ্রাহক ফেরত দিয়েছেন'])->assertStatus(422);
        $this->assertFalse(PosSale::find($id)->isVoided());
        $ask = \App\Models\SellerRequest::where('type', 'pos_void')->sole();
        $this->actingAs($this->seller)->post(route('admin.seller-ledger.requests.answer', $ask), ['status' => 'done']);
        $this->assertFalse(PosSale::find($id)->isVoided());
        $stock = (int) $this->book->fresh()->stock_quantity;
        $this->actingAs($this->admin)->get(route('admin.seller-control.index'))->assertOk()->assertSee('কাউন্টারের বিল');
        $this->post(route('admin.seller-ledger.requests.answer', $ask), ['status' => 'done'])->assertSessionHas('success');
        $this->assertTrue(PosSale::find($id)->isVoided());
        $this->assertSame($stock + 1, (int) $this->book->fresh()->stock_quantity);
        $this->actingAs($this->seller);
        $this->get(route('subadmin.dashboard'))->assertOk()->assertSee(route('admin.pos.index'), false);

    }

    public function test_a_seller_cannot_go_past_their_discount_limit_at_the_counter(): void
    {
        $this->permission(true);
        DB::table('admin_dashboard_settings')->updateOrInsert(['key' => 'seller_max_discount'], ['value' => '20']);
        \App\Support\SiteSetting::clearCache();
        $this->own(['discount_percent' => 30])->assertStatus(422);
        $this->own(['items' => [['id' => $this->book->id, 'qty' => 1, 'price' => 10]]])->assertStatus(422);
        $this->own(['discount' => 61])->assertStatus(422);
        $this->assertSame([0, 50], [PosSale::count(), (int) $this->book->fresh()->stock_quantity]);
        $this->own(['discount_percent' => 20])->assertOk();
        $this->book->update(['discount_price' => 200]);   // the shop's own offer is always allowed, nothing more on top
        $this->own()->assertOk();
        $this->own(['discount_percent' => 5])->assertStatus(422);
        $this->sell(null, 1, ['discount_percent' => 50])->assertOk();   // the office has no such limit
    }

    public function test_the_counter_is_shut_to_a_seller_without_approval_or_permission(): void
    {
        $this->permission(false);
        $this->actingAs($this->seller)->get(route('admin.pos.index'))->assertForbidden();
        $this->get(route('subadmin.dashboard'))->assertOk()->assertDontSee('href="' . route('admin.pos.index') . '"', false);
        $this->permission(true);
        $this->seller->forceFill(['reg_status' => 'pending', 'approved_at' => null])->save();
        $this->assertNotSame(200, $this->actingAs($this->seller->fresh())->get(route('admin.pos.index'))->status());
        $this->assertNotSame(200, $this->own()->status());
        $this->assertSame(0, PosSale::count());
    }

    /** Salary by the month and 2% of the sales once the target is reached: seen by the seller every day. */
    public function test_the_seller_sees_each_days_sales_and_the_bonus_after_the_target(): void
    {
        SellerPayPlan::where('user_id', $this->seller->id)->update(['pay_type' => 'both', 'monthly_salary' => 10000, 'commission_percent' => 2, 'commission_base' => 'sales', 'monthly_target' => 1500, 'target_rule' => 'required']);
        $this->travelTo('2026-12-14 11:00:00');
        $this->sell($this->seller, 2)->assertOk();
        $this->travelTo('2026-12-15 11:00:00');
        $this->sell($this->seller, 1)->assertOk();

        $plan = SellerPayPlan::where('user_id', $this->seller->id)->first();
        $pay = $plan->monthSummary();
        $this->assertEquals([900, 0, 18, false], [$pay['base'], $pay['commission'], $pay['held'], $pay['met']]);
        $daily = SellerScore::daily($this->seller->id, $plan);
        $this->assertEquals([300, 900], [$daily['today'], $daily['total']]);
        $this->assertEquals([['2026-12-14', 600, 600, 12], ['2026-12-15', 300, 900, 6]], array_map('array_values', $daily['days']));
        $page = fn () => $this->actingAs($this->seller)->get(route('subadmin.dashboard'))->assertOk();
        $page()->assertSee('টার্গেট পূরণ হলে জমা হবে (২%)')->assertSee('আর ৳৬০০ হলে টার্গেট পূরণ হবে')->assertSee('বইমেলার বিল');

        $this->sell($this->seller, 2)->assertOk();
        $pay = $plan->monthSummary();
        $this->assertEquals([1500, 30, 0, true], [$pay['base'], $pay['commission'], $pay['held'], $pay['met']]);
        $page()->assertSee('বোনাস জমা হয়েছে (২%)')->assertSee('টার্গেট পূরণ হয়েছে।')->assertDontSee('টার্গেট পূরণ হলে জমা হবে');
        $this->assertStringNotContainsString('৳৩০</b>', $this->actingAs($this->other)->get(route('subadmin.dashboard'))->getContent());
    }

    public function test_the_pages_show_the_counter_sales(): void
    {
        $this->sell($this->seller)->assertOk();
        $no = PosSale::first()->receipt_no;
        $this->get(route('admin.pos.receipt', PosSale::first()->id))->assertOk()->assertSee('সেলার এক');
        $this->getJson(route('admin.pos.shift-report'))->assertOk()->assertJsonPath('sellers.0.name', 'সেলার এক');
        foreach ([route('admin.pos.index'), route('subadmin.dashboard'), route('admin.seller-ledger.index'), route('admin.seller-ledger.index', ['export' => 'csv']), route('admin.registrations.pay', $this->seller),
            route('admin.seller-control.compare', ['a' => $this->seller->id, 'b' => $this->other->id])] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
        }
        $this->actingAs($this->seller)->get(route('subadmin.dashboard'))->assertOk()->assertSee('কাউন্টারে বিক্রি')->assertSee('এর মধ্যে কাউন্টারে')->assertSee($no);
        $this->get(route('subadmin.pay'))->assertOk()->assertSee($no);
        $this->get(route('subadmin.ledger'))->assertOk()->assertSee('কাউন্টারে বিক্রি');
        $this->actingAs($this->other)->get(route('subadmin.dashboard'))->assertOk()->assertDontSee($no);
    }
}
