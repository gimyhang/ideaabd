<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The order buttons on the admin dashboard follow the same steps as the orders page, refuse stale clicks,
 * and check the same rights as the orders page.
 */
class DashboardOrderButtonsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'Dash Admin', 'email' => 'dash-admin@example.test', 'phone' => '01710000077',
            'password' => Hash::make('test-password'), 'role' => 'admin', 'reg_type' => 'admin', 'reg_status' => 'approved', 'is_active' => true,
        ]);
    }

    /** A staff member with exactly these rights (and the cancel right explicitly refused unless listed). */
    private function staff(array $grant): User
    {
        $u = User::create([
            'name' => 'Dash Staff', 'email' => 'dash-staff@example.test', 'phone' => '01710000078',
            'password' => Hash::make('test-password'), 'role' => 'sub_admin', 'reg_type' => 'sub_admin', 'reg_status' => 'approved', 'is_active' => true,
        ]);
        foreach (['dashboard.view', 'orders.view', 'orders.manage', 'orders.cancel_refund', 'orders.invoice_generate'] as $key) {
            $pid = DB::table('admin_permissions')->where('key', $key)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['key' => $key, 'name' => $key]);
            DB::table('user_has_permissions')->insert(['user_id' => $u->id, 'permission_id' => $pid, 'is_granted' => in_array($key, $grant, true)]);
        }

        return $u;
    }

    private function order(array $over = []): Order
    {
        static $n = 0;
        $n++;

        return Order::create(array_merge([
            'customer_name' => "Buyer {$n}", 'customer_phone' => '0171200000' . $n, 'customer_address' => 'Bogura', 'district' => 'outside',
            'quantity' => 1, 'unit_price' => 500, 'shipping_cost' => 80, 'total_amount' => 580,
            'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => 'pending',
        ], $over));
    }

    private function act(User $u, Order $o, string $action, ?string $from = 'pending', string $reason = '')
    {
        return $this->actingAs($u)->postJson(route('admin.dashboard.quick-action'), array_filter([
            'type' => 'order', 'id' => $o->id, 'action' => $action, 'from' => $from, 'reason' => $reason,
        ], fn ($v) => $v !== null));
    }

    public function test_confirm_follows_the_orders_page_steps_and_tells_the_next_one(): void
    {
        $order = $this->order();

        $this->act($this->admin(), $order, 'approve')
            ->assertOk()
            ->assertJsonPath('order.status', 'confirmed')
            ->assertJsonPath('order.next.status', 'shipped')
            ->assertJsonPath('order.next.label', 'কুরিয়ারে দিন')
            ->assertJsonPath('order.open', true);

        $this->assertSame('confirmed', $order->fresh()->status);
    }

    public function test_a_second_click_on_a_stale_row_changes_nothing(): void
    {
        $admin = $this->admin();
        $order = $this->order();

        $this->act($admin, $order, 'approve', 'pending')->assertOk();
        // the same row clicked again (or another admin's old page): it still says "pending"
        $this->act($admin, $order, 'approve', 'pending')
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('order.status', 'confirmed');

        $this->assertSame('confirmed', $order->fresh()->status, 'must not jump to "shipped"');
    }

    public function test_complete_means_delivered_and_paid_never_an_unknown_status(): void
    {
        $order = $this->order();

        $this->act($this->admin(), $order, 'complete')->assertOk()->assertJsonPath('order.open', false);

        $order->refresh();
        $this->assertSame('delivered', $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame(0, Order::where('status', 'completed')->count());
    }

    public function test_a_closed_order_cannot_be_cancelled_from_the_dashboard(): void
    {
        $order = $this->order(['status' => 'delivered', 'payment_status' => 'paid']);

        $this->act($this->admin(), $order, 'reject', 'delivered')->assertStatus(409);
        $this->assertSame('delivered', $order->fresh()->status);
    }

    public function test_cancel_keeps_the_reason_in_the_notes(): void
    {
        $order = $this->order();

        $this->act($this->admin(), $order, 'reject', 'pending', 'গ্রাহক ফোন ধরছেন না')->assertOk()->assertJsonPath('order.status', 'cancelled');

        $order->refresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertStringContainsString('গ্রাহক ফোন ধরছেন না', (string) $order->admin_notes);
    }

    public function test_staff_without_the_cancel_right_cannot_cancel_or_delete(): void
    {
        $staff = $this->staff(['dashboard.view', 'orders.view', 'orders.manage']);
        $order = $this->order();

        $this->act($staff, $order, 'reject')->assertForbidden();
        $this->act($staff, $order, 'cancel')->assertForbidden();
        $this->act($staff, $order, 'delete')->assertForbidden();
        $this->assertSame('pending', $order->fresh()->status);

        // but may move it on
        $this->act($staff, $order, 'approve')->assertOk();
        $this->assertSame('confirmed', $order->fresh()->status);
    }

    public function test_staff_who_may_only_look_cannot_move_orders(): void
    {
        $staff = $this->staff(['dashboard.view', 'orders.view']);
        $order = $this->order();

        $this->act($staff, $order, 'approve')->assertForbidden();
        $this->act($staff, $order, 'complete')->assertForbidden();
        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_delete_removes_the_order_and_its_payments(): void
    {
        $order = $this->order();
        if (\Illuminate\Support\Facades\Schema::hasTable('payments') && \Illuminate\Support\Facades\Schema::hasColumn('payments', 'order_id')) {
            try {
                DB::table('payments')->insert(['order_id' => $order->id, 'amount' => 580, 'created_at' => now(), 'updated_at' => now()]);
            } catch (\Throwable) {
                // other required columns: the order itself is what matters here
            }
        }

        $this->act($this->admin(), $order, 'delete')->assertOk()->assertJsonPath('order.gone', true);

        $this->assertNull(Order::find($order->id));
        if (\Illuminate\Support\Facades\Schema::hasTable('payments') && \Illuminate\Support\Facades\Schema::hasColumn('payments', 'order_id')) {
            $this->assertSame(0, DB::table('payments')->where('order_id', $order->id)->count());
        }
    }

    public function test_the_dashboard_shows_only_the_buttons_the_staff_member_may_use(): void
    {
        $this->order();

        $admin = $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk()->getContent();
        foreach (['data-dash-order=', 'data-act="process"', 'নিশ্চিত করুন', 'data-act="reject"', 'data-act="delete"', 'js/admin-dashboard-orders.js', 'css/admin-dashboard-orders.css', 'id="dashOrdersCfg"'] as $needle) {
            $this->assertStringContainsString($needle, $admin, "admin should see {$needle}");
        }
        $this->assertStringNotContainsString("'completed'", $admin);

        auth()->logout();
        $staff = $this->actingAs($this->staff(['dashboard.view', 'orders.view', 'orders.manage']))->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('data-act="process"', $staff);
        $this->assertStringNotContainsString('data-act="reject"', $staff);
        $this->assertStringNotContainsString('data-act="delete"', $staff);
    }

    public function test_an_out_of_date_orders_page_cannot_pull_an_order_back(): void
    {
        $admin = $this->admin();
        $order = $this->order(['status' => 'shipped']);

        // the page still shows "pending" and the admin presses "confirm"
        $this->actingAs($admin)->patchJson(route('admin.ecommerce-orders.status', $order), ['status' => 'confirmed', 'from' => 'pending'])
            ->assertStatus(409)
            ->assertJsonPath('status', 'shipped')
            ->assertJsonStructure(['row']);
        $this->assertSame('shipped', $order->fresh()->status);

        // from an up-to-date page the change goes through
        $this->actingAs($admin)->patchJson(route('admin.ecommerce-orders.status', $order), ['status' => 'delivered', 'from' => 'shipped'])->assertOk();
        $this->assertSame('delivered', $order->fresh()->status);
    }

    public function test_a_late_payment_never_moves_a_handled_order_back(): void
    {
        $method = new \ReflectionMethod(\App\Http\Controllers\PaymentController::class, 'statusAfterPayment');

        $this->assertSame('processing', $method->invoke(null, $this->order(['status' => 'pending'])));
        $this->assertSame('shipped', $method->invoke(null, $this->order(['status' => 'shipped'])));
        $this->assertSame('delivered', $method->invoke(null, $this->order(['status' => 'delivered'])));

        $cancelled = $this->order(['status' => 'cancelled']);
        $this->assertSame('cancelled', $method->invoke(null, $cancelled));
        $this->assertStringContainsString('বাতিল/ফেরত অর্ডারে অনলাইন পেমেন্ট এসেছে', (string) $cancelled->admin_notes);
    }

    public function test_after_a_click_the_lists_are_fresh_not_the_old_snapshot(): void
    {
        $dir = sys_get_temp_dir() . '/dash-snap-' . uniqid();
        config(['admin_dashboard.snapshot_dir' => $dir]);
        $admin = $this->admin();
        $order = $this->order(['customer_name' => 'Snapshot Buyer']);

        // first look: the list (and its on-disk snapshot) holds the pending order
        $first = $this->actingAs($admin)->getJson(route('admin.dashboard.pending-data'))->json();
        $this->assertStringContainsString('Snapshot Buyer', $first['orders_html']);
        $this->assertSame(1, $first['alerts']['orders']);

        $res = $this->act($admin, $order, 'approve')->assertOk();
        $this->assertSame(0, $res->json('newAlerts.orders'), 'the count sent back must be fresh');

        $after = $this->actingAs($admin)->getJson(route('admin.dashboard.pending-data'))->json();
        $this->assertStringNotContainsString('Snapshot Buyer', $after['orders_html']);
        $this->assertSame(0, $after['alerts']['orders']);

        array_map('unlink', glob($dir . '/*') ?: []);
        @rmdir($dir);
    }

    public function test_the_live_refresh_sends_rendered_rows_but_no_raw_records(): void
    {
        $order = $this->order(['customer_name' => 'Live Buyer']);

        $json = $this->actingAs($this->admin())->getJson(route('admin.dashboard.pending-data'))->assertOk()->json();

        $this->assertArrayNotHasKey('data', $json);
        $this->assertStringContainsString('Live Buyer', $json['orders_html']);
        $this->assertStringContainsString('data-dash-order="' . $order->id . '"', $json['orders_html']);
    }
}
