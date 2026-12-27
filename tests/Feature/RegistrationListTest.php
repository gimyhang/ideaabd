<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistrationListTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, array $extra = []): User
    {
        static $n = 0;
        $n++;

        return User::create($extra + ['name' => "আবেদনকারী {$n}", 'email' => "r{$n}@example.test", 'phone' => '0175000' . (1000 + $n),
            'password' => Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => $role, 'reg_status' => 'pending', 'is_active' => false]);
    }

    public function test_the_csv_holds_every_filtered_row_and_no_formulas(): void
    {
        $admin = $this->user('admin', ['reg_status' => 'approved', 'is_active' => true]);
        $this->user('author', ['name' => '=HYPERLINK("x")']);
        for ($i = 0; $i < 24; $i++) {
            $this->user('author');
        }
        $this->user('publisher', ['name' => 'বাদ থাকবে']);

        $csv = $this->actingAs($admin)->get(route('admin.registrations.index', ['type' => 'author', 'export' => 'csv']))
            ->assertOk()->assertDownload()->streamedContent();

        $this->assertCount(26, array_filter(explode("\n", trim($csv)))); // heading + all 25 authors, not one page of 20
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('বাদ থাকবে', $csv);
    }

    public function test_counts_follow_the_filters_and_the_row_is_redrawn_after_approval(): void
    {
        Mail::fake();
        $admin = $this->user('admin', ['reg_status' => 'approved', 'is_active' => true]);
        $author = $this->user('author', ['name' => 'করিম লেখক']);
        $this->user('publisher');

        $page = $this->actingAs($admin)->get(route('admin.registrations.index', ['type' => 'author']))->assertOk();
        $this->assertSame([1, 1, 1], [$page->viewData('counts')['all'], $page->viewData('counts')['pending'], $page->viewData('counts')['publishers']]);
        $page->assertSee("btnApprove-{$author->id}", false);

        $data = $this->patchJson(route('admin.registrations.approve', $author))->assertOk()->json();
        $this->assertStringNotContainsString('btnApprove-', $data['actions_html']);
        $this->assertStringContainsString('অনুমোদিত', $data['status_html']);
    }

    public function test_a_seller_has_one_place_to_approve(): void
    {
        $admin = $this->user('admin', ['reg_status' => 'approved', 'is_active' => true]);
        $seller = $this->user('customer', ['reg_type' => 'seller']);

        $this->actingAs($admin)->get(route('admin.registrations.index', ['status' => 'preliminary']))->assertOk()->assertDontSee("regRow-{$seller->id}", false);
        $this->get(route('admin.registrations.index'))->assertOk()
            ->assertSee("statusSelect-{$seller->id}", false)->assertDontSee("btnApprove-{$seller->id}", false);
    }
}
