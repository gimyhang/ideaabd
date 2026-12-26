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
            'commission_percent' => '২', 'target' => '৫০,০০০ টাকার বিক্রি', 'arrive_minutes' => '৩০', 'then' => 'print'];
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
            ->assertHeader('Content-Security-Policy', "default-src 'none'; img-src 'self'; style-src 'self'; script-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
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
