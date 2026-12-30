<?php

namespace Tests\Feature;

use App\Models\EventCampaign;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** One campaign's admin page: list, filters, windows, form studio, SMS count and who may do what. */
class EventCampaignPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Storage::fake('public');
        $this->admin = $this->person('admin', 1);
        $this->actingAs($this->admin);
    }

    private function person(string $role, int $n): User
    {
        return User::create(['name' => "P$n", 'email' => "p$n@x.test", 'phone' => '0171000' . str_pad($n, 4, '0', STR_PAD_LEFT), 'password' => Hash::make('x'), 'role' => $role,
            'reg_type' => $role === 'admin' ? 'admin' : 'buyer', 'reg_status' => 'approved', 'is_active' => true]);
    }

    private function campaign(array $more = []): EventCampaign
    {
        return EventCampaign::create($more + ['title' => 'নমুনা উৎসব', 'slug' => 'fest-' . uniqid(), 'type' => 'event', 'is_active' => true, 'has_fee_or_donation' => false, 'fee_amount' => 0, 'form_settings' => []]);
    }

    private function reg(EventCampaign $c, int $n, array $more = []): EventRegistration
    {
        return EventRegistration::create($more + ['event_campaign_id' => $c->id, 'registration_number' => "T-$n", 'name' => "Person $n", 'phone' => '01811' . str_pad($n, 6, '0', STR_PAD_LEFT),
            'status' => 'pending', 'payment_status' => 'free', 'district' => 'রংপুর', 'form_data' => ['perm_division' => 'রংপুর']]);
    }

    private function rows(EventCampaign $c, array $q): array
    {
        return $this->getJson(route('admin.event-campaigns.show', ['campaign' => $c->id, 'rows' => 1] + $q), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json();
    }

    public function test_every_kind_opens_with_its_own_parts_only(): void
    {
        foreach (['event', 'writer', 'library', 'scholarship'] as $type) {
            $c = $this->campaign(['type' => $type]);
            $r = $this->reg($c, random_int(1, 99999));
            $html = $this->get(route('admin.event-campaigns.show', $c->id))->assertOk()->getContent();
            $this->assertStringNotContainsString('src=""', $html);
            $this->assertStringNotContainsString('cdnjs.cloudflare.com/ajax/libs/cropperjs', $html);
            $this->assertSame($type === 'event' || $type === 'writer', str_contains($html, "/{$c->id}/coupons"), "$type coupons");
            $this->assertSame($type !== 'scholarship', str_contains($html, 'data-cp="card"'), "$type card");
            $this->assertStringNotContainsString('id="editRegModal', $html, 'windows are fetched, not printed with the page');
            foreach (['geo', 'littlemag', 'form', 'card'] as $tab) {
                $this->get(route('admin.event-campaigns.tab', [$c->id, $tab]))->assertOk()->assertDontSee('src=""', false);
            }
            $this->get(route('admin.event-campaigns.registrations.dialogs', $r->id))->assertOk()->assertSee("smsModal{$r->id}", false);
        }
    }

    public function test_the_approved_count_and_its_filter_mean_the_same_people(): void
    {
        $c = $this->campaign();
        foreach (['confirmed', 'approved', 'selected', 'attended', 'pending', 'rejected'] as $i => $s) {
            $this->reg($c, $i + 1, ['status' => $s]);
        }
        $all = $this->rows($c, []);
        $this->assertSame('৪', $all['counts']['confirmed']);
        $this->assertSame(4, $this->rows($c, ['status' => 'confirmed'])['total']);
        $this->assertStringContainsString('উপস্থিত', $all['rows']);
    }

    public function test_search_looks_at_everyone_and_treats_percent_as_a_letter(): void
    {
        $c = $this->campaign();
        for ($i = 1; $i <= 30; $i++) {
            $this->reg($c, $i);
        }
        $this->reg($c, 99, ['name' => '100% Pathok']);
        $this->assertSame(1, $this->rows($c, ['search' => 'T-1', 'per_page' => 10, 'sort' => 'oldest'])['total'] > 0 ? 1 : 0);
        $this->assertSame(1, $this->rows($c, ['search' => '%'])['total']);
        $this->assertSame(1, $this->rows($c, ['search' => '০১৮১১০০০০৩০'])['total'], 'Bangla digits');
    }

    public function test_an_answer_goes_once_and_sms_only_when_ticked(): void
    {
        $c = $this->campaign();
        $r = $this->reg($c, 1);
        $url = route('admin.event-campaigns.registrations.toggle-approval', $r->id);
        $this->postJson($url, ['status' => 'confirmed', 'send_sms' => 0])->assertOk()->assertJson(['status' => 'confirmed', 'sms' => false]);
        $this->postJson($url, ['status' => 'confirmed', 'send_sms' => 1])->assertOk()->assertJson(['sms' => false]);
        $r->update(['status' => 'attended']);
        $this->postJson($url, ['status' => 'confirmed', 'send_sms' => 1])->assertJson(['status' => 'attended', 'sms' => false]);
    }

    public function test_group_sms_counts_before_it_sends_and_refuses_an_unknown_tag(): void
    {
        $c = $this->campaign();
        $this->reg($c, 1, ['status' => 'confirmed']);
        $this->reg($c, 2, ['status' => 'attended', 'phone' => '01811000001']);
        $this->reg($c, 3);
        $url = route('admin.event-campaigns.broadcast-sms', $c->id);
        $this->postJson($url, ['message' => '{name} স্বাগত', 'target_group' => 'confirmed', 'avoid_duplicate_phone' => 1, 'dry_run' => 1])
            ->assertOk()->assertJson(['recipients' => 1, 'repeated' => 1])->assertJsonPath('sample', fn ($s) => str_contains($s, 'Person') && !str_contains($s, '{'));
        $this->postJson($url, ['message' => 'স্থান {venue}', 'target_group' => 'all', 'dry_run' => 1])->assertStatus(422);
        $this->postJson($url, ['message' => 'x', 'target_group' => 'filtered', 'search' => 'Person 3', 'dry_run' => 1])->assertJson(['recipients' => 1]);
        Http::assertNothingSent();
    }

    public function test_the_studio_can_turn_every_switch_off_and_the_library_form_follows_it(): void
    {
        $c = $this->campaign(['type' => 'library', 'slug' => 'pathagar']);
        $off = array_fill_keys(['form_notice_active', 'enable_intl_address', 'enable_magazine', 'enable_literary_info', 'enable_notable_books', 'enable_signature', 'requires_approval', 'is_active'], 0);
        $this->postJson(route('admin.event-campaigns.form-customizer', $c->id), array_map(fn () => 1, $off))->assertOk();
        $this->postJson(route('admin.event-campaigns.form-customizer', $c->id), $off)->assertOk();
        $fs = $c->fresh()->form_settings;
        foreach (['form_notice_active', 'enable_intl_address', 'enable_magazine', 'enable_literary_info', 'enable_notable_books', 'enable_signature', 'requires_approval'] as $k) {
            $this->assertEmpty($fs[$k] ?? false, $k);
        }
        $this->assertFalse($c->fresh()->is_active);

        $this->postJson(route('admin.event-campaigns.form-customizer', $c->id), ['is_active' => 1, 'form_venue' => 'স্থান: মিলনায়তন', 'form_notice_active' => 1, 'form_notice_text' => 'শেষ দিন কাল',
            'theme_color' => '#7c3aed', 'categories' => json_encode(['গ্রামের পাঠাগার']), 'logo_width' => 160, 'logo_height' => 70, 'logo_image' => UploadedFile::fake()->image('l.png', 320, 140)])->assertOk();
        $logo = $c->fresh()->formLogoUrl();
        $this->assertNotNull($logo);
        $this->actingAs($this->person('customer', 7))->get('/pathagar')->assertOk()
            ->assertSee('স্থান: মিলনায়তন')->assertSee('শেষ দিন কাল')->assertSee('--lib-primary: #7c3aed', false)->assertSee('গ্রামের পাঠাগার')->assertSee($logo, false)->assertSee('width: 160px; height: 70px', false);
    }

    public function test_an_old_address_leads_to_the_new_one_and_a_site_address_is_refused(): void
    {
        $c = $this->campaign(['slug' => 'boi-mela']);
        $url = route('admin.event-campaigns.update-title', $c->id);
        $this->patchJson($url, ['title' => 'মেলা', 'slug' => 'cart'])->assertStatus(422);
        $this->patchJson($url, ['title' => 'মেলা', 'slug' => 'boi-mela-26'])->assertOk();
        $this->get('/boi-mela')->assertRedirect();
        $this->followingRedirects()->get('/boi-mela')->assertOk();
    }

    public function test_adding_someone_by_hand_keeps_the_seats_and_the_phone_unproven(): void
    {
        $c = $this->campaign(['max_participants' => 1]);
        $url = route('admin.event-campaigns.registrations.store', $c->id);
        $this->postJson($url, ['name' => 'A', 'phone' => '01911000001'])->assertOk();
        $this->postJson($url, ['name' => 'B', 'phone' => '01911000002'])->assertStatus(422);
        $this->postJson($url, ['name' => 'B', 'phone' => '01911000002', 'over_limit' => 1])->assertOk();
        $this->postJson($url, ['name' => 'B again', 'phone' => '01911000002', 'over_limit' => 1])->assertStatus(422);
        $this->assertNull(User::where('phone', '01911000001')->first()->phone_verified_at);
    }

    public function test_the_list_file_follows_the_filters_and_cannot_run_a_formula(): void
    {
        $c = $this->campaign();
        $this->reg($c, 1, ['name' => '=HYPERLINK("x")']);
        $this->reg($c, 2, ['name' => 'Karim']);
        $csv = $this->get(route('admin.event-campaigns.export', ['campaign' => $c->id, 'type' => 'list', 'search' => 'HYPER']))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Karim', $csv);
        $this->assertDoesNotMatchRegularExpression('/(^|,|")=HYPER/m', $csv);
    }

    public function test_deleting_a_campaign_with_people_needs_their_number(): void
    {
        $c = $this->campaign();
        $this->reg($c, 1);
        $this->delete(route('admin.event-campaigns.destroy', $c->id))->assertSessionHas('error');
        $this->delete(route('admin.event-campaigns.destroy', $c->id), ['confirm_count' => '১'])->assertSessionMissing('error');
        $this->assertSoftDeleted($c);
    }

    public function test_a_customer_reaches_none_of_it(): void
    {
        $c = $this->campaign();
        $r = $this->reg($c, 1);
        $this->actingAs($this->person('customer', 5));
        foreach ([route('admin.event-campaigns.show', $c->id), route('admin.event-campaigns.tab', [$c->id, 'form']), route('admin.event-campaigns.registrations.dialogs', $r->id)] as $url) {
            $this->assertNotSame(200, $this->get($url)->getStatusCode(), $url);
        }
        $this->assertNotSame(200, $this->postJson(route('admin.event-campaigns.registrations.toggle-approval', $r->id), ['status' => 'confirmed'])->getStatusCode());
        $this->assertSame('pending', $r->fresh()->status);
    }
}
