<?php

namespace Tests\Feature;

use App\Models\AppointmentLetter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppointmentLetterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // the letters below are for the fair of February 2027
        $this->travelTo('2026-12-26 10:00:00');
    }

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
            'commission_percent' => '২', 'signatory' => 'ব্যবস্থাপক', 'signatory_title' => 'পরিচালক', 'monthly_target' => '৫০,০০০', 'target_rule' => 'required',
            'arrive_minutes' => '৩০', 'father' => 'করিম', 'address' => 'মিরপুর, ঢাকা', 'phone' => '01730009999', 'name_ok' => '1', 'then' => 'print'];
    }

    /** a drawn line on a transparent box, as the browser sends it */
    private function signature(int $shift = 0): string
    {
        $image = imagecreatetruecolor(1200, 400);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagesetthickness($image, 8);
        imageline($image, 100, 300, 600 + $shift, 80, imagecolorallocate($image, 11, 31, 77));
        imageline($image, 600 + $shift, 80, 1000, 320, imagecolorallocate($image, 11, 31, 77));
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,' . base64_encode(ob_get_clean());
    }

    private function candidate(): User
    {
        return $this->user('customer', ['reg_type' => 'seller', 'reg_status' => 'pending', 'approved_at' => null]);
    }

    private function letterOf(User $user): AppointmentLetter
    {
        return AppointmentLetter::where('user_id', $user->id)->firstOrFail();
    }

    /** saved, sent and signed */
    private function signedLetter(User $admin, User $candidate, array $extra = []): AppointmentLetter
    {
        $this->actingAs($admin)->post(route('admin.registrations.appointment.save', $candidate), $this->form(['then' => 'release'] + $extra))->assertSessionHasNoErrors();
        $this->actingAs($candidate->fresh())->post(route('appointment.accept'), ['agree' => 1, 'version' => $this->letterOf($candidate)->version(), 'signature' => $this->signature()])
            ->assertSessionHasNoErrors();

        return $this->letterOf($candidate);
    }

    private function issued(User $admin, User $candidate): void
    {
        $this->actingAs($admin)->post(route('admin.registrations.appointment.issue', $candidate),
            ['version' => $this->letterOf($candidate)->version(), 'signature' => $this->signature(40)])->assertSessionHasNoErrors();
    }

    public function test_save_and_send_is_one_step_and_needs_a_complete_letter(): void
    {
        [$admin, $candidate] = [$this->user('admin'), $this->candidate()];
        $save = route('admin.registrations.appointment.save', $candidate);
        $this->actingAs($admin)->post($save, $this->form(['then' => 'release', 'signatory' => '']))->assertSessionHasErrors('release');
        $this->assertSame(0, AppointmentLetter::count());
        $this->post($save, $this->form(['then' => 'release']))->assertSessionHasNoErrors();
        $this->assertNotNull($this->letterOf($candidate)->released_at);
        $this->assertSame('pending', $candidate->fresh()->reg_status);
        $this->actingAs($candidate->fresh())->get(route('appointment.mine'))->assertOk()->assertSee('নাম লিখে স্বাক্ষর')->assertDontSee('কপি অফিসে জমা');
        $this->assertNotNull($this->letterOf($candidate)->viewed_at);

        // somebody already working gets the letter and keeps their account as it is
        $seller = $this->user('seller');
        $this->actingAs($admin)->post(route('admin.registrations.appointment.save', $seller), $this->form(['then' => 'release']))->assertSessionHasNoErrors();
        $this->assertSame(['seller', 'approved'], [$seller->fresh()->role, $seller->fresh()->reg_status]);
        $this->actingAs($seller->fresh())->get(route('appointment.mine'))->assertOk();

        // a rejected application is not reopened by sending a letter
        $gone = $this->user('customer', ['reg_type' => 'seller', 'reg_status' => 'rejected']);
        $this->actingAs($admin)->post(route('admin.registrations.appointment.save', $gone), $this->form(['then' => 'release']))->assertSessionHasErrors('release');
        $this->assertSame('rejected', $gone->fresh()->reg_status);
    }

    public function test_monthly_salary_with_a_share_after_the_target_is_saved(): void
    {
        [$admin, $seller] = [$this->user('admin'), $this->user('seller')];
        $save = route('admin.registrations.appointment.save', $seller);
        // no way of address is known for this person: that must not stop the saving
        $this->actingAs($admin)->get(route('admin.registrations.appointment', $seller))->assertOk()->assertSee('id="apQuickPay"', false)->assertSee('id="apBlocked"', false)->assertDontSee('<option value=""', false);
        $pay = ['timing' => 'monthly', 'salary' => '১০,০০০', 'monthly_target' => '৫০,০০০', 'commission_percent' => '২%', 'commission_base' => 'sales', 'target_rule' => 'required', 'then' => 'stay'];
        $this->post($save, $this->form(['target_bonus' => '২%'] + $pay))->assertSessionHasErrors('target_bonus');
        $this->assertSame(0, AppointmentLetter::count());
        $this->post($save, $this->form($pay))->assertSessionHasNoErrors()->assertSessionHas('success');
        $data = $this->letterOf($seller)->data;
        $this->assertSame(['10000', '50000', '2', 'required'], [$data['salary'], $data['monthly_target'], $data['commission_percent'], $data['target_rule']]);
        $this->assertStringContainsString('২% হারে কমিশন', \App\Support\Appointment::paySentence($data));
    }

    public function test_the_letter_names_the_target_the_stall_shares(): void
    {
        [$admin, $seller] = [$this->user('admin'), $this->user('seller')];
        $save = route('admin.registrations.appointment.save', $seller);
        $this->actingAs($admin)->get(route('admin.registrations.appointment', $seller))->assertOk()->assertSee('name="team_target"', false);
        $this->post($save, $this->form(['kind' => 'fair', 'team_target' => '১,০০,০০০', 'then' => 'stay']))->assertSessionHasNoErrors();
        $data = $this->letterOf($seller)->data;
        $this->assertSame('100000', $data['team_target']);
        $this->assertStringContainsString('স্টলের সবার মোট ৳১০০,০০০ বিক্রি', \App\Support\Appointment::paySentence($data));
        $this->post($save, $this->form(['kind' => 'fair', 'team_target' => '5000', 'monthly_target' => '', 'then' => 'stay']))->assertSessionHasErrors('team_target');
        unset($data['team_target']);   // a letter written before says nothing of it
        $this->assertStringNotContainsString('সবার মোট', \App\Support\Appointment::paySentence($data));
    }

    public function test_a_changed_letter_keeps_the_signed_one_and_its_old_paper_is_known_as_old(): void
    {
        [$admin, $candidate] = [$this->user('admin'), $this->candidate()];
        $letter = $this->signedLetter($admin, $candidate);
        [$token, $code, $ink] = [$letter->verify_token, $letter->fingerprint(), $letter->signature];
        $this->post(route('appointment.verify', $token), ['phone' => $candidate->phone])->assertSee($code)->assertSee('চূড়ান্ত অনুমোদন বাকি');

        $this->actingAs($admin)->post(route('admin.registrations.appointment.save', $candidate), $this->form(['salary' => '15000', 'confirm_resign' => 1]))->assertSessionHasNoErrors();
        $letter = $this->letterOf($candidate);
        $this->assertSame([2, null, null], [$letter->revision, $letter->verify_token, $letter->signature]);
        $this->get(route('admin.registrations.appointment', $candidate))->assertOk()->assertSee($code)->assertSee('/সং-২');
        $old = $letter->versions()->first();
        $this->assertSame(['changed', ['salary']], [$old->reason, $old->changes]);
        $this->get(route('admin.registrations.appointment.old', [$candidate, $old]))->assertOk()->assertSee('৳১২,০০০')->assertSee($ink, false)->assertSee('পুরোনো সংস্করণ');
        $this->get(route('admin.registrations.appointment.old', [$candidate, 999]))->assertNotFound();
        $this->get(route('appointment.verify', $token))->assertOk()->assertSee('পুরোনো')->assertDontSee('প্রার্থী এক');
        $this->get(route('appointment.verify', str_repeat('a', 40)))->assertNotFound();
        $this->actingAs($candidate->fresh())->get(route('admin.registrations.appointment.old', [$candidate, $old]))->assertForbidden();
    }

    public function test_the_authority_signs_digitally_and_the_signature_belongs_to_the_text(): void
    {
        [$admin, $candidate] = [$this->user('admin'), $this->candidate()];
        $issue = route('admin.registrations.appointment.issue', $candidate);
        $this->actingAs($admin)->post(route('admin.registrations.appointment.save', $candidate), $this->form())->assertSessionHasNoErrors();
        $version = $this->letterOf($candidate)->version();
        $blank = imagecreatetruecolor(1200, 400);
        ob_start();
        imagepng($blank);
        $this->post($issue, ['version' => $version, 'signature' => 'data:image/png;base64,' . base64_encode(ob_get_clean())])->assertSessionHasErrors('signature');
        $this->post($issue, ['version' => 'old', 'signature' => $this->signature()])->assertSessionHasErrors('signature');
        $this->post($issue, ['version' => $version, 'signature' => $this->signature(), 'keep' => 1])->assertSessionHasNoErrors();
        $ink = $this->letterOf($candidate)->issuer_signature;
        $this->get(route('admin.registrations.appointment-print', $candidate))->assertSee($ink, false)->assertSee('ডিজিটাল স্বাক্ষর');

        // another text needs the signature again; the kept one makes that one press
        $this->post(route('admin.registrations.appointment.save', $candidate), $this->form(['salary' => '15000']));
        $this->assertNull($this->letterOf($candidate)->issuer_signature);
        $this->post($issue, ['version' => $this->letterOf($candidate)->version(), 'source' => 'kept'])->assertSessionHasNoErrors();
        $this->assertSame($ink, $this->letterOf($candidate)->issuer_signature);
        $this->post($issue, ['source' => 'remove']);
        $this->assertNull($this->letterOf($candidate)->issuer_signature);

        // a photo of a signature on paper: the paper goes, the ink stays
        $photo = imagecreatetruecolor(800, 300);
        imagefill($photo, 0, 0, imagecolorallocate($photo, 246, 244, 240));
        imagesetthickness($photo, 6);
        imageline($photo, 100, 200, 700, 80, imagecolorallocate($photo, 20, 20, 60));
        ob_start();
        imagejpeg($photo);
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('sign.jpg', ob_get_clean());
        $this->post($issue, ['version' => $this->letterOf($candidate)->version(), 'signature_file' => $file])->assertSessionHasNoErrors();
        $image = imagecreatefromstring(base64_decode(substr($this->letterOf($candidate)->issuer_signature, 22)));
        $this->assertSame(127, (imagecolorat($image, 5, 5) >> 24) & 127);
        // the wording for later letters is still there beside the kept signature
        $this->get(route('admin.registrations.appointment', $this->candidate()))->assertOk()->assertSee('{পারিশ্রমিক}');
        $this->actingAs($candidate->fresh())->post($issue, ['version' => 'x', 'signature' => $this->signature()])->assertForbidden();
    }

    public function test_the_candidate_can_ask_instead_of_signing(): void
    {
        [$admin, $candidate] = [$this->user('admin'), $this->candidate()];
        $this->actingAs($admin)->post(route('admin.registrations.appointment.save', $candidate), $this->form(['then' => 'release']));
        $this->actingAs($candidate->fresh())->post(route('appointment.ask'), ['note' => ''])->assertSessionHasErrorsIn('ask', 'note');
        $this->post(route('appointment.ask'), ['note' => 'বাবার নাম ভুল আছে <b>'])->assertSessionHasNoErrors();
        $this->get(route('appointment.mine'))->assertSee('বাবার নাম ভুল আছে &lt;b&gt;', false);
        $this->actingAs($admin)->get(route('admin.registrations.appointment', $candidate))->assertSee('বাবার নাম ভুল আছে');
        $this->post(route('admin.registrations.appointment.request-done', $candidate))->assertRedirect();
        $this->assertNull($this->letterOf($candidate)->request_at);
    }

    public function test_verification_says_when_an_appointment_no_longer_stands(): void
    {
        [$admin, $candidate] = [$this->user('admin'), $this->candidate()];
        $verify = route('appointment.verify', $this->signedLetter($admin, $candidate)->verify_token);
        $this->issued($admin, $candidate);
        $see = fn () => $this->post($verify, ['phone' => $candidate->phone]);
        $candidate->update(['reg_status' => 'rejected']);
        $see()->assertSee('নিয়োগ বাতিল করা হয়েছে')->assertDontSee('অপেক্ষায়');
        $candidate->update(['reg_status' => 'approved', 'is_active' => false]);
        $see()->assertSee('অ্যাকাউন্ট এখন বন্ধ');
        $candidate->update(['is_active' => true]);
        $see()->assertSee('নিয়োগ অনুমোদিত');
        $this->travelTo('2027-03-05');
        $see()->assertSee('মেয়াদ শেষ হয়েছে');
    }

    public function test_an_expired_letter_and_a_stale_form_are_refused(): void
    {
        [$admin, $candidate] = [$this->user('admin'), $this->candidate()];
        $save = route('admin.registrations.appointment.save', $candidate);
        $this->actingAs($admin)->post($save, $this->form(['then' => 'release', 'base_version' => 'new']))->assertSessionHasNoErrors();
        $version = $this->letterOf($candidate)->version();
        $this->post($save, $this->form(['salary' => '1', 'base_version' => 'new']))->assertSessionHasErrors('base_version');
        $this->post($save, $this->form(['salary' => '9000', 'base_version' => $version]))->assertSessionHasNoErrors();
        $this->assertSame('9000', $this->letterOf($candidate)->data['salary']);

        $this->travelTo('2027-03-05');
        $this->actingAs($candidate->fresh())->get(route('appointment.mine'))->assertOk()->assertDontSee('সম্মতি জানাই');
        $this->post(route('appointment.accept'), ['agree' => 1, 'version' => $this->letterOf($candidate)->version(), 'signature' => $this->signature()])->assertSessionHasErrors('agree');
    }

    public function test_wrong_input_is_named_in_bangla_and_the_preview_does_not_leave_its_window(): void
    {
        [$admin, $candidate] = [$this->user('admin'), $this->candidate()];
        $save = route('admin.registrations.appointment.save', $candidate);
        foreach (['phone' => '01712', 'year' => '২৭', 'start_date' => '2026-02-01', 'letter_date' => '2027-04-01', 'salary' => '12000.50', 'commission_percent' => '120',
            'clauses' => 'মেয়াদ: {সালল} পর্যন্ত', 'salutation' => 'মিস্টার', 'arrive_minutes' => 'আধা'] as $field => $value) {
            $this->actingAs($admin)->post($save, $this->form([$field => $value]))->assertSessionHasErrors($field);
            $this->assertDoesNotMatchRegularExpression('/[A-Za-z]{3,}/', session('errors')->first($field), $field);
        }
        $this->post($save, $this->form(['phone' => '+৮৮ ০১৭১২-৩৪৫৬৭৮', 'salary' => '৳১২,০০০/-']))->assertSessionHasNoErrors();
        $this->assertSame(['+88 01712-345678', '12000'], [$this->letterOf($candidate)->data['phone'], $this->letterOf($candidate)->data['salary']]);
        $this->post(route('admin.registrations.appointment.preview', $candidate), $this->form(['end_date' => '2027-01-01']))->assertOk()->assertSee('শুরুর তারিখের আগে');
    }

    public function test_a_letter_signed_on_the_earlier_form_keeps_its_sentences(): void
    {
        [$admin, $candidate] = [$this->user('admin'), $this->candidate()];
        $letter = $this->signedLetter($admin, $candidate);
        $letter->update(['data' => array_diff_key($letter->data, array_flip(\App\Support\Appointment::OWN_NOTES) + ['father' => 1, 'mother' => 1, 'kind' => 1, 'event' => 1]) + ['guardian' => 'করিম / ']]);
        $this->actingAs($admin)->get(route('admin.registrations.appointment-print', $candidate))->assertSee('একটি কপি অফিসে জমা')->assertSee('মেলা শেষে আপনাকে এককালীন')->assertSee('পিতা/মাতা: করিম');
        // saving it as it is does not touch the signature
        $this->post(route('admin.registrations.appointment.save', $candidate), $this->form())->assertSessionHasNoErrors();
        $this->assertNotNull($this->letterOf($candidate)->consented_at);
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
            ->assertSee('৳১২,০০০')->assertSee('বারো হাজার টাকা মাত্র')->assertSee('মাসে ৳৫০,০০০ আদায়ের টার্গেট পূরণ সাপেক্ষে আপনার বিক্রির আদায় হওয়া টাকার ওপর ২% হারে কমিশন')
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
        $candidate->update(['avatar' => 'a.webp', 'reg_data' => ['nid_file' => 'n.webp']]);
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
        $signature = $this->signature();

        $this->post(route('appointment.accept'), ['agree' => 1, 'version' => 'old', 'signature' => $signature])->assertSessionHasErrors('agree');
        $this->post(route('appointment.accept'), ['agree' => 1, 'version' => $letter->version()])->assertSessionHasErrors('signature');
        $this->post(route('appointment.accept'), ['agree' => 1, 'version' => $letter->version(), 'signature' => 'data:image/png;base64,' . base64_encode('<svg/>')])
            ->assertSessionHasErrors('signature');
        $this->post(route('appointment.accept'), ['agree' => 1, 'version' => $letter->version(), 'signature' => $signature])->assertSessionHasNoErrors();
        $letter = $letter->fresh();
        $this->assertNotNull($letter->consented_at);
        $drawn = $signature;
        $signature = $letter->signature;      // redrawn by the site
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
        $this->actingAs($admin)->post(route('admin.registrations.appointment.save', $candidate), $this->form(['salary' => '13000']))->assertSessionHasErrors('confirm_resign');
        $this->assertNotNull($letter->fresh()->consented_at);
        $this->post(route('admin.registrations.appointment.save', $candidate), $this->form(['salary' => '13000', 'confirm_resign' => 1]))->assertSessionHasNoErrors();
        $this->assertNull($letter->fresh()->consented_at);
        $this->actingAs($candidate)->post(route('appointment.accept'), ['agree' => 1, 'version' => $letter->fresh()->version(), 'signature' => $drawn]);

        $this->actingAs($admin)->get(route('subadmin.dashboard', ['seller_id' => $candidate->id]))->assertOk()
            ->assertDontSee('action="' . $appoint . '"', false)->assertSee('প্রার্থী স্বাক্ষর করেছেন')->assertSee('কর্তৃপক্ষের স্বাক্ষর এখনও বসেনি');
        $this->post($appoint, ['monthly_salary' => 13000] + $pay)->assertSessionHas('error');
        $this->patchJson(route('admin.registrations.approve', $candidate))->assertStatus(422);
        $this->issued($admin, $candidate);
        $this->get(route('subadmin.dashboard', ['seller_id' => $candidate->id]))->assertOk()->assertSee($appoint);
        // the pay that starts has to be the pay that was signed
        $this->post($appoint, $pay)->assertSessionHas('error');
        $this->assertSame('pending', $candidate->fresh()->reg_status);
        $this->post($appoint, ['monthly_salary' => 13000] + $pay)->assertSessionHasNoErrors()->assertSessionHas('success');
        $candidate->refresh();
        $this->assertSame(['seller', 'approved'], [$candidate->role, $candidate->reg_status]);
        $plan = $candidate->payPlan;
        $this->assertSame(['both', 13000.0, 2.0, 50000.0], [$plan->pay_type, $plan->monthly_salary, $plan->commission_percent, $plan->monthly_target]);
        $this->actingAs($candidate)->get(route('subadmin.dashboard'))->assertOk()->assertDontSee($appoint);
        // one sum for February, nothing before and nothing after
        $this->assertSame(['term', '2027-02-01', '2027-02-28', '2026-12'], [$plan->salary_mode, $plan->start_date->toDateString(), $plan->end_date->toDateString(), $plan->effective_month]);
        $this->assertSame(0.0, $plan->monthSummary('2026-12')['salary']);
        $this->travelTo('2027-04-10');
        $salary = array_map(fn ($m) => $m['salary'], \App\Models\SellerPayPlan::history($candidate->id));
        $this->assertSame([13000.0, 13000.0, 0.0], [array_sum($salary), $salary['2027-02'], $salary['2027-03']]);
        $this->actingAs($admin)->get(route('admin.registrations.appointment', $candidate))->assertOk()->assertSee('নিয়োগের মেয়াদ শেষ হয়েছে');
    }

    /** an appointed representative, letter and pay in force */
    private function appointed(User $admin, array $form = []): User
    {
        \Illuminate\Support\Facades\Mail::fake();
        $candidate = $this->candidate();
        $this->signedLetter($admin, $candidate, $form);
        $this->issued($admin, $candidate);
        $this->post(route('admin.registrations.appoint', $candidate), ['papers_later' => 1])->assertSessionHas('success');

        return $candidate->fresh();
    }

    public function test_the_appointed_representative_can_sell_at_once(): void
    {
        $seller = $this->appointed($this->user('admin'));
        $book = \Modules\Book\Models\Book::create(['title' => 'নদীর গল্প', 'slug' => 'nodir-golpo', 'price' => 200, 'stock_quantity' => 5, 'is_active' => true, 'format' => 'printed', 'author_name' => 'লেখক']);
        $this->actingAs($seller)->get(route('my-account'))->assertOk()->assertSee(route('subadmin.quick'), false)->assertSee(route('subadmin.books'), false);
        foreach (['dashboard', 'quick', 'books', 'bills.create', 'stock'] as $page) {
            $this->get(route('subadmin.' . $page))->assertOk();
        }
        $this->getJson(route('subadmin.books.offline'))->assertOk()->assertJsonPath('0.i', $book->id);
        $this->postJson(route('subadmin.bills.store'), ['type' => 'invoice', 'bill_date' => today()->toDateString(), 'customer_name' => 'রহিম', 'payment_method' => 'cash', 'payment_status' => 'paid', 'paid_amount' => 200,
            'items' => [['book_id' => $book->id, 'title' => $book->title, 'qty' => 1, 'price' => 200, 'discount_pct' => 0]]])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame($seller->id, (int) \App\Models\Bill::firstOrFail()->seller_id);
    }

    public function test_the_kept_signature_and_the_appointment_are_one_step_for_the_administrator_only(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        [$admin, $first, $candidate] = [$this->user('admin'), $this->candidate(), $this->candidate()];
        $appoint = route('admin.registrations.appoint', $candidate);
        $page = route('subadmin.dashboard', ['seller_id' => $candidate->id]);
        $this->signedLetter($admin, $candidate);
        $this->assertSame(1, \App\Models\AdminNotice::where('type', 'letter')->count());      // the office hears of it
        $go = ['sign' => 'kept', 'version' => $this->letterOf($candidate)->version(), 'papers_later' => 1];

        // nothing kept: the page leads to the pad, and the step is refused
        $this->actingAs($admin)->get($page)->assertOk()->assertSee('#ap-issue', false)->assertDontSee('action="' . $appoint . '"', false);
        $this->post($appoint, $go)->assertSessionHas('error');

        // another letter of the same signatory leaves the signature for later
        $this->signedLetter($admin, $first);
        $this->actingAs($admin)->post(route('admin.registrations.appointment.issue', $first), ['version' => $this->letterOf($first)->version(), 'signature' => $this->signature(40), 'keep' => 1])->assertSessionHasNoErrors();
        $this->get($page)->assertSee('স্বাক্ষর বসিয়ে নিয়োগ দিন')->assertSee('action="' . $appoint . '"', false);

        $this->actingAs($candidate->fresh())->post($appoint, $go)->assertForbidden();
        $this->actingAs($admin)->post($appoint, ['version' => 'old'] + $go)->assertSessionHas('error');
        // refused for the papers: the signature is taken off again
        $this->post($appoint, ['papers_later' => 0] + $go)->assertSessionHas('error');
        $this->assertSame([null, 'pending'], [$this->letterOf($candidate)->issuer_signature, $candidate->fresh()->reg_status]);

        $this->actingAs($candidate->fresh())->get(route('my-account'))->assertOk()->assertSee('অফিস নিয়োগ চূড়ান্ত করলেই বিক্রি চালু হবে');
        $this->actingAs($admin)->post($appoint, $go)->assertSessionHas('success');
        $this->assertSame(['seller', 'approved'], [$candidate->fresh()->role, $candidate->fresh()->reg_status]);
        $this->assertSame($admin->id, (int) $this->letterOf($candidate)->issued_by);
        $this->get($page)->assertOk()->assertSee('স্টলে বসানো নেই');
    }

    public function test_the_kept_signature_of_another_name_does_not_appoint(): void
    {
        [$admin, $first, $candidate] = [$this->user('admin'), $this->candidate(), $this->candidate()];
        $this->signedLetter($admin, $first);
        $this->actingAs($admin)->post(route('admin.registrations.appointment.issue', $first), ['version' => $this->letterOf($first)->version(), 'signature' => $this->signature(40), 'keep' => 1]);
        $this->signedLetter($admin, $candidate, ['signatory' => 'অন্য একজন']);
        $this->actingAs($admin)->post(route('admin.registrations.appoint', $candidate), ['sign' => 'kept', 'version' => $this->letterOf($candidate)->version(), 'papers_later' => 1])->assertSessionHas('error');
        $this->assertSame([null, 'pending'], [$this->letterOf($candidate)->issuer_signature, $candidate->fresh()->reg_status]);
    }

    public function test_nobody_is_appointed_on_a_letter_that_does_not_stand(): void
    {
        [$admin, $candidate] = [$this->user('admin'), $this->candidate()];
        $appoint = fn (array $more = []) => $this->actingAs($admin)->post(route('admin.registrations.appoint', $candidate), $more);
        $this->signedLetter($admin, $candidate);
        $this->issued($admin, $candidate);
        $appoint()->assertSessionHas('error');                       // the papers
        $this->assertStringContainsString('জাতীয় পরিচয়পত্র', session('error'));
        $candidate->update(['reg_status' => 'rejected']);
        $appoint(['papers_later' => 1])->assertSessionHas('error');
        $candidate->update(['reg_status' => 'pending']);
        $this->travelTo('2027-03-05');
        $appoint(['papers_later' => 1])->assertSessionHas('error');
        $this->assertStringContainsString('মেয়াদ শেষ', session('error'));
        $this->travelTo('2027-01-05');
        // every other way of approving asks for the same letter, and the pay has to be there
        $this->postJson(route('admin.registrations.status', $candidate), ['status' => 'approved'])->assertStatus(422);
        $this->postJson(route('admin.users.assign-role', $candidate), ['role' => 'seller', 'reg_status' => 'approved']);
        $this->assertSame(['pending', 0], [$candidate->fresh()->reg_status, $candidate->payPlan()->count()]);
        $appoint(['papers_later' => 1])->assertSessionHas('success');
        $this->assertSame('approved', $candidate->fresh()->reg_status);
    }

    public function test_a_change_after_the_appointment_leaves_the_signed_letter_in_force(): void
    {
        $admin = $this->user('admin');
        $seller = $this->appointed($admin);
        $old = $this->letterOf($seller);
        $save = route('admin.registrations.appointment.save', $seller);
        $this->post($save, $this->form(['salary' => '14000', 'then' => 'stay', 'confirm_resign' => 1]))->assertSessionHasNoErrors();
        $this->assertNotNull($this->letterOf($seller)->inForce());
        $this->post(route('appointment.verify', $old->verify_token), ['phone' => $seller->phone])->assertSee('সঠিক ও কার্যকর');
        $this->assertSame(12000.0, $seller->payPlan->monthly_salary);
        $this->actingAs($seller)->get(route('subadmin.dashboard'))->assertOk()->assertSee('নতুন পত্র পড়ে আবার স্বাক্ষর দিন');
        // a draft is not shown: the owner still has the signed one
        $this->actingAs($admin)->post($save, $this->form(['salary' => '14500', 'then' => 'draft']))->assertSessionHasNoErrors();
        $this->actingAs($seller)->get(route('appointment.mine'))->assertOk()->assertSee('৳১২,০০০')->assertDontSee('৳১৪,৫০০');
        // opening the letter to someone at work does not shut their portal
        $this->actingAs($admin)->postJson(route('admin.registrations.status', $seller), ['status' => 'preliminary'])->assertOk();
        $this->assertSame('approved', $seller->fresh()->reg_status);
        $this->actingAs($seller)->post(route('appointment.accept'), ['agree' => 1, 'version' => $this->letterOf($seller)->version(), 'signature' => $this->signature()])->assertSessionHasNoErrors();
        $this->issued($admin, $seller);
        $this->post(route('admin.registrations.appoint', $seller))->assertSessionHas('success');
        $this->assertSame(14500.0, \App\Models\SellerPayPlan::forMonth($seller->id, '2027-02')->monthly_salary);
        $this->post(route('appointment.verify', $old->verify_token), ['phone' => $seller->phone])->assertSee('পুরোনো');
    }

    public function test_a_longer_fair_lengthens_letter_and_pay_together(): void
    {
        $admin = $this->user('admin');
        $seller = $this->appointed($admin);
        $this->travelTo('2027-02-25');
        $extend = route('admin.registrations.appointment.extend', $seller);
        $this->post($extend, ['extended_to' => '2027-02-28'])->assertSessionHasErrors('extended_to');
        $this->post($extend, ['extended_to' => '2027-09-28'])->assertSessionHasErrors('extended_to');
        $this->post($extend, ['extended_to' => '2027-03-07', 'extended_pay' => '৩,০০০'])->assertSessionHasNoErrors();
        $letter = $this->letterOf($seller);
        $this->assertNotNull($letter->consented_at);
        $this->travelTo('2027-05-01');
        $pay = array_map(fn ($m) => $m['salary'], \App\Models\SellerPayPlan::history($seller->id));
        $this->assertEqualsWithDelta(15000.0, array_sum($pay), 0.01);
        $this->assertGreaterThan(2000, $pay['2027-03']);
        $this->get(route('admin.registrations.appointment-print', $seller))->assertSee('৭ মার্চ ২০২৭ পর্যন্ত বাড়ানো হয়েছে')->assertSee('৳৩,০০০');
        $this->post(route('appointment.verify', $letter->verify_token), ['phone' => $seller->phone])->assertSee('৭ মার্চ ২০২৭');
    }

    public function test_a_closed_month_keeps_its_figures_and_the_sum_stays_whole(): void
    {
        $admin = $this->user('admin');
        $seller = $this->appointed($admin);
        $this->travelTo('2027-03-02');
        $letter = $this->letterOf($seller);
        \App\Models\SellerMonthClose::create(['month' => '2027-02', 'closed_by' => $admin->id, 'snapshot' => [$seller->id => ['pay' => $seller->payPlan->monthSummary('2027-02')]]]);
        $letter->update(['extended_to' => '2027-03-05', 'extended_pay' => 2000]);
        $this->assertNull(app(\App\Services\AppointmentFlow::class)->startPay($seller, $letter));
        $this->travelTo('2027-04-01');
        $pay = array_map(fn ($m) => $m['salary'], \App\Models\SellerPayPlan::history($seller->id));
        $this->assertSame([12000.0, 2000.0, 0.0], [$pay['2027-02'], $pay['2027-03'], $pay['2027-04']]);
    }

    public function test_the_next_season_starts_its_own_letter_and_the_old_paper_stays_good(): void
    {
        $admin = $this->user('admin');
        $seller = $this->appointed($admin);
        $old = $this->letterOf($seller);
        $this->travelTo('2027-02-20');
        $this->post(route('admin.registrations.appointment.save', $seller), $this->form(['then' => 'stay', 'year' => '2028', 'letter_date' => '2027-02-20', 'start_date' => '2028-02-01', 'end_date' => '2028-02-29']))->assertSessionHasNoErrors();
        $letter = $this->letterOf($seller);
        $this->assertSame([1, null, null, 'season'], [$letter->revision, $letter->consented_at, $letter->released_at, $letter->versions()->first()->reason]);
        $this->post(route('appointment.verify', $old->verify_token), ['phone' => $seller->phone])->assertSee('পত্রটি সঠিক');
    }

    public function test_pay_other_than_the_letter_is_a_choice_and_stays_visible(): void
    {
        $admin = $this->user('admin');
        $seller = $this->appointed($admin);
        $url = route('admin.registrations.pay-plan', $seller);
        $body = ['pay_type' => 'both', 'monthly_salary' => 12000, 'salary_mode' => 'term', 'start_date' => '2027-02-01', 'end_date' => '2027-02-28', 'commission_percent' => 5, 'monthly_target' => 50000, 'target_rule' => 'required'];
        $this->post($url, $body)->assertSessionHas('pay_differs');
        $this->assertSame(2.0, $seller->payPlan()->first()->commission_percent);
        $this->post($url, $body + ['differs_ok' => 1])->assertSessionHas('success');
        $this->assertSame(5.0, $seller->payPlan()->first()->commission_percent);
        $this->get(route('admin.registrations.appointment', $seller))->assertSee('হিসাব স্বাক্ষরিত পত্রের সঙ্গে মিলছে না');
        $this->post(route('admin.registrations.appoint', $seller))->assertSessionHas('success');
        $this->assertSame(2.0, $seller->payPlan()->first()->commission_percent);
    }

    public function test_the_authority_signature_belongs_to_one_name_and_stays_on_a_signed_letter(): void
    {
        [$admin, $one, $two] = [$this->user('admin'), $this->candidate(), $this->candidate()];
        $this->signedLetter($admin, $one);
        $this->actingAs($admin)->post(route('admin.registrations.appointment.issue', $one), ['version' => $this->letterOf($one)->version(), 'signature' => $this->signature(), 'keep' => 1]);
        $this->post(route('admin.registrations.appointment.issue', $one), ['source' => 'remove'])->assertSessionHas('error');
        $this->assertNotNull($this->letterOf($one)->issuer_signature);

        $this->post(route('admin.registrations.appointment.save', $two), $this->form(['signatory' => 'অন্য কেউ', 'then' => 'stay']));
        $kept = ['version' => $this->letterOf($two)->version(), 'source' => 'kept'];
        $this->post(route('admin.registrations.appointment.issue', $two), $kept)->assertSessionHasErrors('signature');
        $this->post(route('admin.registrations.appointment.forget-signature', $two))->assertSessionHas('success');
        $this->assertNull(AppointmentLetter::shared()->issuer_signature);
        $this->assertNotNull($this->letterOf($one)->issuer_signature);
    }

    public function test_a_signed_letter_can_be_withdrawn_before_the_appointment(): void
    {
        [$admin, $candidate] = [$this->user('admin'), $this->candidate()];
        $token = $this->signedLetter($admin, $candidate)->verify_token;
        $this->actingAs($admin)->post(route('admin.registrations.appointment.withdraw', $candidate))->assertSessionHas('success');
        $this->get(route('appointment.verify', $token))->assertOk()->assertSee('প্রত্যাহার করা হয়েছে');
        $this->actingAs($candidate->fresh())->get(route('appointment.mine'))->assertNotFound();
        $seller = $this->appointed($admin);
        $this->post(route('admin.registrations.appointment.withdraw', $seller))->assertSessionHas('error');
        $this->assertNotNull($this->letterOf($seller)->consented_at);
    }

    public function test_sending_tells_the_candidate_and_a_typed_signature_must_be_the_name(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        [$admin, $candidate] = [$this->user('admin'), $this->candidate()];
        $save = route('admin.registrations.appointment.save', $candidate);
        $this->actingAs($admin)->post($save, $this->form(['then' => 'release', 'name_ok' => '']))->assertSessionHasErrors('name_ok');
        $this->post($save, $this->form(['then' => 'release', 'tell_email' => 1]))->assertSessionHasNoErrors();
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\AppointmentLetterMail::class, fn ($m) => str_contains($m->render(), route('appointment.mine')));
        $body = ['agree' => 1, 'version' => $this->letterOf($candidate)->version(), 'signature' => $this->signature()];
        $this->actingAs($candidate->fresh())->post(route('appointment.accept'), $body + ['typed_name' => 'আরেকজন'])->assertSessionHasErrors('agree');
        $this->post(route('appointment.accept'), $body + ['typed_name' => 'প্রার্থী  এক'])->assertSessionHasNoErrors();
        $this->assertNotNull($this->letterOf($candidate)->consented_at);
    }

    public function test_an_open_letter_is_not_left_half_written(): void
    {
        [$admin, $candidate] = [$this->user('admin'), $this->candidate()];
        $save = route('admin.registrations.appointment.save', $candidate);
        $this->actingAs($admin)->post($save, $this->form(['then' => 'release']))->assertSessionHasNoErrors();
        $this->post($save, $this->form(['then' => 'stay', 'address' => '']))->assertSessionHasErrors('release');
        $this->post($save, $this->form(['then' => 'draft', 'address' => '']))->assertSessionHasNoErrors();
        $this->assertNull($this->letterOf($candidate)->released_at);
        // what must be in every letter
        foreach ([['phone' => ''], ['father' => ''], ['arrive_minutes' => ''], ['timing' => 'two'], ['clauses' => 'মেয়াদ: {শুরু} থেকে {শেষ}']] as $bad) {
            $this->post($save, $this->form(['then' => 'release'] + $bad))->assertSessionHasErrors('release');
        }
        $this->post($save, $this->form(['then' => 'release', 'timing' => 'two', 'pay1_date' => '2027-02-14', 'pay1_amount' => '5000', 'pay2_date' => '2027-02-28']))->assertSessionHasNoErrors();
        $this->get(route('admin.registrations.appointment-print', $candidate))->assertSee('প্রথম কিস্তি ৳৫,০০০, ১৪ ফেব্রুয়ারি ২০২৭ তারিখে এবং বাকি ৳৭,০০০, ২৮ ফেব্রুয়ারি ২০২৭ তারিখে');
    }

    public function test_a_letter_for_the_whole_year_pays_by_the_month(): void
    {
        $admin = $this->user('admin');
        $seller = $this->appointed($admin, ['kind' => 'regular', 'year' => '', 'start_date' => '2027-01-16', 'end_date' => '2027-12-31', 'timing' => 'monthly', 'salary' => '15500', 'clauses' => '', 'duties' => '', 'terms' => '']);
        $this->get(route('admin.registrations.appointment-print', $seller))->assertOk()->assertSee('মাসিক ৳১৫,৫০০')->assertDontSee('একুশে');
        $this->travelTo('2027-02-10');
        $pay = \App\Models\SellerPayPlan::history($seller->id);
        $this->assertSame([8000.0, 15500.0], [$pay['2027-01']['salary'], $pay['2027-02']['salary']]);
        // the wording of the fair is kept apart from this one
        $this->assertStringContainsString('মেলা', \App\Support\Appointment::defaultWording()['clauses']);
    }

    public function test_absence_and_allowance_go_into_the_accounts_once(): void
    {
        $admin = $this->user('admin');
        $seller = $this->appointed($admin, ['salary' => '28000', 'allowance_daily' => '100']);
        $this->travelTo('2027-02-10');
        foreach (['2027-02-01' => 'present', '2027-02-02' => 'late', '2027-02-03' => 'absent'] as $day => $status) {
            $this->post(route('admin.seller-ledger.attendance', $seller), ['date' => $day, 'status' => $status])->assertSessionHasNoErrors();
        }
        $days = \App\Support\SellerLedger::attendance($seller->id, '2027-02');
        $this->assertSame([1000.0, 200.0], [$days['suggested'], $days['allowance']]);
        $this->travelTo('2027-03-02');
        $this->post(route('admin.seller-ledger.close'), ['month' => '2027-02'])->assertSessionHas('attendance_left');
        $this->travelTo('2027-02-10');
        $entry = route('admin.seller-ledger.entry', $seller);
        $this->post($entry, ['kind' => 'deduction', 'category' => 'absent', 'entry_date' => '2027-02-10', 'month' => '2027-02', 'amount' => 1000, 'note' => '১ দিন'])->assertSessionHasNoErrors();
        $this->post($entry, ['kind' => 'expense', 'category' => 'other', 'source' => 'own', 'entry_date' => '2027-02-10', 'month' => '2027-02', 'amount' => 200, 'note' => \App\Support\SellerLedger::ALLOWANCE])->assertSessionHasNoErrors();
        $days = \App\Support\SellerLedger::attendance($seller->id, '2027-02');
        $this->assertSame([0.0, 0.0], [$days['suggested'], $days['allowance']]);
        $this->travelTo('2027-03-02');
        $this->post(route('admin.seller-ledger.close'), ['month' => '2027-02'])->assertSessionHas('success');
    }

    public function test_the_logo_of_a_signed_letter_does_not_depend_on_the_address_of_the_site(): void
    {
        foreach (['http://127.0.0.1:8000/images/logo.png', '/images/logo.png'] as $kept) {
            $this->assertSame(url('/images/logo.png'), \App\Support\Appointment::keptLogo($kept));
        }
        $this->assertNull(\App\Support\Appointment::keptLogo(''));
        $this->assertStringStartsWith('data:image/png', \App\Support\Appointment::keptLogo('data:image/png;base64,AA'));
    }

    public function test_questions_are_answered_and_kept(): void
    {
        [$admin, $candidate] = [$this->user('admin'), $this->candidate()];
        $this->actingAs($admin)->post(route('admin.registrations.appointment.save', $candidate), $this->form(['then' => 'release']));
        $this->actingAs($candidate->fresh())->post(route('appointment.ask'), ['note' => 'ছুটি কি পাওয়া যাবে?']);
        $this->actingAs($admin)->post(route('admin.registrations.appointment.request-done', $candidate), ['reply' => 'জরুরি হলে পাবেন']);
        $this->actingAs($candidate->fresh())->get(route('appointment.mine'))->assertSee('ছুটি কি পাওয়া যাবে?')->assertSee('জরুরি হলে পাবেন');
        $this->assertNull($this->letterOf($candidate)->request_at);
    }

    public function test_the_paper_survives_a_changed_kind_of_account_and_a_deleted_one(): void
    {
        $admin = $this->user('admin');
        $seller = $this->appointed($admin);
        $verify = route('appointment.verify', $this->letterOf($seller)->verify_token);
        $seller->update(['reg_data' => ['seller_type' => 'business']]);
        $this->get(route('admin.registrations.appointment', $seller))->assertOk();
        $this->actingAs($seller->fresh())->get(route('appointment.mine'))->assertOk();
        $seller->delete();
        $this->post($verify, ['phone' => $seller->phone])->assertOk()->assertSee('অ্যাকাউন্ট এখন বন্ধ');
    }

    public function test_the_code_is_the_same_before_and_after_signing_and_small_things_are_refused(): void
    {
        [$admin, $candidate] = [$this->user('admin'), $this->candidate()];
        $save = route('admin.registrations.appointment.save', $candidate);
        $this->actingAs($admin)->post($save, $this->form())->assertSessionHasNoErrors();
        $code = $this->letterOf($candidate)->fingerprint();
        $this->assertSame($code, $this->signedLetter($admin, $candidate)->fingerprint());
        foreach (['commission_percent' => '7.125', 'arrive_minutes' => '0', 'clauses' => 'মেয়াদ: {সাল', 'end_date' => '2027-12-31', 'letter_date' => '2027-02-10', 'target_bonus' => null] as $field => $value) {
            $form = $field === 'target_bonus' ? ['target_bonus' => '500', 'monthly_target' => ''] : [$field => $value];
            $this->actingAs($admin)->post($save, $this->form($form))->assertSessionHasErrors($field);
        }
        $this->assertSame([[null, 'সকাল ১০:৩০-এ আসবেন'], [null, 'মনে রাখুন: ছুটি নেই'], ['সময়', '১০:৩০']],
            array_map(\App\Support\Appointment::split(...), ['সকাল ১০:৩০-এ আসবেন', ': মনে রাখুন: ছুটি নেই', 'সময়: ১০:৩০']));
        $this->assertSame(['01711111111', '01822222222'], \App\Services\AppointmentFlow::mobiles('০১৭১১-১১১১১১, +88 01822222222'));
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

        $this->post(route('admin.registrations.appointment.save', $seller), ['salary' => '13000', 'confirm_resign' => 1] + $form);
        $this->assertNull($letter->fresh()->consented_at);
    }

    public function test_an_incomplete_letter_cannot_be_signed(): void
    {
        $admin = $this->user('admin');
        $candidate = $this->user('customer', ['reg_type' => 'seller', 'reg_status' => 'pending', 'approved_at' => null]);
        $this->actingAs($admin)->post(route('admin.registrations.appointment.save', $candidate),
            $this->form(['salary' => '', 'commission_percent' => '', 'monthly_target' => '', 'signatory' => '']))->assertSessionHasNoErrors();
        $this->get(route('admin.registrations.appointment', $candidate))->assertSee('স্বাক্ষরকারী কর্তৃপক্ষের নাম');
        // not from the status menu either; one that was opened before this rule still cannot be signed
        $this->postJson(route('admin.registrations.status', $candidate), ['status' => 'preliminary'])->assertStatus(422)->assertJsonPath('redirect', route('admin.registrations.appointment', $candidate));
        $letter = AppointmentLetter::where('user_id', $candidate->id)->first();
        $this->assertNull($letter->released_at);
        $letter->update(['released_at' => now()]);

        $this->actingAs($candidate)->get(route('appointment.mine'))->assertOk()->assertDontSee('সম্মতি জানাই')->assertSee('এখনও সম্পূর্ণ হয়নি');
        $this->post(route('appointment.accept'), ['agree' => 1, 'version' => $letter->version(),
            'signature' => $this->signature()])->assertSessionHasErrors('agree');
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
