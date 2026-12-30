<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SafeError;
use App\Support\SafeSvg;
use App\Support\TwoStep;
use App\Services\ImageOptimizerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** The second step at login, and the doors that were closed together with it. */
class TwoStepLoginTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Zx9#Tq!mW4$vLr7';

    private function admin(array $extra = []): User
    {
        static $n = 0;
        $n++;

        return User::forceCreate($extra + ['name' => 'Gate Keeper', 'email' => "gate{$n}@example.test", 'phone' => '0171300' . (1000 + $n), 'password' => Hash::make(self::PASSWORD),
            'role' => 'admin', 'reg_type' => 'admin', 'reg_status' => 'approved', 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function now(string $secret): string
    {
        return TwoStep::code($secret, intdiv(now()->timestamp, 30));
    }

    public function test_the_codes_are_the_ones_every_authenticator_app_makes(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';                        // RFC 6238, key "12345678901234567890"
        $this->assertSame('287082', TwoStep::code($secret, intdiv(59, 30)));
        $this->assertSame('081804', TwoStep::code($secret, intdiv(1111111109, 30)));
        $this->assertSame('005924', TwoStep::code($secret, intdiv(1234567890, 30)));
    }

    public function test_nothing_changes_until_it_is_switched_on(): void
    {
        $this->actingAs($this->admin())->get(route('admin.profile'))->assertOk()->assertSee('দুই ধাপে লগইন');
        $this->get(route('two-step.show'))->assertRedirect(route('admin.dashboard'));
    }

    public function test_it_is_switched_on_with_the_password_and_a_code_from_the_app(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.profile.two-step.start'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post(route('admin.profile.two-step.confirm'), ['code' => '123456']);
        $this->assertFalse(TwoStep::on($admin->refresh()));

        $this->post(route('admin.profile.two-step.start'), ['password' => self::PASSWORD]);
        $secret = session('two_step_new');
        $this->get(route('admin.profile'))->assertOk()->assertSee($secret)->assertSee('<svg', false);
        $this->post(route('admin.profile.two-step.confirm'), ['code' => $this->now($secret)])->assertSessionHas('two_step_codes');

        $this->assertTrue(TwoStep::on($admin->refresh()));
        $this->assertCount(8, session('two_step_codes'));
        $raw = DB::table('users')->where('id', $admin->id)->first();
        $this->assertStringNotContainsString($secret, (string) $raw->two_step_secret);               // kept locked
        $this->assertArrayNotHasKey('two_step_secret', $admin->toArray());
        $this->get(route('admin.profile'))->assertOk()->assertDontSee($secret);                       // and never shown again
    }

    public function test_the_whole_site_waits_for_the_code_and_a_code_works_once(): void
    {
        $admin = $this->admin();
        $secret = TwoStep::newSecret();
        $spare = TwoStep::switchOn($admin, $secret);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertRedirect(route('two-step.show'));
        $this->get('/my-account')->assertRedirect(route('two-step.show'));
        $this->getJson(route('admin.dashboard'))->assertStatus(423);
        $this->post(route('admin.profile.two-step.off'), ['password' => self::PASSWORD])->assertRedirect(route('two-step.show'));
        $this->assertTrue(TwoStep::on($admin->refresh()));
        $this->get(route('two-step.show'))->assertOk();

        $this->post(route('two-step.check'), ['code' => '000000'])->assertSessionHasErrors('code');
        $code = $this->now($secret);
        $this->post(route('two-step.check'), ['code' => $code])->assertRedirect();
        $this->get(route('admin.profile'))->assertOk();

        $this->flushSession();
        $this->actingAs($admin->refresh())->post(route('two-step.check'), ['code' => $code])->assertSessionHasErrors('code');
        $this->post(route('two-step.check'), ['code' => strtolower($spare[0])])->assertSessionHasNoErrors();
        $this->flushSession();
        $this->actingAs($admin->refresh())->post(route('two-step.check'), ['code' => $spare[0]])->assertSessionHasErrors('code');
        $this->assertCount(7, $admin->refresh()->two_step_codes);
    }

    public function test_guessing_is_stopped(): void
    {
        $admin = $this->admin();
        $secret = TwoStep::newSecret();
        TwoStep::switchOn($admin, $secret);
        for ($i = 0; $i < 12; $i++) {
            TwoStep::accept($admin, '000000');
        }
        $this->assertFalse(TwoStep::accept($admin, $this->now($secret)));
    }

    public function test_a_trusted_device_is_asked_again_after_a_new_password(): void
    {
        $admin = $this->admin();
        $secret = TwoStep::newSecret();
        TwoStep::switchOn($admin, $secret);
        $cookie = $this->actingAs($admin)->post(route('two-step.check'), ['code' => $this->now($secret), 'trust' => 1])->getCookie('two_step_device');
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());

        $this->flushSession();
        $this->actingAs($admin)->withCookie('two_step_device', $cookie->getValue())->get(route('admin.profile'))->assertOk();
        $admin->forceFill(['password' => Hash::make('Another#9Pass!xQ')])->save();
        $this->flushSession();
        $this->actingAs($admin->refresh())->withCookie('two_step_device', $cookie->getValue())->get(route('admin.profile'))->assertRedirect(route('two-step.show'));
        $this->flushSession();
        $this->actingAs($admin)->withCookie('two_step_device', $admin->id . '|' . now()->addYear()->timestamp . '|made-up')->get(route('admin.profile'))->assertRedirect(route('two-step.show'));
    }

    public function test_the_server_command_opens_a_lost_phone(): void
    {
        $admin = $this->admin();
        TwoStep::switchOn($admin, TwoStep::newSecret());
        $this->artisan('login:two-step-off', ['email' => $admin->email])->assertSuccessful();
        $this->assertFalse(TwoStep::on($admin->refresh()));
    }

    public function test_a_wrong_password_says_nothing_about_the_owner(): void
    {
        $admin = $this->admin(['name' => 'Secret Name']);
        $known = $this->postJson('/login', ['email' => $admin->email, 'password' => 'nope-nope-1']);
        $known->assertStatus(422);
        $this->assertStringNotContainsString('Secret Name', $known->getContent());
        $this->assertStringNotContainsString(substr($admin->phone, -6), $known->getContent());
        $this->assertFalse($known->json('requires_otp'));
    }

    public function test_another_site_cannot_sign_a_person_out(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/logout', ['Sec-Fetch-Site' => 'cross-site']);
        $this->assertAuthenticatedAs($admin);
        $this->get('/logout');
        $this->assertGuest();
    }

    public function test_the_ip_list_is_really_saved_and_cannot_lock_its_owner_out(): void
    {
        $admin = $this->admin();
        $send = fn (string $list) => $this->actingAs($admin)->post(route('admin.profile.preferences'), ['ip_whitelist' => $list]);
        $send('not-an-ip')->assertSessionHas('error');
        $send('203.0.113.7')->assertSessionHas('error');
        $this->assertEmpty($admin->refresh()->ip_whitelist);
        $send('127.0.0.1, 203.0.113.7')->assertSessionHas('success');
        $this->assertSame('127.0.0.1,203.0.113.7', $admin->refresh()->ip_whitelist);
        $send('')->assertSessionHas('success');
        $this->assertEmpty($admin->refresh()->ip_whitelist);
    }

    public function test_failures_do_not_name_tables_or_paths(): void
    {
        $this->assertSame('মজুদ কম', SafeError::text(new \RuntimeException('মজুদ কম')));
        foreach ([new \PDOException('SQLSTATE[42S02]: users'), new \RuntimeException('open C:\\site\\.env failed'), new \RuntimeException('/home/shop/app/x.php missing'), new \TypeError('x')] as $e) {
            $this->assertStringContainsString('নম্বর', SafeError::text($e));
            $this->assertStringNotContainsString('users', SafeError::text($e));
        }
    }

    public function test_a_file_is_named_after_what_it_is(): void
    {
        $this->assertSame('png', ImageOptimizerService::extensionOf((string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')));
        try {
            $this->assertNotContains(ImageOptimizerService::extensionOf('<?php echo 1;'), ['php', 'phtml', 'html', 'svg']);
        } catch (\Throwable $e) {
            $this->assertInstanceOf(\InvalidArgumentException::class, $e);
        }
        $svg = (string) SafeSvg::clean('<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script><rect width="4" height="4"/></svg>');
        $this->assertStringContainsString('rect', $svg);
        $this->assertStringNotContainsString('alert', $svg);
    }

    public function test_answers_carry_the_new_headers_and_the_api_is_for_our_own_pages(): void
    {
        $page = $this->actingAs($this->admin())->get(route('admin.profile'));
        $page->assertHeader('Cross-Origin-Opener-Policy');
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('doubleclick', (string) $page->headers->get('Content-Security-Policy'));

        $this->get('/api/recent-orders', ['Origin' => 'https://evil.example']);
        $this->assertNotSame('*', $this->get('/api/recent-orders', ['Origin' => 'https://evil.example'])->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('https://evil.example', $this->get('/api/recent-orders', ['Origin' => 'https://evil.example'])->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_page_scripts_find_the_helper_they_lean_on(): void
    {
        $html = $this->actingAs($this->admin())->get(route('admin.profile'))->getContent();
        $this->assertStringContainsString('window.admEsc', $html);
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views/admin'))) as $file) {
            $text = str_ends_with((string) $file, '.blade.php') ? (string) file_get_contents((string) $file) : '';
            if (str_contains($text, 'admEsc(') && ! str_contains((string) $file, 'partials')) {
                $this->assertStringContainsString("@extends('layouts.admin')", $text, (string) $file);
            }
        }
    }
}
