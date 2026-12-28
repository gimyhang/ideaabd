<?php

namespace Tests\Feature;

use App\Http\Middleware\GuestPageCache;
use App\Models\Order;
use App\Models\User;
use App\Models\UserEbookLibrary;
use App\Support\EbookLicense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ebook\Models\Ebook;
use Tests\TestCase;

/** A bought e-book: read on the site, kept offline in the browser, printed; never handed out as a file. */
class EbookOfflineTest extends TestCase
{
    use RefreshDatabase;

    private const FILE = 'ebook-offline-test/book.pdf';
    private string $body;

    protected function setUp(): void
    {
        parent::setUp();
        $this->body = "%PDF-1.4\n" . str_repeat('পাতা', 100000);      // over one piece of the stream
        @mkdir(storage_path('app/ebook-offline-test'), 0777, true);
        file_put_contents(storage_path('app/' . self::FILE), $this->body);
        $this->withoutMiddleware(GuestPageCache::class);
        \Illuminate\Support\Facades\Cache::flush();
    }

    protected function tearDown(): void
    {
        @unlink(storage_path('app/' . self::FILE));
        @rmdir(storage_path('app/ebook-offline-test'));
        parent::tearDown();
    }

    private function ebook(string $slug = 'one', array $over = []): Ebook
    {
        return Ebook::forceCreate(array_merge(['title' => "Book $slug", 'slug' => $slug, 'price' => 100, 'is_active' => true, 'file_path' => self::FILE, 'file_type' => 'pdf', 'author_name' => 'Karim'], $over));
    }

