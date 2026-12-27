<?php

namespace Tests\Feature;

use App\Models\AppointmentLetter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppointmentLetterTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, array $extra = []): User
    {
        static $n = 0;
        $n++;

        return User::create($extra + ['name' => "ব্যবহারকারী {$n}", 'email' => "a{$n}@example.test", 'phone' => '0173000' . (1000 + $n),
            'password' => \Illuminate\Support\Facades\Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => $role, 'reg_type' => $role === 'seller' ? 'seller' : null,
            'reg_status' => 'approved', 'approved_at' => now(), 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function form(array $extra = []): array
    {
        return $extra + ['year' => '২০২৭', 'publisher' => 'পরীক্ষা প্রকাশনী', 'letter_date' => '2026-12-26', 'name' => 'প্রার্থী এক',
            'salutation' => 'জনাব', 'start_date' => '2027-02-01', 'end_date' => '2027-02-28', 'salary' => '১২,০০০', 'timing' => 'end',
            'commission_percent' => '২', 'signatory' => 'ব্যবস্থাপক', 'signatory_title' => 'পরিচালক', 'target' => '৫০,০০০ টাকার বিক্রি', 'arrive_minutes' => '৩০', 'then' => 'print'];
    }

    public function test_letter_is_prefilled_saved_and_printed_with_the_figures(): void
    {
        $admin = $this->user('admin');
        $seller = $this->user('seller', ['reg_data' => ['seller_type' => 'representative', 'father_name' => 'করিম', 'gender' => 'নারী']]);
        $seller->payPlan()->create(['effective_month' => now()->format('Y-m'), 'pay_type' => 'salary', 'monthly_salary' => 11000]);

        $this->actingAs($admin)->get(route('admin.registrations.appointment', $seller))->assertOk()
            ->assertSee('করিম')->assertSee('11000')->assertSee('{পারিশ্রমিক}');
        $this->get(route('admin.registrations.show', $seller))->assertSee(route('admin.registrations.appointment', $seller));

        $this->post(route('admin.registrations.appointment.save', $seller), $this->form())
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.registrations.appointment-print', $seller));

        $this->get(route('admin.registrations.appointment-print', $seller))->assertOk()
            ->assertSee('৳১২,০০০')->assertSee('বারো হাজার টাকা মাত্র')->assertSee('২% হারে কমিশন')->assertSee('৫০,০০০ টাকার বিক্রি পূরণ সাপেক্ষে')
            ->assertSee('(মোট ২৮ দিন)')->assertSee('১ ফেব্রুয়ারি ২০২৭')->assertDontSee('{শুরু}')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; img-src 'self' data:; style-src 'self'; script-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
    }

    public function test_wording_can_be_kept_for_later_letters(): void
    {
        $admin = $this->user('admin');
        [$one, $two] = [$this->user('seller'), $this->user('seller')];

        $this->actingAs($admin)->post(route('admin.registrations.appointment.save', $one),
            $this->form(['duties' => 'নতুন দায়িত্ব: <script>x</script> {সাল}', 'make_default' => '1']))->assertSessionHasNoErrors();

        $this->get(route('admin.registrations.appointment', $two))->assertSee('নতুন দায়িত্ব');
        $this->get(route('admin.registrations.appointment-print', $one))->assertSee('&lt;script&gt;x&lt;/script&gt; ২০২৭', false);
        $this->assertSame(2, AppointmentLetter::count());
    }

    public function test_candidate_accepts_and_only_then_the_administrator_appoints(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $admin = $this->user('admin');
        $candidate = $this->user('customer', ['reg_type' => 'seller', 'reg_status' => 'pending', 'approved_at' => null]);
        $appoint = route('admin.registrations.appoint', $candidate);
        $pay = ['monthly_salary' => 12000, 'commission_percent' => 2, 'monthly_target' => 50000];

        $this->actingAs($candidate)->get(route('appointment.mine'))->assertNotFound();
        $this->actingAs($admin)->post(route('admin.registrations.appointment.save', $candidate), $this->form())->assertSessionHasNoErrors();
        $this->post($appoint, $pay)->assertSessionHas('error');
        $this->assertSame('pending', $candidate->fresh()->reg_status);

        // saved is not released: nothing to read until preliminary approval
        $this->actingAs($candidate)->get(route('appointment.mine'))->assertNotFound();
        $this->actingAs($admin)->postJson(route('admin.registrations.status', $candidate), ['status' => 'preliminary'])
            ->assertOk()->assertJson(['reg_status' => 'pending']);
        $this->actingAs($candidate)->get(route('subadmin.dashboard'))->assertRedirect(route('pending.approval'));
        $this->actingAs($candidate)->get(route('my-account'))->assertOk()->assertSee(route('appointment.mine'));
        $this->get(route('appointment.mine'))->assertOk()->assertSee('সম্মতি জানাই')->assertSee('প্রার্থী এক');
        $letter = AppointmentLetter::where('user_id', $candidate->id)->first();
        $this->post(route('appointment.accept'), ['version' => $letter->version()])->assertSessionHasErrors('agree');
        $image = imagecreatetruecolor(600, 200);
        ob_start();
        imagepng($image);
        $signature = 'data:image/png;base64,' . base64_encode(ob_get_clean());

        $this->post(route('appointment.accept'), ['agree' => 1, 'version' => 'old', 'signature' => $signature])->assertSessionHasErrors('agree');
        $this->post(route('appointment.accept'), ['agree' => 1, 'version' => $letter->version()])->assertSessionHasErrors('signature');
        $this->post(route('appointment.accept'), ['agree' => 1, 'version' => $letter->version(), 'signature' => 'data:image/png;base64,' . base64_encode('<svg/>')])
            ->assertSessionHasErrors('signature');
        $this->post(route('appointment.accept'), ['agree' => 1, 'version' => $letter->version(), 'signature' => $signature])->assertSessionHasNoErrors();
        $letter = $letter->fresh();
        $this->assertNotNull($letter->consented_at);
        $verify = route('appointment.verify', $letter->verify_token);
        $this->get(route('appointment.mine'))->assertSee($signature, false)->assertSee('data:image/svg+xml;base64,', false);

        // the QR page tells nothing until the candidate's mobile number is given
        $this->get($verify)->assertOk()->assertDontSee('প্রার্থী এক')->assertDontSee($signature, false);
        $this->post($verify, ['phone' => '01999999999'])->assertSee('মেলেনি')->assertDontSee($signature, false);
        $this->post($verify, ['phone' => '+88' . $candidate->phone])->assertSee('প্রার্থী এক')->assertSee($signature, false);
        // consent alone opens nothing, and the candidate cannot appoint themselves
        $this->get(route('subadmin.dashboard'))->assertRedirect(route('pending.approval'));
        $this->post($appoint, $pay)->assertForbidden();

        // a changed letter has to be accepted again
        $this->actingAs($admin)->post(route('admin.registrations.appointment.save', $candidate), $this->form(['salary' => '13000']));
        $this->assertNull($letter->fresh()->consented_at);
        $this->actingAs($candidate)->post(route('appointment.accept'), ['agree' => 1, 'version' => $letter->fresh()->version(), 'signature' => $signature]);

        $this->actingAs($admin)->get(route('subadmin.dashboard', ['seller_id' => $candidate->id]))->assertOk()
            ->assertSee($appoint)->assertSee('প্রার্থী সম্মতি দিয়েছেন');
        $this->post($appoint, $pay)->assertSessionHasNoErrors()->assertSessionHas('success');
        $candidate->refresh();
        $this->assertSame(['seller', 'approved'], [$candidate->role, $candidate->reg_status]);
        $plan = $candidate->payPlan;
        $this->assertSame(['both', 12000.0, 2.0, 50000.0], [$plan->pay_type, $plan->monthly_salary, $plan->commission_percent, $plan->monthly_target]);
        $this->actingAs($candidate)->get(route('subadmin.dashboard'))->assertOk()->assertDontSee($appoint);
    }

    public function test_saving_an_unchanged_letter_keeps_the_signature(): void
    {
        $admin = $this->user('admin');
        $seller = $this->user('seller');
        $form = $this->form(['clauses' => "ক: এক\r\nখ: দুই"]);
        $this->actingAs($admin)->post(route('admin.registrations.appointment.save', $seller), $form)->assertSessionHasNoErrors();
        $letter = AppointmentLetter::where('user_id', $seller->id)->first();
        $letter->update(['consented_at' => now(), 'signature' => 'x']);
        $version = $letter->version();

        $this->post(route('admin.registrations.appointment.save', $seller), ['clauses' => "ক: এক\nখ: দুই", 'then' => 'stay'] + $form);
        $this->assertNotNull($letter->fresh()->consented_at);
        $this->assertSame($version, $letter->fresh()->version());

        $this->post(route('admin.registrations.appointment.save', $seller), ['salary' => '13000'] + $form);
        $this->assertNull($letter->fresh()->consented_at);
    }

    public function test_an_incomplete_letter_cannot_be_signed(): void
    {
        $admin = $this->user('admin');
        $candidate = $this->user('customer', ['reg_type' => 'seller', 'reg_status' => 'pending', 'approved_at' => null]);
        $this->actingAs($admin)->post(route('admin.registrations.appointment.save', $candidate),
            $this->form(['salary' => '', 'commission_percent' => '', 'signatory' => '']))->assertSessionHasNoErrors();
        $this->get(route('admin.registrations.appointment', $candidate))->assertSee('স্বাক্ষরকারী কর্তৃপক্ষের নাম');
        $this->postJson(route('admin.registrations.status', $candidate), ['status' => 'preliminary'])->assertOk();
        $letter = AppointmentLetter::where('user_id', $candidate->id)->first();

        $this->actingAs($candidate)->get(route('appointment.mine'))->assertOk()->assertDontSee('সম্মতি জানাই')->assertSee('এখনও সম্পূর্ণ হয়নি');
        $image = imagecreatetruecolor(600, 200);
        ob_start();
        imagepng($image);
        $this->post(route('appointment.accept'), ['agree' => 1, 'version' => $letter->version(),
            'signature' => 'data:image/png;base64,' . base64_encode(ob_get_clean())])->assertSessionHasErrors('agree');
        $this->assertNull($letter->fresh()->consented_at);
    }

    public function test_preview_saves_nothing_and_address_is_not_repeated(): void
    {
        $admin = $this->user('admin');
        $seller = $this->user('seller');

        $this->actingAs($admin)->post(route('admin.registrations.appointment.preview', $seller), $this->form(['name' => 'খসড়া নাম']))
            ->assertOk()->assertSee('খসড়া নাম')->assertSee('পূর্বরূপ');
        $this->assertSame(0, AppointmentLetter::count());
        $this->actingAs($seller)->post(route('admin.registrations.appointment.preview', $seller), $this->form())->assertForbidden();

        $this->assertSame('উত্তরা, ঢাকা', \App\Support\Appointment::address('উত্তরা, ঢাকা', null, 'ঢাকা'));
        $this->assertSame('ঢাকা রোড, কুমিল্লা, ঢাকা', \App\Support\Appointment::address('ঢাকা রোড, কুমিল্লা', null, 'ঢাকা'));
        $this->assertSame('বাড়ি ৫, উত্তরা, ঢাকা', \App\Support\Appointment::address('বাড়ি ৫', 'উত্তরা', 'ঢাকা'));
    }

    public function test_only_the_administrator_and_only_for_representatives(): void
    {
        $seller = $this->user('seller');
        $shop = $this->user('seller', ['reg_data' => ['seller_type' => 'business']]);

        $this->actingAs($seller)->get(route('admin.registrations.appointment', $seller))->assertForbidden();
        $this->actingAs($seller)->post(route('admin.registrations.appointment.save', $seller), $this->form())->assertForbidden();
        $admin = $this->user('admin');
        $this->actingAs($admin)->get(route('admin.registrations.appointment', $shop))->assertNotFound();
        $this->get(route('admin.registrations.appointment', $this->user('customer')))->assertNotFound();
        $this->post(route('admin.registrations.appointment.save', $seller), $this->form(['end_date' => '2027-01-01']))->assertSessionHasErrors('end_date');
        $this->assertSame(0, AppointmentLetter::count());
    }
}
