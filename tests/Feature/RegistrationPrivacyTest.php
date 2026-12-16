<?php

namespace Tests\Feature;

use App\Models\EventCampaign;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Registration numbers are sequential: a number alone must never open someone's card or check them in. */
class RegistrationPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private function approved(string $no = 'RSU-2026-001', string $phone = '01893572846'): EventRegistration
    {
        $c = EventCampaign::create([
            'title' => 'RSU', 'slug' => 'rsu', 'type' => 'writer', 'is_active' => true,
            'has_fee_or_donation' => false, 'fee_amount' => 0, 'custom_fields' => [],
            'form_settings' => ['is_writer_form' => true, 'requires_approval' => true],
        ]);

        return EventRegistration::create([
            'event_campaign_id' => $c->id, 'registration_number' => $no, 'name' => 'Secret Person',
            'phone' => $phone, 'status' => 'confirmed', 'form_data' => [],
        ]);
    }

    public function test_bare_number_opens_nothing(): void
    {
        $r = $this->approved();
        foreach (['/card/', '/rsu/card/', '/event/card/', '/coupon/', '/rsu/coupon/', '/pathagar/slip/', '/pathagar/acknowledgment/'] as $p) {
            $this->get($p . $r->registration_number)->assertForbidden()->assertDontSee('Secret Person');
        }
        $this->get('/event-registration/' . $r->registration_number . '/pdf')->assertForbidden();
        $this->post('/pathagar/acknowledgment/' . $r->registration_number, ['received_books_count' => 1, 'received_date' => '2026-01-01'])->assertForbidden();
        $this->getJson('/v/' . $r->registration_number)->assertForbidden()->assertJsonMissing(['phone' => $r->phone]);
        $this->assertSame('confirmed', $r->fresh()->status);
    }

    public function test_wrong_key_opens_nothing(): void
    {
        $r = $this->approved();
        $this->get('/card/' . $r->registration_number . '?k=000000000000')->assertForbidden();
        $this->get('/card/' . $r->registration_number . '?k[]=x')->assertForbidden();
    }

    public function test_keyed_link_opens_and_unlocks_session(): void
    {
        $r = $this->approved();
        $this->get($r->securedUrl())->assertOk()->assertSee('Secret Person');
        $this->get('/coupon/' . $r->registration_number)->assertOk();
    }

    public function test_phone_unlock(): void
    {
        $r = $this->approved();
        $this->post(route('event.registration.unlock', $r->registration_number), ['phone' => '01700000000', 'return_to' => '/card/' . $r->registration_number])
            ->assertSessionHas('error');
        $this->get('/card/' . $r->registration_number)->assertForbidden();

        $this->post(route('event.registration.unlock', $r->registration_number), ['phone' => '+8801893572846', 'return_to' => '//evil.example/x'])
            ->assertRedirect(url('/card/' . $r->registration_number));
        $this->get('/card/' . $r->registration_number)->assertOk();
    }

    public function test_owner_and_staff_open_without_key(): void
    {
        $r = $this->approved();
        $make = fn (string $n, string $phone) => User::create(['name' => $n, 'email' => strtolower($n) . '@x.test',
            'phone' => $phone, 'password' => 'Pw#2026long!', 'role' => 'buyer']);
        $owner = $make('Owner', '01893572848');
        $r->update(['user_id' => $owner->id]);
        $this->actingAs($owner)->get('/card/' . $r->registration_number)->assertOk();

        $other = $make('Other', '01893572849');
        $this->actingAs($other)->get('/card/' . $r->registration_number)->assertForbidden();
    }

    public function test_keys_differ_per_registration(): void
    {
        $a = $this->approved();
        $b = EventRegistration::create([
            'event_campaign_id' => $a->event_campaign_id, 'registration_number' => 'RSU-2026-002', 'name' => 'B',
            'phone' => '01893572847', 'status' => 'confirmed', 'form_data' => [],
        ]);
        $this->assertNotSame($a->accessKey(), $b->accessKey());
        $this->get('/card/RSU-2026-002?k=' . $a->accessKey())->assertForbidden();
    }
}
