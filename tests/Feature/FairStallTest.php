<?php

namespace Tests\Feature;

use App\Models\AdminNotice;
use App\Models\PosDevice;
use App\Models\PosPosting;
use App\Models\PosRegister;
use App\Models\PosSale;
use App\Models\SellerCollection;
use App\Models\User;
use App\Support\FairStall;
use App\Support\PosCounter;
use App\Support\PreOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Book\Models\Book;
use Modules\Inventory\Models\Inventory;
use Modules\Inventory\Models\Location;
use Tests\TestCase;

/** The book fair: each stall its own register, shelf and sellers, and every copy and taka counted once. */
class FairStallTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $a;
    private User $b;
    private Book $book;
    private Book $rare;
    private int $pub = 0;
    private Location $one;
    private Location $two;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-03 11:00:00');
        $this->admin = $this->user('admin', 'প্রধান');
        $this->a = $this->user('seller', 'রুমানা');
        $this->b = $this->user('seller', 'শফিক');
        $this->pub = (int) DB::table('publishers')->insertGetId(['name' => 'অন্যধারা', 'slug' => 'onnodhara', 'created_at' => now(), 'updated_at' => now()]);
        $this->pub === 2 && $this->pub = (int) DB::table('publishers')->insertGetId(['name' => 'অনুপম', 'slug' => 'onupom', 'created_at' => now(), 'updated_at' => now()]);
        $this->book = $this->book('মেঘের বাড়ি', 300, 40);
        $this->rare = $this->book('দুর্লভ বই', 500, 5);
        foreach ($this->actingAs($this->admin) ? ['one' => 'স্টল ২৪১', 'two' => 'স্টল ২৪২'] : [] as $key => $name) {
            $this->post(route('admin.pos.stalls.store'), ['name' => $name, 'address' => 'সোহরাওয়ার্দী উদ্যান', 'open_from' => '2027-02-01', 'open_to' => '2027-02-28'])->assertSessionHasNoErrors();
            $this->{$key} = Location::where('name', $name)->sole();
        }
        $this->send($this->one, [$this->book->id => 10]);
        $this->send($this->two, [$this->book->id => 6]);
        $this->postTo($this->one, $this->a);
        $this->postTo($this->two, $this->b);
    }

    private function user(string $role, string $name, array $x = []): User
    {
        static $n = 0;
        $n++;

        return User::create($x + ['name' => $name, 'email' => "fs{$n}@example.test", 'phone' => '0176000' . (1000 + $n), 'password' => Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => $role, 'reg_type' => $role,
            'reg_status' => 'approved', 'approved_at' => now(), 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function book(string $title, float $price, int $stock, bool $own = false): Book
    {
        static $n = 0;
        $n++;

        return Book::create(['title' => $title, 'slug' => "fair-{$n}", 'price' => $price, 'is_active' => true, 'stock_quantity' => $stock, 'format' => 'printed', 'author_name' => 'লেখক', 'publisher_id' => $own ? null : $this->pub, 'isbn' => '97898400000' . (10 + $n)]);
    }

    private function send(Location $to, array $qty, string $way = 'send')
    {
        $was = $set = [];
        foreach (array_filter($qty) as $id => $n) {
            $was[$id] = (int) Inventory::where('location_id', $to->id)->where('book_id', $id)->value('quantity');
            $set[$id] = max(0, $was[$id] + ($way === 'send' ? $n : -$n));
        }

        return $this->actingAs($this->admin)->post(route('admin.pos.stalls.books', $to->id), ['set' => $set, 'was' => $was]);
    }

    private function postTo(Location $to, User $who, string $from = '2027-02-01', string $until = '2027-02-20')
    {
        return $this->actingAs($this->admin)->post(route('admin.pos.stalls.postings', $to->id), ['user_ids' => [$who->id], 'from_on' => $from, 'to_on' => $until]);
    }

    private function at(Location $l, ?Book $b = null): int
    {
        return (int) Inventory::where('location_id', $l->id)->where('book_id', ($b ?? $this->book)->id)->value('quantity');
    }

    private function open(User $who, float $cash = 0, array $x = [])
    {
        return $this->actingAs($who->fresh())->postJson(route('admin.pos.register.open'), $x + ['opening_cash' => $cash]);
    }

    private function sell(User $who, array $x = [], int $qty = 1)
    {
        return $this->actingAs($who->fresh())->postJson(route('admin.pos.checkout'), $x + ['items' => [['id' => $this->book->id, 'qty' => $qty]], 'payment_method' => 'cash']);
    }

    public function test_every_stall_has_its_own_register_shelf_and_seller(): void
    {
        $this->assertSame([10, 6, 40], [$this->at($this->one), $this->at($this->two), $this->book->fresh()->stock_quantity]);
        $this->assertSame(40, (int) Inventory::where('book_id', $this->book->id)->sum('quantity'), 'the places add up to the one count');

        // whatever is sent, the register is that of the seller's own stall
        $this->open($this->a, 100, ['name' => 'অন্য', 'location_id' => $this->two->id])->assertOk()->assertJsonPath('register.stall', 'স্টল ২৪১')->assertJsonPath('register.by', 'রুমানা');
        $this->open($this->a)->assertStatus(422);
        $this->sell($this->b)->assertStatus(422);
        $this->open($this->b)->assertOk();
        $this->sell($this->a, [], 2)->assertOk()->assertJsonPath('stock.' . $this->book->id, 8)->assertJsonPath('today.drawer', 700);
        $this->sell($this->b)->assertOk()->assertJsonPath('stock.' . $this->book->id, 5)->assertJsonPath('today.drawer', 300)->assertJsonPath('today.bills', 1);

        // closing one leaves the other working
        $this->actingAs($this->b)->postJson(route('admin.pos.register.close'), ['closing_cash' => 300])->assertOk()->assertJsonPath('register', null);
        $this->sell($this->b)->assertStatus(422);
        $this->sell($this->a)->assertOk();
        $this->assertSame([7, 5, 36], [$this->at($this->one), $this->at($this->two), $this->book->fresh()->stock_quantity]);
        $this->assertSame(36, (int) Inventory::where('book_id', $this->book->id)->sum('quantity'));

        $this->assertSame(2, AdminNotice::where('type', 'register')->where('message', 'like', '%রেজিস্টার খুলেছেন%')->count());
        $this->actingAs($this->admin)->get(route('admin.pos.index'))->assertOk()->assertSee('data-pos-news', false)->assertSee('রুমানা “স্টল ২৪১” রেজিস্টার খুলেছেন', false);
    }

    public function test_the_office_moves_between_open_registers(): void
    {
        $this->open($this->a)->assertOk();
        $this->open($this->admin, 50, ['name' => 'দোকান'])->assertOk()->assertJsonPath('register.name', 'দোকান')->assertJsonCount(2, 'register.others');
        $this->sell($this->admin)->assertOk();
        $this->assertSame(10, $this->at($this->one));
        $stall = PosRegister::where('location_id', $this->one->id)->sole();
        $this->postJson(route('admin.pos.register.use'), ['register_id' => $stall->id])->assertOk()->assertJsonPath('register.id', $stall->id);
        $this->sell($this->admin)->assertOk();
        $this->assertSame(9, $this->at($this->one));
        $this->actingAs($this->a)->postJson(route('admin.pos.register.use'), ['register_id' => 1])->assertForbidden();
    }

    public function test_a_seller_without_a_stall_cannot_sell_and_the_administrator_is_told(): void
    {
        $c = $this->user('seller', 'নতুন সেলার');
        $this->actingAs($c)->get(route('admin.pos.index'))->assertOk()->assertSee('কোনো স্টলে বসানো নেই')->assertDontSee('id="posApp"', false);
        $this->get(route('admin.pos.index'));
        $this->assertSame(1, AdminNotice::where('type', 'posting')->count());
        $this->open($c)->assertForbidden();
        $this->sell($c)->assertForbidden();
        $this->getJson(route('admin.pos.offline-catalog'))->assertForbidden();

        $this->postTo($this->one, $c, '2027-02-10', '2027-02-12');
        $this->actingAs($c->fresh())->get(route('admin.pos.index'))->assertSee('পরের দায়িত্ব');
        $this->travelTo('2027-02-10 10:00:00');
        $this->get(route('admin.pos.index'))->assertOk()->assertSee('id="posApp"', false);
        $this->travelTo('2027-02-13 10:00:00');
        $this->get(route('admin.pos.index'))->assertDontSee('id="posApp"', false);
    }

    public function test_a_later_posting_can_start_today_and_applicants_are_named(): void
    {
        $c = $this->user('seller', 'পরে শুরু');
        $wait = User::create(['name' => 'অপেক্ষার আবেদনকারী', 'email' => 'wait@example.test', 'phone' => '01730007777', 'password' => 'Zx9#Tq!mW4$vLr7', 'role' => 'customer', 'reg_type' => 'seller', 'reg_status' => 'pending', 'is_active' => true]);
        $this->postTo($this->one, $c, '2027-02-10', '2027-02-12');
        $row = PosPosting::where('user_id', $c->id)->firstOrFail();
        $start = route('admin.pos.stalls.postings.start', $row->id);
        $page = route('admin.pos.stalls.show', $this->one->id);

        $this->actingAs($this->admin)->get($page)->assertOk()->assertSee($start, false)->assertSee('অপেক্ষার আবেদনকারী');
        $this->get(route('admin.pos.stalls.index'))->assertOk()->assertSee('অপেক্ষার আবেদনকারী');
        $this->postTo($this->one, $wait)->assertSessionHas('error');      // named, never posted
        $this->assertSame(0, PosPosting::where('user_id', $wait->id)->count());

        $this->actingAs($c->fresh())->post($start)->assertForbidden();
        $c->update(['is_active' => false]);
        $this->actingAs($this->admin)->post($start)->assertSessionHas('error');
        $c->update(['is_active' => true]);
        $this->post($start)->assertSessionHas('success');
        $this->assertTrue($row->fresh()->from_on->isToday());
        $this->post($start)->assertSessionHas('error');
        $this->actingAs($c->fresh())->get(route('admin.pos.index'))->assertOk()->assertSee('id="posApp"', false);

        // two stalls on one day stay impossible
        $this->postTo($this->two, $c, '2027-02-20', '2027-02-25');
        $this->postTo($this->one, $c, '2027-02-26', '2027-02-27');
        $last = PosPosting::where('user_id', $c->id)->orderByDesc('from_on')->first();
        $this->actingAs($this->admin)->post(route('admin.pos.stalls.postings.start', $last->id))->assertSessionHas('error');
        $this->assertSame('2027-02-26', $last->fresh()->from_on->toDateString());
    }

    public function test_postings_cannot_overlap_and_only_the_administrator_makes_them(): void
    {
        $this->postTo($this->two, $this->a, '2027-02-20', '2027-02-25')->assertSessionHas('error');
        $this->assertSame(2, PosPosting::count());
        $this->postTo($this->two, $this->a, '2027-02-21', '2027-02-25')->assertSessionHas('success');
        $this->postTo($this->two, $this->a, '2027-02-27', '2027-02-26')->assertSessionHasErrors('to_on');
        $this->postTo($this->two, $this->user('customer', 'ক্রেতা'))->assertSessionHas('error');
        $this->actingAs($this->a)->get(route('admin.pos.stalls.index'))->assertForbidden();
        $this->post(route('admin.pos.stalls.postings', $this->two->id), ['user_ids' => [$this->a->id], 'from_on' => '2027-02-26', 'to_on' => '2027-02-26'])->assertForbidden();
        // taken off: the days already stood stay on record
        $first = PosPosting::where('user_id', $this->a->id)->orderBy('from_on')->first();
        $this->actingAs($this->admin)->delete(route('admin.pos.stalls.postings.destroy', $first->id))->assertSessionHas('success');
        $this->assertSame('2027-02-02', $first->fresh()->to_on->toDateString());
        $this->actingAs($this->a)->get(route('admin.pos.index'))->assertSee('কোনো স্টলে বসানো নেই');
    }

    public function test_a_posting_opens_the_counter_when_the_role_does_not(): void
    {
        $key = DB::table('admin_permissions')->where('key', 'pos.operate')->value('id');
        DB::table('role_has_permissions')->where('role', 'seller')->where('permission_id', $key)->delete();
        $c = $this->user('seller', 'পরে আসা');
        $this->assertFalse($c->hasPermission('pos.operate'));
        $this->postTo($this->one, $c);
        $this->assertTrue($c->fresh()->hasPermission('pos.operate'));
        $this->actingAs($c->fresh())->get(route('admin.pos.index'))->assertOk()->assertSee('id="posApp"', false);
    }

    public function test_a_register_left_open_closes_itself_and_is_counted_later(): void
    {
        $this->open($this->a, 100)->assertOk();
        $this->travelTo('2027-02-03 23:30:00');
        $this->sell($this->a)->assertOk();
        $this->travelTo('2027-02-04 00:20:00');
        $this->sell($this->a)->assertOk();   // still selling past midnight
        $this->travelTo('2027-02-04 09:00:00');
        $this->app->instance('request', \Illuminate\Http\Request::create('/'));
        $this->assertSame(1, FairStall::closeStale());
        $r = PosRegister::first();
        $this->assertSame(['closed', true, null], [$r->status, $r->auto_closed, $r->closing_cash]);
        $this->assertSame(1, AdminNotice::where('message', 'like', '%নিজে বন্ধ হয়েছে%')->count());
        $this->open($this->a)->assertOk();
        $this->actingAs($this->admin)->get(route('admin.pos.stalls.show', $this->one->id))->assertOk()->assertSee('গুনে পেলাম');
        $this->post(route('admin.pos.stalls.count', $r->id), ['closing_cash' => 690])->assertSessionHas('success');
        $this->post(route('admin.pos.stalls.count', $r->id), ['closing_cash' => 0])->assertSessionHas('error');
        $this->get(route('admin.pos.stall-report', ['stall' => 'স্টল ২৪১']))->assertOk()->assertSee('নিজে বন্ধ')->assertSee('−৳১০');
    }

    public function test_the_same_bill_is_written_once_even_when_the_answer_is_lost(): void
    {
        $this->open($this->a)->assertOk();
        $bill = ['client_uid' => 'babc12345678', 'user_id' => $this->a->id];
        $no = $this->sell($this->a, $bill)->assertOk()->json('sale.receipt_no');
        $this->sell($this->a, $bill)->assertOk()->assertJsonPath('again', true)->assertJsonPath('sale.receipt_no', $no);
        // the page gave up waiting and kept it as an offline bill: still the same bill
        $off = ['receipt_no' => 'POS-OFF-Q1', 'client_uid' => 'babc12345678', 'user_id' => $this->a->id, 'items' => [['id' => $this->book->id, 'qty' => 1, 'price' => 300]], 'total' => 300, 'payment_method' => 'cash', 'timestamp' => now()->toIso8601String()];
        $this->postJson(route('admin.pos.offline-sync'), ['sales' => [$off]])->assertOk()->assertJsonPath('done', ['POS-OFF-Q1'])->assertJsonPath('synced_count', 0);
        $this->assertSame([1, 9, 300.0], [PosSale::count(), $this->at($this->one), (float) PosRegister::first()->current_cash]);
        $this->assertEquals(300, SellerCollection::where('kind', 'pos')->sum('amount'));
    }

    public function test_offline_bills_belong_to_who_made_them(): void
    {
        $this->postTo($this->one, $c = $this->user('seller', 'তৃতীয়'));
        $this->open($this->a)->assertOk();
        $r = PosRegister::first();
        $bill = fn (string $no, User $u, array $x = []) => $x + ['receipt_no' => $no, 'client_uid' => 'uid-' . $no . '-00000', 'user_id' => $u->id, 'register_id' => $r->id, 'items' => [['id' => $this->book->id, 'qty' => 1, 'price' => 300]], 'total' => 300, 'payment_method' => 'cash', 'timestamp' => now()->subHour()->toIso8601String()];
        $this->actingAs($c)->postJson(route('admin.pos.offline-sync'), ['sales' => [$bill('X1', $this->a), $bill('X2', $c)]])->assertOk()->assertJsonPath('done', ['X2']);
        $this->assertSame($c->id, (int) PosSale::sole()->seller_id);
        // arrives after the register was closed: into that register, so its drawer adds up
        $this->actingAs($this->a)->postJson(route('admin.pos.register.close'), ['closing_cash' => 600, 'unsent' => 1, 'unsent_amount' => 300])->assertOk()->assertJsonPath('difference', 300);
        $this->assertSame(1, AdminNotice::where('message', 'like', '%যন্ত্রে জমা রেখে%')->count());
        $this->postJson(route('admin.pos.offline-sync'), ['sales' => [$bill('X1', $this->a)]])->assertOk()->assertJsonPath('done', ['X1']);
        $this->assertEquals([600, 600], [$r->fresh()->current_cash, $r->fresh()->closing_cash]);
        $this->assertSame($this->a->id, (int) PosSale::where('receipt_no', 'X1')->value('seller_id'));
        // a page kept open by somebody else
        $this->open($this->a);
        $this->sell($this->a, ['user_id' => $c->id])->assertStatus(409);
    }

    public function test_a_bill_of_long_ago_is_not_taken(): void
    {
        $this->open($this->a)->assertOk();
        $old = ['receipt_no' => 'OLD-1', 'items' => [['id' => $this->book->id, 'title' => 'মেঘের বাড়ি', 'qty' => 2, 'price' => 300]], 'total' => 600, 'payment_method' => 'cash', 'timestamp' => now()->subDays(80)->toIso8601String()];
        $this->postJson(route('admin.pos.offline-sync'), ['sales' => [$old]])->assertOk()->assertJsonPath('refused.0.receipt', 'OLD-1')->assertJsonPath('done', []);
        $this->assertSame([0, 10], [PosSale::count(), $this->at($this->one)]);
        $this->assertStringContainsString('মেঘের বাড়ি × ২', AdminNotice::where('message', 'like', '%OLD-1%')->sole()->message);
    }

    public function test_the_office_hears_of_bills_waiting_on_a_device(): void
    {
        $this->open($this->a)->assertOk();
        $beat = fn (int $n) => $this->actingAs($this->a)->postJson(route('admin.pos.beat'), ['device' => 'dev1', 'queues' => $n ? [['user_id' => $this->a->id, 'count' => $n, 'amount' => 900, 'oldest' => now()->subMinutes(30)->toIso8601String()]] : []])->assertOk()->assertJsonStructure(['token', 'today', 'rows']);
        $beat(3);
        $beat(3);
        $this->assertSame([3, 1], [PosDevice::sole()->unsent, AdminNotice::where('type', 'unsent')->count()]);
        $this->actingAs($this->admin)->get(route('admin.pos.stalls.index'))->assertOk()->assertSee('যন্ত্রে জমা বিল')->assertSee('৩টি');
        $this->postTo($this->one, $c = $this->user('seller', 'চতুর্থ'));
        $this->actingAs($c)->getJson(route('admin.pos.shift-report'))->assertOk()->assertJsonPath('unsent.0.count', 3);
        $beat(0);
        $this->assertSame(0, PosDevice::where('user_id', $this->a->id)->value('unsent'));
    }

    public function test_a_seller_sells_what_lies_on_the_stall_and_takes_pre_orders_for_the_rest(): void
    {
        $this->open($this->a)->assertOk();
        $this->sell($this->a, [], 11)->assertStatus(422);
        $bare = $this->book('দাম ছাড়া বই', 0, 3);
        $this->sell($this->a, ['items' => [['id' => $bare->id, 'qty' => 1, 'preorder' => true]], 'customer_name' => 'হাসান', 'customer_phone' => '01711223344'])->assertStatus(422);
        $this->sell($this->a, ['items' => [['id' => $this->rare->id, 'qty' => 1]]])->assertStatus(422);
        $items = [['id' => $this->rare->id, 'qty' => 2, 'preorder' => true], ['id' => $this->book->id, 'qty' => 1]];
        $this->sell($this->a, ['items' => $items])->assertStatus(422);
        $id = $this->sell($this->a, ['items' => $items, 'customer_name' => 'হাসান', 'customer_phone' => '০১৭১১২২৩৩৪৪', 'expected_on' => '2027-02-15'])->assertOk()->json('sale.id');
        $this->assertSame([5, 9, 0], [$this->rare->fresh()->stock_quantity, $this->at($this->one), $this->at($this->one, $this->rare)]);

        $row = PreOrders::rows()->sole();
        $this->assertSame(['pos-' . $id, 'waiting', 'হাসান', 2.0, 0.0], [$row->key, $row->state, $row->name, (float) $row->copies, $row->due]);
        $this->actingAs($this->admin)->get(route('admin.accounting.pre-orders.index'))->assertOk()->assertSee('হাসান')->assertSee('কাউন্টার');
        $this->get(route('admin.accounting.paper', ['source' => 'pos', 'id' => $id]))->assertRedirect(route('admin.pos.receipt', $id));

        // it can only be handed over once it lies on the stall
        $this->actingAs($this->a)->postJson(route('admin.pos.deliver', $id))->assertStatus(422);
        $this->send($this->one, [$this->rare->id => 3]);
        $this->actingAs($this->a)->postJson(route('admin.pos.deliver', $id))->assertOk();
        $this->postJson(route('admin.pos.deliver', $id))->assertStatus(422);
        $this->assertSame([3, 1], [$this->rare->fresh()->stock_quantity, $this->at($this->one, $this->rare)]);
        $this->assertSame('delivered', PreOrders::rows()->sole()->state);
        $this->actingAs($this->admin)->post(route('admin.accounting.pre-orders.deliver', 'pos-' . $id), ['undo' => 1])->assertSessionHas('success');
        $this->assertSame([5, 3], [$this->rare->fresh()->stock_quantity, $this->at($this->one, $this->rare)]);
        $this->postJson(route('admin.pos.void', $id))->assertOk();
        $this->assertSame([5, 40, 10], [$this->rare->fresh()->stock_quantity, $this->book->fresh()->stock_quantity, $this->at($this->one)]);
    }

    public function test_a_title_written_by_hand_leaves_the_stock(): void
    {
        $this->open($this->a)->assertOk();
        // typed with another spelling of ড়, and by ISBN
        $this->sell($this->a, ['items' => [['title' => " মেঘের  বা\u{09A1}\u{09BC}ি", 'price' => 300, 'qty' => 2], ['title' => $this->book->isbn, 'price' => 300, 'qty' => 1], ['title' => 'বুকমার্ক', 'price' => 20, 'qty' => 1]]])->assertOk()->assertJsonPath('sale.total', 920);
        $this->assertSame([7, 37], [$this->at($this->one), $this->book->fresh()->stock_quantity]);
        $this->assertSame([$this->book->id, $this->book->id, null], array_column(PosSale::first()->items_json, 'id'));
        $this->sell($this->a, ['items' => [['title' => 'মেঘের বাড়ি', 'price' => 1, 'qty' => 1]]])->assertStatus(422);   // no way round the discount limit
    }

    public function test_books_are_exchanged_and_counted_right(): void
    {
        $this->send($this->one, [$this->rare->id => 2]);
        $this->open($this->a)->assertOk();
        $first = $this->sell($this->a, ['discount_percent' => 10], 2)->assertOk()->json('sale.id');   // 600 less 10%
        $this->getJson(route('admin.pos.exchange', $first))->assertOk()->assertJsonPath('lines.0.each', 270)->assertJsonPath('lines.0.left', 2);
        $swap = fn (array $items, int $back = 1) => ['items' => $items, 'exchange' => ['sale_id' => $first, 'returns' => [['i' => 0, 'qty' => $back]]]];
        $this->sell($this->a, $swap([['title' => 'বুকমার্ক', 'price' => 20, 'qty' => 1]]))->assertStatus(422);   // giving money back is the office's
        $this->sell($this->a, $swap([['id' => $this->rare->id, 'qty' => 1]], 3))->assertStatus(422);
        $this->assertSame([8, 2], [$this->at($this->one), $this->at($this->one, $this->rare)]);

        $id = $this->sell($this->a, $swap([['id' => $this->rare->id, 'qty' => 1]]))->assertOk()->assertJsonPath('sale.total', 230)->assertJsonPath('today.drawer', 770)->json('sale.id');
        $this->assertSame([9, 1, 39, 4], [$this->at($this->one), $this->at($this->one, $this->rare), $this->book->fresh()->stock_quantity, $this->rare->fresh()->stock_quantity]);
        $this->assertEquals(770, SellerCollection::where('seller_id', $this->a->id)->where('kind', 'pos')->sum('amount'));
        $this->getJson(route('admin.pos.exchange', $first))->assertJsonPath('lines.0.left', 1);
        Book::whereKey($this->book->id)->update(['cost_price' => 100]);
        Book::whereKey($this->rare->id)->update(['cost_price' => 200]);
        $month = \App\Support\SellerLedger::months($this->a->id, ['2027-02'])['2027-02'];
        $this->assertEquals([770, 300], [$month['pos'], $month['cost']], 'one of each book is out');
        $this->get(route('admin.pos.receipt', $id))->assertOk()->assertSee('(ফেরত)', false);

        $this->actingAs($this->admin)->postJson(route('admin.pos.void', $first))->assertStatus(422);
        $this->postJson(route('admin.pos.void', $id))->assertOk();
        $this->postJson(route('admin.pos.void', $first))->assertOk();
        $this->assertSame([10, 2, 40, 5], [$this->at($this->one), $this->at($this->one, $this->rare), $this->book->fresh()->stock_quantity, $this->rare->fresh()->stock_quantity]);
        $this->assertEquals(0, PosRegister::first()->current_cash);

        // the office may give money back, never more than the drawer holds
        $sale = $this->sell($this->admin, [], 1)->json('sale.id');
        $refund = ['exchange' => ['sale_id' => $sale, 'returns' => [['i' => 0, 'qty' => 1]]], 'payment_method' => 'cash'];
        $this->postJson(route('admin.pos.checkout'), $refund)->assertOk()->assertJsonPath('sale.total', -300)->assertJsonPath('today.drawer', 0);
    }

    public function test_bills_have_no_limit_and_older_ones_are_found(): void
    {
        $this->open($this->a)->assertOk();
        $this->sell($this->a, ['notes' => 'উপহার মোড়ানো', 'customer_name' => 'নাফিসা', 'customer_phone' => '01812345678'])->assertOk();
        $row = PosSale::first()->getAttributes();
        for ($i = 1; $i <= 75; $i++) {
            DB::table('pos_sales')->insert(array_merge($row, ['id' => 1000 + $i, 'receipt_no' => "R-{$i}", 'client_uid' => null, 'customer_name' => 'Walk-in Customer', 'customer_phone' => null, 'notes' => null, 'items_json' => '[]']));
        }
        $get = fn (array $q) => $this->actingAs($this->a)->getJson(route('admin.pos.bills', $q))->assertOk();
        $get(['day' => '2027-02-03'])->assertJsonPath('rows_shown', 60)->assertJsonPath('rows_total', 76);
        $get(['day' => '2027-02-03', 'take' => 260])->assertJsonPath('rows_shown', 76);
        $this->travelTo('2027-02-06 11:00:00');
        $get(['day' => '2027-02-06'])->assertJsonPath('rows_total', 0);
        foreach (['নাফিসা', '01812345678', 'মেঘের', 'R-75'] as $q) {
            $this->assertGreaterThan(0, $get(['q' => $q])->json('rows_total'), $q);
        }
        $this->assertStringContainsString('নোট: উপহার মোড়ানো', $get(['q' => 'নাফিসা'])->json('rows'));
        $this->assertSame(0, $this->actingAs($this->b)->getJson(route('admin.pos.bills', ['q' => 'নাফিসা']))->json('rows_total'));
        $this->actingAs($this->a)->get(route('admin.pos.receipt', $row['id']))->assertOk()->assertSee('নোট: উপহার মোড়ানো')->assertDontSee('Antigravity')->assertSee('ক্যাশ');
        $this->get(route('admin.pos.receipt', 1001))->assertOk()->assertDontSee('Walk-in')->assertDontSee('গ্রাহক:');
    }

    public function test_a_seller_sees_their_own_stall_and_nobody_elses_data(): void
    {
        $this->user('customer', 'গোপন ক্রেতা', ['phone' => '01999888777']);
        $this->open($this->a)->assertOk();
        $this->open($this->b)->assertOk();
        $this->sell($this->a, ['customer_name' => 'করিম', 'customer_phone' => '01711000222'])->assertOk();
        $theirs = $this->sell($this->b, ['customer_name' => 'জামিল', 'customer_phone' => '01711000333'])->json('sale.id');

        $find = fn (string $q) => $this->actingAs($this->a)->getJson(route('admin.pos.customers.search', ['q' => $q]))->assertOk()->json();
        $this->assertSame([], $find('01999888777'));
        $this->assertSame([], $find('01711000333'));
        $this->assertSame('করিম', $find('01711000')[0]['name']);
        $this->get(route('admin.pos.my-stall'))->assertOk()->assertSee('স্টল ২৪১')->assertSee('মেঘের বাড়ি')->assertSee('রুমানা')->assertDontSee('শফিক')->assertDontSee('স্টল ২৪২');
        $csv = $this->get(route('admin.pos.my-stall', ['export' => 'bills']))->assertOk()->streamedContent();
        $this->assertStringContainsString('করিম', $csv);
        $this->assertStringNotContainsString('জামিল', $csv);
        $this->get(route('admin.pos.stall-report'))->assertForbidden();
        $this->getJson(route('admin.pos.exchange', $theirs))->assertNotFound();
        $this->postJson(route('admin.pos.void', $theirs), ['reason' => 'কারণ আছে'])->assertNotFound();

        // the office dashboard holds every sale of the site
        $this->get(route('admin.dashboard'))->assertRedirect(route('subadmin.dashboard'));
        $this->getJson(route('admin.dashboard.pending-data'))->assertForbidden();
        $this->get(route('subadmin.dashboard'))->assertOk();
        foreach (['admin.ecommerce-orders', 'admin.orders', 'admin.gateway-reports'] as $shut) {
            $this->get(route($shut))->assertForbidden();
            $this->assertStringNotContainsString('href="' . route($shut) . '"', $this->get(route('admin.pos.index'))->getContent());
        }
        $this->actingAs($this->admin);
        $this->assertStringContainsString('জামিল', $this->get(route('admin.pos.stall-report', ['export' => 'bills']))->assertOk()->streamedContent());
        $this->assertStringContainsString('মেঘের বাড়ি', $this->get(route('admin.pos.stall-report', ['export' => 'books']))->streamedContent());
        $this->get(route('admin.pos.stall-report'))->assertOk()->assertSee('রুমানা')->assertSee('শফিক');
    }

    public function test_a_big_discount_and_a_cancelled_bill_are_told(): void
    {
        $staff = $this->user('sub_admin', 'অফিস কর্মী');
        $key = DB::table('admin_permissions')->where('key', 'pos.operate')->value('id');
        DB::table('user_has_permissions')->insert(['user_id' => $staff->id, 'permission_id' => $key, 'is_granted' => true]);
        $this->open($staff, 0, ['name' => 'দোকান'])->assertOk();
        $this->sell($staff, ['discount_percent' => 30])->assertOk();
        $this->assertSame(0, AdminNotice::where('type', 'discount')->count());
        $id = $this->sell($staff, ['discount_percent' => 40])->assertOk()->json('sale.id');
        $this->sell($staff, ['items' => [['id' => $this->book->id, 'qty' => 1, 'price' => 100]]])->assertOk();
        $this->assertSame(2, AdminNotice::where('type', 'discount')->count());
        $this->postJson(route('admin.pos.void', $id), ['reason' => 'ভুল'])->assertOk();
        $this->assertSame(1, AdminNotice::where('type', 'void')->count());
        $n = AdminNotice::where('type', 'void')->sole();
        $this->get(route('admin.pos.stalls.notice', $n->id))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.pos.stalls.notice', $n->id))->assertRedirect();
        $this->assertNotNull($n->fresh()->read_at);
        $this->post(route('admin.pos.stalls.notices.read'));
        $this->assertSame(0, AdminNotice::unread()->count());
    }

    public function test_books_go_to_a_stall_and_come_back_without_changing_the_count(): void
    {
        $this->send($this->one, [$this->book->id => 25])->assertSessionHas('error');   // 24 are left in the warehouse
        $this->send($this->one, [$this->book->id => 24, $this->rare->id => null])->assertSessionHas('success');
        $this->send($this->one, [$this->book->id => 30], 'back')->assertSessionHas('success');
        $this->assertSame([4, 40, 40], [$this->at($this->one), $this->book->fresh()->stock_quantity, (int) Inventory::where('book_id', $this->book->id)->sum('quantity')]);
        $this->get(route('admin.pos.stalls.show', $this->one->id))->assertOk()->assertSee('দুর্লভ বই')->assertSee('রুমানা');
        $this->assertSame(999, PosCounter::MAX_QTY);
        $this->sell($this->admin, [], 1000)->assertStatus(422)->assertJsonPath('message', 'এক বই ১ থেকে ৯৯৯ কপি পর্যন্ত নেওয়া যায়।');
    }

    public function test_the_copies_written_for_the_fair_are_what_the_seller_sees(): void
    {
        $own = $this->book('আইডিয়ার বই', 200, 30, true);
        $write = fn ($set, $was) => $this->actingAs($this->admin)->post(route('admin.pos.stalls.books', $this->one->id), ['set' => [$own->id => $set], 'was' => [$own->id => $was]]);
        $counts = fn () => [$this->at($this->one, $own), (int) $own->fresh()->stock_quantity, (int) Inventory::where('book_id', $own->id)->sum('quantity')];
        $seen = fn () => collect($this->actingAs($this->a)->getJson(route('admin.pos.offline-catalog'))->json('books'))->firstWhere('id', $own->id)['stock'];

        // Idea's books are listed by themselves, the other publishers' below
        $this->actingAs($this->admin)->get(route('admin.pos.stalls.show', $this->one->id))->assertOk()->assertSeeInOrder(['আইডিয়া প্রকাশন', 'অনলাইন স্টক', 'বইমেলায় স্টক', 'আইডিয়ার বই', 'অন্য প্রকাশনী', 'মেঘের বাড়ি'])
            ->assertSee('name="set[' . $own->id . ']"', false);
        $this->open($this->a)->assertOk();
        $this->assertSame(0, $seen());

        $write('২০', 0)->assertSessionHas('success');
        $this->assertSame([20, 30, 30], $counts());
        $this->assertSame(20, $seen());
        $this->sell($this->a, ['items' => [['id' => $own->id, 'qty' => 3]]])->assertOk()->assertJsonPath('stock.' . $own->id, 17);
        // the page was open since before the sale: 25 instead of 20 is five more, the sold copies stay sold
        $write(25, 20)->assertSessionHas('success');
        $this->assertSame([22, 27, 27], $counts());
        $this->assertSame([$own->id => 3], FairStall::sold($this->one->id));
        $write(28, 22)->assertSessionHas('error');   // five are left online
        $write('abc', 22)->assertSessionHasErrors();
        $write(22, 22)->assertSessionHas('error');
        $this->assertSame([22, 27, 27], $counts());
        $write(2, 22)->assertSessionHas('success');
        $this->assertSame([2, 27, 27], $counts());
        $this->sell($this->a, ['items' => [['id' => $own->id, 'qty' => 3]]])->assertStatus(422);
        $this->actingAs($this->a)->post(route('admin.pos.stalls.books', $this->one->id), ['set' => [$own->id => 9], 'was' => [$own->id => 2]])->assertForbidden();
    }

    public function test_the_page_opens_without_internet_through_its_own_worker(): void
    {
        $js = file_get_contents(public_path('js/admin-pos.js'));
        $this->assertStringContainsString("register('/pos-sw.js', { scope: '/admin/pos'", $js);
        $this->assertFileExists(public_path('pos-sw.js'));
        $this->assertSame('/admin/pos', parse_url(route('admin.pos.index'), PHP_URL_PATH));
    }
}