    private function user(string $role = 'user'): User
    {
        $n = User::count() + 1;

        return User::create(['name' => "Reader$n", 'email' => "r$n@off.test", 'phone' => '0171100' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'password' => 'Zx9#Tq!mW4$vLr7',
            'role' => $role, 'reg_type' => $role, 'reg_status' => 'approved', 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function buyer(Ebook $e): User
    {
        $u = $this->user();
        UserEbookLibrary::create(['user_id' => $u->id, 'ebook_id' => $e->id, 'access_type' => 'purchased', 'is_active' => true]);

        return $u;
    }

    private function row(User $u, Ebook $e): UserEbookLibrary
    {
        return UserEbookLibrary::where('user_id', $u->id)->where('ebook_id', $e->id)->firstOrFail();
    }

    private function settings(array $s): void
    {
        \App\Models\AdminDashboardSetting::updateOrCreate(['key' => 'ebook_settings'], ['value' => json_encode($s)]);
        \App\Support\SiteSetting::clearCache();
    }

    public function test_the_file_leaves_only_scrambled_and_only_with_the_readers_ticket(): void
    {
        $e = $this->ebook();
        $u = $this->buyer($e);
        $t = EbookLicense::ticket($u, $e, false);

        $this->actingAs($u)->get("/ebooks/{$e->id}/stream")->assertForbidden();
        $this->actingAs($u)->get($t['url'], ['Sec-Fetch-Mode' => 'navigate'])->assertForbidden();
        $this->actingAs($this->user())->get($t['url'])->assertForbidden();
        $this->actingAs($u)->get(str_replace("/ebooks/{$e->id}/", '/ebooks/' . $this->ebook('two')->id . '/', $t['url']))->assertForbidden();

        $res = $this->actingAs($u)->get($t['url'])->assertOk()->assertHeader('Content-Type', 'application/vnd.idea.book');
        $raw = $res->streamedContent();
        $this->assertStringStartsNotWith('%PDF', $raw);
        $this->assertSame($this->body, openssl_decrypt($raw, 'aes-256-ctr', base64_decode($t['key']), OPENSSL_RAW_DATA, str_repeat("\0", 16)));

        $this->travel(13)->hours();
        $this->actingAs($u)->get($t['url'])->assertForbidden();
    }

    public function test_the_download_address_gives_no_file(): void
    {
        $e = $this->ebook();
        $this->actingAs($this->buyer($e))->get('/ebooks/one/download')->assertRedirect(route('ebook.show', 'one'));
    }

    public function test_a_device_keeps_a_book_up_to_the_limit(): void
    {
        $this->settings(['offline_devices' => 2, 'offline_days' => 10]);
        $e = $this->ebook();
        $u = $this->buyer($e);
        $keep = fn (string $d) => $this->actingAs($u)->postJson(route('ebook.offline.keep', $e->id), ['device' => $d, 'name' => 'Phone']);

        $book = $keep('device-aaa')->assertOk()->json('book');
        $this->assertSame($e->id, $book['id']);
        $this->assertStringContainsString($u->phone, $book['watermark']);
        $this->assertEqualsWithDelta(time() + 10 * 86400, $book['until'], 5);
        $keep('device-bbb')->assertOk();
        $keep('device-aaa')->assertOk();
        $keep('device-ccc')->assertStatus(422);
        $keep('<bad>')->assertStatus(422);

        $this->actingAs($u)->postJson(route('ebook.offline.drop', $e->id), ['device' => 'device-aaa'])->assertOk();
        $keep('device-ccc')->assertOk();
        $this->actingAs($u)->postJson(route('ebook.offline.drop', $e->id), ['all' => 1])->assertOk();
        $this->assertEmpty($this->row($u, $e)->offline_devices);

        $this->actingAs($this->user())->postJson(route('ebook.offline.keep', $e->id), ['device' => 'device-xxx'])->assertStatus(422);
    }

    public function test_renewing_takes_back_what_the_reader_may_no_longer_have(): void
    {
        $e = $this->ebook();
        $u = $this->buyer($e);
        $books = fn () => (array) $this->actingAs($u)->getJson('/my-ebooks/sync?device=device-aaa')->assertOk()->json('books');

        $this->assertSame([], $books());
        $this->actingAs($u)->postJson(route('ebook.offline.keep', $e->id), ['device' => 'device-aaa'])->assertOk();
        $this->assertSame([$e->id], array_keys($books()));

        $this->settings(['allow_offline' => 0]);
        $this->assertSame([], $books());
        $this->settings([]);
        $this->assertCount(1, $books());
        $this->row($u, $e)->update(['is_active' => false]);
        $this->assertSame([], $books());
    }

    public function test_the_shelf_page_holds_nothing_personal_and_guests_must_sign_in(): void
    {
        $u = $this->buyer($this->ebook());
        $html = $this->actingAs($u)->get('/my-ebooks')->assertOk()->getContent();
        $this->assertStringNotContainsString($u->name, $html);
        $this->assertStringNotContainsString($u->phone, $html);

        auth()->logout();
        $this->get('/my-ebooks')->assertOk();
        $this->getJson('/my-ebooks/sync?device=device-aaa')->assertStatus(401);
        $this->postJson(route('ebook.offline.keep', 1), ['device' => 'device-aaa'])->assertStatus(401);
    }

    public function test_a_buyer_keeps_a_book_taken_off_sale_and_loses_it_with_the_order(): void
    {
        $e = $this->ebook('gone', ['is_active' => false]);
        $u = $this->user();
        $o = Order::forceCreate(['order_number' => 'EB-1', 'user_id' => $u->id, 'customer_name' => 'R', 'customer_phone' => '01711000001', 'customer_address' => 'x', 'total_amount' => 100,
            'payment_method' => 'bkash', 'payment_status' => 'paid', 'status' => 'completed', 'admin_notes' => "[EBOOK_ID:{$e->id}]"]);

        $this->actingAs($u)->get('/ebooks/gone/read')->assertOk();
        $this->actingAs($this->user())->get('/ebooks/gone')->assertNotFound();

        $o->forceFill(['status' => 'cancelled'])->save();
        $this->assertNotSame(200, $this->actingAs($u)->get('/ebooks/gone/read')->status());
        $this->assertCount(0, EbookLicense::shelf($u));
    }

    public function test_print_needs_the_book_and_the_admins_switch(): void
    {
        $e = $this->ebook();
        $u = $this->buyer($e);
        $print = fn (User $who) => $this->actingAs($who)->postJson("/ebooks/{$e->id}/progress", ['action' => 'print']);

        $print($u)->assertOk();
        $this->assertSame(1, (int) $this->row($u, $e)->print_count);
        $print($this->user())->assertForbidden();
        $this->settings(['allow_print' => 0]);
        $print($u)->assertForbidden();
        $this->assertFalse(EbookLicense::canPrint($u, $e));
    }

    public function test_what_was_done_offline_is_merged_and_never_moves_back(): void
    {
        $e = $this->ebook();
        $u = $this->buyer($e);
        $send = fn (array $d) => $this->actingAs($u)->postJson("/ebooks/{$e->id}/progress", $d)->assertOk();
        $now = (int) round(microtime(true) * 1000);

        $send(['last_read_page' => 9, 'progress_percent' => 40, 'at' => $now - 1000]);
        $send(['last_read_page' => 3, 'progress_percent' => 10, 'at' => $now - 90000]);
        $this->assertSame(9, (int) $this->row($u, $e)->last_read_page);

        $send(['action' => 'bookmark', 'bookmark_id' => 'b1', 'last_read_page' => 4]);
        $send(['action' => 'bookmark', 'bookmark_id' => 'b1', 'last_read_page' => 4]);
        $this->assertCount(1, $this->row($u, $e)->bookmarks_data);

        $send(['action' => 'highlights', 'highlights' => [['cfi' => 'a', 'text' => 'A'], ['cfi' => 'b', 'text' => 'B']]]);
        $send(['action' => 'highlights', 'merge' => 1, 'removed' => ['a'], 'highlights' => [['cfi' => 'c', 'text' => 'C']]]);
        $this->assertEqualsCanonicalizing(['b', 'c'], array_column($this->row($u, $e)->highlights_data, 'cfi'));
    }

    public function test_the_dashboard_shows_every_book_with_its_state(): void
    {
        $u = $this->buyer($this->ebook('alpha'));
        $soon = $this->ebook('beta', ['is_preorder' => true, 'preorder_release_date' => now()->addDays(20)]);
        UserEbookLibrary::create(['user_id' => $u->id, 'ebook_id' => $soon->id, 'access_type' => 'purchased', 'is_active' => true]);
        $wait = $this->ebook('gamma');
        Order::forceCreate(['order_number' => 'EB-2', 'user_id' => $u->id, 'customer_name' => 'R', 'customer_phone' => '01711000001', 'customer_address' => 'x', 'total_amount' => 100,
            'payment_method' => 'bkash', 'payment_status' => 'pending', 'status' => 'pending', 'admin_notes' => "[EBOOK_ID:{$wait->id}]"]);

        $shelf = EbookLicense::shelf($u)->keyBy(fn ($b) => $b->ebook->slug);
        $this->assertSame(['read', 'soon'], [$shelf['alpha']->state, $shelf['beta']->state]);
        $this->assertTrue($shelf['alpha']->keep && $shelf['alpha']->print);
        $this->assertFalse($shelf['beta']->keep);
        $this->assertSame(['gamma'], EbookLicense::waiting($u)->pluck('slug')->all());

        $this->actingAs($u)->get('/my-account?tab=digitalServices')->assertOk()
            ->assertSee('অফলাইনে রাখুন')->assertSee('Book gamma')->assertDontSee('/ebooks/alpha/download');
    }

    public function test_the_admin_sets_the_rules_and_signing_out_clears_the_device(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('admin.ebooks.settings'), ['default_preview_pages' => 10, 'allow_offline' => 1, 'allow_print' => 0, 'offline_devices' => 5, 'offline_days' => 7, 'print_pages' => 12])->assertSessionHasNoErrors();
        $this->assertSame(['print' => false, 'print_pages' => 12, 'offline' => true, 'devices' => 5, 'days' => 7], EbookLicense::settings());

        $this->actingAs($this->user())->post('/logout')->assertCookie('ebook_offline_clear');
    }
}
