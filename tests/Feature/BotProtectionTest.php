<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\VisitorReportController;
use App\Models\User;
use App\Models\VisitorLog;
use App\Support\BotDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Stricter limits for bots, the filter-combination limit, fake-Googlebot detection and the risk score. */
class BotProtectionTest extends TestCase
{
    use RefreshDatabase;

    private const GOOGLE_UA = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
    private const CHROME_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        config(['security.test_mode' => true, 'security.enabled' => true, 'security.bot_per_minute' => 5, 'security.filter_per_minute' => 6, 'security.global_per_minute' => 1000]);
        Cache::flush();
        // 66.249.x is Google's; anything else claiming to be Googlebot is fake
        BotDetector::$resolver = fn (string $ip) => str_starts_with($ip, '66.249.');
    }

    protected function tearDown(): void
    {
        BotDetector::$resolver = null;
        parent::tearDown();
    }

    private function hit(string $ip, string $ua, string $url = '/')
    {
        $this->flushHeaders();
        $this->serverVariables = [];

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeader('User-Agent', $ua)->get($url);
    }

    public function test_user_agents_are_classified(): void
    {
        $this->assertSame('search', BotDetector::classify(self::GOOGLE_UA)['type']);
        $this->assertSame('preview', BotDetector::classify('facebookexternalhit/1.1')['type']);
        $this->assertSame('tool', BotDetector::classify('python-requests/2.31')['type']);
        $this->assertSame('tool', BotDetector::classify('Mozilla/5.0 HeadlessChrome/120')['type']);
        $this->assertSame('bot', BotDetector::classify('Mozilla/5.0 (compatible; SomeCrawler/1.0)')['type']);
        $this->assertSame('empty', BotDetector::classify('')['type']);
        $this->assertSame('human', BotDetector::classify(self::CHROME_UA)['type']);
    }

    public function test_self_declared_bots_and_scripts_get_a_strict_limit_people_do_not(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->hit('45.1.1.1', 'python-requests/2.31')->assertOk();
        }
        $this->hit('45.1.1.1', 'python-requests/2.31')->assertStatus(429);

        for ($i = 0; $i < 12; $i++) {
            $this->hit('45.1.1.2', self::CHROME_UA)->assertOk();
        }
    }

    public function test_real_googlebot_is_not_limited_but_a_fake_one_is_and_gets_blocked(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->hit('66.249.66.1', self::GOOGLE_UA, '/ebooks?author=a&category=b' . $i)->assertNotFound();
        }
        $this->assertTrue(BotDetector::known('66.249.66.1'));

        $fake = '45.9.9.9';
        for ($i = 0; $i < 5; $i++) {
            $this->hit($fake, self::GOOGLE_UA)->assertOk();
        }
        $this->assertFalse(BotDetector::known($fake), 'DNS check found it is not Google');

        // over the limit, each extra request is a strike, and the strikes block the address
        for ($i = 0; $i < 4; $i++) {
            $this->hit($fake, self::GOOGLE_UA);
        }
        $this->hit($fake, self::CHROME_UA)->assertForbidden();
    }

    public function test_walking_filter_combinations_is_limited_single_filters_are_not(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->hit('45.2.2.2', self::CHROME_UA, "/ebooks?author=a{$i}&category=b")->assertNotFound();
        }
        $this->hit('45.2.2.2', self::CHROME_UA, '/ebooks?author=z&category=b')->assertStatus(429);

        for ($i = 0; $i < 10; $i++) {
            $this->hit('45.2.2.3', self::CHROME_UA, "/ebooks?category=c{$i}")->assertNotFound();
            $this->hit('45.2.2.3', self::CHROME_UA, "/ebooks?category=c&page={$i}")->assertNotFound();
        }
    }

    public function test_payment_callbacks_and_this_server_are_never_bot_limited(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->assertNotEquals(429, $this->hit('45.3.3.3', 'curl/8.0', '/payment/bkash/callback')->status());
            $this->hit('127.0.0.1', 'curl/8.0')->assertOk();
        }
    }

    public function test_risk_score_ranks_fakes_and_filter_crawlers_highest(): void
    {
        [$fake] = VisitorReportController::risk('fake', 'search', 50, 30, 0, 3);
        [$crawler, $why] = VisitorReportController::risk('bad', 'bot', 1200, 900, 800, 20);
        [$person] = VisitorReportController::risk('human', 'human', 40, 20, 2, 1);

        $this->assertGreaterThanOrEqual(60, $fake);
        $this->assertGreaterThanOrEqual(90, $crawler);
        $this->assertContains('800টি ফিল্টার-কম্বিনেশন', $why);
        $this->assertSame(0, $person);
    }

    public function test_suspect_list_shows_risk_level_and_fake_search_engines(): void
    {
        $admin = User::create([
            'name' => 'Bot Admin', 'email' => 'bot-admin@example.test', 'phone' => '01710000066', 'password' => Hash::make('x-password'),
            'role' => 'admin', 'reg_type' => 'admin', 'reg_status' => 'approved', 'is_active' => true,
        ]);
        Cache::put('bot:verified:45.7.7.7', 0, 3600);
        for ($i = 0; $i < 3; $i++) {
            VisitorLog::create(['ip_address' => '45.7.7.7', 'url' => "https://www.ideaabd.com/ebooks?author=a&category={$i}", 'page_title' => 'x', 'user_agent' => self::GOOGLE_UA, 'visited_at' => now()->subMinutes($i)]);
        }

        $html = $this->actingAs($admin)->get(route('admin.visitor-reports'))->assertOk()->getContent();
        $this->assertStringContainsString('vr-risk--high', $html);
        $this->assertStringContainsString('নকল সার্চ ইঞ্জিন', $html);

        $this->actingAs($admin)->getJson(route('admin.visitor-reports.live'))->assertJsonPath('rows.0.bot', 'fake');
    }
}
