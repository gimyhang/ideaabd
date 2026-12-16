<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\CaptchaController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\PasswordResetOtpController;
use App\Http\Controllers\Author\AuthorDashboardController;
use App\Http\Controllers\Author\AuthorEbookController;
use App\Http\Controllers\Author\AuthorPayoutController;
use App\Http\Controllers\AuthorBlogController;
use App\Http\Controllers\AuthorController;
use App\Http\Controllers\AuthorHonorariumController;
use App\Http\Controllers\BookRequestController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\GoogleMerchantController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderTrackingController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\Publisher\PublisherPortalController;
use App\Http\Controllers\PublisherController;
use App\Http\Controllers\ResearchController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\Seller\SellerDashboardController;
use App\Http\Controllers\ShareController;
use App\Http\Controllers\ShortLinkController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SocialProofController;
use App\Http\Controllers\SubAdmin\BillingController;
use App\Http\Controllers\TtsController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WebUtilityController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Author\Http\Controllers\Frontend\AuthorController as ModuleAuthorController;
use Modules\Blog\Http\Controllers\Frontend\BlogController as ModuleBlogController;
use Modules\Book\Http\Controllers\Frontend\BookController as ModuleBookController;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Smoke, route, and DI container resolution tests for the 35 frontend, auth,
 * portal, and module controllers previously lacking test references.
 */
class FrontendAndPortalControllersSmokeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: class-string}>
     */
    public static function controllerClassProvider(): array
    {
        return [
            'AuthorBlogController' => [AuthorBlogController::class],
            'AuthorController' => [AuthorController::class],
            'AuthorHonorariumController' => [AuthorHonorariumController::class],
            'BookRequestController' => [BookRequestController::class],
            'CartController' => [CartController::class],
            'ContactController' => [ContactController::class],
            'GoogleMerchantController' => [GoogleMerchantController::class],
            'HomeController' => [HomeController::class],
            'OrderController' => [OrderController::class],
            'OrderTrackingController' => [OrderTrackingController::class],
            'PaymentController' => [PaymentController::class],
            'ProductController' => [ProductController::class],
            'PublisherController' => [PublisherController::class],
            'ResearchController' => [ResearchController::class],
            'ReviewController' => [ReviewController::class],
            'ShareController' => [ShareController::class],
            'ShortLinkController' => [ShortLinkController::class],
            'SitemapController' => [SitemapController::class],
            'SocialProofController' => [SocialProofController::class],
            'TtsController' => [TtsController::class],
            'UserController' => [UserController::class],
            'WebUtilityController' => [WebUtilityController::class],
            'CaptchaController' => [CaptchaController::class],
            'LoginController' => [LoginController::class],
            'PasswordResetController' => [PasswordResetController::class],
            'PasswordResetOtpController' => [PasswordResetOtpController::class],
            'AuthorDashboardController' => [AuthorDashboardController::class],
            'AuthorEbookController' => [AuthorEbookController::class],
            'AuthorPayoutController' => [AuthorPayoutController::class],
            'PublisherPortalController' => [PublisherPortalController::class],
            'SellerDashboardController' => [SellerDashboardController::class],
            'BillingController' => [BillingController::class],
            'ModuleAuthorController' => [ModuleAuthorController::class],
            'ModuleBlogController' => [ModuleBlogController::class],
            'ModuleBookController' => [ModuleBookController::class],
        ];
    }

    #[DataProvider('controllerClassProvider')]
    public function test_controller_is_resolvable_from_container(string $controllerClass): void
    {
        $instance = app()->make($controllerClass);
        $this->assertInstanceOf($controllerClass, $instance);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function publicGetEndpointsProvider(): array
    {
        return [
            'home' => ['/'],
            'books' => ['/books'],
            'authors' => ['/authors'],
            'publishers' => ['/publishers'],
            'research' => ['/research'],
            'blog' => ['/blog'],
            'cart' => ['/cart'],
            'track-order' => ['/track-order'],
            'ads-txt' => ['/ads.txt'],
            'csrf-token' => ['/auth/csrf-token'],
            'captcha' => ['/auth/captcha/generate'],
            'reviews-list' => ['/reviews'],
            'recent-orders' => ['/api/recent-orders'],
            'sitemap' => ['/sitemap.xml'],
            'google-merchant' => ['/google-merchant-feed.xml'],
        ];
    }

    #[DataProvider('publicGetEndpointsProvider')]
    public function test_public_endpoints_respond_successfully(string $uri): void
    {
        $response = $this->get($uri);
        $this->assertTrue(
            in_array($response->getStatusCode(), [200, 301, 302], true),
            "Unexpected status {$response->getStatusCode()} for {$uri}"
        );
    }

    public function test_protected_portal_endpoints_redirect_guests(): void
    {
        foreach (['/my-account', '/author/dashboard', '/publisher/dashboard'] as $uri) {
            $this->get($uri)->assertRedirect(route('login'));
        }
    }
}
