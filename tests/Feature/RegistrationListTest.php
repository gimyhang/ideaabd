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

    public function test_bulk_delete_removes_any_applicant_but_keeps_staff_and_records(): void
    {
        $admin = $this->user('admin', ['reg_status' => 'approved', 'is_active' => true]);
        $live = ['reg_status' => 'approved', 'is_active' => true];
        $gone = [$this->user('author', ['reg_status' => 'rejected']), $this->user('author'), $this->user('customer', $live), $this->user('seller', $live)];
        $writer = $this->user('author', $live);
        \Modules\Blog\Models\BlogPost::create(['title' => 'Kept', 'slug' => 'kept', 'author_id' => $writer->id, 'content' => '<p>x</p>', 'status' => 'published', 'mod_status' => 'approved', 'published_at' => now()]);
        $boss = $this->user('admin', $live);
        $staff = $this->user('sub_admin', $live);
        $url = route('admin.registrations.bulk-delete');
        $ids = collect([...$gone, $writer, $boss, $staff, $admin])->pluck('id')->all();

        $this->postJson($url, ['ids' => $ids])->assertUnauthorized();
        foreach ([$gone[3], $staff] as $notAdmin) {
            $this->actingAs($notAdmin)->postJson($url, ['ids' => $ids])->assertForbidden();
        }
        $this->assertSame(8, User::whereIn('id', $ids)->count());

        $this->actingAs($admin)->get(route('admin.registrations.index'))->assertOk()->assertSee('id="regBulkDelete"', false);
        $users = $this->get(route('admin.users'))->assertOk()->assertSee('id="usersBulkDelete"', false)->getContent();
        $this->assertSame(5, substr_count($users, 'user-check d-block'), 'staff rows have no tick box');

        $data = $this->postJson($url, ['ids' => $ids])->assertOk()->assertJson(['kept' => 3])->json();
        $this->assertCount(5, $data['deleted']);
        $this->assertSame(3, User::whereIn('id', $ids)->count());
        $this->assertSame(0, User::withTrashed()->whereIn('id', collect($gone)->pluck('id'))->count());

        // closed, not erased: the writing stays and still carries the name, the login does not work
        $this->assertFalse((bool) User::withTrashed()->find($writer->id)->is_active);
        $this->assertFalse(auth()->validate(['email' => $writer->email, 'password' => 'Zx9#Tq!mW4$vLr7']));
        $this->get(route('blog.show', 'kept'))->assertOk()->assertSee($writer->name);
        $this->assertDatabaseHas('admin_activity_logs', ['action_type' => 'users_bulk_deleted']);

        $this->postJson($url, ['ids' => [$admin->id]])->assertStatus(422);
        $this->postJson($url, ['ids' => range(1, 101)])->assertStatus(422);
    }
}
