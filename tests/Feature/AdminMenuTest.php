<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AdminNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The menu: a link and the page behind it carry the same name, one place for each page. */
class AdminMenuTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'a@x.test', 'phone' => '01710000001', 'password' => 'x', 'role' => 'admin', 'reg_type' => 'admin', 'reg_status' => 'approved', 'is_active' => true]);
    }

    public function test_every_menu_page_is_headed_by_its_menu_name(): void
    {
        $this->actingAs($admin = $this->admin());
        $wrong = [];
        foreach (AdminNavigation::groups($admin) as $group => $items) {
            foreach ($items as $item) {
                if (in_array($item['route'], ['home', 'subadmin.dashboard'], true)) {
                    continue;
                }
                $name = AdminNavigation::label($item['label']);
                $html = $this->get($item['url'] ?? route($item['route'], $item['params'] ?? []))->assertOk()->getContent();
                preg_match_all('~<h1\b[^>]*>(.*?)</h1>~su', $html, $m);
                $heads = array_map(fn ($h) => trim(preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags($h)))), $m[1]);
                if (! collect($heads)->contains(fn ($h) => \Normalizer::normalize($h) === \Normalizer::normalize($name))) {
                    $wrong[] = $item['route'] . ' menu="' . $name . '" page="' . implode(' | ', $heads) . '"';
                }
            }
        }
        $this->assertSame([], $wrong, implode("\n", $wrong));
    }

    public function test_a_page_is_named_and_pictured_once(): void
    {
        $links = collect(AdminNavigation::groups($this->admin()))->flatten(1)->reject(fn ($i) => ! empty($i['sub']));
        $this->assertSame([], $links->pluck('label')->map(fn ($l) => AdminNavigation::label($l))->duplicates()->values()->all());
        $this->assertSame([], $links->pluck('icon')->duplicates()->values()->all());
    }

    public function test_menu_search_knows_old_names_and_english(): void
    {
        $words = AdminNavigation::words(['label' => 'Libraries'], 'Outreach');
        foreach (['পাঠাগার', 'গ্রন্থাগার', 'Libraries'] as $w) {
            $this->assertStringContainsString($w, $words);
        }
        $this->actingAs($this->admin())->get(route('admin.categories'))->assertOk()
            ->assertSee('মেনু গুটিয়ে নিন')->assertDontSee('সব বিভাগ গুটিয়ে নিন');
    }

    public function test_dashboard_lists_things_to_start_not_the_menu_again(): void
    {
        $actions = collect(AdminNavigation::groups($this->admin(), actionsOnly: true))->flatten(1);
        $this->assertLessThan(40, $actions->count());
        $this->assertFalse($actions->contains(fn ($a) => $a['route'] === 'admin.books'));
    }
}
