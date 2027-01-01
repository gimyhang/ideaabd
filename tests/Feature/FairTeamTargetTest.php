<?php

namespace Tests\Feature;

use App\Models\PosPosting;
use App\Models\PosRegister;
use App\Models\PosSale;
use App\Models\SellerMonthClose;
use App\Models\SellerPayPlan;
use App\Models\User;
use App\Support\FairTeam;
use App\Support\SellerLedger;
use App\Support\SellerMoney;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Inventory\Models\Location;
use Tests\TestCase;

/** One target for everybody at the stall: who it frees, when, how much, and never twice. */
class FairTeamTargetTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $a;
    private User $b;
    private User $c;
    private Location $stall;
    private PosRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-07 11:00:00');
        [$this->admin, $this->a, $this->b, $this->c] = [$this->user('admin', 'প্রধান'), $this->user('seller', 'রুমানা'), $this->user('seller', 'শফিক'), $this->user('seller', 'বাইরের')];
        $this->stall = Location::create(['name' => 'স্টল ২৪১', 'code' => 'ST-1', 'type' => 'showroom', 'is_central' => false, 'is_active' => true, 'open_from' => '2027-01-07', 'open_to' => '2027-02-06', 'team_target' => 10000]);
        $this->register = PosRegister::create(['name' => 'স্টল ২৪১', 'location_id' => $this->stall->id, 'opening_cash' => 0, 'current_cash' => 0, 'status' => 'open']);
        foreach ([$this->a, $this->b] as $u) {
            PosPosting::create(['location_id' => $this->stall->id, 'user_id' => $u->id, 'from_on' => '2027-01-07', 'to_on' => '2027-02-06']);
        }
        foreach ([$this->a, $this->b, $this->c] as $u) {
            SellerPayPlan::create(['user_id' => $u->id, 'effective_month' => '2027-01', 'pay_type' => 'commission', 'monthly_salary' => 0, 'commission_percent' => 2, 'commission_base' => 'sales', 'monthly_target' => 8000, 'target_rule' => 'required', 'target_bonus' => 500]);
        }
    }

    private function user(string $role, string $name): User
    {
        static $n = 0;
        $n++;

        return User::create(['name' => $name, 'email' => "tt{$n}@example.test", 'phone' => '0177000' . (1000 + $n), 'password' => Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => $role, 'reg_type' => $role,
            'reg_status' => 'approved', 'approved_at' => now(), 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function sale(?User $who, float $money, string $at, ?PosRegister $on = null): PosSale
    {
        static $n = 0;
        $n++;
        $sale = new PosSale(['register_id' => ($on ?? $this->register)->id, 'receipt_no' => "T{$n}", 'cashier_id' => $this->admin->id, 'subtotal' => $money, 'discount' => 0, 'total' => $money, 'paid_cash' => $money, 'paid_online' => 0,
            'payment_method' => 'cash', 'items_json' => [], 'status' => 'completed', 'seller_id' => $who?->id]);
        $sale->created_at = $at;
        $sale->save();
        SellerMoney::syncPos($sale);

        return $sale;
    }

    private function pay(User $u, string $month = '2027-01'): array
    {
        return SellerPayPlan::history($u->id)[$month];
    }

    private function closeMonth(string $month): void
    {
        $this->actingAs($this->admin)->post(route('admin.seller-ledger.close'), ['month' => $month, 'skip_held' => 1])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertNotNull(SellerLedger::closed($month));
    }

    public function test_the_sales_of_everybody_together_free_each_ones_commission_on_their_own_sales(): void
    {
        $this->sale($this->a, 3000, '2027-01-07 12:00');
        $this->sale($this->c, 5000, '2027-01-07 12:00', PosRegister::create(['name' => 'দোকান', 'opening_cash' => 0, 'current_cash' => 0, 'status' => 'open']));
        $this->travelTo('2027-01-09 20:00:00');
        $this->sale($this->b, 4000, '2027-01-09 12:00');
        $this->assertEquals([0, 60, 0, false], [$this->pay($this->a)['commission'], $this->pay($this->a)['held'], $this->pay($this->a)['bonus'], $this->pay($this->a)['met']]);
        $this->actingAs($this->a)->get(route('subadmin.dashboard'))->assertOk()->assertSee('সবার মিলে টার্গেট ৳১০,০০০')->assertSee('সবার বিক্রি ৳৭,০০০ · আপনার ৳৩,০০০')->assertDontSee('আপনার ৳৪,০০০');

        $last = $this->sale(null, 3000, '2027-01-09 13:00');   // the office's own bill at the stall counts too
        $this->assertEquals([10000.0, '2027-01-09'], [FairTeam::of($this->stall)['sales'], FairTeam::of($this->stall)['reached']]);
        $this->assertEquals([60, 0, 500, 560, true], [$this->pay($this->a)['commission'], $this->pay($this->a)['held'], $this->pay($this->a)['bonus'], $this->pay($this->a)['total'], $this->pay($this->a)['met']]);
        $this->assertEquals([80, 500], [$this->pay($this->b)['commission'], $this->pay($this->b)['bonus']]);
        $this->assertEquals([0, 100], [$this->pay($this->c)['commission'], $this->pay($this->c)['held']]);   // not at the stall: only their own target

        $last->update(['status' => 'voided']);
        $this->assertEquals([0, 60, 0], [$this->pay($this->a)['commission'], $this->pay($this->a)['held'], $this->pay($this->a)['bonus']]);
    }

    public function test_the_sellers_own_signed_target_still_counts_and_no_target_changes_nothing(): void
    {
        $this->sale($this->a, 8000, '2027-01-07 12:00');
        $this->assertEquals([160, 500], [$this->pay($this->a)['commission'], $this->pay($this->a)['bonus']]);
        $this->sale($this->b, 2000, '2027-01-07 13:00');
        $this->assertEquals([160, 500], [$this->pay($this->a)['commission'], $this->pay($this->a)['bonus']]);   // both reached: one bonus
        $this->assertEquals([40, 500], [$this->pay($this->b)['commission'], $this->pay($this->b)['bonus']]);

        $this->stall->update(['team_target' => null]);
        $this->assertEquals([160, 500], [$this->pay($this->a)['commission'], $this->pay($this->a)['bonus']]);
        $this->assertEquals([0, 40, 0], [$this->pay($this->b)['commission'], $this->pay($this->b)['held'], $this->pay($this->b)['bonus']]);
    }

    public function test_reached_in_the_second_month_it_frees_the_first_one_and_pays_once(): void
    {
        $this->sale($this->a, 3000, '2027-01-07 12:00');
        $this->travelTo('2027-02-03 11:00:00');
        $this->sale($this->b, 7000, '2027-02-03 10:00');
        // January still open: it is paid there, the bonus where the target was reached
        $this->assertEquals([60, 0, 0, 500], [$this->pay($this->a)['commission'], $this->pay($this->a)['bonus'], $this->pay($this->a, '2027-02')['commission'], $this->pay($this->a, '2027-02')['bonus']]);
    }

    public function test_commission_held_in_a_closed_month_comes_once_when_the_target_is_reached(): void
    {
        $this->sale($this->a, 3000, '2027-01-07 12:00');
        $this->travelTo('2027-02-02 11:00:00');
        $this->closeMonth('2027-01');
        $this->assertEquals([0, 60], [$this->pay($this->a)['commission'], $this->pay($this->a)['held']]);
        $this->sale($this->a, 1000, '2027-02-02 12:00');
        $this->sale($this->b, 6000, '2027-02-03 10:00');
        $feb = $this->pay($this->a, '2027-02');
        $this->assertEquals([60, 80, 500, 580], [$feb['released'], $feb['commission'], $feb['bonus'], $feb['total']]);
        $this->actingAs($this->a)->get(route('subadmin.pay'))->assertOk()->assertSee('আগের মাসের আটকানো');
        $this->travelTo('2027-03-02 11:00:00');
        $this->closeMonth('2027-02');
        $this->assertEquals([580, 0], [$this->pay($this->a, '2027-02')['total'], $this->pay($this->a, '2027-03')['total']]);
        $this->assertEquals(580, array_sum(array_column(SellerPayPlan::history($this->a->id), 'total')));
    }

    public function test_the_administrator_sets_it_and_nobody_else(): void
    {
        $url = route('admin.pos.stalls.update', $this->stall);
        $row = ['name' => 'স্টল ২৪১', 'open_from' => '2027-01-07', 'open_to' => '2027-02-06', 'is_active' => 1];
        $this->actingAs($this->a)->post($url, $row + ['team_target' => '1']);
        $this->assertEquals(10000, $this->stall->fresh()->team_target);
        $this->actingAs($this->admin)->post($url, $row)->assertSessionHasNoErrors();
        $this->assertEquals(10000, $this->stall->fresh()->team_target);   // an older page without the field leaves it
        $this->post($url, $row + ['team_target' => '৫,০০,০০০'])->assertSessionHasNoErrors();
        $this->assertEquals(500000, $this->stall->fresh()->team_target);
        $this->post($url, ['open_to' => ''] + $row + ['team_target' => '5000'])->assertSessionHasErrors('open_to');
        $this->post($url, $row + ['team_target' => 'abc'])->assertSessionHasErrors('team_target');
        $this->sale($this->a, 3000, '2027-01-07 12:00');
        $this->get(route('admin.pos.stalls.show', $this->stall))->assertOk()->assertSee('সবার মিলে টার্গেট')->assertSee('বাকি ৳৪৯৭,০০০');
        $this->get(route('admin.pos.stalls.index'))->assertOk()->assertSee('টার্গেট ৳');
        $this->post($url, $row + ['team_target' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->stall->fresh()->team_target);
    }

    public function test_the_pages_show_it_and_the_fairs_bill_stands_alone_in_red(): void
    {
        $this->sale($this->a, 3000, '2027-01-07 12:00');
        \App\Support\FairStall::giveCounter($this->a);
        foreach (['subadmin.dashboard', 'subadmin.money', 'subadmin.goals', 'subadmin.pay'] as $route) {
            $html = $this->actingAs($this->a->fresh())->get(route($route))->assertOk()->assertSee('সবার মিলে')->getContent();
            $this->assertSame(1, substr_count($html, 'class="sp-fair"'), $route);
            $this->assertSame(0, substr_count($html, 'class="sp-key '), $route);
            $this->assertStringContainsString('id="spMenu"', $html);
        }
        $this->actingAs($this->admin)->get(route('subadmin.dashboard', ['seller_id' => $this->a->id]))->assertOk()->assertSee('class="sp-fair"', false);
        $wait = $this->user('seller', 'আবেদনকারী');
        $wait->forceFill(['reg_status' => 'pending', 'approved_at' => null])->save();
        $this->get(route('subadmin.dashboard', ['seller_id' => $wait->id]))->assertOk()->assertDontSee('class="sp-fair"', false);
    }
}
