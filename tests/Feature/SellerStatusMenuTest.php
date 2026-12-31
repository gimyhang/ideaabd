<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SellerStatusMenuTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, array $extra = []): User
    {
        static $n = 0;
        $n++;

        return User::create($extra + ['name' => "ব্যবহারকারী {$n}", 'email' => "s{$n}@example.test", 'phone' => '0174000' . (1000 + $n),
            'password' => \Illuminate\Support\Facades\Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => $role, 'reg_status' => 'approved',
            'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    public function test_the_menu_approves_rejects_and_returns_to_pending(): void
    {
        Mail::fake();
        $admin = $this->user('admin');
        $seller = $this->user('customer', ['reg_type' => 'seller', 'reg_status' => 'pending', 'reg_data' => ['seller_type' => 'business']]);
        $url = route('admin.registrations.status', $seller);

        $this->actingAs($admin)->get(route('admin.registrations.index'))->assertOk()->assertSee("statusSelect-{$seller->id}", false);

        $this->postJson($url, ['status' => 'approved'])->assertOk()->assertJson(['reg_status' => 'approved', 'role_label' => 'Seller']);
        $this->assertSame(['seller', 'approved'], [$seller->fresh()->role, $seller->fresh()->reg_status]);

        $this->postJson($url, ['status' => 'rejected'])->assertStatus(422);
        $this->postJson($url, ['status' => 'rejected', 'reason' => 'কাগজ অস্পষ্ট'])->assertOk()->assertJson(['is_active' => false]);

        $this->postJson($url, ['status' => 'pending'])->assertOk()->assertJson(['reg_status' => 'pending', 'role_label' => 'Customer']);
        $seller->refresh();
        $this->assertNull($seller->approved_at);
        $this->assertNull($seller->rejection_reason);
        $this->assertTrue($seller->is_active);
        $this->actingAs($seller)->get(route('subadmin.dashboard'))->assertRedirect(route('pending.approval'));
    }

    public function test_a_representative_is_not_approved_without_a_signed_letter(): void
    {
        Mail::fake();
        $seller = $this->user('customer', ['reg_type' => 'seller', 'reg_status' => 'pending']);
        $letter = route('admin.registrations.appointment', $seller);
        $this->actingAs($this->user('admin'))->postJson(route('admin.registrations.status', $seller), ['status' => 'approved'])
            ->assertStatus(422)->assertJsonPath('redirect', $letter);
        $this->post(route('admin.registrations.approve', $seller))->assertRedirect($letter);
        $this->assertSame(['customer', 'pending'], [$seller->fresh()->role, $seller->fresh()->reg_status]);
        Mail::assertNothingSent();
    }

    public function test_only_the_administrator_and_only_for_sellers(): void
    {
        $seller = $this->user('seller', ['reg_type' => 'seller', 'reg_status' => 'pending']);
        $this->actingAs($seller)->postJson(route('admin.registrations.status', $seller), ['status' => 'approved'])->assertForbidden();
        $this->assertSame('pending', $seller->fresh()->reg_status);

        $admin = $this->user('admin');
        $this->actingAs($admin)->postJson(route('admin.registrations.status', $admin), ['status' => 'pending'])->assertNotFound();
        $this->postJson(route('admin.registrations.status', $this->user('author')), ['status' => 'pending'])->assertNotFound();
    }
}
