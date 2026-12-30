<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Order;
use App\Models\User;
use App\Services\AdminDashboardService;
use App\Support\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Money shown on the admin dashboard agrees with itself, and its buttons cannot skip a step. */
class DashboardFiguresTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, array $over = []): User
    {
        static $n = 0;
        $n++;

        return User::create(array_merge([
            'name' => "Person {$n}", 'email' => "fig{$n}@example.test", 'phone' => sprintf('017100%05d', $n), 'password' => Hash::make('x'),
            'role' => $role, 'reg_type' => $role, 'reg_status' => 'approved', 'is_active' => true,
        ], $over));
    }

    private function bill(User $seller, float $total, float $paid, string $status, string $type = 'invoice'): Bill
    {
        return Bill::create(['seller_id' => $seller->id, 'type' => $type, 'customer_name' => 'Karim', 'items' => [], 'subtotal' => $total, 'discount' => 0, 'tax' => 0,
            'total' => $total, 'paid_amount' => $paid, 'due_amount' => $total - $paid, 'payment_status' => $status]);
    }

    private function act(User $admin, User $target, string $action)
    {
        return $this->actingAs($admin)->postJson(route('admin.dashboard.quick-action'), ['type' => 'user', 'id' => $target->id, 'action' => $action]);
    }

    public function test_every_total_counts_online_orders_and_counter_bills_once(): void
    {
        $seller = $this->user('seller');
        $this->bill($seller, 1500, 1000, 'partial');
        $this->bill($seller, 200, 0, 'paid');              // an old paid bill without a paid amount
        $this->bill($seller, 9000, 0, 'unpaid', 'quotation');   // an offer is not a sale
        Order::create(['customer_name' => 'Buyer', 'customer_phone' => '01712000001', 'customer_address' => 'Bogura', 'district' => 'outside', 'quantity' => 1,
            'unit_price' => 300, 'shipping_cost' => 0, 'total_amount' => 300, 'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => 'pending']);
        Cache::flush();
        $service = app(AdminDashboardService::class);
        $s = $service->filteredStats(null, null, 'all');

        $this->assertEquals(2000, $s['today_revenue']);
        $this->assertEquals(2000, $s['filtered_revenue']);
        $this->assertEquals(300, $s['online_revenue']);
        $this->assertEquals([1700, 2], [$s['pos']['today_sales'], $s['pos']['today_count']]);
        $this->assertEquals([15.0, 85.0], [$s['channel_split']['ecom']['share'], $s['channel_split']['pos']['share']]);
        $this->assertEquals(4.0, $s['target_progress']['achievement_percent']);
        $this->assertEqualsCanonicalizing([1500.0, 200.0, 300.0], array_column($s['live_feed'], 'amount'));
        $this->assertEquals(2000, array_sum($service->salesSeries('daily')['revenue']));

        $sellers = $service->sellersSummary(8);
        $this->assertEquals([1700, 1200, 500], [$sellers['total_sales'], $sellers['total_paid'], $sellers['total_due']]);
        $this->assertEquals([1200, 500], [$sellers['sellers_breakdown'][0]->collected_total, $sellers['sellers_breakdown'][0]->due_total]);

        $html = $this->actingAs($this->user('admin'))->get('/admin/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('৳২,০০০.০০', $html);
        $this->assertSame(1, substr_count($html, 'data-theme-toggle'), 'one dark-mode button');
        $this->assertStringContainsString('stock=attention', $html);
        $this->assertStringNotContainsString('>Welcome<', $html);
    }

    public function test_a_seller_candidate_cannot_be_approved_from_the_dashboard_or_the_user_list(): void
    {
        $admin = $this->user('admin');
        $seller = $this->user('customer', ['reg_type' => 'seller', 'reg_status' => 'pending']);

        $this->act($admin, $seller, 'approve')->assertStatus(422)->assertJsonPath('redirect', route('admin.registrations.appointment', $seller));
        $this->actingAs($admin)->postJson(route('admin.users.approve', $seller->id))->assertStatus(422);
        $this->assertSame(['customer', 'pending'], [$seller->fresh()->role, $seller->fresh()->reg_status]);
    }

    public function test_approving_an_author_gives_the_role_and_only_waiting_people_are_decided(): void
    {
        $admin = $this->user('admin');
        $author = $this->user('customer', ['reg_type' => 'author', 'reg_status' => 'pending']);

        $this->act($admin, $author, 'approve')->assertOk();
        $this->assertSame(['author', 'approved'], [$author->fresh()->role, $author->fresh()->reg_status]);

        $this->act($admin, $author, 'delete')->assertStatus(409);
        $this->act($admin, $admin, 'delete')->assertStatus(409);
        $this->assertNotNull($author->fresh());

        $waiting = $this->user('customer', ['reg_type' => 'publisher', 'reg_status' => 'pending']);
        $this->act($admin, $waiting, 'delete')->assertOk();
        $this->assertNull(User::withTrashed()->find($waiting->id));
    }

    public function test_verification_is_switched_off_only_when_confirmed_and_the_target_is_saved(): void
    {
        $this->actingAs($this->user('admin'));
        $url = route('admin.settings.toggle-verification');
        $before = SiteSetting::isPhoneVerificationEnabled();
        $this->postJson($url, ['type' => 'phone', 'status' => false])->assertStatus(422);
        $this->assertSame($before, SiteSetting::isPhoneVerificationEnabled());
        $this->postJson($url, ['type' => 'phone', 'status' => false, 'confirmed' => true])->assertOk()->assertJsonPath('phone_enabled', false);

        $this->post(route('admin.settings.sales-target'), ['daily_sales_target' => 8000])->assertRedirect();
        $this->assertEquals(25.0, app(AdminDashboardService::class)->getSalesTargetProgress(2000)['achievement_percent']);
        $this->post(route('admin.settings.sales-target'), ['daily_sales_target' => 0])->assertSessionHasErrors();
    }
}
