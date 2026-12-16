<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\OtpGuard;
use App\Support\PrivateDocs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Regression guards for the user-data privacy fixes. */
class UserPrivacySecurityTest extends TestCase
{
    use RefreshDatabase;

    private const ATTACKER_PHONE = '01893572846';

    private function user(array $o = []): User
    {
        return User::create(array_merge([
            'name' => 'Victim', 'email' => 'victim@x.test', 'phone' => '01711111111',
            'password' => Hash::make('Old#Pass!2026xy'), 'role' => 'buyer', 'reg_type' => 'buyer',
            'reg_status' => 'approved', 'is_active' => true,
        ], $o));
    }

    private function verifiedPhoneSession(): array
    {
        $p = self::ATTACKER_PHONE;

        return ['otp_verified_phone' => $p, 'otp_verified_full_phone' => '+880' . substr($p, 1),
            'phone_verified_' . md5($p) => true, 'phone_verified_' . md5('+880' . substr($p, 1)) => true];
    }

    public function test_storage_route_never_climbs_out_or_serves_private_files(): void
    {
        foreach (['%2e%2e/%2e%2e/composer.json', '..%2f..%2f.env', '%2e%2e%5c%2e%2e%5ccomposer.json',
                  '.env', 'documents/nid/a.jpg', 'kyc_documents/a.jpg', 'ebooks/files/book.pdf', 'ebooks/x.epub', 'x.php'] as $p) {
            $this->get('/storage/' . $p)->assertNotFound();
        }
    }

    public function test_user_json_hides_private_fields(): void
    {
        $u = $this->user(['reg_data' => ['nid_number' => '1234567890']]);
        $json = $u->toArray();
        foreach (['password', 'remember_token', 'reg_data', 'ip_whitelist'] as $k) {
            $this->assertArrayNotHasKey($k, $json);
        }
    }

    public function test_email_alone_never_takes_over_an_account(): void
    {
        $victim = $this->user();
        DB::table('admin_dashboard_settings')->insert(['key' => 'email_verification_enabled', 'value' => '0']);
        \App\Support\SiteSetting::clearCache();

        $this->withSession($this->verifiedPhoneSession())->postJson(route('register.complete'), [
            'name' => 'Attacker', 'email' => 'victim@x.test', 'phone' => self::ATTACKER_PHONE,
            'password' => 'Att@cker#Pw2026', 'password_confirmation' => 'Att@cker#Pw2026', 'category' => 'buyer',
        ]);

        $v = $victim->fresh();
        $this->assertSame('01711111111', $v->phone);
        $this->assertFalse(Hash::check('Att@cker#Pw2026', $v->password));
    }

    public function test_quick_customer_never_touches_staff_accounts(): void
    {
        $admin = $this->user(['email' => 'boss@x.test', 'role' => 'admin', 'reg_type' => 'admin']);

        $this->withSession($this->verifiedPhoneSession())->postJson(route('register.quick-customer'), [
            'name' => 'X', 'email' => 'boss@x.test', 'phone' => self::ATTACKER_PHONE, 'password' => 'Att@cker#Pw2026',
        ])->assertStatus(422);

        $this->assertGuest();
        $this->assertFalse(Hash::check('Att@cker#Pw2026', $admin->fresh()->password));
    }

    public function test_otp_guard_locks_after_repeated_failures(): void
    {
        $this->assertFalse(OtpGuard::locked('reset', '+8801711111111'));
        for ($i = 0; $i < OtpGuard::MAX; $i++) {
            OtpGuard::fail('reset', '01711111111');
        }
        $this->assertTrue(OtpGuard::locked('reset', '+8801711111111'), 'the same number in another format shares the lock');
        OtpGuard::clear('reset', '01711111111');
        $this->assertFalse(OtpGuard::locked('reset', '01711111111'));
    }

