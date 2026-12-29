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
        $this->watchForMissingColumns();

        $this->assertSafeDatabase();

        // No test may reach a real SMS gateway, payment or mail API: a call that was not faked fails instead of going out.
        \Illuminate\Support\Facades\Http::preventStrayRequests();

        // Dashboard snapshots, cached guest pages and the static sitemap files live on disk, outside the cache store: give each test empty
        // folders of its own, so nothing from the real site or an earlier test leaks in and no test writes into the real ones.
        // Test runs going on at the same time each set their own TEST_TOKEN, so one does not delete another's folder.
        $run = getenv('TEST_TOKEN') ? '-' . preg_replace('/\W/', '', getenv('TEST_TOKEN')) : '';
        foreach (['admin_dashboard.snapshot_dir' => 'dashboard-snapshots', 'page_cache.root' => 'page-cache', 'sitemap.static_dir' => 'sitemaps', 'backup.dir' => 'backups'] as $key => $folder) {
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

    /** @var array<string, string> */
    private array $missingColumns = [];

    /** @var array<string, array<int, string>> */
    private array $columnsOf = [];

    /**
     * SQLite reads a quoted name that is no column as plain text, so a query on a missing column passes here and breaks on the
     * site's MySQL. Every query is looked at, and a test that asked for such a column fails.
     */
    private function watchForMissingColumns(): void
    {
        \Illuminate\Support\Facades\DB::listen(function ($query) {
            if (! preg_match('/^\s*(select|update|delete)\b/i', $query->sql)) {
                return;
            }
            preg_match_all('/\b(?:from|join|update|into)\s+"(\w+)"/i', $query->sql, $tables);
            if ($tables[1] === []) {
                return;
            }
            $known = $tables[1];
            foreach (array_unique($tables[1]) as $table) {
                $columns = $this->columnsOf[$table] ??= array_column($query->connection->getPdo()->query('PRAGMA table_info("' . $table . '")')->fetchAll(\PDO::FETCH_ASSOC), 'name');
                if ($columns === []) {
                    return;                                       // a table made inside a query, or a name of its own
                }
                $known = array_merge($known, $columns);
            }
            preg_match_all('/\bas\s+"?(\w+)"?/i', $query->sql, $aliases);
            preg_match_all('/(?<![."\w])"(\w+)"(?!\s*\.)/', $query->sql, $names);
            foreach (array_diff(array_unique($names[1]), $known, $aliases[1]) as $name) {
                foreach (array_unique($tables[1]) as $table) {
                    unset($this->columnsOf[$table]);                 // the table may have got the column since it was looked at
                    if (\Illuminate\Support\Facades\Schema::hasColumn($table, $name)) {
                        continue 2;
                    }
                }
                $this->missingColumns[$name . ' in ' . implode(', ', array_unique($tables[1]))] = $query->sql;
            }
        });
    }

    protected function tearDown(): void
    {
        $missing = $this->missingColumns;
        $this->missingColumns = [];
        parent::tearDown();

        if ($missing !== []) {
            $this->fail('A query asks for a column that does not exist (it breaks on MySQL): ' . implode('; ', array_keys($missing)) . "\n" . substr((string) reset($missing), 0, 600));
        }
    }
}
