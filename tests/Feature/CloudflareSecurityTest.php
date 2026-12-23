<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VisitorLog;
use App\Support\Cloudflare;
use App\Support\IpBlocklist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Running behind Cloudflare without letting anyone fake an IP or a country, and without ever blocking everyone. */
class CloudflareSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const EDGE = '173.245.48.10';   // a Cloudflare server
    private const VISITOR = '45.12.34.56';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Cloudflare::flush();
    }

    private function peerAt(string $peer, array $headers = [])
    {
        $this->flushHeaders();
        $this->serverVariables = [];

        return $this->withServerVariables(['REMOTE_ADDR' => $peer])->withHeaders($headers + ['User-Agent' => 'Mozilla/5.0']);
    }

    /** The request as the app sees it, with the same trusted-proxy rule bootstrap/app.php applies. */
    private function probe(string $peer, array $headers = []): array
    {
        $server = ['REMOTE_ADDR' => $peer];
        foreach ($headers as $k => $v) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $k))] = $v;
        }
        $r = Request::create('/', 'GET', [], [], [], $server);
        Request::setTrustedProxies(Cloudflare::trustedProxies(), Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_AWS_ELB);

        return ['ip' => $r->ip(), 'via' => Cloudflare::viaCloudflare($r), 'country' => Cloudflare::country($r), 'city' => Cloudflare::city($r)];
    }

    public function test_a_visitor_cannot_fake_ip_or_country_without_cloudflare(): void
    {
        $this->assertSame(['ip' => '203.0.113.9', 'via' => false, 'country' => null, 'city' => null],
            $this->probe('203.0.113.9', ['X-Forwarded-For' => '1.2.3.4', 'CF-IPCountry' => 'US', 'CF-IPCity' => 'Dhaka']));
    }

    public function test_through_cloudflare_the_real_visitor_ip_and_country_are_used(): void
    {
        $this->assertSame(['ip' => self::VISITOR, 'via' => true, 'country' => 'BD', 'city' => 'Dhaka'],
            $this->probe(self::EDGE, ['X-Forwarded-For' => self::VISITOR, 'CF-IPCountry' => 'bd', 'CF-IPCity' => 'Dhaka']));

        // a fake first hop sent by the visitor is not believed: the address Cloudflare saw wins
        $this->assertSame(self::VISITOR, $this->probe(self::EDGE, ['X-Forwarded-For' => '9.9.9.9, ' . self::VISITOR])['ip']);
    }

    public function test_cloudflare_behind_a_local_nginx_is_recognised(): void
    {
        $p = $this->probe('127.0.0.1', ['X-Forwarded-For' => self::VISITOR . ', ' . self::EDGE, 'CF-IPCountry' => 'IN']);
        $this->assertSame([self::VISITOR, true, 'IN'], [$p['ip'], $p['via'], $p['country']]);
    }

    public function test_unknown_country_is_not_reported_as_bangladesh(): void
    {
        $this->assertNull($this->probe(self::EDGE, ['X-Forwarded-For' => self::VISITOR, 'CF-IPCountry' => 'XX'])['country']);
    }

    public function test_cloudflare_and_own_addresses_can_never_be_blocked(): void
    {
        $admin = User::create([
            'name' => 'CF Admin', 'email' => 'cf-admin@example.test', 'phone' => '01710000077', 'password' => Hash::make('x-password'),
            'role' => 'admin', 'reg_type' => 'admin', 'reg_status' => 'approved', 'is_active' => true,
        ]);

        $this->actingAs($admin)->postJson(route('admin.visitor-reports.block'), ['ip' => self::EDGE, 'duration' => 'forever'])
            ->assertJson(['ok' => false]);
        $this->actingAs($admin)->postJson(route('admin.visitor-reports.block-bulk'), ['ips' => [self::EDGE, '10.0.0.5', self::VISITOR]])
            ->assertJsonPath('blocked_ips', [self::VISITOR]);

        IpBlocklist::block('2606:4700::1111', null, 'test');
        $this->assertFalse(IpBlocklist::isBlocked('2606:4700::1111'));
        $this->assertTrue(IpBlocklist::isBlocked(self::VISITOR));
    }

    public function test_a_misconfigured_proxy_never_gets_cloudflare_blocked_by_the_guard(): void
    {
        config(['security.test_mode' => true, 'security.enabled' => true]);

        // every request "comes from" Cloudflare: probes are still refused one by one, but the address is never blocked
        foreach (['/wp-login.php', '/.env', '/xmlrpc.php', '/phpmyadmin/x', '/.git/config'] as $path) {
            $this->peerAt(self::EDGE)->get($path)->assertNotFound();
        }
        $this->peerAt(self::EDGE)->get('/')->assertOk();
        $this->assertFalse(Cache::has('abuse:block:' . self::EDGE));

        // a real visitor doing the same through Cloudflare is blocked as before
        foreach (['/wp-login.php', '/.env', '/xmlrpc.php', '/phpmyadmin/x'] as $path) {
            $this->peerAt(self::EDGE, ['X-Forwarded-For' => self::VISITOR])->get($path)->assertNotFound();
        }
        $this->peerAt(self::EDGE, ['X-Forwarded-For' => self::VISITOR])->get('/')->assertForbidden();
    }

    public function test_origin_lock_refuses_visitors_that_go_around_cloudflare(): void
    {
        config(['security.test_mode' => true, 'security.enabled' => true, 'cloudflare.only' => true]);

        $this->peerAt('203.0.113.9')->get('/')->assertForbidden();
        $this->peerAt(self::EDGE, ['X-Forwarded-For' => self::VISITOR])->get('/')->assertOk();
        $this->peerAt('127.0.0.1')->get('/')->assertOk(); // the server itself (cron, health checks)

        config(['cloudflare.only' => false]);
        $this->peerAt('203.0.113.9')->get('/')->assertOk();
    }

    public function test_tracker_saves_the_cloudflare_country_and_unknown_otherwise(): void
    {
        $this->peerAt(self::EDGE, ['X-Forwarded-For' => self::VISITOR, 'CF-IPCountry' => 'US'])->get('/')->assertOk();
        $this->peerAt('203.0.113.9', ['CF-IPCountry' => 'US'])->get('/')->assertOk();

        $this->assertSame('United States', VisitorLog::where('ip_address', self::VISITOR)->value('country'));
        $fake = VisitorLog::where('ip_address', '203.0.113.9')->first();
        $this->assertNotNull($fake);
        $this->assertNull($fake->country, 'a header sent straight to the server is ignored');
    }

    public function test_a_downloaded_list_is_used_only_when_it_looks_right(): void
    {
        $this->assertTrue(Cloudflare::validList(array_merge(Cloudflare::V4, Cloudflare::V6)));
        $this->assertFalse(Cloudflare::validList(['0.0.0.0/0'] + array_fill(1, 12, '1.1.1.0/24')));
        $this->assertFalse(Cloudflare::validList(['<html>', 'error']));
        $this->assertFalse(Cloudflare::validList(['173.245.48.0/20']));
    }
}
