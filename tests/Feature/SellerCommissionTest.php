<?php

namespace Tests\Feature;

use App\Models\AdminDashboardSetting;
use App\Models\Bill;
use App\Models\BillLog;
use App\Models\Order;
use App\Models\SellerCollection;
use App\Models\SellerEntry;
use App\Models\SellerNotice;
use App\Models\SellerPayPlan;
use App\Models\SellerRequest;
use App\Models\User;
use App\Support\SellerLedger;
use App\Support\SellerMoney;
use App\Support\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Book\Models\Book;
use Tests\TestCase;

/** Commission that counts itself, and the rules that keep a seller's bills honest. */
class SellerCommissionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-20 12:00:00');
        SiteSetting::clearCache();
        $this->admin = $this->user('admin');
        $this->seller = $this->user('seller');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        static $n = 0;
        $n++;

        return User::create(['name' => "ব্যবহারকারী {$n}", 'email' => "c{$n}@example.test", 'phone' => '0175000' . (1000 + $n),
            'password' => \Illuminate\Support\Facades\Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => $role, 'reg_type' => $role === 'seller' ? 'seller' : null,
            'reg_status' => 'approved', 'approved_at' => now(), 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function plan(array $extra = [], string $from = '2026-01'): SellerPayPlan
    {
        return SellerPayPlan::create($extra + ['user_id' => $this->seller->id, 'effective_month' => $from, 'pay_type' => 'commission',
            'commission_percent' => 10, 'commission_base' => 'collected']);
    }

    /** Through the real form, as the seller (or someone else). */
    private function sell(array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->seller)->post(route('subadmin.bills.store'), $extra + ['customer_name' => 'ক্রেতা', 'payment_method' => 'cash',
            'payment_status' => 'paid', 'items' => [['title' => 'খাতা', 'qty' => 1, 'price' => 1000]]]);
    }

    private function handover(float $amount, string $kind = 'handover'): SellerEntry
    {
        $this->actingAs($this->admin)->post(route('admin.seller-ledger.entry', $this->seller), ['kind' => $kind, 'amount' => $amount, 'entry_date' => now()->toDateString(),
            'method' => 'cash', 'source' => 'sales'] + ($kind === 'expense' ? ['category' => 'food'] : []))->assertSessionHasNoErrors();

        return SellerEntry::latest('id')->first();
    }

    private function earned(string $month = '2026-03'): array
    {
        $row = SellerPayPlan::history($this->seller->id)[$month];

        return [$row['commission'], $row['pending']];
    }

    private function close(string $month): void
    {
        $this->actingAs($this->admin)->post(route('admin.seller-ledger.close'), ['month' => $month])->assertSessionHas('success');
    }

    public function test_cash_is_confirmed_by_the_handover_alone_oldest_first(): void
    {
        $this->plan();
        $this->sell();
        $this->sell(['items' => [['title' => 'কলম', 'qty' => 1, 'price' => 500]]]);
        $this->assertSame([0.0, 1500.0], $this->earned(), 'marking a bill paid earns nothing yet');

        $first = $this->handover(1200);
        $this->assertSame([120.0, 300.0], $this->earned());
        $this->assertNotNull(Bill::first()->verified_at);
        $this->assertNull(Bill::latest('id')->first()->verified_at, 'covered in part only');
        $this->handover(300, 'expense');   // spent for the office out of sales cash
        $this->assertSame([150.0, 0.0], $this->earned());
        $this->assertSame(0.0, SellerLedger::cashInHand($this->seller->id));

        $this->actingAs($this->admin)->post(route('admin.seller-ledger.review', [$this->seller, $first]), ['action' => 'void', 'reason' => 'ভুল']);
        $this->assertSame([30.0, 1200.0], $this->earned(), 'a voided handover takes its commission back');
        $this->assertGreaterThan(0, SellerNotice::where('user_id', $this->seller->id)->count());
    }

    public function test_other_money_waits_for_the_admin_and_vat_earns_nothing(): void
    {
        $this->plan();
        $this->sell(['payment_method' => 'bkash', 'tax' => 100]);
        $this->handover(5000);
        $this->assertSame([0.0, 1000.0], $this->earned());

        $bill = Bill::first();
        $this->actingAs($this->admin)->post(route('admin.registrations.verify-bills', $this->seller), ['bill_ids' => [$bill->id], 'action' => 'verify']);
        $this->assertSame([100.0, 0.0], $this->earned());   // 10% of 1000, not of 1100
        $this->post(route('admin.registrations.verify-bills', $this->seller), ['bill_ids' => [$bill->id], 'action' => 'unverify']);
        $this->assertSame([0.0, 1000.0], $this->earned());
    }

    public function test_a_due_collected_later_earns_in_the_month_it_came_in(): void
    {
        $this->plan();
        Carbon::setTestNow('2026-02-10 10:00:00');
        $this->sell(['payment_status' => 'unpaid']);
        Carbon::setTestNow('2026-03-20 12:00:00');
        $this->close('2026-02');
        $bill = Bill::first();

        $pay = route('subadmin.bills.quick-pay', $bill);
        $this->actingAs($this->seller)->post($pay, ['amount' => 1001])->assertSessionHasErrors('amount');
        $this->post($pay, ['amount' => 100, 'paid_on' => '2026-02-15'])->assertSessionHasErrors('paid_on');
        $this->post($pay, ['amount' => 100, 'paid_on' => '2026-03-21'])->assertSessionHasErrors('paid_on');
        $this->post($pay, ['amount' => 400, 'method' => 'bkash', 'paid_on' => '2026-03-15'])->assertSessionHasNoErrors();
        $this->post($pay, ['amount' => 600, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame(['bkash', 'cash'], SellerCollection::orderBy('id')->pluck('method')->all());
        $this->assertSame(600.0, SellerLedger::cashInHand($this->seller->id));

        $this->handover(600);
        $this->assertSame([60.0, 400.0], $this->earned());
        $this->assertSame(0.0, $this->earned('2026-02')[0]);
        $this->assertSame(1000.0, SellerLedger::month($this->seller->id, '2026-03')['collected']);
        $this->assertSame(1000.0, SellerLedger::month($this->seller->id, '2026-02')['sales']);
    }

    public function test_a_payment_can_be_undone_the_same_day_and_not_after_the_office_confirmed_it(): void
    {
        $this->sell(['payment_status' => 'unpaid']);
        $bill = Bill::first();
        $this->post(route('subadmin.bills.quick-pay', $bill), ['amount' => 300]);
        $undo = fn () => route('subadmin.bills.undo-payment', [$bill, SellerCollection::latest('id')->first()]);
        $this->actingAs($this->user('seller'))->post($undo())->assertForbidden();
        $this->actingAs($this->seller)->post($undo())->assertSessionHas('success');
        $this->assertSame(['0.00', '1000.00', 'unpaid'], [$bill->refresh()->paid_amount, $bill->due_amount, $bill->payment_status]);
        $this->assertSame(0, SellerCollection::count());

        $this->post(route('subadmin.bills.quick-pay', $bill), ['amount' => 300]);
        Carbon::setTestNow('2026-03-21 12:00:00');
        $this->post($undo())->assertSessionHas('error');
        $this->handover(300);
        $this->post($undo())->assertSessionHas('error');
        $this->assertSame('300.00', $bill->refresh()->paid_amount);
    }

    public function test_a_bill_cannot_be_overpaid_worthless_in_the_future_or_in_a_closed_month(): void
    {
        $this->sell(['paid_amount' => 50000])->assertSessionHasNoErrors();
        $this->assertSame('1000.00', Bill::first()->paid_amount);
        $this->sell(['items' => [['title' => 'খাতা', 'qty' => 1, 'price' => 0]]])->assertSessionHasErrors('items');
        $this->sell(['type' => 'challan', 'items' => [['title' => 'খাতা', 'qty' => 1, 'price' => 0]]])->assertSessionHasNoErrors();
        $this->sell(['bill_date' => '2026-03-21'])->assertSessionHasErrors('bill_date');
        $this->close('2026-02');
        $this->sell(['bill_date' => '2026-02-20'])->assertSessionHasErrors('bill_date');
        $this->sell(['type' => 'quotation'])->assertSessionHasNoErrors();
        $offer = Bill::where('type', 'quotation')->first();
        $this->assertSame('0.00', $offer->paid_amount);
        $this->post(route('subadmin.bills.quick-pay', $offer))->assertSessionHasErrors('amount');
        $this->assertSame(1, SellerCollection::count());
    }

    public function test_the_discount_limit_binds_the_seller_and_not_the_admin(): void
    {
        $book = Book::forceCreate(['title' => 'দামি বই', 'slug' => 'limit-1', 'price' => 200, 'is_active' => true, 'stock_quantity' => 50]);
        $offer = Book::forceCreate(['title' => 'অফারের বই', 'slug' => 'limit-2', 'price' => 200, 'discount_price' => 60, 'is_active' => true, 'stock_quantity' => 50]);
        $line = fn (Book $b, float $price, float $pct = 0) => ['items' => [['book_id' => $b->id, 'title' => $b->title, 'qty' => 2, 'price' => $price, 'discount_pct' => $pct]]];

        $this->sell($line($book, 200, 50))->assertSessionHasNoErrors();
        $this->sell($line($book, 200, 51))->assertSessionHasErrors('items.0.price');
        $this->sell($line($book, 90))->assertSessionHasErrors('items.0.price');
        $this->sell($line($book, 200, 40) + ['special_discount_type' => 'percent', 'special_discount_value' => 30])->assertSessionHasErrors('items.0.price');
        $this->sell($line($book, 250))->assertSessionHasErrors('items.0.price');
        $this->sell($line($offer, 200, 70))->assertSessionHasNoErrors();   // the shop's own offer
        $this->sell($line($book, 200, 90), $this->admin)->assertSessionHasNoErrors();

        $save = route('admin.seller-ledger.discount-limit');
        $this->actingAs($this->seller)->post($save, ['seller_max_discount' => 100])->assertForbidden();
        $this->actingAs($this->admin)->post($save, ['seller_max_discount' => 20])->assertSessionHasNoErrors();
        $this->assertSame(20.0, SellerMoney::maxDiscount());
        $this->sell($line($book, 200, 25))->assertSessionHasErrors('items.0.price');
        AdminDashboardSetting::where('key', 'seller_max_discount')->delete();
        SiteSetting::clearCache();
    }

    public function test_a_seller_cannot_change_or_remove_what_the_office_has_confirmed(): void
    {
        $this->sell();
        $bill = Bill::first();
        $form = ['customer_name' => 'ক্রেতা', 'payment_method' => 'cash', 'payment_status' => 'paid', 'items' => [['title' => 'খাতা', 'qty' => 1, 'price' => 1500]]];

        $this->delete(route('subadmin.bills.destroy', $bill))->assertSessionHas('error');   // money was received
        $this->put(route('subadmin.bills.update', $bill), $form)->assertSessionHasNoErrors();
        $this->assertSame(['1500.00', '1000.00', '500.00', 'partial'], [$bill->refresh()->total, $bill->paid_amount, $bill->due_amount, $bill->payment_status]);
        $this->put(route('subadmin.bills.update', $bill), ['items' => [['title' => 'খাতা', 'qty' => 1, 'price' => 200]]] + $form)->assertSessionHas('error');

        $this->handover(1000);
        $this->actingAs($this->seller)->put(route('subadmin.bills.update', $bill), $form)->assertSessionHas('error');
        $this->get(route('subadmin.bills.edit', $bill))->assertRedirect(route('subadmin.bills.show', $bill));
        $this->post(route('subadmin.bills.bulk-action'), ['bulk_action' => 'delete', 'bill_ids' => [$bill->id]])->assertSessionHas('error');
        $this->assertNotNull(Bill::find($bill->id));

        $this->actingAs($this->admin)->delete(route('subadmin.bills.destroy', $bill))->assertSessionHas('success');
        $this->assertSame(0, SellerCollection::count());
        $this->assertSame(['created', 'edited', 'deleted'], BillLog::where('bill_id', $bill->id)->orderBy('id')->pluck('action')->all());

        $this->sell(['payment_status' => 'unpaid']);
        $this->delete(route('subadmin.bills.destroy', Bill::latest('id')->first()))->assertSessionHas('success');
    }

    public function test_nobody_edits_a_bill_of_a_closed_month(): void
    {
        Carbon::setTestNow('2026-02-10 10:00:00');
        $this->sell(['payment_status' => 'unpaid']);
        Carbon::setTestNow('2026-03-20 12:00:00');
        $this->close('2026-02');
        $bill = Bill::first();
        foreach ([$this->seller, $this->admin] as $who) {
            $this->actingAs($who)->delete(route('subadmin.bills.destroy', $bill))->assertSessionHas('error');
            $this->put(route('subadmin.bills.update', $bill), ['customer_name' => 'x', 'payment_method' => 'cash', 'payment_status' => 'paid',
                'items' => [['title' => 'a', 'qty' => 1, 'price' => 5]]])->assertSessionHas('error');
        }
        $this->assertSame('1000.00', $bill->refresh()->total);
    }

    public function test_editing_keeps_the_special_discount(): void
    {
        $this->sell(['special_discount_type' => 'percent', 'special_discount_value' => 10, 'payment_status' => 'unpaid']);
        $bill = Bill::first();
        $this->assertSame('900.00', $bill->total);
        $html = $this->get(route('subadmin.bills.edit', $bill))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="special_discount_value"\s+class="[^"]*" value="10"/', $html);
        $this->assertMatchesRegularExpression('/value="percent" checked/', $html);

        // a bill from before the discount was stored on its own
        DB::table('bills')->where('id', $bill->id)->update(['special_discount_type' => null, 'special_discount_value' => null]);
        $html = $this->get(route('subadmin.bills.edit', $bill))->getContent();
        $this->assertMatchesRegularExpression('/name="special_discount_value"\s+class="[^"]*" value="100"/', $html);
        $this->assertMatchesRegularExpression('/value="fixed" checked/', $html);
    }

    public function test_returned_books_lower_the_bill_the_commission_and_go_back_to_stock(): void
    {
        $this->plan();
        $book = Book::forceCreate(['title' => 'ফেরত বই', 'slug' => 'back-1', 'price' => 200, 'is_active' => true, 'stock_quantity' => 10]);
        $this->sell(['items' => [['book_id' => $book->id, 'title' => $book->title, 'qty' => 5, 'price' => 200]]]);
        $this->assertSame(5, (int) $book->fresh()->stock_quantity);
        $bill = Bill::first();
        $back = ['qty' => [2], 'reason' => 'ছেঁড়া'];
        $this->post(route('subadmin.bills.return', $bill), $back)->assertSessionHasErrors('qty');   // a refund is the admin's to give
        $this->handover(1000);
        $this->assertSame(100.0, $this->earned()[0]);

        $this->post(route('subadmin.bills.return', $bill), ['qty' => [6]] + $back)->assertSessionHasErrors('qty');
        $this->post(route('subadmin.bills.return', $bill), $back)->assertSessionHasNoErrors();
        $bill->refresh();
        $this->assertSame(['600.00', '600.00', 'paid', 3], [$bill->total, $bill->paid_amount, $bill->payment_status, $bill->items[0]['qty']]);
        $this->assertSame(7, (int) $book->fresh()->stock_quantity);
        $this->assertSame(60.0, $this->earned()[0]);
        $this->get(route('subadmin.bills.show', $bill))->assertOk()->assertSee('2 returned');

        $this->delete(route('subadmin.bills.destroy', $bill));
        $this->assertSame(10, (int) $book->fresh()->stock_quantity);
    }

    public function test_a_return_after_the_month_closed_is_taken_off_the_current_month(): void
    {
        $this->plan();
        Carbon::setTestNow('2026-02-10 10:00:00');
        $this->sell(['items' => [['title' => 'বই', 'qty' => 4, 'price' => 250]]]);
        $this->handover(1000);
        Carbon::setTestNow('2026-03-20 12:00:00');
        $this->close('2026-02');
        $this->sell();
        $this->handover(1000);

        $this->post(route('subadmin.bills.return', Bill::first()), ['qty' => [1], 'reason' => 'x'])->assertSessionHasNoErrors();
        $this->assertSame(100.0, $this->earned('2026-02')[0]);
        $this->assertSame(75.0, $this->earned()[0]);
        $f = SellerLedger::month($this->seller->id, '2026-03');
        $this->assertSame([750.0, 750.0], [$f['sales'], $f['collected']]);
        $this->assertSame(1000.0, SellerLedger::month($this->seller->id, '2026-02')['sales']);
        $this->assertSame(-250.0, SellerLedger::cashInHand($this->seller->id));
    }

    public function test_a_plan_on_sales_counts_verified_bills_and_takes_returns_back(): void
    {
        $this->plan(['commission_base' => 'sales']);
        Carbon::setTestNow('2026-02-10 10:00:00');
        $this->sell(['payment_status' => 'unpaid', 'items' => [['title' => 'বই', 'qty' => 2, 'price' => 500]]]);
        $bill = Bill::first();
        $this->actingAs($this->admin)->post(route('admin.registrations.verify-bills', $this->seller), ['bill_ids' => [$bill->id], 'action' => 'verify']);
        $this->assertSame(100.0, $this->earned('2026-02')[0]);
        Carbon::setTestNow('2026-03-20 12:00:00');
        $this->close('2026-02');
        $this->sell();
        $this->handover(1000);
        $this->assertSame(100.0, $this->earned()[0], 'paid in full and handed over: verified by itself');
        $this->post(route('subadmin.bills.return', $bill), ['qty' => [1], 'reason' => 'x'])->assertSessionHasNoErrors();
        $this->assertSame([100.0, 50.0], [$this->earned('2026-02')[0], $this->earned()[0]]);
    }

    public function test_rates_by_book_category_and_tier(): void
    {
        $category = DB::table('categories')->insertGetId(['name' => 'কবিতা', 'slug' => 'rate-cat', 'created_at' => now(), 'updated_at' => now()]);
        $make = fn (string $slug, ?int $cat) => Book::forceCreate(['title' => "বই {$slug}", 'slug' => $slug, 'price' => 1000, 'category_id' => $cat, 'is_active' => true, 'stock_quantity' => 9]);
        [$own, $poem, $plain] = [$make('r1', $category), $make('r2', $category), $make('r3', null)];

        $this->actingAs($this->admin)->post(route('admin.registrations.pay-plan', $this->seller), ['pay_type' => 'commission', 'commission_percent' => 5,
            'tiers' => [['from' => 3000, 'percent' => 8], ['from' => '', 'percent' => '']], 'category_rates' => [['id' => $category, 'percent' => 10]],
            'book_rates' => [['book' => $own->id . ' — ' . $own->title, 'percent' => 20]]])->assertSessionHasNoErrors();
        $this->post(route('admin.registrations.pay-plan', $this->seller), ['pay_type' => 'commission', 'commission_percent' => 5, 'tiers' => [['from' => 3000]]])->assertSessionHasErrors();
        $this->get(route('admin.registrations.show', $this->seller))->assertOk()->assertSee('name="tiers[0][from]"', false)->assertSee($own->id . ' — ', false);

        $line = fn (Book $b) => ['book_id' => $b->id, 'title' => $b->title, 'qty' => 1, 'price' => 1000];
        $this->sell(['items' => [$line($own), $line($plain)]]);
        $this->handover(2000);
        $this->assertSame(250.0, $this->earned()[0]);   // 20% + 5%
        $this->sell(['items' => [$line($poem)]]);
        $this->handover(1000);
        $this->assertSame(380.0, $this->earned()[0]);   // 200 + 80 (tier 8%) + 100
        $lines = SellerPayPlan::history($this->seller->id)['2026-03']['plan']->monthLines('2026-03');
        $this->assertSame([280.0, 100.0], array_column($lines, 'commission'));
    }

    public function test_salary_from_the_joining_day_and_overpayment_carried_on(): void
    {
        Carbon::setTestNow('2026-02-20 12:00:00');
        $this->plan(['pay_type' => 'salary', 'monthly_salary' => 2800, 'start_date' => '2026-02-15'], '2026-02');
        $row = SellerPayPlan::history($this->seller->id)['2026-02'];
        $this->assertSame([1400.0, 600.0, 600.0], [$row['salary'], $row['accrued'], $row['due_now']]);
        $this->handoverAdvance(2000);

        Carbon::setTestNow('2026-03-31 12:00:00');
        $history = SellerPayPlan::history($this->seller->id);
        $this->assertSame([0.0, -600.0, 2200.0], [$history['2026-02']['due'], $history['2026-03']['carry'], $history['2026-03']['due']]);
        $this->assertSame(2200.0, SellerLedger::month($this->seller->id, '2026-03')['payable']);
        $pay = ['month' => '2026-03', 'method' => 'cash', 'paid_on' => '2026-03-31'];
        $this->actingAs($this->admin)->post(route('admin.registrations.payout', $this->seller), $pay + ['amount' => 2201])->assertSessionHasErrors('amount');
        $this->post(route('admin.registrations.payout', $this->seller), $pay + ['amount' => 2200])->assertSessionHasNoErrors();
        $this->assertStringContainsString('রসিদ', SellerNotice::latest('id')->first()->message);
    }

    private function handoverAdvance(float $amount): void
    {
        $this->actingAs($this->admin)->post(route('admin.seller-ledger.entry', $this->seller), ['kind' => 'advance', 'amount' => $amount, 'entry_date' => now()->toDateString(), 'method' => 'cash'])->assertSessionHasNoErrors();
    }

    public function test_online_orders_through_the_sellers_link(): void
    {
        $this->plan();
        $this->get(route('seller.link', $this->seller->id . '-00000000'))->assertRedirect()->assertCookieMissing('seller_ref');
        $code = SellerMoney::code($this->seller);
        $this->get(route('seller.link', $code))->assertRedirect(route('book.index'))->assertCookie('seller_ref', $code);

        $order = fn (array $x = []) => Order::create($x + ['customer_name' => 'ক', 'customer_phone' => '01811000000', 'customer_address' => 'ঢাকা', 'district' => 'ঢাকা',
            'quantity' => 1, 'unit_price' => 500, 'shipping_cost' => 60, 'total_amount' => 560, 'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => 'pending']);
        request()->cookies->set('seller_ref', $code);
        $this->assertNull($order(['customer_phone' => $this->seller->phone])->seller_id, 'not on their own order');
        $mine = $order();
        request()->cookies->remove('seller_ref');
        $this->assertSame($this->seller->id, (int) $mine->seller_id);
        $this->assertSame(0.0, $this->earned()[0]);
        $mine->update(['status' => 'delivered', 'payment_status' => 'paid']);
        $this->assertSame(50.0, $this->earned()[0]);   // without the delivery charge
        $this->assertSame(500.0, SellerLedger::month($this->seller->id, '2026-03')['online']);
        $this->assertSame(0.0, SellerLedger::cashInHand($this->seller->id));

        $mine->update(['status' => 'returned']);
        $this->assertSame(0.0, $this->earned()[0]);

        // the admin puts a seller on an order by hand; other staff cannot
        $other = $order(['status' => 'delivered', 'payment_status' => 'paid']);
        $this->actingAs($this->admin)->putJson(route('admin.ecommerce-orders.update', $other), ['seller_id' => $this->admin->id])->assertStatus(422);
        $this->putJson(route('admin.ecommerce-orders.update', $other), ['seller_id' => $this->seller->id])->assertOk();
        $this->assertSame(50.0, $this->earned()[0]);
        $this->get(route('admin.ecommerce-orders.invoice', $other))->assertOk()->assertSee('id="editSeller"', false);
        $this->putJson(route('admin.ecommerce-orders.update', $other), ['seller_id' => null])->assertOk();
        $this->assertSame(0.0, $this->earned()[0]);
    }

    public function test_requests_are_answered_and_the_seller_is_told(): void
    {
        $this->plan(['pay_type' => 'salary', 'monthly_salary' => 3100]);
        $ask = route('subadmin.requests.store');
        $this->actingAs($this->seller)->post($ask, ['type' => 'payout', 'month' => '2026-03', 'amount' => 2001])->assertSessionHasErrors('amount');   // 20 days = 2000
        $this->post($ask, ['type' => 'payout', 'month' => '2026-03', 'amount' => 2000])->assertSessionHas('success');
        $this->post($ask, ['type' => 'payout', 'month' => '2026-03', 'amount' => 500])->assertSessionHas('error');
        $this->post($ask, ['type' => 'objection', 'month' => '2026-02'])->assertSessionHasErrors('message');
        $one = SellerRequest::firstOrFail();
        $answer = route('admin.seller-ledger.requests.answer', $one);
        $this->post($answer, ['status' => 'done'])->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.seller-ledger.index'))->assertOk()->assertSee($answer, false);
        $this->post($answer, ['status' => 'rejected'])->assertSessionHasErrors('reply');
        // money asked for is answered by paying it, and the payment closes the request
        $this->post($answer, ['status' => 'done', 'reply' => 'কাল পাবেন'])->assertRedirect(route('admin.registrations.pay', [$this->seller, 'month' => '2026-03', 'ask' => $one->id]));
        $this->assertSame('open', $one->fresh()->status);
        $this->post(route('admin.registrations.payout', $this->seller), ['month' => '2026-03', 'amount' => 2000, 'method' => 'cash', 'paid_on' => '2026-03-20'])->assertSessionHasNoErrors();
        $paid = \App\Models\SellerPayout::firstOrFail();
        $this->assertSame(['done', $paid->id], [$one->fresh()->status, (int) $one->fresh()->payout_id]);
        $this->post($answer, ['status' => 'done'])->assertSessionHas('error');

        $this->actingAs($this->seller)->get(route('subadmin.dashboard'))->assertOk()->assertSee($paid->receipt_no);
        $this->get(route('subadmin.pay'))->assertOk()->assertSee($paid->receipt_no);
        $this->post(route('subadmin.notices.read'));
        $this->get(route('subadmin.dashboard'))->assertDontSee("(রসিদ {$paid->receipt_no})");
    }

    public function test_lists_customers_export_and_figures(): void
    {
        $part = ['payment_status' => 'partial', 'paid_amount' => 400];
        $this->sell($part + ['customer_name' => 'রহিম', 'customer_phone' => '+88 01811-111111']);
        $this->sell(['payment_status' => 'unpaid', 'customer_name' => 'রহিম', 'customer_phone' => '০১৮২২২২২২২২']);
        $this->sell(['customer_name' => '=HYPERLINK("x")', 'bill_date' => '2026-03-01', 'payment_method' => 'nagad']);
        $this->sell(['type' => 'challan', 'customer_name' => 'চালান ক্রেতা']);
        $this->assertSame('01811111111', Bill::first()->customer_phone);

        $dues = $this->get(route('subadmin.bills.index', ['payment_status' => 'due']))->assertOk()->getContent();
        $this->assertSame(2, substr_count($dues, 'class="form-check-input bill-checkbox'));
        $this->get(route('subadmin.bills.index', ['payment_status' => 'due', 'date_preset' => 'today']))->assertSee('payment_status=due&amp;date_preset=yesterday', false);
        $this->assertStringContainsString("'=HYPERLINK", $this->get(route('subadmin.bills.export'))->streamedContent());

        $list = $this->get(route('subadmin.customers'))->assertOk()->getContent();
        $this->assertSame(2, preg_match_all('#>রহিম</(b|a)>#u', $list), 'two people of one name');
        $this->get(route('subadmin.customers', ['phone' => '01811111111']))->assertOk()->assertSee('https://wa.me/8801811111111', false)->assertDontSee(Bill::where('customer_phone', '01822222222')->value('bill_no'));
        $this->actingAs($this->user('seller'))->get(route('subadmin.customers', ['phone' => '01811111111']))->assertNotFound();

        $this->actingAs($this->seller)->get(route('subadmin.accounts'))->assertOk()->assertSee('৳400.00')->assertSee('Nagad</small><b>৳1,000.00', false);
        $html = $this->get(route('subadmin.dashboard', ['from' => '2026-03-20', 'to' => '2026-03-20']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#মোট বিক্রি</span>\s*<span class="sp-value">৳২,০০০</span>#u', $html);
        $this->assertStringContainsString('আজ আদায় <b>৳৪০০</b>', $html);
        $this->assertStringContainsString('হাতে নগদ <b>৳৪০০</b>', $html);
    }

    public function test_the_admin_bills_for_a_seller_and_the_history_stays_cheap(): void
    {
        $this->sell(['seller_id' => $this->seller->id], $this->admin)->assertSessionHasNoErrors();
        $bill = Bill::first();
        $this->assertSame([$this->seller->id, $this->admin->id], [$bill->seller_id, (int) $bill->created_by]);
        $other = $this->user('seller');
        $this->sell(['seller_id' => $other->id]);   // a seller asking for the same is ignored
        $this->assertSame($this->seller->id, Bill::latest('id')->first()->seller_id);

        $this->plan(['commission_base' => 'sales'], '2024-04');
        DB::enableQueryLog();
        $this->assertCount(24, SellerPayPlan::history($this->seller->id));
        $this->assertLessThan(15, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }

    public function test_older_bills_become_lines_once_when_the_update_runs(): void
    {
        $this->sell();
        $this->sell(['payment_status' => 'partial', 'paid_amount' => 700, 'payment_method' => 'bkash']);
        [$a, $b] = Bill::orderBy('id')->pluck('id')->all();
        DB::table('bills')->where('id', $b)->update(['verified_at' => now(), 'verified_by' => $this->admin->id, 'verified_paid' => 500, 'verified_total' => 1000, 'bill_date' => null]);
        DB::table('seller_collections')->delete();

        $migration = require database_path('migrations/2026_12_30_000001_automatic_seller_commission.php');
        $migration->up();
        $migration->up();
        $rows = SellerCollection::orderBy('bill_id')->orderByDesc('confirmed_at')->get();
        $this->assertSame([[$a, 1000.0, null], [$b, 500.0, '2026-03'], [$b, 200.0, null]], $rows->map(fn ($r) => [$r->bill_id, $r->amount, $r->commission_month])->all());
        $this->assertSame('2026-03-20', $rows[1]->paid_on->toDateString());
    }
}
