<?php

namespace Tests\Feature;

use App\Models\PublisherPayment;
use App\Models\PublisherPurchase;
use App\Models\User;
use App\Support\SupplierLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Modules\Publisher\Models\Publisher;
use Tests\TestCase;

class SupplierLedgerTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->person('admin'));
    }

    private function person(string $role, array $more = []): User
    {
        $i = ++$this->n;
        $u = new User();
        $u->forceFill($more + ['name' => "P$i", 'email' => "p$i@example.test", 'phone' => '0170000' . str_pad($i, 4, '0', STR_PAD_LEFT), 'password' => Hash::make('Zx9#Tq!mW4$vLr7'),
            'role' => $role, 'reg_type' => $role, 'reg_status' => User::STATUS_APPROVED, 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()])->save();

        return $u;
    }

    private function bill(?string $name, float $total, int $daysAgo, ?int $dueInDays = null, ?int $pub = null, array $more = []): PublisherPurchase
    {
        $p = new PublisherPurchase();
        $p->forceFill($more + ['purchase_no' => 'B-' . ++$this->n, 'purchase_category' => $pub ? 'books' : 'raw_materials', 'publisher_id' => $pub, 'vendor_name' => $name, 'supplier_name' => $name,
            'purchase_date' => now()->subDays($daysAgo)->toDateString(), 'due_date' => $dueInDays === null ? null : now()->addDays($dueInDays)->toDateString(), 'payment_type' => 'credit',
            'total_amount' => $total, 'grand_total' => $total, 'paid_amount' => 0, 'due_amount' => $total, 'payment_status' => 'due'])->save();
        DB::table('publisher_purchase_items')->insert(['purchase_id' => $p->id, 'book_title' => 'কাগজ', 'item_name' => 'কাগজ', 'quantity' => 1, 'subtotal' => $total, 'created_at' => now(), 'updated_at' => now()]);

        return $p;
    }

    private function pay(array $d)
    {
        return $this->from(route('admin.purchases.ledger'))->post(route('admin.purchases.payments.store'), $d + ['payment_date' => now()->toDateString(), 'payment_method' => 'cash']);
    }

    private function row(string $name, array $f = []): ?array
    {
        return collect(SupplierLedger::summaries($f))->firstWhere('name', $name);
    }

    public function test_list_and_account_agree_for_any_dates(): void
    {
        $a = $this->bill('Rahim', 1000, 100, 5);
        $this->bill('Rahim', 500, 20);
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 300, 'payment_date' => now()->subDays(50)->toDateString()])->assertSessionHasNoErrors();
        $d = fn ($n) => now()->subDays($n)->toDateString();
        foreach ([[null, null], [$d(60), null], [$d(30), null], [null, $d(60)], [$d(120), $d(10)], [$d(40), $d(30)]] as [$from, $to]) {
            $s = SupplierLedger::statement(SupplierLedger::resolve('vendor_Rahim'), $from, $to);
            $r = $this->row('Rahim', ['from' => $from, 'to' => $to]);
            $this->assertSame([$s['opening'], $s['billed'], $s['paid'], $s['due']], [$r['opening'], $r['total_billed'], $r['total_paid'], $r['current_due']]);
            $this->assertEqualsWithDelta($s['balance'], $s['opening'] + $s['billed'] - $s['paid'], 0.001);
            $this->assertEqualsWithDelta($s['billed'], array_sum(array_column($s['entries'], 'debit')), 0.001);      // the foot is the sum of the rows
            $this->assertEqualsWithDelta($s['paid'], array_sum(array_column($s['entries'], 'credit')), 0.001);
            $this->assertEqualsWithDelta($s['due'], array_sum(array_column($s['open'], 'left')), 0.001);
            $this->assertEqualsWithDelta($s['due'], array_sum($s['aging']), 0.001);
        }
        $this->assertSame(700.0, (float) $a->fresh()->due_amount);
    }

    public function test_blank_next_date_keeps_dates_and_a_new_one_goes_to_one_bill(): void
    {
        [$a, $b] = [$this->bill('Rahim', 100, 30, 5), $this->bill('Rahim', 100, 20, 9)];
        $keep = $b->due_date->toDateString();
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 50, 'due_date' => ''])->assertSessionHasNoErrors();
        $this->assertSame(now()->addDays(5)->toDateString(), $a->fresh()->due_date->toDateString());
        $next = now()->addDays(40)->toDateString();
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 20, 'due_date' => $next])->assertSessionHasNoErrors();
        $this->assertSame([$next, $keep], [$a->fresh()->due_date->toDateString(), $b->fresh()->due_date->toDateString()]);
    }

    public function test_same_form_twice_is_one_payment(): void
    {
        $this->bill('Rahim', 1000, 5);
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 100, 'submit_key' => 'k1'])->assertSessionHas('success');
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 100, 'submit_key' => 'k1'])->assertSessionHas('error');
        $this->assertSame(1, PublisherPayment::count());
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 100, 'submit_key' => 'k2'])->assertSessionHas('success');      // a second real payment
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 70]);
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 70])->assertSessionHas('error');
        $this->assertSame(3, PublisherPayment::count());
    }

    public function test_bad_payments_are_refused(): void
    {
        $this->bill('Rahim', 1000, 5);
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 10, 'payment_date' => '2099-01-01'])->assertSessionHasErrors('payment_date');
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 10, 'payment_method' => 'xyz'])->assertSessionHasErrors('payment_method');
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 10, 'payment_method' => 'bkash'])->assertSessionHasErrors('transaction_ref');
        $this->pay(['vendor_name' => 'Nobody', 'amount' => 10])->assertSessionHasErrors('party_name');
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 1500])->assertSessionHasErrors('allow_advance');
        $this->pay(['amount' => 10])->assertSessionHasErrors('party_name');
        $this->assertSame(0, PublisherPayment::count());
    }

    public function test_one_payout_over_several_bills_is_one_voucher_and_leaves_an_advance(): void
    {
        $this->bill('Rahim', 100, 30);
        $this->bill('Rahim', 200, 20, -3);
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 350, 'allow_advance' => 1])->assertSessionHasNoErrors();
        $this->assertSame(3, PublisherPayment::count());
        $this->assertSame(1, PublisherPayment::distinct()->count('batch_no'));
        $s = SupplierLedger::statement(SupplierLedger::resolve('vendor_rahim'));
        $this->assertSame([50.0, 0.0, 0, 3], [$s['advance'], $s['due'], $s['overdue_count'], count($s['entries'])]);
        $this->get(route('admin.purchases.payments.voucher', PublisherPayment::first()))->assertOk()->assertSee('৳350.00')->assertSee('অগ্রিম');
        $this->get(route('admin.purchases.ledger', ['party' => 'vendor_Rahim']))->assertOk()->assertSee('অগ্রিম')->assertSee('৳৫০');
    }

    public function test_removing_a_payment_or_a_bill_leaves_a_record(): void
    {
        $a = $this->bill('Rahim', 100, 30);
        $b = $this->bill('Rahim', 200, 20);
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 150]);
        $p = PublisherPayment::first();
        $this->delete(route('admin.purchases.payments.destroy', $p));
        $this->assertSame(2, PublisherPayment::count());                                                     // a reason is needed
        $this->delete(route('admin.purchases.payments.destroy', $p), ['reason' => 'ভুল টাকা']);
        $this->assertSame([0, 100.0, 200.0], [PublisherPayment::count(), (float) $a->fresh()->due_amount, (float) $b->fresh()->due_amount]);
        $this->assertDatabaseHas('supplier_payment_voids', ['amount' => 150, 'reason' => 'ভুল টাকা', 'deleted_by' => auth()->id()]);
        $this->get(route('admin.purchases.ledger', ['party' => 'vendor_Rahim']))->assertOk()->assertSee('মোছা পরিশোধ');

        $this->pay(['purchase_id' => $a->id, 'amount' => 60]);
        $this->delete(route('admin.purchases.destroy', $a));
        $this->assertSoftDeleted($a);
        $r = $this->row('Rahim');
        $this->assertSame([200.0, 60.0, 140.0], [$r['total_billed'], $r['total_paid'], $r['current_due']]);
    }

    public function test_one_supplier_is_one_row(): void
    {
        $pub = Publisher::create(['name' => 'Anupam', 'slug' => 'anupam', 'is_active' => true]);
        $this->bill('ABC Press', 10, 3);
        $this->bill('abc  press ', 20, 2);
        $this->bill('Anupam', 40, 2, null, $pub->id);
        $this->bill(null, 7, 1);
        $rows = SupplierLedger::summaries();
        $this->assertCount(3, $rows);
        $this->assertSame(30.0, SupplierLedger::statement(SupplierLedger::resolve('vendor_abc press'))['due']);
        $this->assertSame('pub_' . $pub->id, SupplierLedger::resolve('vendor_Anupam')['key']);
        $this->assertNotContains('Anupam', SupplierLedger::vendorNames());
        $this->assertSame(7.0, SupplierLedger::statement(SupplierLedger::resolve('none'))['due']);

        $pub->delete();
        $this->assertSame('publisher', $this->row('Anupam')['party_type']);
        $this->assertSame('Anupam', SupplierLedger::resolve('pub_' . $pub->id)['name']);

        $this->post(route('admin.purchases.ledger.rename'), ['party' => 'none', 'name' => 'Karim'])->assertSessionHas('success');
        $this->assertSame(7.0, $this->row('Karim')['current_due']);
        $this->post(route('admin.purchases.ledger.rename'), ['party' => 'vendor_Karim', 'name' => 'abc press'])->assertSessionHas('error');
        $this->post(route('admin.purchases.ledger.rename'), ['party' => 'vendor_Karim', 'name' => 'abc press', 'merge' => 1])->assertSessionHas('success');
        $this->assertSame(37.0, SupplierLedger::statement(SupplierLedger::resolve('vendor_ABC PRESS'))['due']);
    }

    public function test_filters_search_and_odd_addresses(): void
    {
        $this->bill('Rahim', 100, 45, -1, null, ['vendor_phone' => '01711-111111, 01811222222', 'purchase_no' => 'PX-77']);
        $this->bill('Karim', 50, 2);
        $names = fn ($f) => array_column(SupplierLedger::summaries($f), 'name');
        $this->assertSame(['Rahim'], $names(['search' => '০১৭১১১১১']));
        $this->assertSame(['Rahim'], $names(['search' => 'px-৭৭']));
        $this->assertSame(['Rahim'], $names(['state' => 'overdue']));
        $this->assertSame(['Rahim'], $names(['age' => 'days_30']));
        $this->assertSame(['Karim', 'Rahim'], $names(['sort' => 'name']));
        $this->assertSame('8801711111111', SupplierLedger::mobile('01711-111111, 01811222222'));
        $this->assertSame('8801711444444', SupplierLedger::mobile('+৮৮০১৭১১৪৪৪৪৪৪'));
        $this->get('/admin/purchases/ledger?search[]=x&party[]=1&page[]=2&period=zz')->assertOk();
        $this->get('/admin/purchases/ledger?date_from=2026-12-01&date_to=2026-01-01')->assertOk()->assertSee('উল্টে নেওয়া');
        $this->get('/admin/purchases/ledger?party=vendor_nobody')->assertRedirect(route('admin.purchases.ledger'));
        $this->get('/admin/purchases/ledger?all=1&state=due&period=last_month')->assertOk();
    }

    public function test_periods(): void
    {
        $this->travelTo('2026-03-15 01:00:00');      // a Sunday, just after midnight
        $this->assertSame(['2026-02-01', '2026-02-28'], SupplierLedger::period('last_month'));
        $this->assertSame(['2025-07-01', '2026-03-15'], SupplierLedger::period('fy'));
        $this->assertSame(['2026-03-14', '2026-03-15'], SupplierLedger::period('week'));
        $this->assertSame(['2026-03-14', '2026-03-14'], SupplierLedger::period('yesterday'));
    }

    public function test_names_cannot_run_and_csv_adds_up(): void
    {
        $bad = '=1+1 ${alert(1)} O\'Reilly & "Sons" <b>';
        $this->bill($bad, 1234.5, 3, null, null, ['vendor_phone' => '01711000014']);
        $html = $this->get(route('admin.purchases.ledger', ['party' => 'vendor_' . $bad]))->assertOk()->getContent();
        $this->assertStringNotContainsString('<b>', substr($html, (int) strpos($html, 'class="sl sl-one"'), 4000));
        preg_match_all('~<script(?![^>]*\ssrc=)[^>]*>(.*?)</script>~s', $html, $m);
        $this->assertStringNotContainsString('${alert(1)}', implode('', $m[1]));
        $csv = $this->get(route('admin.purchases.ledger', ['export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringContainsString('01711-000014', $csv);
        $this->assertStringContainsString('1234.50', $csv);
        $this->get(route('admin.purchases.ledger', ['party' => 'vendor_' . $bad, 'export' => 'csv']))->assertOk();
    }

    public function test_receipt_is_private_and_permissions_are_separate(): void
    {
        Storage::fake('local');
        $this->bill('Rahim', 100, 3);
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 10, 'attachment' => UploadedFile::fake()->create('x.php', 5, 'text/x-php')])->assertSessionHasErrors('attachment');
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 10, 'attachment' => UploadedFile::fake()->image('r.jpg')])->assertSessionHasNoErrors();
        $p = PublisherPayment::first();
        $this->get(route('admin.purchases.payments.receipt', $p))->assertOk();

        $role = \App\Models\AdminRole::create(['name' => 'Look', 'slug' => 'look-only']);
        $grant = fn ($k) => DB::table('role_has_permissions')->insert(['role' => 'look-only', 'permission_id' => DB::table('admin_permissions')->where('key', $k)->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        $grant('purchases.manage');
        $staff = $this->person('buyer', ['custom_role_id' => $role->id]);
        $this->actingAs($staff)->get(route('admin.purchases.ledger'))->assertOk()->assertDontSee('পরিশোধ লিখুন');
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 10])->assertForbidden();
        $this->delete(route('admin.purchases.payments.destroy', $p), ['reason' => 'test'])->assertForbidden();
        $grant('purchases.pay');
        $this->pay(['vendor_name' => 'Rahim', 'amount' => 11])->assertSessionHas('success');
        $this->delete(route('admin.purchases.payments.destroy', $p), ['reason' => 'test'])->assertForbidden();
    }

    public function test_quick_payment_on_the_publisher_page_follows_the_same_book(): void
    {
        $pub = Publisher::create(['name' => 'Anupam', 'slug' => 'anupam', 'is_active' => true]);
        [$a, $b] = [$this->bill('Anupam', 100, 9, null, $pub->id), $this->bill('Anupam', 100, 8, null, $pub->id)];
        $this->postJson(route('admin.publishers.quick-payment', $pub->id), ['amount' => 150, 'payment_method' => 'cash'])->assertOk()->assertJson(['success' => true]);
        $b->fresh()->recalculate();
        $this->assertSame([0.0, 50.0], [(float) $a->fresh()->due_amount, (float) $b->fresh()->due_amount]);
        $this->assertSame(50.0, $this->row('Anupam')['current_due']);
    }

    public function test_long_lists_are_paged_and_all_can_be_printed(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->bill(sprintf('S%02d', $i), $i, 3);
        }
        $this->get('/admin/purchases/ledger?sort=name')->assertSee('S25')->assertDontSee('>S26<', false)->assertSee('৳৪৬৫');
        $this->get('/admin/purchases/ledger?sort=name&all=1')->assertSee('>S30<', false);
    }
}
