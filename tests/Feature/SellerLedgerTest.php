<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\SellerAttendance;
use App\Models\SellerEntry;
use App\Models\SellerStockEntry;
use App\Models\User;
use App\Support\SellerLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Modules\Book\Models\Book;
use Tests\TestCase;

class SellerLedgerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-20 12:00:00');
        Storage::fake('local');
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

        return User::create(['name' => "=ব্যবহারকারী {$n}", 'email' => "l{$n}@example.test", 'phone' => '0174000' . (1000 + $n),
            'password' => \Illuminate\Support\Facades\Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => $role, 'reg_type' => $role === 'seller' ? 'seller' : null,
            'reg_status' => 'approved', 'approved_at' => now(), 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function bill(User $seller, float $total, float $paid, array $items = [], string $method = 'cash'): Bill
    {
        return Bill::create(['seller_id' => $seller->id, 'customer_name' => 'ক', 'items' => $items, 'subtotal' => $total,
            'total' => $total, 'paid_amount' => $paid, 'due_amount' => $total - $paid, 'payment_method' => $method, 'payment_status' => 'partial']);
    }

    private function expense(array $extra = []): array
    {
        return $extra + ['kind' => 'expense', 'category' => 'food', 'source' => 'sales', 'amount' => 100, 'entry_date' => '2026-03-10'];
    }

    public function test_seller_entries_count_only_after_approval(): void
    {
        [$admin, $seller, $other] = [$this->user('admin'), $this->user('seller'), $this->user('seller')];
        $this->bill($seller, 1000, 800);
        $this->bill($seller, 500, 500, [], 'bkash');

        $this->actingAs($seller)->post(route('subadmin.ledger.submit'), $this->expense(['receipt' => UploadedFile::fake()->image('r.jpg')]))->assertSessionHasNoErrors();
        $this->post(route('subadmin.ledger.submit'), ['kind' => 'advance', 'amount' => 50, 'entry_date' => '2026-03-10', 'method' => 'cash'])->assertSessionHasErrors('kind');
        $entry = SellerEntry::firstOrFail();
        $this->assertSame('pending', $entry->status);
        $this->assertSame(0.0, SellerLedger::month($seller->id, '2026-03')['expense']);
        $this->assertSame(800.0, SellerLedger::cashInHand($seller->id));   // bKash is not cash in hand
        $this->get(route('subadmin.ledger'))->assertOk()->assertSee('অপেক্ষমাণ')->assertDontSee('নিট লাভ');
        $this->get(route('subadmin.ledger.receipt', $entry))->assertOk();
        $this->get(route('admin.seller-ledger.index'))->assertForbidden();
        $this->post(route('admin.seller-ledger.review', [$seller, $entry]), ['action' => 'approve'])->assertForbidden();
        $this->actingAs($other)->get(route('subadmin.ledger.receipt', $entry))->assertNotFound();

        $this->actingAs($admin)->post(route('admin.seller-ledger.review', [$seller, $entry]), ['action' => 'approve'])->assertSessionHas('success');
        $this->assertSame(700.0, SellerLedger::cashInHand($seller->id));
        $this->post(route('admin.seller-ledger.review', [$seller, $entry]), ['action' => 'reject', 'reason' => 'x'])->assertSessionHas('error');
        $this->post(route('admin.seller-ledger.review', [$seller, $entry]), ['action' => 'void'])->assertSessionHasErrors('reason');
        $this->post(route('admin.seller-ledger.review', [$other, $entry]), ['action' => 'void', 'reason' => 'x'])->assertNotFound();
        $this->post(route('admin.seller-ledger.review', [$seller, $entry]), ['action' => 'void', 'reason' => 'ভুল'])->assertSessionHas('success');
        $this->assertSame(800.0, SellerLedger::cashInHand($seller->id));
    }

    public function test_advance_deduction_and_own_expense_change_what_can_be_paid(): void
    {
        [$admin, $seller] = [$this->user('admin'), $this->user('seller')];
        $this->actingAs($admin)->post(route('admin.registrations.pay-plan', $seller), ['pay_type' => 'salary', 'monthly_salary' => 10000])->assertSessionHasNoErrors();
        $add = route('admin.seller-ledger.entry', $seller);
        $this->post($add, ['kind' => 'advance', 'amount' => 3000, 'entry_date' => '2026-03-05', 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->post($add, ['kind' => 'deduction', 'category' => 'absent', 'amount' => 500, 'entry_date' => '2026-03-06'])->assertSessionHasErrors('note');
        $this->post($add, ['kind' => 'deduction', 'category' => 'absent', 'amount' => 500, 'entry_date' => '2026-03-06', 'note' => 'অনুপস্থিত'])->assertSessionHasNoErrors();
        $this->post($add, $this->expense(['source' => 'own', 'amount' => 200]))->assertSessionHasNoErrors();

        $this->assertSame(6700.0, SellerLedger::month($seller->id, '2026-03')['payable']);
        $pay = ['month' => '2026-03', 'method' => 'cash', 'paid_on' => '2026-03-20'];
        $this->post(route('admin.registrations.payout', $seller), $pay + ['amount' => 6701])->assertSessionHasErrors('amount');
        $this->post(route('admin.registrations.payout', $seller), $pay + ['amount' => 6700])->assertSessionHasErrors('ahead');   // eleven days of the month are still to come
        $this->post(route('admin.registrations.payout', $seller), $pay + ['amount' => 6700, 'ahead' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0.0, SellerLedger::month($seller->id, '2026-03')['payable']);
        $this->get(route('admin.registrations.pay', $seller))->assertOk()->assertSee('সমন্বয়');
    }

    public function test_books_attendance_profit_and_the_pages(): void
    {
        [$admin, $seller] = [$this->user('admin'), $this->user('seller')];
        $book = Book::create(['title' => 'পরীক্ষার বই', 'slug' => 'ledger-book', 'price' => 200, 'cost_price' => 120]);
        $stock = route('admin.seller-ledger.stock', $seller);
        $this->actingAs($admin)->post($stock, ['book' => $book->id . ' — পরীক্ষার বই', 'type' => 'issue', 'quantity' => 10, 'entry_date' => '2026-03-01'])->assertSessionHasNoErrors();
        $this->bill($seller, 600, 600, [['book_id' => $book->id, 'quantity' => 3, 'title' => 'পরীক্ষার বই']]);
        $this->post($stock, ['book' => 'পরীক্ষার বই', 'type' => 'return', 'quantity' => 8, 'entry_date' => '2026-03-20'])->assertSessionHasErrors('quantity');
        $this->post($stock, ['book' => 'পরীক্ষার বই', 'type' => 'return', 'quantity' => 2, 'entry_date' => '2026-03-20'])->assertSessionHasNoErrors();
        $this->assertSame(5, SellerLedger::stock($seller->id)[$book->id]['remaining']);

        $mark = route('admin.seller-ledger.attendance', $seller);
        $this->post($mark, ['date' => '2026-03-02', 'status' => 'present'])->assertSessionHasNoErrors();
        $this->post($mark, ['date' => '2026-03-02', 'status' => 'absent'])->assertSessionHasNoErrors();
        $this->assertSame(1, SellerAttendance::count());
        $this->assertSame(1, SellerLedger::attendance($seller->id, '2026-03')['absent']);

        $f = SellerLedger::month($seller->id, '2026-03');
        $this->assertSame([600.0, 360.0, 240.0, 0], [$f['sales'], $f['cost'], $f['profit'], $f['uncosted']]);
        $this->get(route('admin.seller-ledger.show', $seller))->assertOk()->assertSee('পরীক্ষার বই')->assertSee('নিট লাভ');
        $this->get(route('admin.seller-ledger.index'))->assertOk()->assertSee($seller->name)->assertSee('মাস বন্ধ করা');
        $csv = $this->get(route('admin.seller-ledger.index', ['export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=ব্যবহারকারী", $csv);
        $this->get(route('subadmin.dashboard', ['seller_id' => $seller->id]))->assertOk()->assertSee(route('admin.seller-ledger.show', $seller));
        $this->actingAs($seller)->get(route('subadmin.dashboard'))->assertOk()->assertSee(route('subadmin.ledger'));
        $this->post($stock, [])->assertForbidden();
        $this->post($mark, [])->assertForbidden();
    }

    public function test_the_admin_menu_links_to_the_seller_dashboard_once(): void
    {
        $html = $this->actingAs($this->user('admin'))->get(route('admin.seller-ledger.index'))->assertOk()->assertSee('সেলার ড্যাশবোর্ড')->getContent();
        $this->assertStringContainsString('href="' . route('subadmin.dashboard') . '"', $html);
        $seller = $this->user('seller');
        $routes = collect(\App\Support\AdminNavigation::groups($seller))->flatten(1)->where('route', 'subadmin.dashboard');
        $this->assertLessThanOrEqual(1, $routes->count());
    }

    public function test_a_closed_month_keeps_its_figures(): void
    {
        [$admin, $seller] = [$this->user('admin'), $this->user('seller')];
        Carbon::setTestNow('2026-02-10 10:00:00');
        $this->actingAs($admin)->post(route('admin.registrations.pay-plan', $seller), ['pay_type' => 'salary', 'monthly_salary' => 9000]);
        $this->bill($seller, 1000, 1000);
        Carbon::setTestNow('2026-03-20 12:00:00');
        $this->post(route('admin.seller-ledger.close'), ['month' => '2026-03'])->assertSessionHasErrors('month');
        $this->actingAs($seller)->post(route('subadmin.ledger.submit'), $this->expense(['entry_date' => '2026-02-11']))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.seller-ledger.close'), ['month' => '2026-02'])->assertSessionHas('error');
        $entry = SellerEntry::firstOrFail();
        $this->post(route('admin.seller-ledger.review', [$seller, $entry]), ['action' => 'approve']);
        $this->post(route('admin.seller-ledger.close'), ['month' => '2026-02'])->assertSessionHas('success');

        Bill::query()->update(['total' => 5000]);
        $this->assertSame(1000.0, SellerLedger::month($seller->id, '2026-02')['sales']);
        $this->post(route('admin.seller-ledger.review', [$seller, $entry]), ['action' => 'void', 'reason' => 'x'])->assertSessionHasErrors();
        $this->post(route('admin.seller-ledger.entry', $seller), $this->expense(['entry_date' => '2026-02-12']))->assertSessionHasErrors('entry_date');
        $this->post(route('admin.registrations.payout', $seller), ['month' => '2026-02', 'amount' => 9000, 'method' => 'cash', 'paid_on' => '2026-03-20'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, SellerLedger::month($seller->id, '2026-02')['payable']);

        $this->post(route('admin.seller-ledger.reopen'), ['month' => '2026-02'])->assertSessionHasErrors('reason');
        $this->post(route('admin.seller-ledger.reopen'), ['month' => '2026-02', 'reason' => 'সংশোধন'])->assertSessionHas('success');
        $this->assertSame(5000.0, SellerLedger::month($seller->id, '2026-02')['sales']);
    }
}
