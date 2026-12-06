<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PhoneNormalizer;
use App\Support\PhoneRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhoneRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_same_bangladeshi_number_written_any_way_is_one_number(): void
    {
        foreach (['01726976982', '1726976982', '8801726976982', '+8801726976982', '+88 017-2697-6982', '008801726976982', '881726976982', '০১৭২৬৯৭৬৯৮২'] as $raw) {
            $r = PhoneRules::check($raw, '+880');
            $this->assertTrue($r['ok'], $raw);
            $this->assertSame('+8801726976982', $r['e164'], $raw);
            $this->assertSame('01726976982', $r['local'], $raw);
        }
    }

    public function test_code_and_digit_conflicts_are_refused(): void
    {
        $cases = [
            ['017269769821', '+880', 'length'],   // extra digit: never trimmed into someone else's number
            ['0172697698', '+880', 'length'],
            ['01126976982', '+880', 'invalid'],   // no operator 011
            ['01726976982', '+91', 'mismatch'],   // BD number, India picked
            ['01726976982', '+44', 'mismatch'],
            ['98765', '+91', 'length'],
            ['+99912345', '+880', 'country'],
            ['', '+880', 'required'],
            ['01711111111', '+880', 'invalid'],   // placeholder digits
            ['01712345678', '+880', 'invalid'],
        ];
        foreach ($cases as [$raw, $code, $error]) {
            $r = PhoneRules::check($raw, $code);
            $this->assertFalse($r['ok'], "$raw $code");
            $this->assertSame($error, $r['error'], "$raw $code");
        }
    }

    public function test_a_number_with_its_own_code_picks_the_country(): void
    {
        $this->assertSame('+447911123874', PhoneRules::check('+447911123874', '+880')['e164']);
        $this->assertSame('+447911123874', PhoneRules::check('0044 7911 123874', '+880')['e164']);
        $this->assertSame('+447911123874', PhoneRules::check('07911123874', '+44')['e164']);
        $this->assertSame('+447911123874', PhoneRules::check('447911123874', '+44')['e164']); // code typed twice
        $this->assertSame('+886912847365', PhoneRules::check('+886912847365', '+880')['e164']); // not Bangladesh
    }

    public function test_the_normalizer_keeps_taiwan_apart_from_bangladesh(): void
    {
        $tw = PhoneNormalizer::normalize('+886912345678', '+886');
        $this->assertFalse($tw['is_bd']);
        $this->assertSame('+886', $tw['country_code']);
        $this->assertSame('+886912345678', $tw['formatted_phone']);

        $this->assertSame('+971', PhoneNormalizer::normalize('+971501234987', '+880')['country_code']);
        $this->assertTrue(PhoneNormalizer::normalize('+8801726976982')['is_bd']);
        $this->assertTrue(PhoneNormalizer::normalize('+881726976982')['is_bd']);
    }

    public function test_sign_up_endpoints_refuse_a_bad_number_and_store_one_form(): void
    {
        $this->postJson('/register/check-phone', ['phone' => '017269769821', 'country_code' => '+880'])
            ->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->postJson('/register/check-phone', ['phone' => '01726976982', 'country_code' => '+91'])
            ->assertStatus(422)->assertJsonPath('errors.phone.0', PhoneRules::MESSAGES['mismatch']);
        $this->postJson('/register/send-otp', ['phone' => '01711111111', 'country_code' => '+880'])
            ->assertStatus(422);

        $this->postJson('/register/check-phone', ['phone' => '+8801726976982', 'country_code' => '+880'])
            ->assertOk()->assertJsonPath('exists', false)->assertJsonPath('phone', '01726976982');
    }

    public function test_the_phone_check_does_not_reveal_who_owns_a_number(): void
    {
        User::create([
            'name' => 'Private Person', 'email' => 'owner@example.test', 'phone' => '01726976982',
            'password' => Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => 'customer', 'is_active' => true,
            'email_verified_at' => now(), 'phone_verified_at' => now(),
        ]);

        $res = $this->postJson('/register/check-phone', ['phone' => '1726976982', 'country_code' => '+880'])->assertOk();
        $this->assertTrue($res->json('exists'));
        $this->assertStringNotContainsString('Private Person', $res->getContent());
    }

    public function test_every_country_pattern_compiles_and_is_offered_in_the_forms(): void
    {
        foreach (PhoneRules::COUNTRIES as $code => $c) {
            $this->assertNotFalse(@preg_match('/^(?:' . $c[3] . ')$/', ''), $code);
        }
        $html = view('partials.country-code-options')->render();
        $this->assertSame(count(PhoneRules::COUNTRIES), substr_count($html, '<option'));
    }
}