    public function test_nid_upload_is_private_and_only_staff_open_it(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $stored = PrivateDocs::store(UploadedFile::fake()->image('nid.jpg'));
        $this->assertTrue(PrivateDocs::isPrivate($stored));
        Storage::disk('public')->assertDirectoryEmpty('/');

        $owner = $this->user(['reg_data' => ['nid_file' => $stored]]);
        $this->get(route('admin.registrations.document', $owner))->assertRedirect();
        $this->actingAs($this->user(['email' => 'o@x.test', 'phone' => '01893572847']))
            ->get(route('admin.registrations.document', $owner))->assertForbidden();
    }

    public function test_reviews_list_shows_no_contact_data(): void
    {
        $u = $this->user(['reg_data' => ['nid_number' => '9988776655']]);
        $this->getJson('/reviews')->assertOk();     // creates the table when missing
        $bookId = DB::table('books')->insertGetId(['title' => 'B', 'slug' => 'b-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        \Modules\Review\Models\Review::create(['user_id' => $u->id, 'book_id' => $bookId, 'rating' => 5, 'comment' => 'Nice', 'is_approved' => true]);

        $res = $this->getJson('/reviews?book_id=' . $bookId)->assertOk();
        $this->assertStringContainsString('Victim', $res->getContent());
        $body = $res->getContent();
        $this->assertStringNotContainsString('victim@x.test', $body);
        $this->assertStringNotContainsString('01711111111', $body);
        $this->assertStringNotContainsString('9988776655', $body);
    }

    public function test_public_invoice_needs_its_long_token(): void
    {
        $this->get('/invoices/view/1')->assertNotFound();
        $this->get('/invoices/view/INV-0001')->assertNotFound();
    }

    public function test_book_quick_view_hides_submitter_and_author_contact(): void
    {
        $now = now();
        $aid = DB::table('authors')->insertGetId(['name' => 'Lekhok', 'slug' => 'lekhok', 'is_active' => 1,
            'email' => 'a-secret@x.test', 'phone' => '01893570002', 'payout_account_details' => 'PAYOUT88',
            'owner_phone' => '01893570003', 'created_at' => $now, 'updated_at' => $now]);
        $pid = DB::table('publishers')->insertGetId(['name' => 'Pub', 'slug' => 'pub', 'is_active' => 1,
            'owner_phone' => '01893570004', 'created_at' => $now, 'updated_at' => $now]);
        $bid = DB::table('books')->insertGetId(['title' => 'Boi', 'slug' => 'boi', 'author_link_id' => $aid, 'publisher_id' => $pid,
            'price' => 100, 'cost_price' => 61.5, 'is_active' => 1, 'owner_name' => 'Submitter', 'owner_phone' => '01893570005',
            'created_at' => $now, 'updated_at' => $now]);
        DB::table('book_author')->insert(['book_id' => $bid, 'author_id' => $aid]);

        $body = $this->getJson('/books/' . $bid . '/quick-view')->assertOk()->getContent();
        foreach (['a-secret@x.test', '01893570002', 'PAYOUT88', '01893570003', '01893570004', '01893570005', 'Submitter', '61.5'] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
        $this->get('/books/boi/quick-view')->assertNotFound();
    }

    public function test_personal_pages_are_noindex_and_carry_no_ads(): void
    {
        $this->get('/card/RSU-2026-404')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->get('/login')->assertHeader('X-Robots-Tag');
        $this->get('/authors')->assertHeaderMissing('X-Robots-Tag');

        $robots = file_get_contents(public_path('robots.txt'));
        $this->assertMatchesRegularExpression('/User-agent: Googlebot\nUser-agent: Bingbot\n(?:.*\n)*?Disallow: \/my-account/', $robots);
        $this->assertStringContainsString('Disallow: /card/', $robots);
    }

    public function test_letter_avatar_is_drawn_locally(): void
    {
        $u = $this->user(['avatar' => null]);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $u->avatar_url);
        $this->assertStringNotContainsString('Victim', $u->avatar_url, 'the name itself is not embedded, only its letters');
    }
}
