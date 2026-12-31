<?php

namespace Tests\Feature;

use App\Mail\UserApprovedMail;
use App\Mail\UserRejectedMail;
use App\Models\AdminRole;
use App\Models\User;
use App\Support\AccountRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Modules\Publisher\Models\Publisher;
use Tests\TestCase;

/** One account is one thing on every page, and only an administrator's approval opens a portal. */
class AccountRolesTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Zx9#Tq!mW4$vLr7';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function user(string $role, array $extra = []): User
    {
        static $n = 0;
        $n++;

        return User::forceCreate($extra + ['name' => "মানুষ {$n}", 'email' => "r{$n}@example.test", 'phone' => '0175000' . (1000 + $n),
            'password' => Hash::make(self::PASSWORD), 'role' => $role, 'reg_type' => $role, 'reg_status' => 'approved',
            'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function waiting(string $type, array $extra = []): User
    {
        return $this->user('customer', $extra + ['reg_type' => $type, 'reg_status' => 'pending']);
    }

    private function staff(string ...$permissions): User
    {
        $role = AdminRole::create(['name' => 'Desk', 'slug' => 'desk-' . count($permissions)]);
        foreach ($permissions as $key) {
            $id = DB::table('admin_permissions')->where('key', $key)->value('id') ?? DB::table('admin_permissions')->insertGetId(['key' => $key, 'name' => $key]);
            DB::table('role_has_permissions')->insert(['role' => $role->slug, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $this->user('buyer', ['custom_role_id' => $role->id]);
    }

    private function form(string $email, string $phone): array
    {
        return ['name' => 'Nodi House', 'contact_person' => 'Nodi', 'email' => $email, 'phone' => $phone, 'password' => 'Qw7!pLm2@xCv9', 'terms_agreed' => '1'];
    }

    // ── nobody opens an account or a portal for themselves ──

    public function test_a_public_form_never_touches_somebody_elses_account(): void
    {
        foreach (['admin', 'customer', 'seller'] as $role) {
            $owner = $this->user($role);
            foreach (['publisher.store-registration', 'author.store-registration'] as $route) {
                $this->post(route($route), $this->form($owner->email, '01799999999'))->assertSessionHasErrors('email');
                $this->post(route($route), $this->form('other@example.test', $owner->phone))->assertSessionHasErrors('email');
            }
            $now = $owner->fresh();
            $this->assertTrue(Hash::check(self::PASSWORD, $now->password), $role);
            $this->assertSame([true, 'approved', $owner->role], [$now->is_active, $now->reg_status, $now->role]);
        }
        $this->assertGuest();
    }

    public function test_the_forms_only_ask_and_the_password_must_be_strong(): void
    {
        $this->post(route('publisher.store-registration'), ['password' => 'abc123'] + $this->form('weak@example.test', '01722222222'))->assertSessionHasErrors('password');

        $this->post(route('publisher.store-registration'), $this->form('house@example.test', '01722222223'))->assertSessionHasNoErrors();
        $house = User::where('email', 'house@example.test')->firstOrFail();
        $this->assertSame(['customer', 'publisher', 'pending'], [$house->role, $house->reg_type, $house->reg_status]);

        $reader = $this->user('customer');
        $this->actingAs($reader)->post(route('author.store-registration'), $this->form($reader->email, $reader->phone))->assertSessionHasNoErrors();
        $this->assertSame(['customer', 'author', 'pending'], [$reader->fresh()->role, $reader->fresh()->reg_type, $reader->fresh()->reg_status]);
        $this->assertNotSame(200, $this->actingAs($reader->fresh())->get(route('author.dashboard'))->status());

        $seller = $this->user('seller');
        $this->actingAs($seller)->post(route('author.store-registration'), $this->form($seller->email, $seller->phone))->assertSessionHasErrors('email');
        $this->assertSame(['seller', 'approved'], [$seller->fresh()->role, $seller->fresh()->reg_status]);
    }

    public function test_signing_up_again_does_not_reopen_a_refused_or_closed_account(): void
    {
        $refused = $this->user('seller', ['reg_status' => 'rejected', 'is_active' => false]);
        $closed = $this->user('seller', ['is_active' => false]);
        $house = $this->user('publisher', ['reg_status' => 'pending']);
        foreach ([$refused, $closed, $house] as $user) {
            $info = \App\Support\PhoneNormalizer::normalize($user->phone, '+880');
            $this->withSession(['otp_verified_phone' => $info['local_phone'], 'otp_verified_full_phone' => $info['formatted_phone'], 'otp_verified_email' => $user->email])
                ->postJson('/register/complete', ['name' => 'Again', 'email' => $user->email, 'phone' => $user->phone, 'country_code' => '+880', 'password' => 'Qw7!pLm2@xCv9', 'category' => 'buyer']);
            $now = $user->fresh();
            $portal = $now->is_active && $now->reg_status === 'approved' && in_array($now->role, AccountRole::PORTAL, true);
            $this->assertFalse($portal, "{$user->role} {$user->reg_status} got a portal back");
            auth()->logout();
        }
        $this->assertFalse($closed->fresh()->is_active);
    }

    // ── staff cannot reach above themselves ──

    public function test_staff_cannot_change_the_administrator_or_each_other(): void
    {
        $admin = $this->user('admin');
        $desk = $this->staff('users.view', 'users.manage');
        $this->actingAs($desk);
        $this->get(route('admin.registrations.index'))->assertOk();   // the desk does reach the page

        $body = ['name' => 'X', 'email' => 'taken@example.test', 'phone' => '01733333333', 'role' => 'buyer', 'reg_status' => 'approved'];
        $this->putJson(route('admin.registrations.update', $admin), $body)->assertNotFound();
        $this->patchJson(route('admin.registrations.approve', $admin))->assertNotFound();
        $this->patchJson(route('admin.registrations.reject', $admin), ['reason' => 'x'])->assertNotFound();
        $this->patchJson(route('admin.registrations.toggle-status', $admin))->assertNotFound();
        $this->postJson(route('admin.users.toggle-status', $admin->id))->assertForbidden();
        $this->postJson(route('admin.users.approve', $admin->id))->assertForbidden();
        $this->postJson(route('admin.users.reject', $admin->id), ['reason' => 'x'])->assertForbidden();

        $now = $admin->fresh();
        $this->assertSame(['admin', $admin->email, true, 'approved'], [$now->role, $now->email, $now->is_active, $now->reg_status]);

        $this->actingAs($admin)->postJson(route('admin.users.toggle-status', $admin->id))->assertForbidden();
        $this->postJson(route('admin.users.assign-role', $admin), ['role' => 'buyer'])->assertStatus(422);
        $this->assertSame('admin', $admin->fresh()->role);
    }

    public function test_view_only_staff_see_no_buttons_they_cannot_use(): void
    {
        $this->waiting('author');
        $html = $this->actingAs($this->staff('users.view'))->get(route('admin.registrations.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('id="btnApprove-', $html);
        $this->assertStringNotContainsString('id="btnReject-', $html);
        $this->assertStringContainsString('disabled', $html);
    }

    public function test_the_role_window_takes_only_known_roles_and_needs_a_reason_to_refuse(): void
    {
        $this->actingAs($this->user('admin'));
        $user = $this->waiting('author');
        $url = route('admin.users.assign-role', $user);
        $this->postJson($url, ['role' => 'emperor'])->assertStatus(422);
        $this->postJson($url, ['role' => 'author', 'reg_status' => 'rejected'])->assertStatus(422);
        $this->assertSame('pending', $user->fresh()->reg_status);

        $this->postJson($url, ['role' => 'author', 'reg_status' => 'rejected', 'notes' => 'তথ্য অসম্পূর্ণ'])->assertOk();
        $now = $user->fresh();
        $this->assertSame(['rejected', false, null], [$now->reg_status, $now->is_active, $now->approved_at]);

        $this->postJson($url, ['role' => 'publisher', 'reg_status' => 'approved'])->assertOk();
        $this->assertSame(['publisher', 'approved', true], [$user->fresh()->role, $user->fresh()->reg_status, $user->fresh()->is_active]);
        $this->assertTrue((bool) Publisher::where('email', $user->email)->value('is_verified'));

        $this->postJson($url, ['role' => 'sub_admin'])->assertOk();
        $this->assertTrue(AccountRole::isStaff($user->fresh()));
        $this->postJson($url, ['role' => 'buyer'])->assertOk();
        $this->assertSame(['customer', null], [$user->fresh()->role, $user->fresh()->custom_role_id]);
    }

    // ── one account, one group ──

    public function test_every_account_is_in_one_group_and_the_groups_add_up(): void
    {
        $people = [
            'seller' => [$this->user('seller'), $this->waiting('seller'), $this->user('seller', ['reg_type' => 'publisher'])],
            'publisher' => [$this->user('publisher', ['reg_type' => 'customer']), $this->user('seller', ['reg_type' => 'publisher', 'reg_status' => 'pending'])],
            'author' => [$this->waiting('author')],
            'buyer' => [$this->user('buyer'), $this->user('customer')],
            'staff' => [$this->user('admin'), $this->user('sub_admin', ['reg_type' => 'seller'])],
        ];
        foreach ($people as $group => $users) {
            foreach ($users as $user) {
                $this->assertSame($group, AccountRole::main($user->fresh()));
            }
        }
        $counts = AccountRole::counts(User::query());
        $this->assertSame(array_map('count', $people), array_intersect_key(array_replace($people, $counts), $people));
        $this->assertSame(User::count(), array_sum($counts));

        $this->actingAs($people['staff'][0]);
        foreach (['seller', 'publisher', 'author', 'buyer'] as $group) {
            $html = $this->get(route('admin.registrations.index', ['type' => $group]))->assertOk()->getContent();
            foreach ($people as $of => $users) {
                foreach ($users as $user) {
                    $this->assertSame($of === $group, str_contains($html, "id=\"regRow-{$user->id}\""), "{$of} #{$user->id} in the {$group} tab");
                }
            }
        }
    }

    public function test_a_waiting_seller_reads_the_same_in_the_row_the_details_and_the_file(): void
    {
        $seller = $this->waiting('seller', ['reg_data' => ['shop_name' => 'নদী বুকস', 'pen_name' => 'পুরনো নাম']]);
        $this->actingAs($this->user('admin'));

        $html = $this->get(route('admin.registrations.index'))->assertOk()->getContent();
        $this->assertStringContainsString('এখন ক্রেতা · আবেদন সেলার', $html);
        $this->assertStringContainsString('নদী বুকস', $html);
        $this->assertStringNotContainsString('পুরনো নাম', $html);

        $json = $this->getJson(route('admin.registrations.details', $seller))->assertOk()->assertJsonPath('user.is_seller', true)->json();
        $this->assertStringContainsString('সেলার', $json['user']['role_text']);
        $this->assertStringContainsString('লেখকনাম (লেখক)', $json['summary_html']);

        $csv = $this->get(route('admin.registrations.index', ['export' => 'csv', 'type' => 'buyer']))->streamedContent();
        $this->assertStringNotContainsString($seller->email, $csv);
    }

    // ── approving ──

    public function test_a_second_portal_keeps_the_first_only_when_asked(): void
    {
        $admin = $this->user('admin');
        foreach ([true, false] as $keep) {
            $user = $this->user('seller', ['reg_type' => 'publisher', 'reg_status' => 'pending', 'reg_data' => ['publisher_name' => 'ঘর ' . (int) $keep]]);
            $this->actingAs($admin)->patchJson(route('admin.registrations.approve', $user), ['keep_roles' => $keep])->assertOk();
            $now = $user->fresh();
            $this->assertTrue($now->isPublisher());
            $this->assertSame($keep, $now->isSeller());
            $this->assertSame($keep ? 'seller' : 'publisher', $now->role);
            $this->assertSame($keep ? 200 : 302, $this->actingAs($now)->get(route('subadmin.dashboard'))->status() === 200 ? 200 : 302);
        }
    }

    public function test_the_decision_is_mailed_once_and_the_date_goes_with_a_refusal(): void
    {
        $this->actingAs($this->user('admin'));
        $user = $this->waiting('author');
        $this->patchJson(route('admin.registrations.approve', $user))->assertOk();
        $first = $user->fresh()->approved_at;
        $this->travel(2)->hours();
        $this->patchJson(route('admin.registrations.approve', $user))->assertOk();
        $this->assertEquals($first, $user->fresh()->approved_at);
        Mail::assertSentCount(1);
        Mail::assertSent(UserApprovedMail::class, 1);

        $this->patchJson(route('admin.registrations.reject', $user), ['reason' => 'তথ্য ভুল'])->assertOk();
        Mail::assertSent(UserRejectedMail::class, 1);
        $now = $user->fresh();
        $this->assertSame([null, null, false], [$now->approved_at, $now->approved_by, $now->is_active]);

        $this->patchJson(route('admin.registrations.toggle-status', $user))->assertStatus(422);
        $this->assertFalse($user->fresh()->is_active);
    }

    public function test_the_edit_page_saves_decides_and_switches_off(): void
    {
        $this->actingAs($this->user('admin'));
        $user = $this->waiting('publisher', ['reg_data' => ['publisher_name' => 'আলো প্রকাশ']]);
        $this->get(route('admin.registrations.edit', $user))->assertOk()->assertSee('name="nid_file"', false)->assertSee('sellerFieldsCard', false);
        $url = route('admin.registrations.update', $user);
        $body = ['name' => 'আলো', 'email' => $user->email, 'phone' => $user->phone, 'role' => 'publisher'];

        $this->put($url, $body + ['reg_status' => 'rejected'])->assertSessionHasErrors('rejection_reason');
        $this->put($url, $body + ['reg_status' => 'approved', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['publisher', 'approved'], [$user->fresh()->role, $user->fresh()->reg_status]);
        $this->assertTrue((bool) Publisher::where('email', $user->email)->value('is_active'));

        $this->put($url, $body + ['reg_status' => 'approved', 'is_active' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->is_active);
        $this->assertFalse((bool) Publisher::where('email', $user->email)->value('is_active'));

        // back to waiting: signs in as a customer, the portal is shut
        $this->put($url, $body + ['reg_status' => 'pending', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['customer', 'publisher', 'pending', true], [$user->fresh()->role, $user->fresh()->reg_type, $user->fresh()->reg_status, $user->fresh()->is_active]);
    }

    public function test_a_house_of_the_same_name_is_not_written_over(): void
    {
        $known = Publisher::create(['name' => 'আলো প্রকাশ', 'slug' => 'alo', 'email' => 'alo@example.test', 'phone' => '01811111111', 'is_active' => true, 'is_verified' => true]);
        $user = $this->waiting('publisher', ['reg_data' => ['publisher_name' => 'আলো প্রকাশ']]);
        $message = $this->actingAs($this->user('admin'))->patchJson(route('admin.registrations.approve', $user))->assertOk()->json('message');
        $this->assertSame(['alo@example.test', '01811111111'], [$known->fresh()->email, $known->fresh()->phone]);
        $this->assertStringContainsString('আরেকটি প্রকাশনী', $message);
        $this->assertSame(2, Publisher::where('name', 'আলো প্রকাশ')->count());
    }

    public function test_only_an_approved_author_goes_into_the_author_list(): void
    {
        $this->actingAs($this->user('admin'));
        foreach ([$this->user('seller'), $this->waiting('author')] as $user) {
            $this->postJson(route('admin.registrations.sync-author', $user))->assertStatus(422);
            $this->assertSame(0, DB::table('authors')->where('email', $user->email)->where('is_verified', true)->count());
        }
    }

    public function test_the_details_page_gives_a_seller_the_menu_and_others_the_button(): void
    {
        $this->actingAs($this->user('admin'));
        $seller = $this->waiting('seller');
        $this->get(route('admin.registrations.show', $seller))->assertOk()
            ->assertSee(route('admin.registrations.status', $seller), false)->assertDontSee(route('admin.registrations.approve', $seller), false)
            ->assertDontSee('Are you sure')->assertDontSee('Registration Details');
        $author = $this->waiting('author');
        $this->get(route('admin.registrations.show', $author))->assertOk()->assertSee(route('admin.registrations.approve', $author), false);
    }

    // ── finding and removing ──

    public function test_search_finds_names_numbers_and_nothing_hidden(): void
    {
        $this->actingAs($this->user('admin'));
        $one = $this->user('customer', ['name' => 'Rahela Begum', 'phone' => '01712345678', 'reg_data' => ['nid' => '9988776655', 'address' => 'Mirpur']]);
        $this->user('customer', ['name' => 'Karim']);
        $found = fn (string $q) => preg_match_all('/id="regRow-(\d+)"/', $this->get(route('admin.registrations.index', ['search' => $q]))->assertOk()->getContent(), $m) ? array_map('intval', $m[1]) : [];

        foreach (['rahela', '01712345678', '০১৭১২৩৪৫৬৭৮', '+880 1712-345678', '#' . $one->id] as $q) {
            $this->assertSame([$one->id], $found($q), $q);
        }
        foreach (['%', '_', '9988776655', 'Mirpur'] as $q) {
            $this->assertSame([], $found($q), $q);
        }
        $this->get(route('admin.registrations.index', ['page' => 99]))->assertRedirect();
        $this->get(route('admin.registrations.index') . '?search[]=x&type[]=y&date_from=abc')->assertOk();
    }

    public function test_an_opened_portal_without_a_record_of_who_opened_it_can_be_listed(): void
    {
        $admin = $this->user('admin');
        $odd = $this->user('seller');
        $fine = $this->user('seller', ['approved_by' => $admin->id, 'approved_at' => now()]);
        $this->actingAs($admin)->get(route('admin.registrations.index', ['status' => 'unrecorded']))->assertOk()
            ->assertSee("regRow-{$odd->id}", false)->assertDontSee("regRow-{$fine->id}", false);
    }

    public function test_a_customer_can_be_removed_and_only_by_the_administrator(): void
    {
        $customer = $this->user('customer');
        $this->actingAs($this->staff('users.view', 'users.manage'))->deleteJson(route('admin.registrations.cancel', $customer))->assertForbidden();
        $this->assertNotNull(User::find($customer->id));
        $admin = $this->user('admin');
        $this->actingAs($admin)->deleteJson(route('admin.registrations.cancel', $customer))->assertOk();
        $this->assertNull(User::find($customer->id));
        $this->deleteJson(route('admin.registrations.cancel', $admin))->assertNotFound();
    }

    // ── one page per kind ──

    public function test_each_kind_has_its_own_columns_filter_and_file(): void
    {
        $admin = $this->user('admin');
        $rep = $this->user('seller', ['reg_data' => ['seller_type' => 'representative', 'sales_area' => 'রংপুর']]);
        $shop = $this->user('seller', ['reg_data' => ['trade_license' => 'TL-9', 'shop_name' => 'নদী বুকস']]);
        $house = $this->user('publisher', ['reg_data' => ['publisher_name' => 'আলো প্রকাশ', 'trade_license' => 'TL-77']]);
        $bare = $this->user('publisher');
        $writer = $this->user('author', ['reg_data' => ['pen_name' => 'নীল কলম', 'genre' => 'কবিতা']]);
        $newWriter = $this->user('author');
        $buyer = $this->user('customer', ['reg_data' => ['district' => 'খুলনা']]);
        $idle = $this->user('customer');

        $publisher = Publisher::where('email', $house->email)->first() ?? Publisher::create(['name' => 'আলো প্রকাশ', 'slug' => 'alo-p', 'email' => $house->email]);
        $author = \Modules\Author\Models\Author::where('user_id', $writer->id)->first() ?? \Modules\Author\Models\Author::forceCreate(['name' => 'নীল কলম', 'slug' => 'nil', 'user_id' => $writer->id]);
        foreach (['প্রথম বই', 'দ্বিতীয় বই'] as $i => $title) {
            $book = \Modules\Book\Models\Book::forceCreate(['title' => $title, 'slug' => "b-{$i}", 'price' => 100, 'publisher_id' => $publisher->id]);
            DB::table('book_author')->insertOrIgnore(['book_id' => $book->id, 'author_id' => $author->id]);
        }
        foreach ([['delivered', 1500], ['pending', 700], ['cancelled', 9000]] as $i => [$status, $total]) {
            \App\Models\Order::forceCreate(['order_number' => "K-{$i}", 'user_id' => $buyer->id, 'customer_name' => 'ক', 'customer_phone' => '01700000000',
                'customer_address' => 'x', 'quantity' => 1, 'unit_price' => $total, 'total_amount' => $total, 'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => $status]);
        }

        $this->actingAs($admin);
        $page = fn (string $type, array $more = []) => $this->get(route('admin.registrations.index', ['type' => $type] + $more))->assertOk();
        $cells = fn (string $type) => $page($type)->viewData('cells');
        $this->assertSame(['kind' => 'প্রতিনিধি', 'shop' => '', 'area' => 'রংপুর', 'letter' => 'তৈরি হয়নি'], $cells('seller')[$rep->id]);
        $this->assertSame(['kind' => 'প্রতিষ্ঠান', 'shop' => 'নদী বুকস', 'area' => '', 'letter' => 'লাগে না'], $cells('seller')[$shop->id]);
        $this->assertSame(['house' => 'আলো প্রকাশ', 'license' => 'TL-77', 'books' => '২'], $cells('publisher')[$house->id]);
        $this->assertSame(['pen' => 'নীল কলম', 'genre' => 'কবিতা', 'books' => '২', 'titles' => 'প্রথম বই, দ্বিতীয় বই'], $cells('author')[$writer->id]);
        $this->assertSame(['district' => 'খুলনা', 'orders' => '২', 'spent' => '৳২,২০০'], $cells('buyer')[$buyer->id]);   // the cancelled one is no purchase
        $page('author')->assertSee('লেখকনাম')->assertSee('বইয়ের নাম');

        foreach ([['seller', 'representative', $rep, $shop], ['seller', 'business', $shop, $rep], ['publisher', 'yes', $house, $bare], ['publisher', 'no', $bare, $house],
                  ['author', 'yes', $writer, $newWriter], ['author', 'no', $newWriter, $writer], ['buyer', 'yes', $buyer, $idle], ['buyer', 'no', $idle, $buyer]] as [$type, $choice, $in, $out]) {
            $page($type, ['more' => $choice])->assertSee("regRow-{$in->id}", false)->assertDontSee("regRow-{$out->id}", false)
                ->assertViewHas('counts', fn ($c) => $c['all'] === 1);
        }

        $csv = $this->get(route('admin.registrations.index', ['type' => 'author', 'export' => 'csv']))->streamedContent();
        $this->assertStringContainsString('বইয়ের নাম', $csv);
        $this->assertStringContainsString('প্রথম বই, দ্বিতীয় বই', $csv);
    }

    public function test_the_first_page_has_a_box_per_kind_and_a_customer_has_nothing_to_refuse(): void
    {
        $this->actingAs($this->user('admin'));
        $seller = $this->waiting('seller');
        $buyer = $this->user('customer');
        $page = $this->get(route('admin.registrations.index'))->assertOk()->assertSee('data-kind="seller"', false)->assertSee("regMissing-{$seller->id}", false)
            ->assertDontSee("btnReject-{$buyer->id}", false)->assertSee(route('admin.ecommerce-orders', ['customer' => $buyer->id]), false)
            ->assertSee('সেলার নিবন্ধন')->assertSee('ক্রেতা নিবন্ধন');
        $this->assertSame(['all' => 1, 'pending' => 1, 'approved' => 0, 'rejected' => 0], $page->viewData('cards')['seller']);
        // from the older address too, every link leads to the plain list
        $this->get(route('admin.registrations.sellers'))->assertOk()->assertSee("regRow-{$seller->id}", false)->assertDontSee('registrations/sellers?', false);
    }

    public function test_the_sign_up_page_offers_four_cards_and_no_long_text(): void
    {
        $html = $this->get('/login?mode=register')->assertOk()->getContent();
        $this->assertSame(4, substr_count($html, 'class="role-card"'));
        foreach (['ক্রেতা', 'লেখক', 'প্রকাশক', 'সেলার'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        foreach (['বিক্রেতা', 'ট্রেড লাইসেন্স', 'অনুমোদন দিলে', 'reg-step'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }
    }
}
