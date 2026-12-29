<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\IdeaAccountingEntry;
use App\Models\IdeaEmployee;
use App\Models\Order;
use App\Models\SellerCollection;
use App\Models\SellerPayout;
use App\Models\SellerPayPlan;
use App\Models\User;
use App\Support\CashFigures;
use App\Support\SellerMoney;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Every seller has an account of their own, and together they are in the main account once. */
class SellerMainAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-20 12:00:00');
        Cache::flush();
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

        return User::create(['name' => "মানুষ {$n}", 'email' => "m{$n}@example.test", 'phone' => '0176000' . (1000 + $n), 'password' => \Illuminate\Support\Facades\Hash::make('Zx9#Tq!mW4$vLr7'),
            'role' => $role, 'reg_type' => $role === 'seller' ? 'seller' : null, 'reg_status' => 'approved', 'approved_at' => now(), 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function bill(User $who, float $total, float $paid, array $more = []): Bill
    {
        return Bill::create($more + ['seller_id' => $who->id, 'customer_name' => 'ক্রেতা', 'items' => [], 'subtotal' => $total, 'total' => $total, 'paid_amount' => $paid, 'due_amount' => $total - $paid,
            'payment_status' => $paid >= $total ? 'paid' : 'partial', 'payment_method' => 'cash', 'bill_date' => '2026-03-10']);
    }

    private function entry(array $data): void
    {
        $this->actingAs($this->admin)->post(route('admin.seller-ledger.entry', $this->seller), $data + ['entry_date' => '2026-03-12', 'method' => 'cash'])->assertSessionHasNoErrors();
    }

    private function main(): array
    {
        return CashFigures::totals(CashFigures::daily());
    }

    private function pay(array $data)
    {
        return $this->actingAs($this->admin)->post(route('admin.registrations.payout', $this->seller), $data + ['month' => '2026-02', 'amount' => 500, 'method' => 'cash', 'paid_on' => '2026-03-20']);
    }

    private function salary(float $amount = 1000): void
    {
        SellerPayPlan::create(['user_id' => $this->seller->id, 'effective_month' => '2026-02', 'pay_type' => 'salary', 'monthly_salary' => $amount, 'commission_percent' => 0, 'commission_base' => 'collected']);
    }

    public function test_a_sellers_money_reaches_the_main_account_when_the_office_has_it_and_only_once(): void
    {
        $this->bill($this->seller, 1000, 1000);
        $this->bill($this->admin, 300, 300);                 // the office's own sale is there at once
        $this->assertSame([300.0, 1000.0], [$this->main()['in'], CashFigures::withSellers()]);

        $this->entry(['kind' => 'handover', 'amount' => 700]);
        $this->entry(['kind' => 'expense', 'category' => 'food', 'source' => 'sales', 'amount' => 300]);
        $this->entry(['kind' => 'expense', 'category' => 'food', 'source' => 'own', 'amount' => 50]);   // comes back with the salary
        $this->entry(['kind' => 'advance', 'amount' => 200]);
        $this->salary();
        $this->pay(['amount' => 1000])->assertSessionHasNoErrors();

        $main = $this->main();
        $this->assertSame([1300.0, 1200.0, 300.0, 0.0], [$main['in'], $main['out_by']['sellers'], $main['out_by']['seller_costs'], CashFigures::withSellers()]);
        $each = CashFigures::bySeller();
        $this->assertSame([1000.0, 1200.0, 300.0], [$each[$this->seller->id]['office'], $each[$this->seller->id]['paid'], $each[$this->seller->id]['costs']]);
        $this->assertSame(300.0, $each[$this->admin->id]['office']);

        $this->get(route('admin.seller-ledger.index'))->assertOk()->assertSee('মিলেছে: সেলারদের যোগফল')->assertSee('অফিস');
        $stats = $this->getJson(route('admin.accounting.index', ['stream' => 'expense']))->assertOk();
        $stats->assertJsonPath('stats.net_balance', -200)->assertJsonPath('count', 3);
        $this->assertStringContainsString(SellerPayout::first()->receipt_no, $stats->json('html'));
        $this->get(route('admin.accounting.reports.index', ['period' => 'monthly', 'year' => 2026, 'month' => 3]))->assertOk()->assertSee(SellerPayout::first()->receipt_no)->assertSee(CashFigures::LABELS['sellers']);
    }

    public function test_paying_a_seller_bill_from_the_accounting_page_leaves_one_record(): void
    {
        $bill = $this->bill($this->seller, 1000, 0);
        $pay = ['target_type' => 'bill', 'target_id' => $bill->id, 'amount' => 400, 'payment_date' => '2026-03-15', 'payment_method' => 'bKash', 'transaction_ref' => 'AB12'];
        $url = route('admin.accounting.quick-pay-universal');
        $this->actingAs($this->admin)->postJson($url, $pay)->assertOk()->assertJsonPath('due_amount', 600);
        $this->postJson($url, ['amount' => 700] + $pay)->assertStatus(422);
        $this->assertSame(0, IdeaAccountingEntry::count());
        $line = SellerCollection::sole();
        $this->assertSame(['bkash', '2026-03-15', 400.0], [$line->method, $line->paid_on->toDateString(), $line->amount]);
        $this->assertStringContainsString('AB12', $line->note);

        // the second copy an older version wrote is not counted, nor listed
        IdeaAccountingEntry::create(['entry_no' => 'INC-1', 'type' => 'income', 'category' => CashFigures::SELLER_BILL, 'title' => 'পুরোনো কপি', 'amount' => 400, 'entry_date' => '2026-03-15', 'payment_method' => 'cash']);
        SellerMoney::verify($bill->fresh(), true);
        $this->assertSame(400.0, $this->main()['in']);
        $this->assertStringNotContainsString('পুরোনো কপি', $this->getJson(route('admin.accounting.index'))->json('html'));
    }

    public function test_a_bill_for_an_online_order_is_not_a_second_sale(): void
    {
        $order = Order::create(['customer_name' => 'ক', 'customer_phone' => '01712000001', 'customer_address' => 'Bogura', 'district' => 'outside', 'quantity' => 1, 'unit_price' => 500,
            'shipping_cost' => 0, 'total_amount' => 500, 'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => 'confirmed']);
        $form = ['customer_name' => 'ক', 'payment_method' => 'cash', 'payment_status' => 'paid', 'items' => [['title' => 'বই', 'qty' => 1, 'price' => 500]], 'reference_no' => $order->order_number];
        $this->actingAs($this->seller)->post(route('subadmin.bills.store'), $form)->assertSessionHasErrors('reference_no');
        $this->post(route('subadmin.bills.store'), ['type' => 'challan'] + $form)->assertSessionHasNoErrors();

        // one written before this rule: kept with the seller, left out of the main account, and shown
        $old = $this->bill($this->seller, 500, 500, ['reference_no' => $order->order_number]);
        SellerMoney::verify($old, true);
        $this->assertSame(0.0, $this->main()['in_by']['bills'] ?? 0.0);
        $this->actingAs($this->admin)->get(route('admin.seller-ledger.index'))->assertOk()->assertSee($old->bill_no)->assertSee('মিলেছে: সেলারদের যোগফল');
        $order->update(['status' => 'cancelled']);           // the order is no sale any more, so the bill is
        $this->assertSame(500.0, $this->main()['in_by']['bills']);
    }

    public function test_money_given_back_is_written_on_the_day_it_was_given(): void
    {
        $bill = $this->bill($this->seller, 1000, 1000, ['items' => [['title' => 'বই', 'qty' => 2, 'price' => 500, 'line_total' => 1000]]]);
        $this->entry(['kind' => 'handover', 'amount' => 1000]);
        $this->actingAs($this->admin)->post(route('subadmin.bills.return', $bill), ['qty' => [1], 'reason' => 'ছেঁড়া'])->assertSessionHasNoErrors();

        $days = CashFigures::daily()['in']['bills'];
        $this->assertSame(['2026-03-10' => 1000.0, '2026-03-20' => -500.0], array_map('floatval', $days));
        $this->assertSame(500.0, (float) $bill->fresh()->paid_amount);
    }

    public function test_payments_are_checked_before_they_are_written(): void
    {
        $this->salary(1000);
        $this->pay(['method' => 'bkash'])->assertSessionHasErrors('reference');
        $this->pay(['paid_on' => '2026-01-31'])->assertSessionHasErrors('paid_on');
        $uid = ['client_uid' => 'aaaa-bbbb-cccc', 'method' => 'bkash', 'reference' => ' 9ab c1 '];
        $this->pay($uid)->assertSessionHasNoErrors();
        $this->pay($uid)->assertSessionHasNoErrors();        // sent twice, written once
        $payout = SellerPayout::sole();
        $this->assertSame(['9ABC1', "SEL-202602-0000{$payout->id}"], [$payout->reference, $payout->receipt_no]);
        $this->pay(['method' => 'nagad', 'reference' => '9abc1'])->assertSessionHasErrors('reference');

        $fix = route('admin.registrations.payout-correct', [$this->seller, $payout]);
        $this->actingAs($this->seller)->post($fix, ['method' => 'cash', 'paid_on' => '2026-03-19'])->assertForbidden();
        $this->actingAs($this->admin)->post($fix, ['method' => 'cash', 'paid_on' => '2026-03-19', 'amount' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['cash', '2026-03-19', 500.0], [$payout->fresh()->method, $payout->fresh()->paid_on->toDateString(), $payout->fresh()->amount]);
        $this->get(route('admin.registrations.receipt', [$this->seller, $payout]))->assertOk()->assertSee('পাঁচ শত টাকা মাত্র')->assertSee($this->admin->name);
        $this->assertStringContainsString($payout->receipt_no, $this->get(route('admin.registrations.payouts-csv', $this->seller))->assertOk()->streamedContent());

        // once the month is closed the receipt stays as it is
        Carbon::setTestNow('2026-04-05 12:00:00');
        $this->post(route('admin.seller-ledger.close'), ['month' => '2026-03'])->assertSessionHas('success');
        $this->post(route('admin.registrations.payout-void', [$this->seller, $payout]), ['void_reason' => 'ভুল'])->assertSessionHasErrors('paid_on');
        $this->pay(['paid_on' => '2026-03-25'])->assertSessionHasErrors('paid_on');
        $this->assertNull($payout->fresh()->voided_at);
    }

    public function test_one_person_on_both_lists_is_not_paid_twice_by_mistake(): void
    {
        $this->salary(1000);
        $employee = IdeaEmployee::create(['name' => 'একই মানুষ', 'phone' => '+88' . $this->seller->phone, 'designation' => 'বিক্রয়', 'employment_type' => 'monthly', 'status' => 'active', 'base_salary' => 1000]);
        $salary = ['employee_id' => $employee->id, 'salary_month' => '2026-02', 'payment_date' => '2026-03-01', 'basic_amount' => 1000, 'payment_method' => 'cash'];
        $this->actingAs($this->admin)->post(route('admin.accounting.salary.store'), $salary)->assertSessionHasNoErrors();
        $this->pay([])->assertSessionHasErrors('also_employee');
        $this->pay(['also_employee' => 1])->assertSessionHasNoErrors();
        $this->get(route('admin.registrations.pay', $this->seller))->assertOk()->assertSee('কর্মচারীর তালিকাতেও আছেন');

        SellerPayout::first()->update(['month' => '2026-03']);
        $this->post(route('admin.accounting.salary.store'), ['salary_month' => '2026-03'] + $salary)->assertSessionHas('error', fn ($m) => str_contains($m, 'সেলার হিসেবে'));
    }

    public function test_the_account_of_a_deleted_seller_stays_open(): void
    {
        $this->salary(1000);
        $this->bill($this->seller, 800, 800);
        $this->seller->delete();
        $this->actingAs($this->admin)->get(route('admin.seller-ledger.index'))->assertOk()->assertSee($this->seller->name)->assertSee('মুছে ফেলা');
        $this->get(route('admin.registrations.pay', $this->seller->id))->assertOk()->assertSee('মুছে ফেলা হয়েছে');
        $this->get(route('admin.seller-ledger.show', $this->seller->id))->assertOk();
        $this->actingAs($this->admin)->post(route('admin.registrations.payout', $this->seller->id), ['month' => '2026-02', 'amount' => 1000, 'method' => 'cash', 'paid_on' => '2026-03-20'])->assertSessionHasNoErrors();
        $this->assertSame(1, SellerPayout::count());
    }
}
