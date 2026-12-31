<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PhoneNormalizer;
use App\Support\ProfileCompletion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Sign-up is two steps (account → verify); the rest of the profile is filled on My Account → KYC,
 * which says what is missing until it reaches 100%.
 */
class TwoStepSignupTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Zx9#Tq!mW4$vLr7';

    private function signUp(string $category, string $phone, string $email, array $extra = [])
    {
        $info = PhoneNormalizer::normalize($phone, '+880');

        return $this->withSession([
            'otp_verified_phone' => $info['local_phone'],
            'otp_verified_full_phone' => $info['formatted_phone'],
            'otp_verified_email' => $email,
        ])->postJson('/register/complete', array_merge([
            'name' => 'Rahim Uddin', 'email' => $email, 'phone' => $phone, 'country_code' => '+880',
            'password' => self::PASSWORD, 'category' => $category,
        ], $extra));
    }

    public function test_the_form_has_two_steps_and_no_profile_step(): void
    {
        $html = $this->get('/login?mode=register')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'id="panelCreateAccount"'));
        $this->assertStringContainsString('id="panelVerify"', $html);
        $this->assertStringContainsString('id="captchaInlineBox"', $html);                 // CAPTCHA sits in step 1
        $this->assertStringContainsString('autocomplete="one-time-code"', $html);           // the phone can fill the code
        foreach (['panelCaptcha', 'panelEmailOtp', 'panelAddMobile', 'panelCategoryAddress', 'regPasswordConfirmInput', 'bd-geo-data.js'] as $gone) {
            $this->assertStringNotContainsString($gone, $html, "$gone belongs to the old five-step form");
        }
    }

    public function test_the_captcha_is_a_real_picture_and_good_for_one_answer(): void
    {
        $got = $this->getJson('/auth/captcha/generate')->assertOk()->json();
        $this->assertStringStartsWith('data:image/png;base64,', $got['image']);        // an SVG would spell its letters out
        $code = \Illuminate\Support\Facades\Cache::get('captcha_challenge_' . $got['token'])['code'];
        $this->assertStringNotContainsString($code, base64_decode(substr($got['image'], 22)));

        $this->postJson('/auth/captcha/verify', ['captcha_token' => $got['token'], 'captcha_code' => 'WRONG1'])->assertStatus(422)->assertJsonStructure(['fresh_token', 'fresh_image']);
        $this->postJson('/auth/captcha/verify', ['captcha_token' => $got['token'], 'captcha_code' => $code])->assertStatus(422);

        $next = $this->getJson('/auth/captcha/generate')->json('token');
        $code = \Illuminate\Support\Facades\Cache::get('captcha_challenge_' . $next)['code'];
        $this->postJson('/auth/captcha/verify', ['captcha_token' => $next, 'captcha_code' => strtolower($code)])->assertOk()->assertJsonStructure(['proof_token']);
    }

    public function test_only_name_mobile_email_password_and_role_are_needed(): void
    {
        $this->signUp('author', '01839274611', 'writer@example.test')
            ->assertOk()->assertJson(['success' => true, 'redirect_url' => route('my-account', ['tab' => 'kyc'])]);

        $user = User::where('email', 'writer@example.test')->firstOrFail();
        $this->assertSame('author', $user->reg_type);
        $this->assertSame(User::STATUS_PENDING, $user->reg_status);
        $this->assertAuthenticatedAs($user);

        $this->signUp('buyer', '01839274612', 'reader@example.test')
            ->assertOk()->assertJsonPath('redirect_url', route('my-account', ['tab' => 'kyc']));
    }

    public function test_the_password_is_checked_before_any_code_is_sent(): void
    {
        $this->postJson('/register/check-password', ['password' => 'Password123!'])->assertOk()->assertJson(['ok' => false]);
        $this->postJson('/register/check-password', ['password' => 'Rahim#2024xQ', 'name' => 'Rahim Uddin'])->assertOk()->assertJson(['ok' => false]);
        $this->postJson('/register/check-password', ['password' => self::PASSWORD, 'name' => 'Rahim Uddin'])->assertOk()->assertJson(['ok' => true]);
    }

    public function test_outside_local_an_account_needs_the_solved_captcha(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, \App\Http\Middleware\VerifyCsrfToken::class]);

        $this->signUp('buyer', '01839274613', 'bot@example.test')
            ->assertStatus(422)->assertJson(['require_captcha' => true]);
        $this->assertSame(0, User::where('email', 'bot@example.test')->count());
    }

    public function test_every_role_can_reach_100_percent_on_the_kyc_page(): void
    {
        foreach (['buyer' => '01839274621', 'author' => '01839274622', 'publisher' => '01839274623', 'seller' => '01839274624'] as $role => $phone) {
            $user = User::create([
                'name' => 'Rahim', 'email' => "$role@example.test", 'phone' => $phone, 'password' => Hash::make(self::PASSWORD),
                'role' => 'customer', 'reg_type' => $role, 'reg_status' => $role === 'buyer' ? 'approved' : 'pending',
                'is_active' => true, 'phone_verified_at' => now(), 'email_verified_at' => now(),
            ]);
            $this->assertLessThan(100, ProfileCompletion::of($user)['percent'], "$role starts incomplete");

            $this->actingAs($user)->post(route('my-account.kyc.update'), [
                'requested_role' => $role, 'seller_type' => 'business', 'name_bn' => 'রহিম', 'district' => 'Dhaka', 'thana' => 'Mirpur', 'address' => 'Road 1',
                'bio' => 'Writes poems.', 'nid' => '1234567890', 'payout_account_type' => 'bkash', 'payout_account_details' => '01839274699',
                'publisher_name' => 'Rahim House', 'trade_license' => 'TL-PUB-1', 'shop_name' => 'Rahim Books', 'seller_trade_license' => 'TL-SHOP-1',
            ])->assertRedirect();
            $user->refresh()->forceFill(['avatar' => 'avatars/x.webp'])->save();

            $result = ProfileCompletion::of($user);
            $this->assertSame(100, $result['percent'], "$role reaches 100%: missing " . implode(', ', $result['missing']));
        }

        // each role keeps its own licence: the hidden other box does not wipe it
        $this->assertSame('TL-PUB-1', User::where('email', 'publisher@example.test')->first()->reg_data['trade_license']);
        $this->assertSame('TL-SHOP-1', User::where('email', 'seller@example.test')->first()->reg_data['trade_license']);
    }

    public function test_a_code_is_never_sent_back_to_the_browser(): void
    {
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('1001', 200)]);
        config(['app.debug' => true]);                                   // not even with debug switched on

        $sms = $this->postJson('/register/send-otp', ['phone' => '01839274641', 'country_code' => '+880']);
        $this->assertArrayNotHasKey('dev_otp', $sms->json());
        $code = (string) \Illuminate\Support\Facades\Cache::get('reg_otp_1839274641');
        $this->assertSame(6, strlen($code), 'a code was made');
        $this->assertStringNotContainsString($code, $sms->getContent());

        $mail = $this->postJson('/register/send-email-otp', ['email' => 'fresh@example.test']);
        $this->assertArrayNotHasKey('dev_otp', $mail->json());
    }

    public function test_the_account_page_lists_what_is_missing(): void
    {
        $user = User::create([
            'name' => 'Rahim', 'email' => 'list@example.test', 'phone' => '01839274631', 'password' => Hash::make(self::PASSWORD),
            'role' => 'customer', 'reg_type' => 'author', 'reg_status' => 'pending', 'is_active' => true, 'phone_verified_at' => now(),
        ]);

        $html = $this->actingAs($user)->get(route('my-account'))->assertOk()->getContent();
        foreach (['ছবি', 'ঠিকানা', 'বায়ো', 'NID', 'পেমেন্ট'] as $item) {
            $this->assertMatchesRegularExpression('~class="acc-chip" data-missing="[a-z]+"[^>]*>' . $item . '</button>~', $html);
        }
    }
}
