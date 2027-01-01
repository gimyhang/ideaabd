<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BookBundle;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\SellerAssistant;
use App\Models\SellerAttendance;
use App\Models\SellerBadge;
use App\Models\SellerClearance;
use App\Models\SellerCollection;
use App\Models\SellerContest;
use App\Models\SellerCustomer;
use App\Models\SellerDayClose;
use App\Models\SellerDevice;
use App\Models\SellerDocument;
use App\Models\SellerDraft;
use App\Models\SellerEntry;
use App\Models\SellerFair;
use App\Models\SellerFeedback;
use App\Models\SellerGoal;
use App\Models\SellerGuide;
use App\Models\SellerMessage;
use App\Models\SellerNotice;
use App\Models\SellerPayPlan;
use App\Models\SellerRequest;
use App\Models\SellerStockEntry;
use App\Models\SellerTask;
use App\Models\SellerVisit;
use App\Models\User;
use App\Support\SellerCommission;
use App\Support\SellerCustomers;
use App\Support\SellerLedger;
use App\Support\SellerMoney;
use App\Support\SellerRules;
use App\Support\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Modules\Book\Models\Book;
use Tests\TestCase;

/** The seller's hundred features, through the real addresses. */
class SellerHundredTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;
    private User $other;
    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-18 10:00:00');
        SiteSetting::clearCache();
        $this->admin = $this->user('admin');
        $this->seller = $this->user('seller');
        $this->other = $this->user('seller');
        $this->book = $this->book('পথের পাঁচালী', 300);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, array $extra = []): User
    {
        static $n = 0;
        $n++;

        return User::create($extra + ['name' => "মানুষ {$n}", 'email' => "h{$n}@example.test", 'phone' => '0176000' . (1000 + $n), 'password' => Hash::make('Zx9#Tq!mW4$vLr7'),
            'role' => $role, 'reg_type' => $role === 'seller' ? 'seller' : null, 'reg_status' => 'approved', 'approved_at' => now(), 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function book(string $title, float $price, array $extra = []): Book
    {
        static $n = 0;
        $n++;

        return Book::create($extra + ['title' => $title, 'slug' => 'h-book-' . $n, 'price' => $price, 'stock_quantity' => 100, 'is_active' => true, 'format' => 'printed', 'author_name' => 'লেখক', 'isbn' => '978984000000' . $n]);
    }

    private function line(int $qty = 1, array $extra = []): array
    {
        return $extra + ['book_id' => $this->book->id, 'title' => $this->book->title, 'qty' => $qty, 'price' => 300, 'discount_pct' => 0];
    }

    private function sell(array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->seller)->post(route('subadmin.bills.store'), $extra + ['customer_name' => 'রহিম', 'customer_phone' => '01711111111', 'payment_method' => 'cash', 'payment_status' => 'paid', 'items' => [$this->line()]]);
    }

    private function newBill(array $extra = []): Bill
    {
        $this->sell($extra)->assertSessionHasNoErrors();

        return Bill::latest('id')->firstOrFail();
    }

    private function asSeller(string $method, string $route, array $data = [], array $params = [])
    {
        return $this->actingAs($this->seller)->from('/seller/dashboard')->$method(route($route, $params), $data);
    }

    private function answer(SellerRequest $ask, string $status = 'done', array $more = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.seller-ledger.requests.answer', $ask), ['status' => $status] + $more);
    }

    private function ask(): SellerRequest
    {
        return SellerRequest::latest('id')->firstOrFail();
    }

    private function stock(int $qty, ?User $who = null): SellerStockEntry
    {
        return SellerStockEntry::create(['user_id' => ($who ?? $this->seller)->id, 'book_id' => $this->book->id, 'title' => $this->book->title, 'type' => 'issue', 'quantity' => $qty, 'entry_date' => today(), 'created_by' => $this->admin->id]);
    }

    private function left(?User $who = null): int
    {
        return SellerLedger::stock(($who ?? $this->seller)->id)[$this->book->id]['remaining'] ?? 0;
    }

    /* ---------------- pages ---------------- */

    public function test_every_page_opens_for_the_seller_and_for_the_admin(): void
    {
        SellerPayPlan::create(['user_id' => $this->seller->id, 'effective_month' => '2026-01', 'pay_type' => 'both', 'monthly_salary' => 5000, 'commission_percent' => 10, 'commission_base' => 'collected', 'monthly_target' => 20000,
            'rates' => ['books' => [$this->book->id => 20], 'categories' => [], 'tiers' => [[0, 5], [1000, 12]]]]);
        $this->stock(10);
        $bill = $this->newBill(['payment_status' => 'partial', 'paid_amount' => 100]);
        SellerContest::create(['title' => 'ঈদের দৌড়', 'metric' => 'sales', 'from_on' => '2026-03-01', 'to_on' => '2026-03-30', 'created_by' => $this->admin->id]);
        $badge = SellerBadge::create(['user_id' => $this->seller->id, 'kind' => 'custom', 'title' => 'সেরা', 'period' => '2026-03']);
        $pages = ['subadmin.dashboard', 'subadmin.quick', 'subadmin.books', 'subadmin.customers', 'subadmin.stock', 'subadmin.money', 'subadmin.shop', 'subadmin.goals', 'subadmin.reports', 'subadmin.field', 'subadmin.office',
            'subadmin.bills.index', 'subadmin.bills.create', 'subadmin.money.slip', 'subadmin.money.certificate', 'subadmin.shop.poster', 'subadmin.reports.month'];
        foreach ([[$this->seller, []], [$this->admin, ['seller_id' => $this->seller->id]]] as [$who, $of]) {
            foreach ($pages as $page) {
                $this->assertSame(200, $this->actingAs($who)->get(route($page, $of))->status(), $page);
            }
            foreach (['day', 'book', 'area', 'method', 'age', 'year'] as $tab) {
                $this->get(route('subadmin.reports', $of + ['r' => $tab]))->assertOk();
                $this->get(route('subadmin.reports', $of + ['r' => $tab, 'export' => 'csv']))->assertOk();
            }
            foreach (['due', 'today', 'promise', 'best', 'away'] as $view) {
                $this->get(route('subadmin.customers', $of + ['view' => $view]))->assertOk();
            }
            $this->get(route('subadmin.customers', $of + ['phone' => '01711111111']))->assertOk()->assertSee('রহিম');
            $this->get(route('subadmin.customers.statement', $of + ['key' => SellerCustomers::key('01711111111', 'রহিম')]))->assertOk()->assertSee($bill->bill_no)->assertSee('৳২০০');
            $this->get(route('subadmin.goals.certificate', ['badge' => $badge->id] + $of))->assertOk()->assertSee('সেরা');
            $this->get(route('subadmin.bills.show', $bill))->assertOk()->assertSee('ক্রেতাকে পাঠান')->assertSee('বই বদল');
        }
        // the administrator is asked for a seller first
        $this->get(route('subadmin.stock'))->assertOk()->assertSee($this->seller->name);
        foreach (['index', 'compare'] as $page) {
            $this->get(route('admin.seller-control.' . $page, ['a' => $this->seller->id, 'b' => $this->other->id]))->assertOk()->assertSee($this->other->name);
        }
        $this->get(route('admin.seller-control.show', $this->seller))->assertOk();
        // not for a seller, not for a customer
        $this->actingAs($this->seller)->get(route('admin.seller-control.index'))->assertStatus(403);
        $this->assertNotSame(200, $this->actingAs($this->user('customer'))->get(route('subadmin.money'))->status());
    }

    public function test_a_seller_who_is_not_approved_or_active_gets_nowhere(): void
    {
        foreach ([['reg_status' => 'pending'], ['reg_status' => 'approved', 'is_active' => false]] as $state) {
            $this->seller->forceFill($state)->save();
            foreach (['subadmin.quick', 'subadmin.money', 'subadmin.stock', 'subadmin.shop', 'subadmin.office', 'subadmin.books.offline'] as $page) {
                $this->assertNotSame(200, $this->actingAs($this->seller->fresh())->get(route($page))->status(), $page);
            }
            $this->sell([], $this->seller->fresh());
            $this->assertSame(0, Bill::count());
            $this->get(route('seller.shop', SellerMoney::code($this->seller)))->assertNotFound();
        }
    }

    /* ---------------- bills ---------------- */

    public function test_scan_offline_sale_draft_copy_and_convert(): void
    {
        $this->asSeller('getJson', 'subadmin.books.search', [], ['q' => $this->book->isbn])->assertOk()->assertJsonPath('0.id', $this->book->id)->assertJsonPath('0.slug', $this->book->slug);
        $this->asSeller('getJson', 'subadmin.books.offline')->assertOk()->assertJsonPath('0.t', 'পথের পাঁচালী')->assertDontSee('cost');
        $this->asSeller('getJson', 'subadmin.token')->assertOk()->assertJsonPath('user', $this->seller->id);
        // the same offline bill sent twice is one bill
        $this->sell(['client_uid' => 'phone-12345678']);
        $this->sell(['client_uid' => 'phone-12345678']);
        $this->assertSame(1, Bill::count());

        $this->asSeller('post', 'subadmin.drafts.store', ['type' => 'invoice', 'customer_name' => 'করিম', 'items' => [['title' => 'অর্ধেক লেখা']]])->assertSessionHasNoErrors()->assertRedirect();
        $draft = SellerDraft::firstOrFail();
        $this->asSeller('get', 'subadmin.bills.create', [], ['draft' => $draft->id])->assertOk()->assertSee('অর্ধেক লেখা')->assertSee('করিম');
        $this->actingAs($this->other)->get(route('subadmin.bills.create', ['draft' => $draft->id]))->assertNotFound();
        $this->newBill(['draft_id' => $draft->id]);
        $this->assertSame(0, SellerDraft::count(), 'a finished draft goes away');

        $this->asSeller('get', 'subadmin.bills.create', [], ['copy' => Bill::first()->id])->assertOk()->assertSee('পথের পাঁচালী');

        $quote = $this->newBill(['type' => 'quotation', 'payment_status' => 'unpaid']);
        $this->assertSame('quotation', $quote->type);
        foreach ([1, 2] as $_) {
            $this->asSeller('post', 'subadmin.bills.convert', [], ['bill' => $quote->id])->assertSessionHasNoErrors();
        }
        $made = Bill::where('source_bill_id', $quote->id)->get();
        $this->assertCount(1, $made);
        $this->assertTrue($made[0]->isSale());
        $this->assertSame(300.0, (float) $made[0]->due_amount);
    }

    public function test_sets_coupon_split_payment_and_points(): void
    {
        $second = $this->book('আরণ্যক', 200);
        $set = BookBundle::create(['title' => 'বিভূতি সেট', 'slug' => 'set-1', 'bundle_price' => 400, 'regular_price' => 500, 'is_active' => true]);
        foreach ([$this->book, $second] as $b) {
            \Illuminate\Support\Facades\DB::table((new \App\Models\BundleItem)->getTable())->insert(['bundle_id' => $set->id, 'book_id' => $b->id]);
        }
        $this->asSeller('get', 'subadmin.bills.create')->assertOk()->assertSee('বিভূতি সেট');

        Coupon::create(['code' => 'BOI10', 'type' => 'percent', 'value' => 10, 'is_active' => true, 'applies_to' => 'all']);
        $this->asSeller('postJson', 'subadmin.bills.estimate', ['items' => [['book_id' => $this->book->id, 'line_total' => 300]], 'phone' => '01711111111', 'coupon' => 'BOI10'])->assertOk()->assertJsonPath('coupon.ok', true)->assertJsonPath('coupon.discount', 30);
        $bill = $this->newBill(['coupon_code' => 'boi10', 'split' => ['cash' => 100, 'bkash' => 120]]);
        $this->assertSame([270.0, 220.0, 50.0], [(float) $bill->total, (float) $bill->paid_amount, (float) $bill->due_amount]);
        $this->assertSame(['bkash' => 120.0, 'cash' => 100.0], SellerCollection::where('bill_id', $bill->id)->get()->mapWithKeys(fn ($c) => [$c->method => (float) $c->amount])->sortKeys()->all());
        $this->sell(['split' => ['cash' => 500, 'bkash' => 500]])->assertSessionHasErrors('split');

        SellerRules::set(0, ['points_per_100' => 10, 'point_value' => 1]);
        $this->assertSame(22, SellerCustomers::points($this->seller->id, SellerCustomers::key('01711111111', 'রহিম'))['left']);
        $bill = $this->newBill(['use_points' => 1]);
        $this->assertSame([278.0, 22], [(float) $bill->total, (int) $bill->points_used]);
    }

    public function test_a_bigger_discount_needs_a_yes_and_works_once(): void
    {
        SellerRules::set($this->seller->id, ['max_discount' => 20]);
        $deep = ['items' => [array_map('strval', $this->line(1, ['discount_pct' => 40]))]];
        $this->sell($deep)->assertSessionHasErrors();
        $this->asSeller('post', 'subadmin.bills.ask-discount', $deep + ['ask_percent' => 40, 'ask_reason' => 'পুরোনো ক্রেতা', 'customer_name' => 'রহিম'])->assertSessionHasNoErrors();
        $this->sell($deep)->assertSessionHasErrors();
        $this->answer($this->ask())->assertSessionHasNoErrors();
        $this->newBill($deep);
        $this->sell($deep)->assertSessionHasErrors();
        $this->assertSame(1, Bill::count());
    }

    public function test_exchange_keeps_money_and_stock_right(): void
    {
        $this->stock(10);
        $big = $this->book('সমগ্র', 500);
        $bill = $this->newBill(['items' => [$this->line(2)]]);
        $this->assertSame(8, $this->left());
        $this->asSeller('post', 'subadmin.bills.exchange', ['line' => 0, 'qty' => 1, 'book_id' => $big->id, 'new_qty' => 1, 'reason' => 'অন্যটি চাই'], ['bill' => $bill->id])->assertSessionHasNoErrors();
        $bill->refresh();
        $this->assertSame([800.0, 600.0, 200.0], [(float) $bill->total, (float) $bill->paid_amount, (float) $bill->due_amount]);
        $this->assertSame(9, $this->left());
        $this->actingAs($this->other)->post(route('subadmin.bills.exchange', $bill), ['line' => 0, 'qty' => 1, 'book_id' => $big->id, 'new_qty' => 1])->assertForbidden();
    }

    public function test_the_customer_opens_the_bill_pays_and_speaks(): void
    {
        $bill = $this->newBill(['payment_status' => 'unpaid']);
        $url = $bill->publicUrl();
        auth()->logout();
        $this->get($url)->assertOk()->assertSee('পথের পাঁচালী')->assertSee('noindex', false)->assertDontSee('commission');
        $token = $bill->fresh()->public_token;
        $this->get('/b/' . str_repeat('x', 40))->assertNotFound();
        $this->post(route('bill.public.claim', $token), ['amount' => 300, 'method' => 'bkash', 'trx' => 'ABC12345'])->assertSessionHasNoErrors();
        $this->assertSame(300.0, (float) $bill->fresh()->due_amount, 'a claim writes no money');
        $this->assertGreaterThan(0, SellerNotice::where('user_id', $this->seller->id)->where('message', 'like', '%ABC12345%')->count());
        $this->post(route('bill.public.feedback', $token), ['rating' => 5, 'comment' => 'ভালো'])->assertSessionHasNoErrors();
        $this->post(route('bill.public.feedback', $token), ['rating' => 4]);
        $this->assertSame([4], SellerFeedback::pluck('rating')->all());
        $this->asSeller('get', 'subadmin.bills.show', [], ['bill' => $bill->id])->assertSee('ক্রেতার মতামত');
        SellerRules::set($this->seller->id, ['pay_method' => 'nagad', 'pay_number' => '01999999999']);
        $this->get($url)->assertSee('01999999999');
    }

    /* ---------------- customers ---------------- */

    public function test_customer_profile_limit_merge_import_and_statement(): void
    {
        $key = SellerCustomers::key('01711111111', 'রহিম');
        $this->newBill(['payment_status' => 'unpaid']);
        $this->asSeller('post', 'subadmin.customers.save', ['key' => $key, 'name' => 'রহিম উদ্দিন', 'phone' => '০১৭১১১১১১১১', 'group' => array_key_last(SellerCustomer::GROUPS), 'area' => 'ঢাকা', 'credit_limit' => 500, 'promise_on' => '2026-03-10', 'contact_on' => '2026-03-18', 'note' => 'শুক্রবার আসেন', 'auto_remind' => 1])->assertSessionHasNoErrors();
        $this->assertSame('রহিম উদ্দিন', Bill::first()->customer_name);
        foreach (['promise', 'today', 'due', 'best'] as $view) {
            $this->asSeller('get', 'subadmin.customers', [], ['view' => $view])->assertSee('রহিম উদ্দিন');
        }
        $this->sell(['payment_status' => 'unpaid'])->assertSessionHasErrors('paid_amount');   // 300 + 300 is over 500
        $this->newBill(['customer_name' => 'রহিম ভাই', 'customer_phone' => null]);
        $this->asSeller('post', 'subadmin.customers.merge', ['from' => SellerCustomers::key(null, 'রহিম ভাই'), 'to' => $key])->assertSessionHasNoErrors();
        $this->assertSame(2, SellerCustomers::bills($this->seller->id, $key)->count());

        $file = UploadedFile::fake()->createWithContent('c.csv', "নাম,ফোন,এলাকা\nসালমা,1812345678,সিলেট\nরহিম,01711111111,ঢাকা\n");
        $this->asSeller('post', 'subadmin.customers.import', ['file' => $file])->assertSessionHas('success');
        $this->assertSame('01812345678', SellerCustomer::where('name', 'সালমা')->value('phone'));
        $this->assertSame(2, SellerCustomer::where('seller_id', $this->seller->id)->count());
        $this->actingAs($this->other)->get(route('subadmin.customers', ['phone' => '01711111111']))->assertNotFound();

        $this->asSeller('post', 'subadmin.customers.sms', ['keys' => [$key], 'message' => 'নমস্কার'])->assertSessionHas('error');   // SMS is off until the administrator turns it on
        Carbon::setTestNow('2026-07-18 10:00:00');
        $this->asSeller('get', 'subadmin.customers', [], ['view' => 'away'])->assertSee('রহিম উদ্দিন');
    }

    /* ---------------- stock ---------------- */

    public function test_stock_need_receive_return_loss_transfer_and_count(): void
    {
        $items = fn (int $n) => ['items' => [['book_id' => $this->book->id, 'qty' => $n]]];
        $this->asSeller('post', 'subadmin.stock.ask', ['type' => 'stock_need'] + $items(20))->assertSessionHasNoErrors();
        $this->assertSame(0, $this->left(), 'asking changes nothing');
        $this->answer($this->ask(), 'done', ['given' => [15]]);
        $this->assertSame(15, $this->left());
        $this->asSeller('post', 'subadmin.stock.receive', ['got' => 14], ['entry' => SellerStockEntry::first()->id])->assertSessionHasNoErrors();
        $this->answer($this->ask());   // one short
        $this->assertSame(14, $this->left());

        $this->asSeller('post', 'subadmin.stock.ask', ['type' => 'stock_return'] + $items(50))->assertSessionHasErrors('items');
        $this->asSeller('post', 'subadmin.stock.ask', ['type' => 'stock_return'] + $items(2));
        $this->answer($this->ask());
        $this->asSeller('post', 'subadmin.stock.ask', ['type' => 'stock_lost', 'message' => 'ভিজে গেছে'] + $items(1));
        $this->answer($this->ask());
        $this->asSeller('post', 'subadmin.stock.ask', ['type' => 'stock_transfer', 'to' => $this->other->id] + $items(3));
        $this->answer($this->ask());
        $this->assertSame([8, 3], [$this->left(), $this->left($this->other)]);

        $this->asSeller('post', 'subadmin.stock.count', ['counted' => [$this->book->id => 6]])->assertSessionHasNoErrors();
        $this->answer($this->ask());
        $this->assertSame(6, $this->left());
        $this->asSeller('get', 'subadmin.stock')->assertSee('১,৮০০');   // 6 × 300
    }

    /* ---------------- money ---------------- */

    public function test_commission_by_book_and_by_step_and_the_bill_shows_its_own(): void
    {
        SellerPayPlan::create(['user_id' => $this->seller->id, 'effective_month' => '2026-01', 'pay_type' => 'commission', 'commission_percent' => 10, 'commission_base' => 'sales', 'rates' => ['books' => [$this->book->id => 20], 'categories' => [], 'tiers' => []]]);
        $this->assertSame(60.0, round((float) $this->asSeller('postJson', 'subadmin.bills.estimate', ['items' => [['book_id' => $this->book->id, 'line_total' => 300]]])->json('commission.amount'), 2));
        $bill = $this->newBill();
        $of = SellerCommission::ofBill($bill);
        $this->assertSame(60.0, round($of['earned'] + $of['waiting'], 2));
    }

    public function test_advance_account_day_close_and_limits(): void
    {
        $this->asSeller('post', 'subadmin.money.advance', ['amount' => 2000, 'method' => 'cash', 'message' => 'চিকিৎসা'])->assertSessionHasNoErrors();
        $this->asSeller('post', 'subadmin.money.advance', ['amount' => 2000, 'method' => 'cash', 'message' => 'আবার'])->assertSessionHas('error');
        $this->answer($this->ask());
        $this->assertSame(2000.0, (float) SellerEntry::where('kind', 'advance')->sum('amount'));

        $this->asSeller('post', 'subadmin.money.account', ['method' => 'bkash', 'number' => '০১৮১২৩৪৫৬৭৮', 'name' => 'মানুষ'])->assertSessionHasNoErrors();
        $this->assertNull(SellerRules::get($this->seller->id, 'account'));
        $this->answer($this->ask());
        $this->assertSame('01812345678', SellerRules::get($this->seller->id, 'account')['number']);

        $this->newBill();
        $this->asSeller('post', 'subadmin.money.close-day', ['notes' => [100 => 2, 50 => 1]])->assertSessionHas('warning');
        $this->assertSame([300.0, 250.0], [(float) SellerDayClose::first()->expected, (float) SellerDayClose::first()->counted]);
        $this->asSeller('post', 'subadmin.money.close-day', ['notes' => [100 => 3]])->assertSessionHas('success');
        $this->assertSame(1, SellerDayClose::count());

        SellerRules::set($this->seller->id, ['cash_limit' => 100, 'payout_days' => '25']);
        $this->asSeller('get', 'subadmin.dashboard')->assertOk()->assertSee('sb-alerts', false);
        $this->assertSame('2026-03-25', SellerRules::nextPayday($this->seller->id)->toDateString());
    }

    /* ---------------- online ---------------- */

    public function test_shop_page_link_poster_coupon_and_order_for_a_customer(): void
    {
        $this->asSeller('post', 'subadmin.shop.save', ['title' => 'রঙিন বইঘর', 'about' => 'ভালো বই', 'show_phone' => 1, 'books' => [$this->book->id]])->assertSessionHasNoErrors();
        $code = SellerMoney::code($this->seller);
        auth()->logout();
        $this->get(route('seller.shop', $code))->assertOk()->assertSee('রঙিন বইঘর')->assertSee('পথের পাঁচালী')->assertSee($this->seller->phone)->assertCookie('seller_ref');
        $this->get(route('seller.link', ['code' => $code, 'book' => $this->book->id]))->assertRedirect();
        $this->asSeller('get', 'subadmin.shop.poster', [], ['book' => $this->book->id])->assertOk()->assertSee('<svg', false);

        $this->asSeller('post', 'subadmin.shop.coupon', ['code' => 'rongin5', 'percent' => 5, 'usage_limit' => 10, 'ends_on' => '2026-04-30'])->assertSessionHasNoErrors();
        $this->assertFalse((bool) Coupon::first()->is_active);
        $this->answer($this->ask());
        $this->assertTrue((bool) Coupon::first()->is_active);

        $order = ['customer_name' => 'সালমা', 'customer_phone' => '01812345678', 'customer_address' => 'সিলেট', 'district' => 'outside', 'items' => [['book_id' => $this->book->id, 'qty' => 2]]];
        $this->asSeller('post', 'subadmin.shop.order', $order)->assertSessionHas('success');
        $made = Order::firstOrFail();
        $this->assertSame([$this->seller->id, 'pending'], [(int) $made->seller_id, $made->status]);
        $this->asSeller('get', 'subadmin.shop', [], ['status' => 'pending'])->assertSee('সালমা');
        SellerRules::set($this->seller->id, ['off' => ['online']]);
        $this->asSeller('post', 'subadmin.shop.order', $order)->assertForbidden();
        $this->get(route('seller.shop', $code))->assertNotFound();
    }

    /* ---------------- goals, field, office ---------------- */

    public function test_goals_contest_and_honours(): void
    {
        foreach (['day' => 500, 'week' => 3000] as $kind => $target) {
            $this->asSeller('post', 'subadmin.goals.store', ['kind' => $kind, 'target' => $target])->assertSessionHasNoErrors();
        }
        $this->asSeller('post', 'subadmin.goals.store', ['kind' => 'book', 'target' => 10, 'book_id' => $this->book->id, 'to_on' => '2026-03-31'])->assertSessionHasNoErrors();
        $this->assertSame(3, SellerGoal::count());
        $this->newBill();
        $this->actingAs($this->admin)->post(route('admin.seller-control.contest'), ['title' => 'মার্চের দৌড়', 'metric' => 'sales', 'from_on' => '2026-03-01', 'to_on' => '2026-03-31', 'prize' => 'বই'])->assertSessionHasNoErrors();
        $this->asSeller('get', 'subadmin.goals')->assertSee('মার্চের দৌড়')->assertSee($this->seller->name);
        Carbon::setTestNow('2026-04-02 06:00:00');
        $this->artisan('sellers:daily')->assertExitCode(0);
        $this->assertSame(0, SellerBadge::count(), 'bills made offline may still come');
        Carbon::setTestNow('2026-04-08 06:00:00');
        $this->artisan('sellers:daily')->assertExitCode(0);
        $this->artisan('sellers:daily');
        $this->assertGreaterThanOrEqual(2, SellerBadge::where('user_id', $this->seller->id)->count(), 'the best of the month and the winner of the race');
        $this->assertSame(SellerBadge::count(), SellerBadge::get()->unique(fn ($b) => $b->kind . $b->period . $b->title)->count(), 'once each');
    }

    public function test_field_work(): void
    {
        Storage::fake('local');
        $this->asSeller('post', 'subadmin.field.check-in', ['place' => '23.810300,90.412500'])->assertSessionHas('success');
        $this->asSeller('post', 'subadmin.field.check-in')->assertSessionHas('error');
        $this->assertSame('present', SellerAttendance::first()->status);
        $this->asSeller('post', 'subadmin.field.leave', ['from' => '2026-03-20', 'to' => '2026-03-21', 'message' => 'বিয়ে'])->assertSessionHasNoErrors();
        $this->answer($this->ask());
        $this->assertSame(2, SellerAttendance::where('status', 'leave')->count());
        $this->asSeller('get', 'subadmin.field')->assertOk();

        foreach (['ক স্কুল', 'খ কলেজ'] as $place) {
            $this->asSeller('post', 'subadmin.field.visit', ['place' => $place, 'visit_on' => '2026-03-18'])->assertSessionHasNoErrors();
        }
        $second = SellerVisit::where('place', 'খ কলেজ')->first();
        $this->asSeller('post', 'subadmin.field.visit-update', ['action' => 'up'], ['visit' => $second->id]);
        $this->assertSame(1, (int) $second->fresh()->sort);
        $this->asSeller('post', 'subadmin.field.visit-update', ['action' => 'done', 'photo' => UploadedFile::fake()->image('v.jpg', 300, 200), 'location' => '23.810300,90.412500'], ['visit' => $second->id])->assertSessionHasNoErrors();
        $this->asSeller('get', 'subadmin.field.photo', [], ['visit' => $second->id])->assertOk();
        $this->actingAs($this->other)->get(route('subadmin.field.photo', $second))->assertNotFound();

        $this->actingAs($this->admin)->post(route('subadmin.field.task'), ['seller_id' => $this->seller->id, 'title' => 'লাইব্রেরিতে যান'])->assertSessionHasNoErrors();
        $task = SellerTask::firstOrFail();
        $this->asSeller('post', 'subadmin.field.task-update', ['action' => 'delete'], ['task' => $task->id]);
        $this->asSeller('post', 'subadmin.field.task-update', ['action' => 'done'], ['task' => $task->id]);
        $this->assertNotNull($task->fresh()->done_at);

        $this->asSeller('post', 'subadmin.field.fair', ['name' => 'বইমেলা', 'from_on' => '2026-03-18', 'to_on' => '2026-03-20', 'rent' => 100])->assertSessionHasNoErrors();
        $fair = SellerFair::firstOrFail();
        $this->newBill(['fair_id' => $fair->id]);
        $this->asSeller('post', 'subadmin.field.fair-expense', ['amount' => 50, 'source' => 'own', 'note' => 'ভ্যান'], ['fair' => $fair->id])->assertSessionHasNoErrors();
        $this->assertSame(150.0, \App\Http\Controllers\Seller\FieldController::fairSums($fair)['left']);
        SellerRules::set($this->seller->id, ['expense_limit' => 60]);
        $this->asSeller('post', 'subadmin.field.fair-expense', ['amount' => 50, 'source' => 'own', 'note' => 'চা'], ['fair' => $fair->id])->assertSessionHas('error');
    }

    public function test_office_chat_notice_papers_and_support(): void
    {
        $this->asSeller('post', 'subadmin.office.message', ['body' => 'বই কবে আসবে?'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get(route('admin.seller-control.index'))->assertSee('নতুন');
        $this->get(route('subadmin.office', ['seller_id' => $this->seller->id]))->assertSee('বই কবে আসবে?');
        $this->post(route('subadmin.office.message'), ['seller_id' => $this->seller->id, 'body' => 'কাল']);
        $this->assertNotNull(SellerMessage::first()->read_at);
        $this->asSeller('get', 'subadmin.office')->assertSee('কাল');
        $this->actingAs($this->other)->get(route('subadmin.office'))->assertDontSee('বই কবে আসবে?');

        $this->actingAs($this->admin)->post(route('admin.seller-control.broadcast'), ['message' => 'কাল ছুটি', 'link' => 'https://evil.test'])->assertSessionHasErrors('link');
        $this->post(route('admin.seller-control.broadcast'), ['message' => 'কাল ছুটি', 'link' => '/books'])->assertSessionHasNoErrors();
        $this->assertSame(2, SellerNotice::where('message', 'কাল ছুটি')->count());
        $this->post(route('admin.seller-control.guide'), ['title' => 'বিল করা', 'body' => 'এভাবে'])->assertSessionHasNoErrors();
        $this->asSeller('get', 'subadmin.office')->assertSee('বিল করা');
        $this->actingAs($this->admin)->delete(route('admin.seller-control.guide-delete', SellerGuide::first()));

        $this->asSeller('post', 'subadmin.office.document', ['name' => 'ট্রেড লাইসেন্স', 'expires_on' => '2026-04-01'])->assertSessionHasNoErrors();
        $this->artisan('sellers:daily');
        $this->assertNotNull(SellerDocument::first()->warned_at);
        $this->actingAs($this->admin)->get(route('admin.seller-control.index'))->assertSee('ট্রেড লাইসেন্স');
        $this->asSeller('getJson', 'subadmin.office.latest')->assertOk()->assertJsonStructure(['message', 'link']);
        // only the browsers' own push services: not an address of somebody's choosing
        $this->asSeller('postJson', 'subadmin.office.push', ['endpoint' => 'http://127.0.0.1/x'])->assertStatus(422);
    }

    public function test_an_assistant_does_only_what_was_given_and_only_after_approval(): void
    {
        $this->asSeller('post', 'subadmin.office.assistant', ['name' => 'সহায়ক', 'phone' => '01911111111', 'password' => 'Helper#2026x', 'abilities' => ['bill']])->assertSessionHasNoErrors();
        $help = SellerAssistant::firstOrFail();
        $person = $help->user;
        $this->actingAs($person)->get(route('subadmin.quick'))->assertForbidden();
        $this->actingAs($this->admin)->post(route('admin.seller-control.assistant', $help), ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($person)->get(route('my-account'))->assertSee(route('subadmin.quick'));
        $this->actingAs($person)->get(route('subadmin.quick'))->assertOk();
        $this->actingAs($person)->get(route('subadmin.bills.create'))->assertOk();
        $this->sell([], $person)->assertSessionHasNoErrors();
        $bill = Bill::firstOrFail();
        $this->assertSame($this->seller->id, (int) $bill->seller_id);
        $this->actingAs($person)->get(route('subadmin.bills.show', $bill))->assertOk()->assertDontSee('বই ফেরত এসেছে')->assertDontSee(route('subadmin.bills.edit', $bill));
        foreach (['subadmin.money', 'subadmin.office', 'subadmin.customers', 'subadmin.reports', 'subadmin.bills.edit', 'admin.seller-control.index'] as $closed) {
            $this->assertNotSame(200, $this->actingAs($person)->get(route($closed, $bill))->status(), $closed);
        }
        $this->actingAs($person)->delete(route('subadmin.bills.destroy', $bill))->assertForbidden();
        $this->asSeller('post', 'subadmin.office.assistant-update', ['action' => 'toggle'], ['assistant' => $help->id]);
        $this->actingAs($person)->get(route('subadmin.quick'))->assertForbidden();
    }

    public function test_a_device_turned_out_is_signed_out(): void
    {
        $this->asSeller('get', 'subadmin.office')->assertOk();
        $device = SellerDevice::firstOrFail();
        $this->actingAs($this->other)->post(route('subadmin.office.device-end', $device))->assertNotFound();
        $this->withSession(['seller_device' => $device->id])->asSeller('post', 'subadmin.office.device-end', [], ['device' => $device->id])->assertSessionHasNoErrors();
        $this->withSession(['seller_device' => $device->id])->actingAs($this->seller->fresh())->get(route('subadmin.office'))->assertRedirect(route('login'));
    }

    /* ---------------- the administrator ---------------- */

    public function test_limits_permissions_badge_and_clearance(): void
    {
        $this->actingAs($this->admin)->post(route('admin.seller-control.common'), ['credit_limit' => 1000, 'late_after' => '10:30', 'sms_on' => 1])->assertSessionHasNoErrors();
        $this->assertTrue((bool) SellerRules::get($this->other->id, 'sms_on'));
        $all = array_keys(SellerRules::ABILITIES);
        $this->post(route('admin.seller-control.save', $this->seller), ['max_discount' => 5, 'may' => array_diff($all, ['papers', 'delete'])])->assertSessionHasNoErrors();
        $this->assertSame(5.0, SellerMoney::maxDiscount($this->seller->id));
        $this->sell(['type' => 'quotation', 'payment_status' => 'unpaid'])->assertForbidden();
        $bill = $this->newBill();
        $this->actingAs($this->seller)->delete(route('subadmin.bills.destroy', $bill));
        $this->assertNotNull(Bill::find($bill->id));

        $this->actingAs($this->admin)->post(route('admin.seller-control.badge', $this->seller), ['title' => 'বছরের সেরা'])->assertSessionHasNoErrors();
        $this->asSeller('get', 'subadmin.goals')->assertSee('বছরের সেরা');

        $this->actingAs($this->admin)->post(route('admin.seller-control.clear', $this->seller), ['left_on' => '2026-03-18', 'close' => 1])->assertSessionHasErrors('left_on');   // the cash is still in hand
        $this->post(route('admin.seller-ledger.entry', $this->seller), ['kind' => 'handover', 'amount' => 300, 'entry_date' => '2026-03-18', 'method' => 'cash', 'source' => 'sales'])->assertSessionHasNoErrors();
        $this->post(route('admin.seller-control.clear', $this->seller), ['left_on' => '2026-03-18', 'close' => 1])->assertSessionHasNoErrors();
        $this->get(route('admin.seller-control.clearance', SellerClearance::firstOrFail()))->assertOk()->assertSee('ছাড়পত্র');
        $this->assertFalse((bool) $this->seller->fresh()->is_active);
        $this->assertNotSame(200, $this->actingAs($this->seller->fresh())->get(route('subadmin.dashboard'))->status());
    }

    public function test_the_report_goes_out_by_mail_once(): void
    {
        $this->asSeller('post', 'subadmin.reports.mail', ['mail_report' => 'weekly'])->assertSessionHasNoErrors();
        $this->newBill();
        Carbon::setTestNow('2026-03-21 06:00:00');   // Saturday
        $this->artisan('sellers:daily');
        $this->artisan('sellers:daily');
        $mails = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $mails);
        $this->assertStringContainsString('পথের পাঁচালী', $mails[0]->getOriginalMessage()->getHtmlBody());
    }
}
