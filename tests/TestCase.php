<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tests must only ever touch the throw-away in-memory database from phpunit.xml.
     * Abort immediately if the connection points anywhere else (protects real data).
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSafeDatabase();

        // No test may reach a real SMS gateway, payment or mail API: a call that was not faked fails instead of going out.
        \Illuminate\Support\Facades\Http::preventStrayRequests();

        // Dashboard snapshots, cached guest pages and the static sitemap files live on disk, outside the cache store: give each test empty
        // folders of its own, so nothing from the real site or an earlier test leaks in and no test writes into the real ones.
        // Test runs going on at the same time each set their own TEST_TOKEN, so one does not delete another's folder.
        $run = getenv('TEST_TOKEN') ? '-' . preg_replace('/\W/', '', getenv('TEST_TOKEN')) : '';
        foreach (['admin_dashboard.snapshot_dir' => 'dashboard-snapshots', 'page_cache.root' => 'page-cache', 'sitemap.static_dir' => 'sitemaps'] as $key => $folder) {
            $dir = storage_path('framework/testing/' . $folder . $run);
            \Illuminate\Support\Facades\File::deleteDirectory($dir);
            config([$key => $dir]);
        }
    }

    /**
     * RefreshDatabase runs migrate:fresh inside setUpTraits(), i.e. before setUp() continues, so the
     * guard must run first or a cached config (php artisan optimize) pointing at MySQL gets wiped.
     */
    protected function setUpTraits()
    {
        $this->assertSafeDatabase();

        return parent::setUpTraits();
    }

    private function assertSafeDatabase(): void
    {
        $conn = config('database.default');
        $db = (string) config("database.connections.$conn.database");

        if ($conn !== 'sqlite' || $db !== ':memory:') {
            throw new \RuntimeException("Refusing to run tests on '$conn' / '$db'. Use the in-memory sqlite database from phpunit.xml (run php artisan config:clear first).");
        }
    }
}