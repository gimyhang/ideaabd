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
        $this->get(route('admin.registrations.appointment.old', [$candidate, 1]))->assertOk()->assertSee('৳১২,০০০')->assertSee($ink, false)->assertSee('পুরোনো সংস্করণ');
        $this->get(route('admin.registrations.appointment.old', [$candidate, 9]))->assertNotFound();
        $this->get(route('appointment.verify', $token))->assertOk()->assertSee('পুরোনো')->assertDontSee('প্রার্থী এক');
        $this->get(route('appointment.verify', str_repeat('a', 40)))->assertNotFound();
        $this->actingAs($candidate->fresh())->get(route('admin.registrations.appointment.old', [$candidate, 1]))->assertForbidden();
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
        $letter->update(['data' => array_diff_key($letter->data, array_flip(\App\Support\Appointment::OWN_NOTES))]);
        $this->actingAs($admin)->get(route('admin.registrations.appointment-print', $candidate))->assertSee('একটি কপি অফিসে জমা');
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
            ->assertSee($appoint)->assertSee('প্রার্থী সম্মতি দিয়েছেন');
        // the pay that starts has to be the pay that was signed
        $this->post($appoint, $pay)->assertSessionHas('error');
        $this->assertSame('pending', $candidate->fresh()->reg_status);
        $this->post($appoint, ['monthly_salary' => 13000] + $pay)->assertSessionHasNoErrors()->assertSessionHas('success');
        $candidate->refresh();
        $this->assertSame(['seller', 'approved'], [$candidate->role, $candidate->reg_status]);
        $plan = $candidate->payPlan;
        $this->assertSame(['both', 13000.0, 2.0, 50000.0], [$plan->pay_type, $plan->monthly_salary, $plan->commission_percent, $plan->monthly_target]);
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

        $this->post(route('admin.registrations.appointment.save', $seller), ['salary' => '13000', 'confirm_resign' => 1] + $form);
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
