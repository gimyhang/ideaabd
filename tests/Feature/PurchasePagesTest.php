<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\PublisherPurchase;
use App\Models\RawMaterial;
use App\Models\RawMaterialMove;
use App\Models\User;
use App\Support\RawMaterialStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The purchase bills, raw materials and shop stock pages: same menu, figures that follow the filters, stock that stays right. */
class PurchasePagesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'admin'): User
    {
        $u = new User();
        $u->forceFill(['name' => $role, 'email' => $role . '@example.test', 'phone' => '01700' . random_int(100000, 999999), 'password' => 'x', 'role' => $role, 'reg_type' => $role,
            'reg_status' => User::STATUS_APPROVED, 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()])->save();

        return $u;
    }

    private function bill(string $no, array $o = []): PublisherPurchase
    {
        $amt = $o['grand_total'] ?? 1000;
        $p = new PublisherPurchase();
        $p->forceFill($o + ['purchase_no' => $no, 'purchase_category' => 'raw_materials', 'supplier_name' => 'রহিম পেপার', 'vendor_name' => 'রহিম পেপার', 'purchase_date' => now()->toDateString(),
            'payment_type' => 'credit', 'total_amount' => $amt, 'grand_total' => $amt, 'paid_amount' => 0, 'due_amount' => $amt, 'payment_status' => 'due'])->save();

        return $p;
    }

    private function paper(float $have = 10, string $day = '2026-01-10'): RawMaterial
    {
        RawMaterialStock::ensureSchema();
        $m = RawMaterial::create(['key' => 'k' . uniqid(), 'name' => 'অফসেট কাগজ', 'spec' => '80 gsm', 'group' => 'paper', 'unit' => 'রিম', 'reorder_level' => 3]);
        RawMaterialMove::create(['raw_material_id' => $m->id, 'type' => 'opening', 'qty' => $have, 'unit_cost' => 100, 'amount' => $have * 100, 'moved_at' => $day]);

        return $m;
    }

    private function balance(RawMaterial $m): float
    {
        return (float) RawMaterialStock::totals([$m->id])[$m->id]['balance'];
    }

    public function test_the_same_menu_is_on_every_page_and_bad_addresses_open(): void
    {
        $this->actingAs($this->admin());
        $this->bill('B-1');
        $this->paper();
        foreach (['index', 'ledger', 'payments', 'raw.index', 'items.stock', 'monthly-report', 'grocery'] as $page) {
            $this->get(route('admin.purchases.' . $page))->assertOk()->assertSee('<nav class="pm', false)->assertSee(route('admin.purchases.raw.index'), false)->assertSee('aria-current="page"', false);
        }
        $bad = 'search[]=x&q[]=x&type[]=x&category[]=x&category_id[]=1&state[]=x&status[]=x&group[]=x&sort[]=x&dir[]=x&page[]=2&party[]=x&publisher_id[]=1&period[]=x&date_from[]=x&export[]=csv&buy[]=1&age[]=x&from[]=x&month[]=1&year[]=x&list[]=x&payment_method[]=x&kind[]=x&by[]=x&vendor_name[]=x';
        foreach (['index', 'payments', 'monthly-report', 'raw.index', 'items.stock', 'items.stock-list', 'grocery'] as $page) {
            $this->get(route('admin.purchases.' . $page) . '?' . $bad)->assertOk();
            $this->get(route('admin.purchases.' . $page, ['page' => 99, 'type' => 'nothing', 'state' => 'nothing']))->assertOk();
        }
    }

    public function test_bill_filters_totals_and_csv_agree(): void
    {
        $this->actingAs($this->admin());
        $this->bill('B-OLD', ['purchase_date' => now()->subDays(100)->toDateString(), 'due_date' => now()->subDays(5)->toDateString(), 'grand_total' => 500]);
        $this->bill('B-PAID', ['grand_total' => 700, 'paid_amount' => 700, 'due_amount' => 0, 'payment_status' => 'paid', 'vendor_name' => 'করিম', 'supplier_name' => 'করিম']);
        $this->bill('B-BOOK', ['purchase_category' => 'books', 'grand_total' => 300, 'vendor_phone' => '01711222333']);
        $nos = fn (array $q) => $this->get(route('admin.purchases.index', $q))->assertOk()->viewData('purchases')->pluck('purchase_no')->sort()->values()->all();

        $this->assertSame(['B-BOOK', 'B-OLD', 'B-PAID'], $nos([]));
        $this->assertSame(['B-OLD'], $nos(['payment_status' => 'overdue']));
        $this->assertSame(['B-BOOK', 'B-OLD'], $nos(['payment_status' => 'open']));
        $this->assertSame(['B-OLD'], $nos(['age' => 'days_90p']));
        $this->assertSame(['B-BOOK'], $nos(['category' => 'books']));
        $this->assertSame(['B-PAID'], $nos(['party' => 'vendor_করিম']));
        $this->assertSame(['B-BOOK'], $nos(['search' => '০১৭১১২২২৩৩৩']));
        $this->assertSame([], $nos(['search' => '%']));
        $res = $this->get(route('admin.purchases.index', ['sort' => 'total', 'dir' => 'asc']));
        $this->assertSame(['B-BOOK', 'B-OLD', 'B-PAID'], $res->viewData('purchases')->pluck('purchase_no')->all());
        $this->assertEquals([1500, 700, 800, 500], [$res->viewData('t')->total, $res->viewData('t')->paid, $res->viewData('t')->due, $res->viewData('t')->overdue_due]);

        $csv = $this->get(route('admin.purchases.index', ['export' => 'csv', 'payment_status' => 'open']))->assertOk()->streamedContent();
        $this->assertStringContainsString('B-OLD', $csv);
        $this->assertStringNotContainsString('B-PAID', $csv);
        $this->assertStringContainsString('800.00', $csv);
    }

    public function test_quick_look_escapes_names_and_staff_see_only_their_keys(): void
    {
        $admin = $this->admin();
        $p = $this->bill('B-X', ['vendor_name' => '<script>alert(1)</script>', 'supplier_name' => 'x']);
        $this->actingAs($admin)->get(route('admin.purchases.show', ['purchase' => $p->id, 'peek' => 1]))->assertOk()->assertDontSee('<script>alert(1)', false)->assertDontSee('<html', false);
        $this->get(route('admin.purchases.index'))->assertOk()->assertDontSee('<script>alert(1)', false)->assertSee('data-bill="' . $p->id . '"', false);

        $staff = $this->admin('sub_admin');
        $role = \App\Models\AdminRole::create(['name' => 'Buyer desk', 'slug' => 'buyer-desk']);
        \Illuminate\Support\Facades\DB::table('role_has_permissions')->insert(['role' => 'buyer-desk', 'permission_id' => \Illuminate\Support\Facades\DB::table('admin_permissions')->where('key', 'purchases.manage')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        $staff->forceFill(['custom_role_id' => $role->id])->save();
        $staff = $staff->fresh();
        $m = $this->paper();
        $this->actingAs($staff)->get(route('admin.purchases.index'))->assertOk()->assertDontSee('id="slPay"', false)->assertDontSee('বিলটি মুছবেন?');
        $this->delete(route('admin.purchases.raw.moves.destroy', $m->moves()->first()->id));
        $this->assertSame(10.0, $this->balance($m));
    }

    public function test_payments_page_shows_one_line_per_voucher(): void
    {
        $this->actingAs($this->admin());
        $a = $this->bill('B-1', ['grand_total' => 300, 'purchase_date' => now()->subDays(9)->toDateString()]);
        $this->bill('B-2', ['grand_total' => 500]);
        $this->bill('B-3', ['vendor_name' => 'করিম', 'supplier_name' => 'করিম', 'purchase_category' => 'other']);
        foreach (PublisherPurchase::all() as $p) {
            \App\Models\PublisherPurchaseItem::forceCreate(['purchase_id' => $p->id, 'book_title' => 'কাগজ', 'item_name' => 'কাগজ', 'quantity' => 1, 'subtotal' => $p->grand_total]);
        }
        $pay = fn (array $o) => $this->post(route('admin.purchases.payments.store'), $o + ['payment_date' => now()->toDateString(), 'payment_method' => 'cash'])->assertSessionHasNoErrors();
        $pay(['party' => 'vendor_রহিম পেপার', 'amount' => 1000, 'allow_advance' => 1]);                      // two bills and 200 more
        $pay(['party' => 'vendor_করিম', 'amount' => 250, 'payment_method' => 'bkash', 'transaction_ref' => 'TX99', 'payment_date' => now()->subMonths(2)->toDateString()]);

        $open = fn (array $q = []) => $this->get(route('admin.purchases.payments', $q))->assertOk();
        $amounts = fn (array $q) => $open($q)->viewData('vouchers')->pluck('amount')->map(fn ($v) => (float) $v)->all();
        $t = $open()->viewData('t');
        $this->assertEquals([2, 1250, 200], [$t->n, $t->total, $t->loose]);
        $this->assertEquals(1000, $open()->viewData('month')->total);
        $this->assertEquals(750, $open()->viewData('due'));
        $this->assertSame([1000.0, 250.0], $amounts([]));
        $this->assertSame([250.0, 1000.0], $amounts(['sort' => 'amount', 'dir' => 'asc']));
        $this->assertSame([1000.0], $amounts(['search' => 'B-2']));                                         // the whole voucher, not a part
        $this->assertSame([1000.0], $amounts(['kind' => 'loose']));
        $this->assertSame([250.0], $amounts(['payment_method' => 'bkash']));
        $this->assertSame([250.0], $amounts(['category' => 'other']));
        $this->assertSame([250.0], $amounts(['party' => 'vendor_করিম']));
        $this->assertSame([250.0], $amounts(['vendor_name' => 'করিম']));
        $this->assertSame([1000.0], $amounts(['period' => 'month']));
        $this->assertSame([], $amounts(['party' => 'none']));
        $csv = $open(['export' => 'csv'])->streamedContent();
        $this->assertStringContainsString('TX99', $csv);
        $this->assertStringContainsString('1250.00', $csv);

        $id = $a->payments()->value('id');
        $this->delete(route('admin.purchases.payments.destroy', $id), ['reason' => 'ভুল লেখা'])->assertSessionHas('success');
        $this->assertSame([250.0], $amounts([]));
        $open()->assertSee('ভুল লেখা');
    }

    public function test_monthly_page_counts_a_sale_once_and_hides_customers_from_buyers(): void
    {
        $admin = $this->admin();
        $order = fn (string $no, float $amt, $day, string $status = 'delivered') => \App\Models\Order::forceCreate(['order_number' => $no, 'customer_name' => 'গোপন ক্রেতা', 'customer_phone' => '01711000999', 'customer_address' => 'x',
            'quantity' => 1, 'unit_price' => $amt, 'total_amount' => $amt, 'payment_method' => 'cod', 'status' => $status, 'created_at' => $day]);
        $order('ORD-1', 400, '2026-03-31 23:30:00');
        $order('ORD-2', 100, '2026-02-28 10:00:00');
        $order('ORD-3', 999, '2026-03-05 10:00:00', 'cancelled');
        $sale = fn (string $no, float $amt, ?string $ref) => \App\Models\Bill::forceCreate(['bill_no' => $no, 'type' => 'invoice', 'bill_date' => '2026-03-10', 'seller_id' => $admin->id, 'customer_name' => 'x', 'total' => $amt, 'items' => [], 'reference_no' => $ref]);
        $sale('S-1', 400, 'ORD-1');                                                                          // the bill of that same order
        $sale('S-2', 50, null);
        $this->bill('M-1', ['purchase_date' => '2026-03-31', 'grand_total' => 600]);
        $this->bill('M-2', ['purchase_date' => '2026-03-01', 'grand_total' => 100, 'purchase_category' => 'books', 'vendor_name' => ' রহিম  পেপার']);
        $this->bill('M-3', ['purchase_date' => '2026-04-01', 'grand_total' => 70]);

        $page = fn (array $q = []) => $this->get(route('admin.purchases.monthly-report', $q + ['month' => 3, 'year' => 2026]))->assertOk();
        $this->actingAs($admin);
        $res = $page();
        $this->assertSame([450.0, 700.0, -250.0], [$res->viewData('now')['sold'], $res->viewData('now')['bought'], $res->viewData('now')['left']]);
        $this->assertSame(100.0, $res->viewData('before')['sold']);
        $this->assertSame(1, $res->viewData('bySupplier')->count());
        $res->assertSee('M-1')->assertDontSee('M-3')->assertDontSee('গোপন ক্রেতা');
        $page(['list' => 'orders'])->assertSee('ORD-1')->assertDontSee('ORD-3')->assertSee('গোপন ক্রেতা');

        $role = \App\Models\AdminRole::create(['name' => 'Buyer desk', 'slug' => 'buyer-desk']);
        \Illuminate\Support\Facades\DB::table('role_has_permissions')->insert(['role' => 'buyer-desk', 'permission_id' => \Illuminate\Support\Facades\DB::table('admin_permissions')->where('key', 'purchases.manage')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        $staff = $this->admin('sub_admin');
        $staff->forceFill(['custom_role_id' => $role->id])->save();
        $this->actingAs($staff->fresh());
        $page(['list' => 'orders'])->assertDontSee('গোপন ক্রেতা')->assertDontSee('অনলাইন অর্ডার (');
        $this->get(route('admin.purchases.payments'))->assertOk()->assertDontSee('id="slPay"', false)->assertDontSee('id="slVoid"', false);
    }

    public function test_material_cannot_go_below_zero_on_any_day_and_a_form_counts_once(): void
    {
        $this->actingAs($this->admin());
        $m = $this->paper(10, '2026-01-10');
        $use = fn (array $o) => $this->post(route('admin.purchases.raw.moves.store'), $o + ['raw_material_id' => $m->id, 'type' => 'out', 'qty' => 4, 'moved_at' => '2026-02-01', 'job' => 'বই']);

        $use([])->assertSessionHasNoErrors();
        $use(['qty' => 7])->assertSessionHasErrors('qty');                                        // more than there is
        $use(['qty' => 1, 'moved_at' => '2026-01-05'])->assertSessionHasErrors('qty');            // before it came
        $use(['qty' => 1, 'moved_at' => now()->addDay()->toDateString()])->assertSessionHasErrors('moved_at');
        $this->assertSame(6.0, $this->balance($m));

        $use(['qty' => '২', 'submit_key' => 'same'])->assertSessionHasNoErrors();
        $use(['qty' => 2, 'submit_key' => 'same'])->assertSessionHas('error');
        $this->assertSame(4.0, $this->balance($m));
        $use(['qty' => 99, 'submit_key' => 'fix'])->assertSessionHasErrors('qty');
        $use(['qty' => 1, 'submit_key' => 'fix'])->assertSessionHasNoErrors();                     // the corrected form goes through
        $this->assertSame(3.0, $this->balance($m));

        $use(['type' => 'adjust', 'qty' => 1])->assertSessionHasErrors('note');
        $use(['type' => 'adjust', 'qty' => 1, 'note' => 'ভেজা'])->assertSessionHasNoErrors();
        $this->delete(route('admin.purchases.raw.moves.destroy', $m->moves()->where('type', 'opening')->value('id')))->assertSessionHas('error');   // already used
        $this->delete(route('admin.purchases.raw.moves.destroy', $m->moves()->where('type', 'adjust')->value('id')))->assertSessionHas('success');
        $this->assertSame(3.0, $this->balance($m));

        $res = $this->get(route('admin.purchases.raw.index', ['status' => 'low']))->assertOk();
        $this->assertSame(1, $res->viewData('rows')->count());
        $this->assertSame(1, $res->viewData('sum')['low'] + $res->viewData('sum')['out']);
        $this->get(route('admin.purchases.raw.ledger', ['material' => $m->id, 'from' => '2026-01-20', 'to' => '2026-01-01']))->assertOk();
        $this->put(route('admin.purchases.raw.update', $m), ['name' => 'x', 'group' => 'service', 'unit' => 'রিম', 'is_active' => 1])->assertSessionHasErrors('group');
        $this->assertStringContainsString('অফসেট কাগজ', $this->get(route('admin.purchases.raw.index', ['export' => 'csv']))->streamedContent());
    }

    public function test_sizes_are_not_duplicates_and_a_merge_loses_nothing(): void
    {
        $this->actingAs($this->admin());
        $make = fn (string $slug, array $o = []) => Product::create($o + ['type' => 'grocery', 'title' => 'মিনিকেট চাল', 'slug' => $slug, 'price' => 100, 'stock' => 5, 'is_active' => true]);
        $small = $make('rice-1', ['unit' => 'kg', 'unit_amount' => 1]);
        $big = $make('rice-5', ['unit' => 'kg', 'unit_amount' => 5]);
        $this->get(route('admin.purchases.items.stock'))->assertOk()->assertDontSee('একই পণ্য একাধিকবার');
        $this->postJson(route('admin.purchases.items.merge'), ['keep_id' => $small->id, 'merge_ids' => [$big->id]])->assertStatus(422);

        $twin = $make('rice-1b', ['unit' => 'kg', 'unit_amount' => 1, 'cost_price' => 80, 'stock' => 7]);
        $this->assertSame(1, $this->get(route('admin.purchases.items.stock'))->viewData('dupes')->count());
        $this->post(route('admin.purchases.items.merge'), ['keep_id' => $small->id, 'merge_ids' => [$twin->id]])->assertSessionHas('success');
        $small->refresh();
        $this->assertSame([12, 80.0], [(int) $small->stock, (float) $small->cost_price]);
        $this->assertSame(0, (int) Product::withTrashed()->find($twin->id)->stock);
        $this->assertSame($small->id, (int) \Illuminate\Support\Facades\DB::table('product_slugs')->where('slug', 'rice-1b')->value('product_id'));
    }

    public function test_stock_filters_follow_each_products_own_level(): void
    {
        $this->actingAs($this->admin());
        $make = fn (string $t, array $o) => Product::create($o + ['type' => 'stationery', 'title' => $t, 'slug' => 's-' . $t, 'sku' => 'T-' . $t, 'price' => 50, 'is_active' => true]);
        $make('Pen', ['stock' => 20, 'reorder_level' => 30, 'cost_price' => 10]);
        $make('Ink', ['stock' => 4, 'reorder_level' => 1]);
        $make('Clip', ['stock' => 0]);
        $titles = fn (array $q) => $this->get(route('admin.purchases.items.stock', $q))->assertOk()->viewData('products')->pluck('title')->sort()->values()->all();

        $this->assertSame(['Clip', 'Pen'], $titles(['state' => 'low']));
        $this->assertSame(['Clip', 'Pen'], $titles(['low' => 1]));
        $this->assertSame(['Clip'], $titles(['state' => 'out']));
        $this->assertSame(['Clip', 'Ink'], $titles(['state' => 'nocost']));
        $this->assertSame(['Pen'], $titles(['q' => 'pe']));
        $this->assertSame(200.0, $this->get(route('admin.purchases.items.stock'))->viewData('kpis')['cost']);
        foreach (['least', 'most', 'value', 'last', 'title'] as $sort) {
            $this->assertCount(3, $titles(['sort' => $sort]));
        }
        $this->assertStringContainsString('Pen', $this->get(route('admin.purchases.items.stock', ['export' => 'csv']))->streamedContent());
        $pen = Product::where('title', 'Pen')->value('id');
        $this->get(route('admin.purchases.stationery', ['buy' => $pen]))->assertOk()->assertSee('data-low', false);
    }
}
