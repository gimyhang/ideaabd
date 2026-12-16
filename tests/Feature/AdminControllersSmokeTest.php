<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AdminAccessController;
use App\Http\Controllers\Admin\AdminBackupController;
use App\Http\Controllers\Admin\AdminCacheController;
use App\Http\Controllers\Admin\AdminCurrencyController;
use App\Http\Controllers\Admin\AdminMediaController;
use App\Http\Controllers\Admin\AdminProfileController;
use App\Http\Controllers\Admin\AdminSmsController;
use App\Http\Controllers\Admin\AffiliateAdminController;
use App\Http\Controllers\Admin\AuthorHonorariumAdminController;
use App\Http\Controllers\Admin\AuthorPayoutAdminController;
use App\Http\Controllers\Admin\AuthorRoyaltyAdminController;
use App\Http\Controllers\Admin\BookProductionController;
use App\Http\Controllers\Admin\BookScanController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Smoke and authorization tests for the 13 admin controllers that previously
 * lacked feature-test coverage.
 */
class AdminControllersSmokeTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        return User::create([
            'name' => 'Smoke Admin',
            'email' => 'smoke-admin@example.test',
            'phone' => '01710000099',
            'password' => Hash::make('test-password'),
            'role' => 'admin',
            'reg_type' => 'admin',
            'reg_status' => 'approved',
            'is_active' => true,
        ]);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function adminRouteProvider(): array
    {
        return [
            AdminAccessController::class => ['admin.roles.index', '/admin/roles-permissions'],
            AdminBackupController::class => ['admin.backup.index', '/admin/backup'],
            AdminCacheController::class => ['admin.cache.manage', '/admin/cache/manage'],
            AdminCurrencyController::class => ['admin.currencies.index', '/admin/currencies'],
            AdminMediaController::class => ['admin.media.index', '/admin/media'],
            AdminProfileController::class => ['admin.profile', '/admin/profile'],
            AdminSmsController::class => ['admin.sms.index', '/admin/sms'],
            AffiliateAdminController::class => ['admin.affiliates.index', '/admin/affiliates'],
            AuthorHonorariumAdminController::class => ['admin.author-honorariums.index', '/admin/author-honorariums'],
            AuthorPayoutAdminController::class => ['admin.author-payouts.index', '/admin/author-payouts'],
            AuthorRoyaltyAdminController::class => ['admin.author-royalties.index', '/admin/author-royalties'],
            BookProductionController::class => ['admin.production.index', '/admin/production'],
            BookScanController::class => ['admin.books.scan', '/admin/books/scan'],
        ];
    }

    #[DataProvider('adminRouteProvider')]
    public function test_guests_are_redirected_to_login(string $routeName, string $uri): void
    {
        $this->assertTrue(\Route::has($routeName), "Route {$routeName} should exist.");

        $response = $this->get($uri);
        $response->assertRedirect(route('login'));
    }

    #[DataProvider('adminRouteProvider')]
    public function test_authenticated_admin_can_access_dashboard_endpoint(string $routeName, string $uri): void
    {
        $admin = $this->adminUser();

        $response = $this->actingAs($admin)->get(route($routeName));
        $response->assertOk();
    }
}
