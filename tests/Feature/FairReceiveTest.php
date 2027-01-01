<?php

namespace Tests\Feature;

use App\Models\AdminNotice;
use App\Models\FairReceipt;
use App\Models\PublisherPurchase;
use App\Models\SellerNotice;
use App\Models\StallDelivery;
use App\Models\User;
use App\Support\FairReceipts;
use App\Support\FairStall;
use App\Support\SupplierLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Book\Models\Book;
use Modules\Inventory\Models\Inventory;
use Modules\Inventory\Models\Location;
use Tests\TestCase;

/** Books of other publishers taken at a fair stall, the totals of the stall, and the seller's count of what came. */
class FairReceiveTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;
    private Location $stall;
    private Book $own;
    private Book $theirs;
    private int $pub;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-03 11:00:00');
        DB::table('publishers')->insert([['id' => 2, 'name' => 'আইডিয়া প্রকাশন', 'slug' => 'idea', 'is_active' => 1], ['id' => 7, 'name' => 'অন্যধারা', 'slug' => 'onnodhara', 'is_active' => 1]]);
        $this->pub = 7;
        $this->admin = $this->user('admin', 'প্রধান');
        $this->seller = $this->user('seller', 'রুমানা');
        $this->own = Book::create(['title' => 'আইডিয়ার বই', 'slug' => 'own', 'price' => 200, 'is_active' => true, 'stock_quantity' => 30, 'format' => 'printed', 'publisher_id' => 2]);
        $this->theirs = Book::create(['title' => 'মেঘের বাড়ি', 'slug' => 'theirs', 'price' => 300, 'is_active' => true, 'stock_quantity' => 0, 'format' => 'printed', 'publisher_id' => 7, 'author_name' => 'লেখক']);
        $this->actingAs($this->admin)->post(route('admin.pos.stalls.store'), ['name' => 'স্টল ২৪১', 'open_from' => '2027-02-01', 'open_to' => '2027-02-28'])->assertSessionHasNoErrors();
        $this->stall = Location::where('name', 'স্টল ২৪১')->sole();
        $this->post(route('admin.pos.stalls.postings', $this->stall->id), ['user_ids' => [$this->seller->id], 'from_on' => '2027-02-01', 'to_on' => '2027-02-20']);
    }

    private function user(string $role, string $name): User
    {
        static $n = 0;
        $n++;

        return User::create(['name' => $name, 'email' => "fr{$n}@example.test", 'phone' => '0177000' . (1000 + $n), 'password' => Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => $role, 'reg_type' => $role,
            'reg_status' => 'approved', 'approved_at' => now(), 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function take(array $items, array $x = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.pos.stalls.receipts.store', $this->stall->id), $x + ['giver_name' => 'অন্যধারা', 'giver_phone' => '০১৭১১০০০০০০', 'commission' => '৪০', 'received_on' => '2027-02-03', 'submit_key' => uniqid('k', true), 'items' => $items]);
    }

    private function send(int $n, int $was = 0)
    {
        return $this->actingAs($this->admin)->post(route('admin.pos.stalls.books', $this->stall->id), ['set' => [$this->own->id => $n], 'was' => [$this->own->id => $was]]);
    }

    private function sell(Book $book, int $qty, array $x = [])
    {
        return $this->actingAs($this->seller->fresh())->postJson(route('admin.pos.checkout'), $x + ['items' => [['id' => $book->id, 'qty' => $qty]], 'payment_method' => 'cash']);
    }

    private function open(): void
    {
        $this->actingAs($this->seller->fresh())->postJson(route('admin.pos.register.open'), ['opening_cash' => 0])->assertOk();
    }

    /** [at the stall, in the shop, in all places] */
    private function counts(Book $book): array
    {
        return [(int) Inventory::where('location_id', $this->stall->id)->where('book_id', $book->id)->value('quantity'), (int) $book->fresh()->stock_quantity, (int) Inventory::where('book_id', $book->id)->sum('quantity')];
    }

    private function figures(FairReceipt $r): array
    {
        return array_intersect_key(FairReceipts::one($r)->sum, array_flip(['copies', 'sold', 'returned', 'left', 'unbilled']));
    }

    public function test_the_total_of_the_stall_grows_and_both_see_it(): void
    {
        $this->actingAs($this->admin)->get(route('admin.pos.stalls.show', $this->stall->id))->assertOk()->assertSee('স্টলে কোনো কপি নেই')->assertSee('পরিবেশক হিসেবে বই নিন');
        $this->send(20)->assertSessionHas('success');
        $this->take([['book_id' => $this->theirs->id, 'quantity' => '১০']])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->open();
        $this->sell($this->own, 3)->assertOk()->assertJsonPath('today.here', 27);
        $this->assertSame(['came' => 30, 'sold' => 3, 'here' => 27, 'titles' => 2], FairStall::copies($this->stall->fresh())['all']);
        foreach ([[$this->admin, route('admin.pos.stalls.show', $this->stall->id)], [$this->seller, route('admin.pos.my-stall')]] as [$who, $url]) {
            $this->actingAs($who->fresh())->get($url)->assertOk()->assertSeeInOrder(['মোট এসেছে', '৩০', 'বিক্রি', '৩', 'এখন আছে', '২৭'])->assertSee('আইডিয়া ১৭ · অন্য ১০');
        }
        $this->get(route('admin.pos.index'))->assertOk()->assertSee('স্টলে আছে');
        $this->assertStringContainsString('মোট ৩০ কপি', SellerNotice::where('user_id', $this->seller->id)->latest('id')->value('message'));
    }

    public function test_books_of_others_are_taken_sold_billed_and_given_back(): void
    {
        $this->actingAs($this->admin)->get(route('admin.pos.stalls.receipts', $this->stall->id))->assertOk()->assertSee('আমাদের কমিশন');
        $this->getJson(route('admin.pos.stalls.receipts.books', [$this->stall->id, 'q' => 'বই']))->assertOk()->assertJsonCount(0, 'books');   // Idea's own are sent from the list
        $this->getJson(route('admin.pos.stalls.receipts.books', [$this->stall->id, 'q' => 'মেঘ']))->assertOk()->assertJsonPath('books.0.id', $this->theirs->id);

        $this->take([['book_id' => $this->theirs->id, 'quantity' => 6], ['book_id' => $this->theirs->id, 'quantity' => 4], ['title' => 'নতুন ছড়া', 'author' => 'কবি', 'publisher' => 'ছড়াঘর', 'price' => '১৫০', 'quantity' => 5]])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $r = FairReceipt::sole();
        $new = Book::where('title', 'নতুন ছড়া')->sole();
        $this->assertSame([[10, 10, 10], [5, 5, 5]], [$this->counts($this->theirs), $this->counts($new)]);
        $this->assertSame(['ছড়াঘর', false, 90.0], [$new->publisher->name, $new->is_idea_prokashon, $r->items()->where('book_id', $new->id)->value('net')]);
        $this->assertSame(7, $r->publisher_id);

        $this->open();
        $bill = $this->sell($this->theirs, 4)->assertOk()->json();
        $this->assertSame(['copies' => 15, 'sold' => 4, 'returned' => 0, 'left' => 11, 'unbilled' => 4], $this->figures($r));
        $this->actingAs($this->admin)->get(route('admin.pos.stalls.receipts.show', $r))->assertOk()->assertSee('বিল বাকি: ৪ কপি');
        $this->post(route('admin.pos.stalls.receipts.bill', $r))->assertSessionHas('success');
        $this->post(route('admin.pos.stalls.receipts.bill', $r))->assertSessionHas('error');
        $due = PublisherPurchase::sole();
        $this->assertSame([720.0, 720.0, 7, 'books'], [(float) $due->grand_total, (float) $due->due_amount, $due->publisher_id, $due->purchase_category]);
        $this->assertSame([6, 6, 6], $this->counts($this->theirs));   // the bill moves no copies
        $this->get(route('admin.purchases.show', $due))->assertOk()->assertSee('স্টলের চালান');
        $this->get(route('admin.purchases.edit', $due))->assertRedirect(route('admin.purchases.show', $due));
        $this->assertNotNull(SupplierLedger::resolve('pub_7'));

        // back: never more than is left, never on figures that have changed
        $item = $r->items()->where('book_id', $this->theirs->id)->sole();
        $back = fn ($n, $seen) => $this->actingAs($this->admin)->post(route('admin.pos.stalls.receipts.return', $r), ['back' => [$item->id => $n], 'seen' => [$item->id => $seen]]);
        $back('৭', 6)->assertSessionHas('error');
        $back(5, 10)->assertSessionHas('error');
        $back(5, 6)->assertSessionHas('success');
        $this->assertSame([1, 1, 1], $this->counts($this->theirs));
        $this->delete(route('admin.pos.stalls.receipts.destroy', $r))->assertSessionHas('error');

        // deleting the supplier bill leaves the stock alone and the copies can be billed again
        $this->delete(route('admin.purchases.destroy', $due))->assertSessionHasNoErrors();
        $this->assertSame([1, 1, 1], $this->counts($this->theirs));
        $this->assertSame(4, $this->figures($r)['unbilled']);
        $this->get(route('admin.pos.stalls.settlement', $this->stall->id))->assertOk()->assertSee('অন্য প্রকাশনীর জমা বই');
    }

    public function test_the_first_given_are_the_first_sold(): void
    {
        $this->theirs->update(['stock_quantity' => 2]);
        $this->actingAs($this->admin)->post(route('admin.pos.stalls.books', $this->stall->id), ['set' => [$this->theirs->id => 2], 'was' => [$this->theirs->id => 0]]);
        $this->open();
        $this->sell($this->theirs, 2)->assertOk();   // before anybody gave any
        $this->travel(1)->hours();
        $this->take([['book_id' => $this->theirs->id, 'quantity' => 3]]);
        $this->travel(1)->hours();
        $this->take([['book_id' => $this->theirs->id, 'quantity' => 3]], ['giver_name' => 'করিম সাহেব', 'commission' => 30]);
        $this->sell($this->theirs, 4)->assertOk();
        [$second, $first] = [FairReceipt::where('giver_name', 'করিম সাহেব')->sole(), FairReceipt::where('giver_name', 'অন্যধারা')->sole()];
        $this->assertSame([3, 1], [$this->figures($first)['sold'], $this->figures($second)['sold']]);
        $this->assertNull($second->publisher_id);
        $this->actingAs($this->admin)->post(route('admin.pos.stalls.receipts.bill', $second))->assertSessionHas('success');
        $this->assertSame('করিম সাহেব', PublisherPurchase::sole()->party_name);
    }

    public function test_a_form_sent_twice_and_wrong_entries(): void
    {
        $this->take([['book_id' => $this->theirs->id, 'quantity' => 3]], ['submit_key' => 'same']);
        $this->take([['book_id' => $this->theirs->id, 'quantity' => 3]], ['submit_key' => 'same']);
        $this->assertSame([3, 3, 3], $this->counts($this->theirs));
        $this->delete(route('admin.pos.stalls.receipts.destroy', FairReceipt::sole()))->assertSessionHas('success');
        $this->assertSame([0, 0, 0], $this->counts($this->theirs));
        $this->assertSame([0, 0], [FairReceipt::count(), StallDelivery::count()]);

        $this->take([])->assertSessionHasErrors('items');
        $this->take([['book_id' => $this->theirs->id, 'quantity' => 3]], ['commission' => 120])->assertSessionHasErrors('commission');
        $this->take([['title' => 'দামহীন', 'quantity' => 3]])->assertSessionHas('error');
        $this->take([['book_id' => $this->own->id, 'quantity' => 3]])->assertSessionHas('error');
        $this->assertSame([0, 0], [FairReceipt::count(), Book::where('title', 'দামহীন')->count()]);
        $this->actingAs($this->seller)->get(route('admin.pos.stalls.receipts', $this->stall->id))->assertForbidden();
    }

    public function test_the_seller_counts_what_came(): void
    {
        $this->send(20);
        $d = StallDelivery::sole();
        $item = $d->items()->sole();
        $this->actingAs($this->seller)->get(route('admin.pos.index'))->assertOk()->assertSee('গুনে বুঝে নিন');
        $this->get(route('admin.pos.my-stall'))->assertOk()->assertSee('বুঝে পেলাম');
        $count = function ($got, $seen) use (&$d, &$item) {
            return $this->actingAs($this->seller->fresh())->post(route('admin.pos.my-stall.take'), ['delivery' => $d->id, 'got' => [$item->id => $got], 'seen' => [$item->id => $seen], 'note' => 'একটি বান্ডিল কম']);
        };
        $this->send(22, 20);   // two more join the same delivery
        $count(20, 20)->assertSessionHas('error');
        $count('১৯', 22)->assertSessionHas('success');
        $this->assertSame('differs', $d->fresh()->status);
        $this->assertStringContainsString('মিলিয়ে দিন', AdminNotice::where('type', 'delivery')->value('message'));
        $this->assertSame([22, 30, 30], $this->counts($this->own));   // a seller does not change the stock
        $this->post(route('admin.pos.stalls.handover', $d), ['follow' => 1])->assertForbidden();

        $this->actingAs($this->admin)->get(route('admin.pos.stalls.show', $this->stall->id))->assertOk()->assertSee('মেলেনি')->assertSee('একটি বান্ডিল কম');
        $this->post(route('admin.pos.stalls.handover', $d), ['follow' => 1])->assertSessionHas('success');
        $this->assertSame([19, 30, 30], $this->counts($this->own));
        $this->post(route('admin.pos.stalls.handover', $d), ['follow' => 1])->assertSessionHas('error');
        $this->assertSame([19, 30, 30], $this->counts($this->own));

        // all there; and what is taken back before the count is not waited for
        $this->send(25, 19);
        $this->send(23, 25);
        $d = StallDelivery::where('status', 'waiting')->sole();
        $item = $d->items()->sole();
        $this->assertSame(4, $item->sent);
        $count(4, 4)->assertSessionHas('success');
        $this->assertSame('ok', $d->fresh()->status);

        $other = $this->user('seller', 'শফিক');
        $this->send(24, 23);
        $d = StallDelivery::where('status', 'waiting')->sole();
        $this->actingAs($other)->post(route('admin.pos.my-stall.take'), ['delivery' => $d->id, 'got' => [1 => 1], 'seen' => [1 => 1]])->assertForbidden();
    }

    public function test_idea_books_left_out_are_named_with_the_reason(): void
    {
        $this->own->update(['is_active' => false]);
        $this->actingAs($this->admin)->get(route('admin.pos.stalls.show', $this->stall->id))->assertOk()->assertSee('তালিকায় নেই ১টি বই')->assertSee('বই বন্ধ করা');
    }
}
