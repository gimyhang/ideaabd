<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VisitorLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class VisitorReportsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name'       => 'Visitor Admin',
            'email'      => 'visitor-admin@example.test',
            'phone'      => '01710000099',
            'password'   => Hash::make('test-password'),
            'role'       => 'admin',
            'reg_type'   => 'admin',
            'reg_status' => 'approved',
            'is_active'  => true,
        ]);
    }

    private function seedVisit(array $overrides = []): VisitorLog
    {
        return VisitorLog::create(array_merge([
            'ip_address'     => '103.10.20.30',
            'url'            => 'https://www.ideaabd.com/books/141',
            'page_title'     => 'রেল ক্রসিং',
            'device'         => 'mobile',
            'device_name'    => 'Android',
            'browser'        => 'Chrome',
            'os'             => 'Android',
            'country'        => 'Bangladesh',
            'country_code'   => 'BD',
            'city'           => 'Dhaka',
            'traffic_source' => 'Direct',
            'user_agent'     => 'Mozilla/5.0 (Linux; Android 13) Chrome/120 Mobile',
            'visited_at'     => now(),
        ], $overrides));
    }

    public function test_admin_visitor_reports_renders_one_click_controls(): void
    {
        $this->seedVisit();
        $html = $this->actingAs($this->admin())
            ->get(route('admin.visitor-reports'))
            ->assertOk()
            ->getContent();

        foreach (['vrRefreshBtn', 'vrExportBtn', 'vrFeedFilters', 'vrToggleAuto', 'data-cleanup-days="7"', 'data-cleanup-days="15"', 'vrAllTimeKpi', 'vrToasts'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
    }

    public function test_live_feed_filters_and_fresh_data_work(): void
    {
        $this->seedVisit(['ip_address' => '103.1.1.1', 'device' => 'mobile', 'user_agent' => 'Mozilla/5.0 Mobile']);
        $this->seedVisit(['ip_address' => '103.2.2.2', 'device' => 'desktop', 'user_agent' => 'python-requests/2.31']);

        $admin = $this->admin();

        $this->actingAs($admin)
            ->getJson(route('admin.visitor-reports.data', ['period' => '7d', 'fresh' => 1]))
            ->assertOk()
            ->assertJsonPath('period', '7d');

        $botRes = $this->actingAs($admin)
            ->getJson(route('admin.visitor-reports.live', ['filter' => 'bot']))
            ->assertOk();
        $this->assertCount(1, $botRes->json('rows'));
        $this->assertSame('103.2.2.2', $botRes->json('rows.0.ip'));

        $mobRes = $this->actingAs($admin)
            ->getJson(route('admin.visitor-reports.live', ['filter' => 'mobile']))
            ->assertOk();
        $this->assertCount(1, $mobRes->json('rows'));
        $this->assertSame('103.1.1.1', $mobRes->json('rows.0.ip'));
    }

    public function test_one_click_block_unblock_and_bulk_block_return_live_list(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->postJson(route('admin.visitor-reports.block'), [
                'ip'       => '103.55.66.77',
                'duration' => '1440',
                'reason'   => 'এক-ক্লিক টেস্ট',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(1, 'blocked_list');

        $this->actingAs($admin)
            ->postJson(route('admin.visitor-reports.unblock'), [
                'ip' => '103.55.66.77',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(0, 'blocked_list');

        $this->actingAs($admin)
            ->postJson(route('admin.visitor-reports.block-bulk'), [
                'ips'      => ['103.55.66.77', '103.55.66.78', '127.0.0.1'],
                'duration' => '1440',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('skipped', 1)
            ->assertJsonCount(2, 'blocked_ips');
    }

    public function test_one_click_csv_export_and_7_15_day_cleanup_preserves_total_visits(): void
    {
        // 20 days ago, 10 days ago, and today
        $this->seedVisit(['ip_address' => '103.1.1.1', 'visited_at' => now()->subDays(20)]);
        $this->seedVisit(['ip_address' => '103.1.1.2', 'visited_at' => now()->subDays(10)]);
        $this->seedVisit(['ip_address' => '103.1.1.3', 'visited_at' => now()]);

        $admin = $this->admin();

        $csv = $this->actingAs($admin)
            ->get(route('admin.visitor-reports.export', ['period' => '30d']))
            ->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));

        // Step 1: 15-day cleanup deletes only the 20-day-old row
        $this->actingAs($admin)
            ->postJson(route('admin.visitor-reports.cleanup'), ['days' => 15])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('deleted', 1)
            ->assertJsonPath('storage.rows', 2);

        // Step 2: 7-day cleanup deletes the 10-day-old row too, leaving only today's 1 raw row
        $this->actingAs($admin)
            ->postJson(route('admin.visitor-reports.cleanup'), ['days' => 7])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('deleted', 1)
            ->assertJsonPath('storage.rows', 1);

        // Total visits (all_time) AND 30d report MUST still count all 3 visits!
        $this->actingAs($admin)
            ->getJson(route('admin.visitor-reports.data', ['period' => '30d', 'fresh' => 1]))
            ->assertOk()
            ->assertJsonPath('all_time.views', 3)
            ->assertJsonPath('kpi.views', 3);
    }
}
