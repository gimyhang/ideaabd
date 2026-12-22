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

    public function test_application_copy_masks_identity_and_separates_document_access(): void
    {
        $applicant = $this->user(['reg_data' => ['nid' => '12345678901', 'otp_code' => 'private-otp', 'nid_file' => 'private:documents/nid/sample.png']]);
        $viewer = $this->user(['email' => 'viewer@x.test', 'phone' => '01893572848', 'role' => 'sub_admin']);
        $permission = DB::table('admin_permissions')->where('key', 'users.view')->value('id');
        if (! $permission) {
            $permission = DB::table('admin_permissions')->insertGetId(['key' => 'users.view', 'name' => 'View users']);
        }
        DB::table('user_has_permissions')->insert(['user_id' => $viewer->id, 'permission_id' => $permission, 'is_granted' => true]);
        DB::table('user_has_permissions')->insert([
            'user_id' => $viewer->id, 'permission_id' => DB::table('admin_permissions')->where('key', 'users.manage')->value('id'),
            'is_granted' => false,
        ]);
        $this->assertFalse($viewer->hasPermission('users.manage'));
        $this->actingAs($viewer)->get(route('admin.registrations.print', $applicant))
            ->assertOk()->assertSee('•••• 8901')->assertDontSee('12345678901')->assertDontSee('private-otp');
        $this->getJson(route('admin.registrations.details', $applicant))->assertOk()
            ->assertJsonMissingPath('reg_data.nid_file')->assertDontSee('private-otp')->assertDontSee('12345678901');
        $this->get(route('admin.registrations.document-preview', $applicant))->assertForbidden();
        $this->get(route('admin.registrations.document', $applicant))->assertForbidden();
        $this->get(route('admin.registrations.print', $viewer))->assertNotFound();
    }

    public function test_admin_application_print_shows_everything_but_secrets(): void
    {
        $applicant = $this->user(['avatar' => 'avatars/face.jpg', 'reg_data' => [
            'nid' => '12345678901', 'father_name' => 'Abdul Karim', 'shop_name' => 'Boi Ghor',
            'nid_file' => 'private:documents/nid/sample.png', 'custom_note' => 'Second shop in Sylhet',
            'password' => 'Plain#Secret1', 'password_confirmation' => 'Plain#Secret1', 'otp_code' => 'private-otp',
            'author_hp_field' => 'bot-trap',
        ]]);
        $admin = $this->user(['email' => 'admin@x.test', 'phone' => '01893572849', 'role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.registrations.print', $applicant))->assertOk()
            ->assertSee('Victim')->assertSee('12345678901')->assertSee('Abdul Karim')->assertSee('Boi Ghor')
            ->assertSee('Second shop in Sylhet')
            ->assertSee('নিবন্ধনের আবেদন ফরম')->assertSee('form-photo', false)->assertSee('অঙ্গীকারনামা')
            ->assertSee('আবেদনকারীর স্বাক্ষর')->assertSee('শুধুমাত্র অফিসের ব্যবহারের জন্য')
            ->assertSee(url('storage/avatars/face.jpg'), false)
            ->assertSee(route('admin.registrations.document', $applicant), false)
            ->assertDontSee('Plain#Secret1')->assertDontSee('private-otp')->assertDontSee('bot-trap')
            ->assertDontSee('private:documents');
    }

    public function test_private_image_and_pdf_previews_and_missing_document(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $applicant = $this->user();
        $admin = $this->user(['email' => 'admin@x.test', 'phone' => '01893572849', 'role' => 'admin']);
        $preview = route('admin.registrations.document-preview', $applicant);
        $this->actingAs($admin)->get($preview)->assertNotFound();
        $this->get(route('admin.registrations.index'))->assertOk()->assertSee(route('admin.registrations.print', $applicant));
        $path = 'documents/nid/scan.png';
        Storage::disk('public')->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a9qkAAAAASUVORK5CYII='));
        $applicant->update(['reg_data' => ['nid_file' => $path]]);
        $this->get($preview)->assertOk()->assertSee('এনআইডি প্রিন্ট');
        $this->get(route('admin.registrations.show', $applicant))->assertOk()->assertSee($preview);
        Storage::disk('public')->assertMissing($path);
        $this->get(route('admin.registrations.document', $applicant))->assertOk()->assertHeader('Content-Type', 'image/png');
        Storage::disk('local')->put('documents/nid/pages.pdf', "%PDF-1.4\n%%EOF");
        $applicant->update(['reg_data' => ['nid_file' => 'private:documents/nid/pages.pdf']]);
        $pdf = $this->get($preview)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('no-store', $pdf->headers->get('Cache-Control'));
        $this->assertStringContainsString('inline', $pdf->headers->get('Content-Disposition'));
        $this->put(route('admin.registrations.update', $applicant), [
            'name' => $applicant->name, 'email' => $applicant->email, 'phone' => $applicant->phone,
            'role' => 'buyer', 'reg_status' => 'approved', 'is_active' => true,
            'nid_file' => UploadedFile::fake()->image('replacement.jpg'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(PrivateDocs::isPrivate($applicant->fresh()->reg_data['nid_file']));
        $this->get($preview)->assertOk()->assertSee('এনআইডি প্রিন্ট');
        $this->get(route('admin.registrations.document', $applicant))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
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
