<?php

namespace Tests\Feature;

use App\Models\NameMerge;
use App\Models\SellerPayPlan;
use App\Models\User;
use App\Support\SameNames;
use App\Support\SiteMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Book\Models\Book;
use Modules\Book\Models\Category;
use Modules\Publisher\Models\Publisher;
use Tests\TestCase;

/** One publisher or category written more than once becomes one, and can be taken apart again. */
class SameNamesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin');
        DB::table('publishers')->insert(['id' => 2, 'name' => "আইডি\u{09DF}া প্রকাশন", 'slug' => 'idea', 'is_active' => 1]);
    }

    private function user(string $role, array $x = []): User
    {
        static $n = 0;
        $n++;

        return User::create($x + ['name' => 'মানুষ', 'email' => "sn{$n}@example.test", 'phone' => '0178000' . (1000 + $n), 'password' => Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => $role, 'reg_type' => $role, 'reg_status' => 'approved', 'approved_at' => now(), 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function pub(string $name, array $x = []): Publisher
    {
        static $n = 0;
        $n++;

        return Publisher::create($x + ['name' => $name, 'slug' => "pub-{$n}", 'is_active' => true]);
    }

    private function cat(string $name, array $x = []): Category
    {
        static $n = 0;
        $n++;

        return Category::create($x + ['name' => $name, 'slug' => "cat-{$n}", 'is_active' => true]);
    }

    private function book(array $x): Book
    {
        static $n = 0;
        $n++;

        return Book::create($x + ['title' => "বই {$n}", 'slug' => "sn-{$n}", 'price' => 100, 'is_active' => true, 'stock_quantity' => 1, 'format' => 'printed']);
    }

    public function test_idea_written_twice_comes_back_to_its_own_list(): void
    {
        $twin = $this->pub("আইডি\u{09AF}\u{09BC}া  প্রকাশন", ['phone' => '01700000001']);
        $latin = $this->pub('Idea Prokashoni');
        $books = [$this->book(['publisher_id' => $twin->id]), $this->book(['publisher_id' => $latin->id])];
        $this->assertFalse($books[0]->is_idea_prokashon);
        $this->assertSame(2, SameNames::mergeAll());
        foreach ($books as $b) {
            $this->assertTrue($b->fresh()->is_idea_prokashon);
        }
        $this->assertSoftDeleted($twin);
        $this->get('/publishers/' . $twin->slug)->assertRedirect(url('/publishers/idea'));
        $this->assertSame(2, SameNames::find('publisher', 'আইডিয়া প্রকাশনী')->id);
    }

    public function test_categories_join_with_their_books_children_and_old_address(): void
    {
        $keep = $this->cat('ছোটগল্প');
        $gone = $this->cat('ছোট-গল্প');
        $child = $this->cat('অনুবাদ গল্প', ['parent_id' => $gone->id]);
        $this->book(['category_id' => $keep->id]);
        $this->book(['category_id' => $keep->id]);
        $b = $this->book(['category_id' => $gone->id]);
        $inner = $this->cat('কবিতা');
        $under = $this->cat('কবিতা', ['parent_id' => $inner->id]);
        $this->book(['category_id' => $under->id]);
        $this->assertSame(2, SameNames::mergeAll());
        $this->assertSame([$keep->id, $keep->id], [$b->fresh()->category_id, $child->fresh()->parent_id]);
        $this->assertNull($under->fresh()->parent_id);   // it was under the one that went
        $this->assertSame($keep->id, SiteMenu::find($gone->slug)->id);

        // taken apart again, and not joined by itself a second time
        $this->actingAs($this->admin)->post(route('admin.same-names.undo', NameMerge::where('from_id', $gone->id)->sole()))->assertSessionHas('success');
        $this->assertSame([$gone->id, $gone->id], [$b->fresh()->category_id, $child->fresh()->parent_id]);
        $this->assertSame(0, SameNames::mergeAll());
    }

    public function test_an_account_or_a_special_commission_waits_for_the_administrator(): void
    {
        $house = $this->pub('মুক্তধারা');
        $b = $this->book(['publisher_id' => $house->id]);
        $owner = $this->user('publisher', ['phone' => '01711222333']);
        $claim = $this->pub('মুক্তধারা', ['phone' => '01711222333']);
        $this->assertSame(0, SameNames::mergeAll());
        $this->assertSame($house->id, $b->fresh()->publisher_id);

        $c = $this->cat('ইতিহাস');
        $d = $this->cat('ইতিহাস');
        SellerPayPlan::create(['user_id' => $owner->id, 'effective_month' => '2027-01', 'pay_type' => 'both', 'commission_percent' => 5, 'rates' => ['categories' => [$d->id => 8]]]);
        $this->assertSame(0, SameNames::mergeAll());

        $this->actingAs($this->admin)->get(route('admin.same-names'))->assertOk()->assertSee('নিজের অ্যাকাউন্ট আছে')->assertSee('সেলারের আলাদা কমিশন আছে');
        $this->post(route('admin.same-names.merge'), ['kind' => 'publisher', 'to' => $house->id, 'from' => [$claim->id]])->assertSessionHas('success');
        $this->assertNull($house->fresh()->phone);   // the account does not get hold of the other one
        $this->actingAs($owner)->post(route('admin.same-names.merge'), ['kind' => 'category', 'to' => $c->id, 'from' => [$d->id]]);
        $this->assertNotNull($d->fresh());
        $this->assertNull($d->fresh()->deleted_at);
    }

    public function test_names_that_only_look_alike_are_offered_and_ideas_own_stays(): void
    {
        $a = $this->pub('আকাশ');
        $this->pub('আকাশ প্রকাশনী');
        $x = $this->pub('আইডিয়া বুকস');
        $this->assertSame(0, SameNames::mergeAll());
        $groups = SameNames::groups('publisher');
        $this->assertSame([1, false, false], [$groups->count(), $groups[0]->same, $groups[0]->auto]);
        $this->actingAs($this->admin)->post(route('admin.same-names.merge'), ['kind' => 'publisher', 'to' => $x->id, 'from' => [2]])->assertSessionHas('error');
        $this->assertNotNull(Publisher::find(2));
        $this->postJson(route('admin.quick.publisher'), ['name' => ' আকাশ ']);
        $this->postJson(route('admin.publishers.quick-store'), ['name' => 'আকাশ'])->assertStatus(422);
        $this->assertSame(1, Publisher::where('name', 'আকাশ')->count());
        $this->assertSame($a->id, SameNames::find('publisher', 'আ-কাশ')->id);
        $this->get(route('admin.publishers'))->assertOk()->assertSee('একই নাম মার্জ');
        $this->get(route('admin.categories'))->assertOk()->assertSee('একই নাম মার্জ');
    }
}
