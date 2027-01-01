<?php

use Illuminate\Support\Facades\Route;
use Modules\Book\Http\Controllers\Frontend\BookController;
use Modules\Blog\Http\Controllers\Frontend\BlogController;
use Modules\Ebook\Http\Controllers\Frontend\EbookController;
use Modules\Webzine\Http\Controllers\Frontend\WebzineController;
use App\Http\Controllers\AuthorController;
use App\Http\Controllers\PublisherController;
use App\Http\Controllers\ResearchController;
use App\Http\Controllers\AdminController;

use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Admin\ContentController;
use App\Http\Controllers\Admin\RegistrationApprovalController;
use App\Http\Controllers\Admin\SubAdminController;
use App\Http\Controllers\Admin\AdminAccessController;
use App\Support\ContentTypes;
use App\Http\Controllers\SubAdmin\BillingController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\HomeController;

use App\Http\Controllers\CartController;
use App\Http\Controllers\Admin\PaymentAdminController;
use App\Http\Controllers\Auth\CaptchaController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\Admin\ProductAdminController;

/*
|--------------------------------------------------------------------------
| Web Routes (Ideap Platform Core Routes)
|--------------------------------------------------------------------------
*/

// --- Language Switcher ------------------------------------------------------
Route::get('/lang/{locale}', [\App\Http\Controllers\WebUtilityController::class, 'switchLocale'])->name('lang.switch');

// --- XML Sitemaps, Sitemap Index & RSS Feed for Worldwide SEO & Aggregators ---
Route::get('/sitemap.xml', [\App\Http\Controllers\SitemapController::class, 'index'])->name('sitemap');
Route::get('/sitemaps/sitemap-index.xml', [\App\Http\Controllers\SitemapController::class, 'sitemapIndex'])->name('sitemap.index');
Route::get('/sitemaps/pages.xml', [\App\Http\Controllers\SitemapController::class, 'pagesSitemap'])->name('sitemap.pages');
Route::get('/sitemaps/posts.xml', [\App\Http\Controllers\SitemapController::class, 'postsSitemap'])->name('sitemap.posts');
Route::get('/sitemaps/blog.xml', [\App\Http\Controllers\SitemapController::class, 'postsSitemap'])->name('sitemap.blog');
Route::get('/sitemaps/ideapatra.xml', [\App\Http\Controllers\SitemapController::class, 'postsSitemap'])->name('sitemap.ideapatra');
Route::get('/sitemaps/books.xml', [\App\Http\Controllers\SitemapController::class, 'booksSitemap'])->name('sitemap.books');
Route::get('/sitemaps/ebooks.xml', [\App\Http\Controllers\SitemapController::class, 'ebooksSitemap'])->name('sitemap.ebooks');
Route::get('/sitemaps/magazines.xml', [\App\Http\Controllers\SitemapController::class, 'magazinesSitemap'])->name('sitemap.magazines');
Route::get('/sitemaps/webzines.xml', [\App\Http\Controllers\SitemapController::class, 'magazinesSitemap'])->name('sitemap.webzines');
Route::get('/sitemaps/products.xml', [\App\Http\Controllers\SitemapController::class, 'productsSitemap'])->name('sitemap.products');
Route::get('/sitemaps/authors.xml', [\App\Http\Controllers\SitemapController::class, 'authorsSitemap'])->name('sitemap.authors');
Route::get('/sitemaps/publishers.xml', [\App\Http\Controllers\SitemapController::class, 'publishersSitemap'])->name('sitemap.publishers');
Route::get('/sitemaps/categories.xml', [\App\Http\Controllers\SitemapController::class, 'categoriesSitemap'])->name('sitemap.categories');
Route::get('/sitemaps/research.xml', [\App\Http\Controllers\SitemapController::class, 'researchSitemap'])->name('sitemap.research');
Route::get('/sitemaps/{slug}.xml', [\App\Http\Controllers\SitemapController::class, 'dynamicPageSitemap'])->name('sitemap.dynamic');
Route::get('/sitemap/ping', [\App\Http\Controllers\SitemapController::class, 'pingSearchEngines'])->middleware(['auth', 'role:admin', 'throttle:6,1,sitemap.ping-2ab740'])->name('sitemap.ping');
Route::get('/feed', [\App\Http\Controllers\SitemapController::class, 'feed'])->name('feed');
Route::get('/rss.xml', [\App\Http\Controllers\SitemapController::class, 'feed'])->name('rss');

// --- Google Merchant Center Product Feed (Google Shopping) ---
Route::get('/google-merchant-feed.xml', [\App\Http\Controllers\GoogleMerchantController::class, 'feedXml'])->name('google.merchant.xml');
Route::get('/google-merchant-products.tsv', [\App\Http\Controllers\GoogleMerchantController::class, 'feedTsv'])->name('google.merchant.tsv');
Route::get('/feeds/google-merchant.xml', [\App\Http\Controllers\GoogleMerchantController::class, 'feedXml'])->name('google.merchant.feed');
Route::get('/merchant-products.xml', [\App\Http\Controllers\GoogleMerchantController::class, 'feedXml'])->name('google.merchant.alt');

// --- Google AdSense Authorized Seller ads.txt ---
Route::get('/ads.txt', [\App\Http\Controllers\WebUtilityController::class, 'adsTxt'])->name('ads.txt');

// --- Auth routes (login / logout / OTP Password Setup) -----------------------
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login')->middleware('guest');
// Not behind "guest": a login sent from a tab opened before signing in elsewhere used to get an HTML redirect
// instead of an answer (the form showed "Sign in failed"). The controller switches accounts cleanly instead.
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:20,1');
Route::post('/login/otp/send', [LoginController::class, 'sendLoginOtp'])->middleware('throttle:5,1,login.otp.send')->name('login.otp.send');
Route::post('/login/otp/verify-set-password', [LoginController::class, 'verifyOtpAndSetPassword'])->middleware('throttle:10,1,login.otp.verify')->name('login.otp.verify-set-password');
Route::get('/login/refresh-bot-challenge', [LoginController::class, 'refreshBotChallenge'])->name('login.refresh-bot');
Route::get('/login/visual-challenge', [LoginController::class, 'getVisualChallenge'])->name('login.visual-challenge');
Route::match(['get', 'post'], '/logout', [LoginController::class, 'logout'])->name('logout');
Route::controller(\App\Http\Controllers\Auth\TwoStepController::class)->middleware('auth')->group(function () {
    Route::get('/login/second-step', 'show')->name('two-step.show');
    Route::post('/login/second-step', 'check')->middleware('throttle:10,1,two-step')->name('two-step.check');
});

// --- Password Reset via Email / WhatsApp (+8801558712810) ---
Route::get('/forgot-password', [\App\Http\Controllers\Auth\PasswordResetController::class, 'showRequestForm'])->name('password.request')->middleware('guest');
Route::post('/forgot-password', [\App\Http\Controllers\Auth\PasswordResetController::class, 'sendResetLink'])->middleware('throttle:5,1,password.send')->name('password.email')->middleware('guest');
Route::post('/forgot-password/send', [\App\Http\Controllers\Auth\PasswordResetController::class, 'sendResetLink'])->middleware('throttle:5,1,password.send')->name('password.send-otp')->middleware('guest');
Route::get('/reset-password-otp', [\App\Http\Controllers\Auth\PasswordResetController::class, 'showOtpResetForm'])->name('password.reset-otp')->middleware('guest');
Route::post('/verify-password-otp', [\App\Http\Controllers\Auth\PasswordResetController::class, 'verifyOtp'])->middleware('throttle:10,1,password.verify')->name('password.verify-otp')->middleware('guest');
Route::post('/reset-password-otp', [\App\Http\Controllers\Auth\PasswordResetController::class, 'resetPasswordWithOtp'])->middleware('throttle:10,1,password.verify')->name('password.update-otp')->middleware('guest');
Route::get('/reset-password/{token}', [\App\Http\Controllers\Auth\PasswordResetController::class, 'showResetForm'])->name('password.reset')->middleware('guest');
Route::post('/reset-password', [\App\Http\Controllers\Auth\PasswordResetController::class, 'resetPassword'])->name('password.update')->middleware(['guest', 'throttle:10,1']);


// --- Search ------------------------------------------------------------------
Route::get('/search', [BookController::class, 'index'])->name('search');
Route::get('/search/suggest', [BookController::class, 'suggest'])->name('search.suggest');

// --- Electronics & Stationery Stores -----------------------------------------
Route::get('/electronics', [ProductController::class, 'electronics'])->name('products.electronics');
Route::get('/stationery', [ProductController::class, 'stationery'])->name('products.stationery');
Route::get('/appliances', [ProductController::class, 'appliance'])->name('products.appliance');
Route::get('/grocery', [ProductController::class, 'grocery'])->name('products.grocery');
Route::post('/products/{id}/wish', [\App\Http\Controllers\BuyerServiceController::class, 'wishProduct'])->whereNumber('id')->middleware(['auth', 'throttle:60,1'])->name('products.wish');
Route::post('/stock-alert', [\App\Http\Controllers\BuyerServiceController::class, 'stockAlert'])->middleware('throttle:10,1')->name('stock.alert');
Route::get('/products/quick-view/{id}', [ProductController::class, 'quickView'])->name('products.quick-view');
Route::get('/products/find/{type}', [ProductController::class, 'find'])->whereIn('type', array_keys(\App\Models\Product::TYPES))->middleware('throttle:120,1')->name('products.find');
Route::get('/products/count/{type}', [ProductController::class, 'count'])->whereIn('type', array_keys(\App\Models\Product::TYPES))->middleware('throttle:120,1')->name('products.count');
Route::post('/shopping-lists', [\App\Http\Controllers\ShoppingListController::class, 'store'])->middleware(['auth', 'throttle:30,1'])->name('lists.store');
Route::put('/shopping-lists/{id}', [\App\Http\Controllers\ShoppingListController::class, 'update'])->whereNumber('id')->middleware(['auth', 'throttle:30,1'])->name('lists.update');
Route::delete('/shopping-lists/{id}', [\App\Http\Controllers\ShoppingListController::class, 'destroy'])->whereNumber('id')->middleware(['auth', 'throttle:30,1'])->name('lists.destroy');
Route::get('/products/compare', [ProductController::class, 'compare'])->name('products.compare');
Route::get('/packages', [ProductController::class, 'bundles'])->name('bundles.index');
Route::get('/products/{type}/{slug}', [ProductController::class, 'show'])->name('products.show');
Route::get('/electronics/{slug}', [\App\Http\Controllers\WebUtilityController::class, 'redirectElectronics']);
Route::get('/stationery/{slug}', [\App\Http\Controllers\WebUtilityController::class, 'redirectStationery']);
Route::get('/grocery/{slug}', [\App\Http\Controllers\WebUtilityController::class, 'redirectGrocery']);

// --- Wishlist / Cart / Checkout ----------------------------------------------
// The wishlist lives in the account page; this used to send people to the book list instead.
Route::get('/wishlist', [\App\Http\Controllers\WebUtilityController::class, 'wishlistRedirect'])->name('wishlist')->middleware('auth');
Route::get('/cart', [CartController::class, 'index'])->name('cart');
Route::get('/checkout', [CartController::class, 'index'])->name('checkout');
Route::match(['get', 'post'], '/cart/checkout', [\App\Http\Controllers\WebUtilityController::class, 'cartCheckout'])->name('cart.checkout');
Route::post('/cart/validate-coupon', [CartController::class, 'validateCoupon'])->middleware('throttle:30,1')->name('cart.validate-coupon');
Route::post('/cart/quote', [CartController::class, 'quote'])->middleware('throttle:120,1')->name('cart.quote');
Route::get('/cart/saved', [CartController::class, 'saved'])->middleware(['auth', 'throttle:60,1'])->name('cart.saved');
Route::post('/cart/saved', [CartController::class, 'sync'])->middleware(['auth', 'throttle:120,1'])->name('cart.sync');
Route::post('/cart/add', [\App\Http\Controllers\WebUtilityController::class, 'cartAddFallback'])->middleware('throttle:30,1')->name('cart.add');
// Short share links: /p/12 (product), /e/ (e-book), /w/ (webzine), /a/ (author), /l/ (blog post)
Route::get('/{prefix}/{id}', [\App\Http\Controllers\ShortLinkController::class, 'go'])->where(['prefix' => 'p|e|w|a|l', 'id' => '[0-9]{1,9}'])->name('short');
Route::get('/track-order', [\App\Http\Controllers\OrderTrackingController::class, 'show'])->name('order.track');
Route::post('/track-order', [\App\Http\Controllers\OrderTrackingController::class, 'lookup'])->middleware('throttle:20,1,order.track.lookup-d5f954')->name('order.track.lookup');
Route::post('/track-order/payment', [\App\Http\Controllers\OrderTrackingController::class, 'reportPayment'])->middleware('throttle:6,1,order.track.payment')->name('order.track.payment');
Route::controller(\App\Http\Controllers\BuyerOrderController::class)->group(function () {
    Route::get('/order-placed/{number}', 'placed')->name('order.placed');
    Route::post('/my-order/{number}/cancel', 'cancel')->middleware('throttle:10,1')->name('order.cancel');
    Route::post('/my-order/{number}/return', 'askReturn')->middleware('throttle:10,1')->name('order.return');
});
Route::get('/newsletter/stop/{token}', [\App\Http\Controllers\BuyerServiceController::class, 'unsubscribe'])->name('newsletter.stop');
Route::post('/newsletter/subscribe', [\App\Http\Controllers\BuyerServiceController::class, 'subscribe'])->middleware('throttle:20,1')->name('newsletter.subscribe');

// --- Reviews & Comments (Dynamic, Registered & Guest Safe) -------------------
Route::post('/reviews', [\App\Http\Controllers\ReviewController::class, 'store'])->middleware('throttle:20,1')->name('reviews.store');
Route::get('/reviews', [\App\Http\Controllers\ReviewController::class, 'list'])->name('reviews.list');
// --- Automated & Online Payment Gateway Routes -----------------------------
Route::controller(\App\Http\Controllers\PaymentController::class)->group(function () {
    // bKash PGW
    Route::post('/payment/bkash/create', 'createBkashPayment')->middleware('throttle:30,1')->name('bkash.create');
    Route::match(['get', 'post'], '/payment/bkash/callback', 'bkashCallback')->name('bkash.callback');

    // Nagad PGW
    Route::post('/payment/nagad/create', 'createNagadPayment')->middleware('throttle:30,1')->name('nagad.create');
    Route::match(['get', 'post'], '/payment/nagad/callback', 'nagadCallback')->name('nagad.callback');

    // SSLCommerz PGW
    Route::post('/payment/sslcommerz/create', 'createSslcommerzPayment')->middleware('throttle:30,1')->name('sslcommerz.create');
    Route::post('/payment/sslcommerz/success', 'sslcommerzSuccess')->middleware('throttle:120,1')->name('sslcommerz.success');
    Route::post('/payment/sslcommerz/fail', 'sslcommerzFail')->middleware('throttle:120,1')->name('sslcommerz.fail');
    Route::post('/payment/sslcommerz/cancel', 'sslcommerzCancel')->middleware('throttle:120,1')->name('sslcommerz.cancel');
    Route::post('/payment/sslcommerz/ipn', 'sslcommerzIpn')->middleware('throttle:120,1')->name('sslcommerz.ipn');

    // Global Payment Result Pages
    Route::get('/payment/success', 'success')->name('payment.success');
    Route::get('/payment/fail', 'fail')->name('payment.fail');
});

Route::get('/webzines/archive', [\App\Http\Controllers\WebUtilityController::class, 'webzineArchiveRedirect'])->name('webzine.archive');

// --- Storage Fallback Route for Live Shared Hosts & CPanel without Symlink ---
Route::get('/storage/{path}', [\App\Http\Controllers\WebUtilityController::class, 'serveStorage'])->where('path', '.*')->name('storage.file');

// Public / Client Invoice & Delivery Challan Viewer (Link & QR access)
Route::get('/invoices/view/{token}', [\App\Http\Controllers\Admin\IdeaAccountingController::class, 'publicShow'])->name('invoices.public.show');
Route::get('/invoices/view/{token}/preview.png', [\App\Http\Controllers\Admin\IdeaAccountingController::class, 'publicOgImage'])->name('invoices.public.og');

// হোমপেজ
Route::get('/', [HomeController::class, 'index'])->name('home');

// Shop Routes (Redirect 301 permanently to /books to prevent duplicate URL canonical issues in Search Console)
Route::prefix('shop')->group(function () {
    Route::get('/', [\App\Http\Controllers\WebUtilityController::class, 'shopIndexRedirect'])->name('shop.index');
    Route::get('/category/{slug}', [\App\Http\Controllers\WebUtilityController::class, 'booksCategoryRedirect']);
    Route::get('/{slug}', [\App\Http\Controllers\WebUtilityController::class, 'shopShowRedirect'])->name('shop.show');
    Route::get('/{slug}/preview', [\App\Http\Controllers\WebUtilityController::class, 'shopPreviewRedirect'])->name('shop.preview');
    Route::get('/{id}/quick-view', [BookController::class, 'quickView'])->name('shop.quick-view');
});

// Books Routes (Canonical Primary Shop)
Route::prefix('books')->name('book.')->group(function () {
    Route::get('/', [BookController::class, 'index'])->name('index');
    Route::get('/category/{slug}', [\App\Http\Controllers\WebUtilityController::class, 'booksCategoryRedirect'])->name('category');
    Route::get('/{slug}', [BookController::class, 'show'])->name('show');
    Route::get('/{slug}/preview', [BookController::class, 'preview'])->name('preview');
    Route::get('/{id}/quick-view', [BookController::class, 'quickView'])->name('quick-view');
    // Share sheet + wishlist button on the book page (JSON)
    Route::get('/{slug}/share-card.jpg', [\Modules\Book\Http\Controllers\Frontend\BookEngagementController::class, 'shareCard'])->name('share-card');
    Route::post('/wishlist/sync', [\Modules\Book\Http\Controllers\Frontend\BookEngagementController::class, 'syncWishlist'])->middleware(['auth', 'throttle:20,1,wishlist.sync-7486f3'])->name('wishlist.sync');
    Route::post('/{id}/share', [\Modules\Book\Http\Controllers\Frontend\BookEngagementController::class, 'share'])->whereNumber('id')->middleware('throttle:30,1,share-0be30d')->name('share');
    Route::post('/{id}/wishlist', [\Modules\Book\Http\Controllers\Frontend\BookEngagementController::class, 'toggleWishlist'])->whereNumber('id')->middleware('throttle:60,1,wishlist.toggle-040e5e')->name('wishlist.toggle');
});

// Category Friendly Canonical Routes
Route::get('/category/{slug}', [\App\Http\Controllers\WebUtilityController::class, 'booksCategoryRedirect'])->name('category.show');

Route::post('/book-requests', [\App\Http\Controllers\BookRequestController::class, 'store'])->middleware('throttle:20,1')->name('book-requests.store');
Route::post('/orders', [\App\Http\Controllers\OrderController::class, 'store'])->middleware('throttle:30,1')->name('orders.store');
Route::get('/api/recent-orders', [\App\Http\Controllers\SocialProofController::class, 'getRecentOrders']);

// Blog routes are defined in the Blog module (Modules/Blog/Routes/web.php), which
// already registers blog.index / blog.show / blog.category / blog.tag.

// Bengali speech fallback for the audiobook player (browsers without a Bengali voice)
Route::get('/tts/bn', [\App\Http\Controllers\TtsController::class, 'bengali'])->middleware('throttle:120,1,tts.bn-aa00ef')->name('tts.bn');

// Ebook Routes
Route::prefix('ebooks')->name('ebook.')->group(function () {
    Route::get('/', [\Modules\Ebook\Http\Controllers\Frontend\EbookController::class, 'index'])->name('index');
    Route::get('/{slug}', [\Modules\Ebook\Http\Controllers\Frontend\EbookController::class, 'show'])->name('show');
    Route::get('/{slug}/share.png', [\Modules\Ebook\Http\Controllers\Frontend\EbookController::class, 'shareImage'])->middleware('throttle:60,1,ebook-share')->name('share-image');
    Route::get('/{slug}/read', [\Modules\Ebook\Http\Controllers\Frontend\EbookController::class, 'read'])->name('read');
    Route::get('/{slug}/preview', [\Modules\Ebook\Http\Controllers\Frontend\EbookController::class, 'preview'])->name('preview');
    Route::get('/{slug}/download', [\Modules\Ebook\Http\Controllers\Frontend\EbookController::class, 'download'])->name('download');
    Route::post('/{slug}/claim', [\Modules\Ebook\Http\Controllers\Frontend\EbookController::class, 'claim'])->middleware('throttle:30,1')->name('claim');
    Route::get('/{id}/stream', [\Modules\Ebook\Http\Controllers\Frontend\EbookController::class, 'stream'])->middleware('throttle:60,1,ebook-stream')->name('stream');
    Route::post('/{id}/progress', [\Modules\Ebook\Http\Controllers\Frontend\EbookController::class, 'saveProgress'])->middleware('throttle:90,1,progress-eab0c2')->name('progress');
});

// Offline shelf: books kept in the reader's own browser (page: no personal data in it, see EbookOfflineController)
Route::prefix('my-ebooks')->name('ebook.offline')->controller(\Modules\Ebook\Http\Controllers\Frontend\EbookOfflineController::class)->group(function () {
    Route::get('/', 'page');
    Route::get('/sync', 'sync')->middleware('throttle:60,1,ebook-sync')->name('.sync');
    Route::post('/{id}/keep', 'keep')->middleware(['auth', 'throttle:30,1,ebook-keep'])->whereNumber('id')->name('.keep');
    Route::post('/{id}/drop', 'drop')->middleware(['auth', 'throttle:60,1,ebook-drop'])->whereNumber('id')->name('.drop');
});

// Webzine routes are defined in the Webzine module (Modules/Webzine/Routes/web.php)
// Removed duplicate route group to avoid duplicate route name "webzine.index".

// Author Routes
//
// NOTE: the Author/Publisher modules register authors/{slug} and publishers/{slug}
// before this file loads, so those module routes are what actually serve the detail
// pages. The `.show` names below stay declared because views link to them and the
// generated URL resolves to the module route.
Route::prefix('authors')->name('authors.')->group(function () {
    Route::get('/', [AuthorController::class, 'index'])->name('index');
    Route::get('/{author}', [AuthorController::class, 'show'])->name('show');
});

// Publisher Routes
Route::prefix('publishers')->name('publishers.')->group(function () {
    Route::get('/', [PublisherController::class, 'index'])->name('index');
    Route::get('/{publisher}', [PublisherController::class, 'show'])->name('show');
});

// Research Routes — these override the Research module's index/show on purpose.
Route::prefix('research')->name('research.')->group(function () {
    Route::get('/', [ResearchController::class, 'index'])->name('index');
    Route::get('/{slug}', [ResearchController::class, 'show'])->name('show');
});

// Ideapatra (আইডিয়াপত্র) Route Aliases & Honorarium Sending
Route::prefix('ideapatra')->name('ideapatra.')->group(function () {
    Route::get('/', [\Modules\Blog\Http\Controllers\Frontend\BlogController::class, 'index'])->name('index');
    Route::get('/category/{slug}', [\Modules\Blog\Http\Controllers\Frontend\BlogController::class, 'category'])->name('category');
    Route::get('/tag/{slug}', [\Modules\Blog\Http\Controllers\Frontend\BlogController::class, 'tag'])->name('tag');
    Route::get('/write', [\App\Http\Controllers\AuthorBlogController::class, 'writeGateway'])->name('write');
    Route::post('/honorarium/send', [\App\Http\Controllers\AuthorHonorariumController::class, 'store'])->middleware('throttle:20,1')->name('honorarium.send');
    Route::get('/{slug}', [\Modules\Blog\Http\Controllers\Frontend\BlogController::class, 'show'])->name('show');
});
Route::post('/blog/honorarium/send', [\App\Http\Controllers\AuthorHonorariumController::class, 'store'])->middleware('throttle:20,1')->name('blog.honorarium.send');
Route::post('/author-honorarium/send', [\App\Http\Controllers\AuthorHonorariumController::class, 'store'])->middleware('throttle:20,1')->name('author.honorarium.send');

// Static & Information Pages
Route::view('/hub', 'frontend.pages.hub')->name('hub');
Route::view('/about', 'frontend.pages.about')->name('about');
// Share sheet counter for posts, e-books, webzines, authors and site pages (App\Support\Share)
Route::post('/share/{type}/{key}', [\App\Http\Controllers\ShareController::class, 'track'])->where(['type' => 'post|ebook|webzine|author|product|page', 'key' => '[A-Za-z0-9_-]{1,60}'])->middleware('throttle:40,1,share')->name('share.track');
Route::view('/faq', 'frontend.pages.faq')->name('faq');
Route::view('/terms', 'frontend.pages.terms')->name('terms');
Route::view('/terms-and-conditions', 'frontend.pages.terms')->name('terms.conditions');
Route::view('/privacy', 'frontend.pages.privacy')->name('privacy');
Route::view('/privacy-policy', 'frontend.pages.privacy')->name('privacy.policy');
Route::view('/refund-policy', 'frontend.pages.refund')->name('refund.policy');
Route::get('/shipping-policy', [\App\Http\Controllers\ShopPagesController::class, 'shipping'])->name('shipping.policy');
Route::get('/club', [\App\Http\Controllers\ShopPagesController::class, 'club'])->name('club');
Route::post('/club', [\App\Http\Controllers\ShopPagesController::class, 'joinClub'])->middleware(['auth', 'throttle:6,10'])->name('club.join');
Route::view('/book-request', 'frontend.pages.book-request')->name('book-request');
Route::get('/wholesale', [\App\Http\Controllers\ShopPagesController::class, 'wholesale'])->name('wholesale');
Route::get('/kids', [\App\Http\Controllers\ShopPagesController::class, 'kids'])->name('kids');
Route::post('/blog-like/{id}', [\Modules\Blog\Http\Controllers\Frontend\BlogController::class, 'like'])->whereNumber('id')->middleware('throttle:30,1')->name('blog.like');
Route::view('/documents', 'frontend.pages.documents')->name('documents');
Route::view('/contact', 'frontend.pages.contact')->name('contact');
Route::post('/contact/submit', [\App\Http\Controllers\ContactController::class, 'submit'])->middleware('throttle:6,10,contact.submit-3fa27a')->name('contact.submit');

// --- Registration & CAPTCHA routes (Consolidated & Throttled) -----------------
Route::get('/auth/csrf-token', [\App\Http\Controllers\WebUtilityController::class, 'csrfToken'])->name('auth.csrf-token');
Route::get('/auth/captcha/generate', [CaptchaController::class, 'generate'])->middleware('throttle:60,1,captcha.generate')->name('auth.captcha.generate');
Route::post('/auth/captcha/verify', [CaptchaController::class, 'verify'])->middleware('throttle:30,1,captcha.verify')->name('auth.captcha.verify');

Route::get('/register', [\App\Http\Controllers\WebUtilityController::class, 'registerRedirect'])->name('register');
Route::get('/register/choose', [\App\Http\Controllers\WebUtilityController::class, 'registerRedirect'])->name('register.choose');
Route::get('/register/author', [\App\Http\Controllers\WebUtilityController::class, 'registerAuthorRedirect'])->name('register.author');
Route::get('/register/publisher', [\App\Http\Controllers\WebUtilityController::class, 'registerPublisherRedirect'])->name('register.publisher');

Route::post('/register/complete', [RegistrationController::class, 'completeUnifiedRegistration'])->middleware('throttle:10,1,register.complete-5a712f')->name('register.complete');
Route::get('/register-success', [RegistrationController::class, 'registrationSuccess'])->name('register.success');
Route::post('/register/send-email-otp', [RegistrationController::class, 'sendEmailOtp'])->middleware('throttle:5,1,register.send-email-otp-da2f15')->name('register.send-email-otp');
Route::post('/register/verify-email-otp', [RegistrationController::class, 'verifyEmailOtp'])->middleware('throttle:10,1,register.verify-email-otp-a80854')->name('register.verify-email-otp');
Route::post('/register/check-phone', [RegistrationController::class, 'checkPhoneConflict'])->middleware('throttle:20,1,register.check-phone')->name('register.check-phone');
Route::post('/register/check-password', [RegistrationController::class, 'checkPassword'])->middleware('throttle:20,1,register.check-password')->name('register.check-password');
Route::post('/register/send-otp', [RegistrationController::class, 'sendOtp'])->middleware('throttle:5,1,register.send-otp-48c2c1')->name('register.send-otp');
Route::post('/register/verify-otp', [RegistrationController::class, 'verifyOtp'])->middleware('throttle:10,1,register.verify-otp-546ed9')->name('register.verify-otp');
Route::post('/register/quick-customer', [RegistrationController::class, 'quickCustomerRegister'])->middleware('throttle:15,1')->name('register.quick-customer');
Route::get('/pending-approval', [RegistrationController::class, 'pendingApproval'])->name('pending.approval');

// A sales representative's own shop link
Route::get('/s/{code}', [\App\Http\Controllers\Seller\SellerDeskController::class, 'shopLink'])
    ->where('code', '\d+-[a-f0-9]{8}')->middleware('throttle:30,1,seller-link')->name('seller.link');

// The seller's own page on the site, and a bill as its customer sees it
Route::get('/seller-shop/{code}', [\App\Http\Controllers\Seller\ShopController::class, 'page'])->where('code', '\d+-[a-f0-9]{8}')->middleware('throttle:60,1,seller-shop-page')->name('seller.shop');
Route::prefix('b/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->controller(\App\Http\Controllers\PublicBillController::class)->name('bill.public')->group(function () {
    Route::get('/', 'show')->middleware('throttle:60,1,bill-public');
    Route::post('/paid', 'claim')->middleware('throttle:5,1,bill-claim')->name('.claim');
    Route::post('/opinion', 'feedback')->middleware('throttle:5,1,bill-feedback')->name('.feedback');
});

// The QR on a signed appointment letter
Route::match(['get', 'post'], '/appointment-verify/{token}', [\App\Http\Controllers\Admin\AppointmentLetterController::class, 'verify'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1,appointment-verify')->name('appointment.verify');

// A representative's own appointment letter: readable and acceptable before approval
Route::middleware('auth')->controller(\App\Http\Controllers\Admin\AppointmentLetterController::class)->group(function () {
    Route::get('/seller-appointment', 'mine')->name('appointment.mine');
    Route::post('/seller-appointment', 'accept')->middleware('throttle:10,1,appointment-accept')->name('appointment.accept');
    Route::post('/seller-appointment/question', 'ask')->middleware('throttle:5,1,appointment-ask')->name('appointment.ask');
});

Route::get('/register/{type}', [\App\Http\Controllers\WebUtilityController::class, 'registerTypeRedirect'])->whereIn('type', ['seller', 'publisher', 'author', 'buyer'])->name('register.form');
Route::post('/register/{type}', [RegistrationController::class, 'register'])->whereIn('type', ['seller', 'publisher', 'author', 'buyer'])->middleware('throttle:15,1')->name('register.submit');

// Leave an admin "view as user" session (the viewed user is not an admin, so this sits outside the admin group)
Route::post('/impersonate/leave', [\App\Http\Controllers\Admin\ImpersonationController::class, 'leave'])->middleware(['auth', 'throttle:30,1'])->name('impersonate.leave');

// --- User Account & Portal (Buyer / Customer) --------------------------------
Route::prefix('my-account')->middleware('auth')->group(function () {
    Route::get('/', [\App\Http\Controllers\UserController::class, 'dashboard'])->name('my-account');
    Route::post('/profile', [\App\Http\Controllers\UserController::class, 'updateProfile'])->middleware('throttle:30,1')->name('my-account.profile.update');
    Route::post('/phone/send-otp', [\App\Http\Controllers\UserController::class, 'sendPhoneOtp'])->middleware('throttle:3,1,my-account.phone.send-otp-254869')->name('my-account.phone.send-otp');
    Route::post('/address', [\App\Http\Controllers\UserController::class, 'updateAddress'])->middleware('throttle:30,1')->name('my-account.address.update');
    Route::post('/password', [\App\Http\Controllers\UserController::class, 'updatePassword'])->middleware('throttle:10,1')->name('my-account.password.update');
    Route::post('/kyc', [\App\Http\Controllers\UserController::class, 'updateKyc'])->middleware('throttle:15,1')->name('my-account.kyc.update');
    Route::get('/orders/{id}', [\App\Http\Controllers\UserController::class, 'orderDetails'])->name('my-account.orders.details');
    Route::post('/tickets', [\App\Http\Controllers\BuyerServiceController::class, 'openTicket'])->middleware('throttle:6,1')->name('my-account.tickets.store');
    Route::post('/tickets/{id}/reply', [\App\Http\Controllers\BuyerServiceController::class, 'replyTicket'])->middleware('throttle:15,1')->name('my-account.tickets.reply');
    Route::post('/affiliate/withdraw', [\App\Http\Controllers\BuyerServiceController::class, 'withdraw'])->middleware('throttle:4,1')->name('my-account.affiliate.withdraw');
    Route::post('/wishlist/remove/{id}', [\App\Http\Controllers\UserController::class, 'removeFromWishlist'])->middleware('throttle:60,1')->name('my-account.wishlist.remove');
});

Route::get('/user', [\App\Http\Controllers\WebUtilityController::class, 'userPortalRedirect'])->name('user.portal');

// --- Publisher Portal & Catalog Management ---
Route::prefix('publisher')->name('publisher.')->middleware(['auth', 'portal.approved:publisher'])->group(function () {
    Route::get('/dashboard', [\App\Http\Controllers\Publisher\PublisherPortalController::class, 'dashboard'])->name('dashboard');
    Route::post('/books', [\App\Http\Controllers\Publisher\PublisherPortalController::class, 'storeBook'])->middleware('throttle:30,1')->name('books.store');
    Route::get('/books/{id}/edit', [\App\Http\Controllers\Publisher\PublisherPortalController::class, 'editBook'])->name('books.edit');
    Route::put('/books/{id}', [\App\Http\Controllers\Publisher\PublisherPortalController::class, 'updateBook'])->name('books.update');
    Route::post('/books/{id}/quick-update', [\App\Http\Controllers\Publisher\PublisherPortalController::class, 'quickUpdateBook'])->middleware('throttle:60,1')->name('books.quick-update');
    Route::delete('/books/{id}', [\App\Http\Controllers\Publisher\PublisherPortalController::class, 'destroyBook'])->name('books.destroy');
    Route::post('/profile', [\App\Http\Controllers\Publisher\PublisherPortalController::class, 'updateProfile'])->middleware('throttle:30,1')->name('profile.update');
    Route::get('/purchases/{id}/challan', [\App\Http\Controllers\Publisher\PublisherPortalController::class, 'printChallan'])->name('purchases.challan');
    Route::post('/quick/category', [\App\Http\Controllers\Publisher\PublisherPortalController::class, 'quickStoreCategory'])->middleware('throttle:30,1')->name('quick.category');
    Route::post('/quick/author', [\App\Http\Controllers\Publisher\PublisherPortalController::class, 'quickStoreAuthor'])->middleware('throttle:30,1')->name('quick.author');
});

// Company Panel route alias (Publisher/seller company-panel redirect)
Route::middleware(['auth'])->group(function () {
    Route::get('/company-panel', [\App\Http\Controllers\WebUtilityController::class, 'companyPanelOverview'])->name('company-panel');
    Route::get('/company-panel/today-purchase-list', [\App\Http\Controllers\WebUtilityController::class, 'companyPanelTodayPurchases'])->name('company-panel.today-purchases');
    Route::get('/company-panel/book-list', [\App\Http\Controllers\WebUtilityController::class, 'companyPanelBooks'])->name('company-panel.books');
    Route::get('/company-panel/add-book', [\App\Http\Controllers\WebUtilityController::class, 'companyPanelAddBook'])->name('company-panel.add-book');
    Route::get('/company-panel/product-entry', [\App\Http\Controllers\WebUtilityController::class, 'companyPanelAddBook'])->name('company-panel.product-entry');
});


// --- Author Portal (KDP Self-Publishing, Royalties, Payouts & Blogs) --------
Route::get('/blog/write', [\App\Http\Controllers\AuthorBlogController::class, 'writeGateway'])->name('blog.write');

Route::prefix('author')->name('author.')->middleware(['auth', 'portal.approved:author'])->group(function () {
    // KDP Dashboard & Sales Analytics
    Route::get('/dashboard', [\App\Http\Controllers\Author\AuthorDashboardController::class, 'dashboard'])->name('dashboard');
    Route::post('/profile/avatar', [\App\Http\Controllers\Author\AuthorDashboardController::class, 'updateAvatar'])->middleware('throttle:20,1')->name('profile.avatar');
    Route::post('/profile/update', [\App\Http\Controllers\Author\AuthorDashboardController::class, 'updateProfile'])->middleware('throttle:30,1')->name('profile.update');
    Route::get('/royalties', [\App\Http\Controllers\Author\AuthorDashboardController::class, 'royalties'])->name('royalties');

    // Self-Publishing E-Books CRUD
    Route::post('/categories/quick-store', [\App\Http\Controllers\Author\AuthorEbookController::class, 'quickStoreCategory'])->middleware('throttle:30,1')->name('categories.quick-store');
    Route::post('/ebook-upload', [\App\Http\Controllers\EbookUploadController::class, 'store'])->middleware('throttle:300,1,ebook-upload')->name('ebook-upload');
    Route::resource('ebooks', \App\Http\Controllers\Author\AuthorEbookController::class)->middlewareFor(['store', 'update', 'destroy'], 'throttle:20,1,author-ebooks');

    // Royalty Payout / Withdrawal Requests
    Route::get('/payouts', [\App\Http\Controllers\Author\AuthorPayoutController::class, 'index'])->name('payouts.index');
    Route::post('/payouts', [\App\Http\Controllers\Author\AuthorPayoutController::class, 'storeRequest'])->middleware('throttle:15,1')->name('payouts.store');

    // Ideapatra (Blog Articles) Management & Honorariums
    Route::get('/honorariums', [\App\Http\Controllers\Author\AuthorDashboardController::class, 'honorariums'])->name('honorariums');
    Route::get('/posts', [\App\Http\Controllers\AuthorBlogController::class, 'index'])->name('posts.index');
    Route::get('/posts/create', [\App\Http\Controllers\AuthorBlogController::class, 'createPost'])->name('posts.create');
    Route::post('/posts', [\App\Http\Controllers\AuthorBlogController::class, 'store'])->middleware('throttle:20,1')->name('posts.store');
    Route::get('/posts/{id}/edit', [\App\Http\Controllers\AuthorBlogController::class, 'editPost'])->name('posts.edit');
    Route::get('/posts/{id}/edit-request', [\App\Http\Controllers\AuthorBlogController::class, 'editRequestForm'])->name('posts.edit-request');
    Route::post('/posts/{id}/edit-request', [\App\Http\Controllers\AuthorBlogController::class, 'submitEditRequest'])->middleware('throttle:20,1')->name('posts.submit-edit-request');
    Route::put('/posts/{id}', [\App\Http\Controllers\AuthorBlogController::class, 'update'])->name('posts.update');
    Route::delete('/posts/{id}', [\App\Http\Controllers\AuthorBlogController::class, 'destroy'])->name('posts.destroy');
    Route::prefix('blog')->name('blog.')->group(function () {
        Route::get('/', [\App\Http\Controllers\AuthorBlogController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\AuthorBlogController::class, 'createPost'])->name('create');
        Route::post('/', [\App\Http\Controllers\AuthorBlogController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::put('/{id}', [\App\Http\Controllers\AuthorBlogController::class, 'update'])->name('update');
        Route::delete('/{id}', [\App\Http\Controllers\AuthorBlogController::class, 'destroy'])->name('destroy');
    });
});

// --- Admin panel ------------------------------------------------------------
Route::prefix('admin')->name('admin.')->middleware(['auth', 'role:admin'])->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('index');
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::post('/dashboard/quick-action', [AdminController::class, 'dashboardQuickAction'])->middleware('throttle:60,1')->name('dashboard.quick-action');
    Route::post('/system/database-update', [AdminController::class, 'databaseUpdate'])->middleware('throttle:3,1,system.database-update-24079d')->name('system.database-update');
    Route::get('/dashboard/pending-data', [AdminController::class, 'dashboardPendingData'])->name('dashboard.pending-data');
    Route::get('/dashboard/live-visitors', [AdminController::class, 'dashboardLiveVisitors'])->middleware('throttle:30,1,dashboard.live-visitors-ab71cc')->name('dashboard.live-visitors');
    Route::post('/settings/sales-target', [AdminController::class, 'updateSalesTarget'])->middleware('throttle:20,1,settings-sales-target')->name('settings.sales-target');
    Route::post('/settings/toggle-verification', [AdminController::class, 'toggleVerificationSetting'])->middleware('throttle:60,1')->name('settings.toggle-verification');

    // E-Book Sales Report, Royalty Management & Payouts (KDP Engine)
    Route::get('/ebook-sales-report', [\App\Http\Controllers\Admin\AuthorRoyaltyAdminController::class, 'salesReport'])->name('ebook-sales-report');
    Route::get('/author-royalties', [\App\Http\Controllers\Admin\AuthorRoyaltyAdminController::class, 'index'])->name('author-royalties.index');
    Route::post('/author-royalties/adjustment', [\App\Http\Controllers\Admin\AuthorRoyaltyAdminController::class, 'storeAdjustment'])->middleware('throttle:30,1')->name('author-royalties.adjustment');
    Route::get('/author-payouts', [\App\Http\Controllers\Admin\AuthorPayoutAdminController::class, 'index'])->name('author-payouts.index');
    Route::post('/author-payouts/{payout}/process', [\App\Http\Controllers\Admin\AuthorPayoutAdminController::class, 'process'])->middleware('throttle:30,1')->name('author-payouts.process');
    Route::get('/author-payouts/{id}/receipt', [\App\Http\Controllers\Admin\AuthorRoyaltyAdminController::class, 'payoutReceipt'])->name('author-payouts.receipt');
    Route::get('/royalty-payout-logs', [\App\Http\Controllers\Admin\GatewayReportController::class, 'royaltyPayoutLogs'])->name('royalty-payout-logs');
    
    // IdeaPatra Author Honorariums (পড়ে ভালো লাগা সম্মানি)
    Route::get('/author-honorariums', [\App\Http\Controllers\Admin\AuthorHonorariumAdminController::class, 'index'])->name('author-honorariums.index');
    Route::patch('/author-honorariums/{id}/status', [\App\Http\Controllers\Admin\AuthorHonorariumAdminController::class, 'updateStatus'])->name('author-honorariums.status');
    Route::delete('/author-honorariums/{id}', [\App\Http\Controllers\Admin\AuthorHonorariumAdminController::class, 'destroy'])->name('author-honorariums.destroy');

    // Customer Payment Gateway Reports & Transaction Logs
    Route::get('/gateway-reports', [\App\Http\Controllers\Admin\GatewayReportController::class, 'index'])->name('gateway-reports');

    Route::get('/users', [AdminController::class, 'users'])->name('users');
    Route::post('/users/{id}/toggle-status', [AdminController::class, 'toggleUserStatus'])->middleware('throttle:60,1')->name('users.toggle-status');
    Route::post('/users/{id}/approve', [AdminController::class, 'approveUserRegistration'])->name('users.approve');
    Route::post('/users/{id}/reject', [AdminController::class, 'rejectUserRegistration'])->name('users.reject');
    Route::post('/users/{id}/quick-password-reset', [AdminController::class, 'quickResetUserPassword'])->name('users.quick-password-reset');
    Route::post('/users/{user}/impersonate', [\App\Http\Controllers\Admin\ImpersonationController::class, 'start'])->name('users.impersonate');
    Route::get('/books', [AdminController::class, 'books'])->name('books');
    Route::post('/books/sync-serials', [AdminController::class, 'syncBookSerials'])->name('books.sync-serials');
    Route::get('/books/generate-serial', [AdminController::class, 'generateBookSerial'])->name('books.generate-serial');
    Route::get('/books/check-code', [AdminController::class, 'checkBookCode'])->middleware('throttle:240,1,books.check-code-5e1a7c')->name('books.check-code');
    Route::get('/books/code-preview', [AdminController::class, 'bookCodePreview'])->middleware('throttle:180,1,books.code-preview-3bd7c8')->name('books.code-preview');
    Route::get('/books/print-labels', [AdminController::class, 'printBookLabels'])->name('books.print-labels');
    // বই চিনুন: a phone photo of a cover, a barcode or a name -> price and stock
    Route::get('/books/scan', [\App\Http\Controllers\Admin\BookScanController::class, 'page'])->name('books.scan');
    Route::get('/books/scan/index', [\App\Http\Controllers\Admin\BookScanController::class, 'index'])->name('books.scan.index');
    Route::post('/books/scan/build', [\App\Http\Controllers\Admin\BookScanController::class, 'build'])->middleware('throttle:30,1,books.scan.build')->name('books.scan.build');
    Route::get('/books/scan/lookup', [\App\Http\Controllers\Admin\BookScanController::class, 'lookup'])->middleware('throttle:240,1,books.scan.lookup')->name('books.scan.lookup');
    Route::get('/books/{id}/barcode-data', [AdminController::class, 'getBookBarcodeData'])->name('books.barcode-data');
    Route::post('/books/{id}/toggle-status', [AdminController::class, 'toggleBookStatus'])->name('books.toggle-status');
    Route::post('/books/{id}/approve', [AdminController::class, 'approveBook'])->name('books.approve');
    Route::post('/books/{id}/reject', [AdminController::class, 'rejectBook'])->name('books.reject');
    Route::delete('/books/{id}', [AdminController::class, 'destroyBook'])->name('books.destroy');
    Route::get('/categories', [AdminController::class, 'categories'])->name('categories');
    Route::get('/blog', [AdminController::class, 'blog'])->name('blog');
    Route::get('/blog-categories', [AdminController::class, 'blogCategories'])->name('blog-categories');
    Route::get('/blog/{id}/details', [AdminController::class, 'blogPostDetails'])->name('blog.details');
    Route::post('/blog/settings', [AdminController::class, 'updateBlogSettings'])->name('blog.settings.update');
    Route::post('/blog/bulk-normalize-typography', [AdminController::class, 'bulkNormalizeBlogTypography'])->name('blog.bulk-normalize-typography');
    Route::post('/blog/bulk-action', [AdminController::class, 'bulkBlogAction'])->name('blog.bulk-action');
    Route::post('/blog/{id}/toggle-status', [AdminController::class, 'togglePostStatus'])->name('blog.toggle-status');
    Route::post('/blog/{id}/approve', [AdminController::class, 'approveBlogPost'])->name('blog.approve');
    Route::post('/blog/{id}/hold', [AdminController::class, 'holdBlogPost'])->name('blog.hold');
    Route::post('/blog/{id}/reject', [AdminController::class, 'rejectBlogPost'])->name('blog.reject');
    Route::post('/blog/{id}/toggle-featured', [AdminController::class, 'togglePostFeatured'])->name('blog.toggle-featured');
    Route::post('/blog/{id}/approve-edit-request', [AdminController::class, 'approveBlogEditRequest'])->name('blog.approve-edit-request');
    Route::post('/blog/{id}/reject-edit-request', [AdminController::class, 'rejectBlogEditRequest'])->name('blog.reject-edit-request');
    Route::delete('/blog/{id}', [AdminController::class, 'destroyPost'])->name('blog.destroy');
    Route::get('/ebooks', [AdminController::class, 'ebooks'])->name('ebooks');
    Route::post('/ebooks/settings', [AdminController::class, 'updateEbookSettings'])->name('ebooks.settings');
    Route::post('/ebooks/{id}/toggle-status', [AdminController::class, 'toggleEbookStatus'])->name('ebooks.toggle-status');
    Route::post('/ebooks/{id}/approve', [AdminController::class, 'approveEbook'])->name('ebooks.approve');
    Route::post('/ebooks/{id}/reject', [AdminController::class, 'rejectEbook'])->name('ebooks.reject');
    Route::get('/ebooks/{id}/file/{which}', [AdminController::class, 'ebookFile'])->whereNumber('id')->whereIn('which', ['main', 'epub', 'sample'])->name('ebooks.file');
    Route::post('/ebooks/upload', [\App\Http\Controllers\EbookUploadController::class, 'store'])->middleware('throttle:300,1,ebook-upload')->name('ebooks.upload');
    Route::post('/ebooks/reviews/{id}', [AdminController::class, 'reviewEbookReview'])->whereNumber('id')->name('ebooks.review');
    Route::get('/webzines', [AdminController::class, 'webzines'])->name('webzines');
    Route::get('/authors', [AdminController::class, 'authors'])->name('authors');
    Route::post('/authors/quick-store', [AdminController::class, 'quickStoreAuthor'])->name('authors.quick-store');
    Route::get('/authors/{id}/details', [AdminController::class, 'authorDetails'])->name('authors.details');
    Route::post('/authors/{id}/quick-update', [AdminController::class, 'quickUpdateAuthor'])->name('authors.quick-update');
    Route::post('/authors/{id}/toggle-status', [AdminController::class, 'toggleAuthorStatus'])->name('authors.toggle-status');
    Route::post('/authors/{id}/toggle-verified', [AdminController::class, 'toggleAuthorVerified'])->name('authors.toggle-verified');
    Route::post('/authors/{id}/reset-password', [AdminController::class, 'resetAuthorPassword'])->name('authors.reset-password');
    Route::delete('/authors/{id}', [AdminController::class, 'destroyAuthor'])->name('authors.destroy');
    Route::post('/authors/bulk-action', [AdminController::class, 'bulkAuthorAction'])->name('authors.bulk-action');
    // one publisher or category written more than once
    Route::controller(\App\Http\Controllers\Admin\SameNameController::class)->prefix('same-names')->name('same-names')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'merge')->name('.merge');
        Route::post('/{merge}/undo', 'undo')->whereNumber('merge')->name('.undo');
    });
    Route::get('/publishers', [AdminController::class, 'publishers'])->name('publishers');
    Route::post('/publishers/quick-store', [AdminController::class, 'quickStorePublisher'])->name('publishers.quick-store');
    Route::get('/publishers/{id}', [AdminController::class, 'publisherShow'])->name('publishers.show');
    Route::post('/publishers/{id}/quick-update', [AdminController::class, 'quickUpdatePublisher'])->name('publishers.quick-update');
    Route::post('/publishers/{id}/toggle-status', [AdminController::class, 'togglePublisherStatus'])->name('publishers.toggle-status');
    Route::post('/publishers/{id}/quick-payment', [AdminController::class, 'quickPublisherPayment'])->name('publishers.quick-payment');
    Route::post('/publishers/{id}/send-purchase-order', [AdminController::class, 'sendPublisherPurchaseOrderEmail'])->name('publishers.send-po');

    // Electronics & Stationery Product Catalog Management
    Route::prefix('products')->name('products.')->controller(\App\Http\Controllers\Admin\ProductAdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        foreach (array_keys(\App\Models\Product::TYPES) as $productType) {
            Route::get('/' . $productType, 'type')->defaults('type', $productType)->name($productType);
        }
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}/edit', 'edit')->name('edit');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/toggle-status', 'toggleStatus')->name('toggle-status');
        Route::post('/{id}/restore', 'restore')->whereNumber('id')->name('restore');
        Route::delete('/{id}/forever', 'destroyForever')->whereNumber('id')->name('forever');
        Route::post('/trash/empty', 'emptyTrash')->name('trash.empty');
        Route::post('/{id}/quick', 'quick')->whereNumber('id')->name('quick');
        Route::post('/{id}/copy', 'copy')->whereNumber('id')->name('copy');
        Route::post('/{id}/sizes', 'sizes')->whereNumber('id')->name('sizes');
        Route::get('/{id}/history', 'history')->whereNumber('id')->name('history');
    });
    Route::prefix('products')->name('products.')->controller(\App\Http\Controllers\Admin\ProductToolsController::class)->group(function () {
        Route::post('/bulk', 'bulk')->name('bulk');
        Route::post('/undo', 'undo')->name('undo');
        Route::post('/order', 'order')->name('order');
        Route::get('/export', 'export')->name('export');
        Route::post('/import', 'import')->name('import');
        Route::get('/labels', 'labels')->name('labels');
        Route::get('/{id}/stock', 'stock')->whereNumber('id')->name('stock');
        Route::post('/{id}/stock', 'moveStock')->whereNumber('id')->name('stock.move');
        Route::post('/{id}/batch', 'batch')->whereNumber('id')->name('batch');
        Route::get('/{type}/categories', 'categories')->whereIn('type', array_keys(\App\Models\Product::TYPES))->name('categories');
        Route::get('/{type}/shop-text', 'shopText')->whereIn('type', array_keys(\App\Models\Product::TYPES))->name('shop-text');
        Route::post('/{type}/shop-text', 'saveShopText')->whereIn('type', array_keys(\App\Models\Product::TYPES))->name('shop-text.save');
        Route::post('/categories', 'storeCategory')->name('categories.store');
        Route::put('/categories/{id}', 'updateCategory')->whereNumber('id')->name('categories.update');
        Route::post('/categories/{id}/move', 'moveCategory')->whereNumber('id')->name('categories.move');
        Route::delete('/categories/{id}', 'destroyCategory')->whereNumber('id')->name('categories.destroy');
    });

    // Publisher Purchases & Payment Installments
    Route::prefix('purchases')->name('purchases.')->controller(\App\Http\Controllers\Admin\PublisherPurchaseController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/payments', 'payments')->name('payments');
        Route::post('/payments', [\App\Http\Controllers\Admin\SupplierLedgerController::class, 'store'])->name('payments.store');
        Route::get('/payments/{payment}/voucher', [\App\Http\Controllers\Admin\SupplierLedgerController::class, 'voucher'])->name('payments.voucher');
        Route::get('/payments/{payment}/receipt', [\App\Http\Controllers\Admin\SupplierLedgerController::class, 'receipt'])->name('payments.receipt');
        Route::delete('/payments/{payment}', [\App\Http\Controllers\Admin\SupplierLedgerController::class, 'destroy'])->name('payments.destroy');
        Route::get('/ledger', [\App\Http\Controllers\Admin\SupplierLedgerController::class, 'index'])->name('ledger');
        Route::get('/ledger/party', [\App\Http\Controllers\Admin\SupplierLedgerController::class, 'party'])->name('ledger.party');
        Route::post('/ledger/rename', [\App\Http\Controllers\Admin\SupplierLedgerController::class, 'rename'])->name('ledger.rename');
        Route::get('/party-due', 'ajaxPartyDue')->name('party-due');
        Route::get('/search-books', 'searchBooks')->name('search-books');
        Route::get('/monthly-report', 'monthlyReport')->name('monthly-report');
        // Raw-material stock book (static paths must stay above /{purchase})
        Route::get('/raw-materials', [\App\Http\Controllers\Admin\RawMaterialController::class, 'index'])->name('raw.index');
        Route::post('/raw-materials', [\App\Http\Controllers\Admin\RawMaterialController::class, 'store'])->name('raw.store');
        Route::post('/raw-materials/moves', [\App\Http\Controllers\Admin\RawMaterialController::class, 'storeMove'])->name('raw.moves.store');
        Route::delete('/raw-materials/moves/{move}', [\App\Http\Controllers\Admin\RawMaterialController::class, 'destroyMove'])->name('raw.moves.destroy');
        Route::post('/raw-materials/resync', [\App\Http\Controllers\Admin\RawMaterialController::class, 'resync'])->name('raw.resync');
        Route::put('/raw-materials/{material}', [\App\Http\Controllers\Admin\RawMaterialController::class, 'update'])->name('raw.update');
        Route::get('/raw-materials/{material}/ledger', [\App\Http\Controllers\Admin\RawMaterialController::class, 'ledger'])->name('raw.ledger');
        // Stationery / electronics purchases (static paths must stay above /{purchase})
        Route::get('/stationery', [\App\Http\Controllers\Admin\ItemPurchaseController::class, 'stationery'])->name('stationery');
        Route::get('/electronics', [\App\Http\Controllers\Admin\ItemPurchaseController::class, 'electronics'])->name('electronics');
        Route::get('/appliance', [\App\Http\Controllers\Admin\ItemPurchaseController::class, 'appliance'])->name('appliance');
        Route::get('/grocery', [\App\Http\Controllers\Admin\ItemPurchaseController::class, 'grocery'])->name('grocery');
        Route::post('/items', [\App\Http\Controllers\Admin\ItemPurchaseController::class, 'store'])->name('items.store');
        Route::get('/items/products', [\App\Http\Controllers\Admin\ItemPurchaseController::class, 'products'])->name('items.products');
        Route::get('/items-stock', [\App\Http\Controllers\Admin\ItemPurchaseController::class, 'stock'])->name('items.stock');
        Route::get('/items-stock/list', [\App\Http\Controllers\Admin\ItemPurchaseController::class, 'stockList'])->name('items.stock-list');
        Route::post('/items/merge', [\App\Http\Controllers\Admin\ItemPurchaseController::class, 'merge'])->name('items.merge');
        Route::get('/{purchase}', 'show')->name('show');
        Route::get('/{purchase}/edit', 'edit')->name('edit');
        Route::put('/{purchase}', 'update')->name('update');
        Route::delete('/{purchase}', 'destroy')->name('destroy');
    });

    // Book production ledger: printed → bound → received at office
    Route::prefix('production')->name('production.')->controller(\App\Http\Controllers\Admin\BookProductionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/books', 'books')->name('books');
        Route::get('/live', 'live')->name('live');
        Route::post('/', 'store')->name('store');
        Route::delete('/{event}', 'destroy')->name('destroy');
    });

    // Idea Prokashon Accounting, Invoicing, Income & Expense Management
    Route::prefix('accounting')->name('accounting.')->controller(\App\Http\Controllers\Admin\IdeaAccountingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/entries', 'storeEntry')->name('entries.store');
        Route::delete('/entries/{entry}', 'destroyEntry')->name('entries.destroy');
        Route::get('/invoices', 'invoices')->name('invoices.index');
        Route::get('/invoices/export', 'exportInvoices')->name('invoices.export');
        Route::post('/invoices/bulk-action', 'bulkActionInvoices')->name('invoices.bulk-action');
        Route::get('/invoices/search-books', 'searchBooks')->name('invoices.search-books');
        Route::get('/invoices/customer-search', 'searchCustomers')->name('invoices.customer-search');
        Route::get('/invoices/customer-due-info', 'getCustomerDueInfo')->name('invoices.customer-due-info');
        Route::get('/invoices/item-suggest', 'itemSuggest')->name('invoices.item-suggest');
        Route::get('/invoices/next-number', 'nextInvoiceNumber')->name('invoices.next-number');
        // Raw-material rate sheet (printing cost calculator)
        Route::get('/print-rates', [\App\Http\Controllers\Admin\PrintRateController::class, 'index'])->name('print-rates.index');
        Route::post('/print-rates', [\App\Http\Controllers\Admin\PrintRateController::class, 'store'])->name('print-rates.store');
        Route::post('/print-rates/adjust', [\App\Http\Controllers\Admin\PrintRateController::class, 'adjust'])->name('print-rates.adjust');
        Route::delete('/print-rates/{rate}', [\App\Http\Controllers\Admin\PrintRateController::class, 'destroy'])->name('print-rates.destroy');
        Route::post('/invoices/quick-store-book', 'quickStoreBook')->name('invoices.quick-store-book');
        Route::get('/invoices/create', 'createInvoice')->name('invoices.create');
        Route::post('/invoices', 'storeInvoice')->name('invoices.store');
        Route::get('/invoices/{invoice}', 'showInvoice')->name('invoices.show');
        Route::get('/invoices/{invoice}/edit', 'editInvoice')->name('invoices.edit');
        Route::put('/invoices/{invoice}', 'updateInvoice')->name('invoices.update');
        Route::post('/invoices/{invoice}/quick-payment', 'quickPayment')->name('invoices.quick-payment');
        Route::post('/invoices/{invoice}/duplicate', 'duplicateInvoice')->name('invoices.duplicate');
        Route::post('/invoices/{invoice}/quick-sms', 'quickSendSms')->name('invoices.quick-sms');
        Route::post('/invoices/{invoice}/payments', 'storeInvoicePayment')->name('invoices.payments.store');
        Route::put('/invoices/payments/{payment}', 'updateInvoicePayment')->name('invoices.payments.update');
        Route::delete('/invoices/payments/{payment}', 'destroyInvoicePayment')->name('invoices.payments.destroy');
        Route::get('/invoices/payments/{payment}/receipt', 'invoicePaymentReceipt')->name('invoices.payments.receipt');
        Route::post('/invoices/{invoice}/send-email', 'sendInvoiceEmail')->name('invoices.send-email');
        Route::delete('/invoices/{invoice}/email-logs/{logId}', 'deleteEmailLog')->name('invoices.email-logs.destroy');
        Route::post('/invoices/{invoice}/convert', 'convertInvoiceType')->name('invoices.convert');
        Route::patch('/invoices/{invoice}/proposal-status', 'updateProposalStatus')->name('invoices.proposal-status');
        Route::post('/invoices/orders/{order}/sync', 'syncOrderToInvoice')->name('invoices.sync-order');
        Route::post('/quick-pay-universal', 'quickPayUniversal')->name('quick-pay-universal');
        Route::delete('/invoices/{invoice}', 'destroyInvoice')->name('invoices.destroy');
        Route::post('/settings', 'updateSettings')->name('settings.update');
        Route::get('/slip/{type}/{id}', 'billSlip')->name('slip');

        // Customer & Party Ledgers (গ্রাহক খতিয়ান ও রানিং স্টেটমেন্ট)
        Route::get('/customer-ledger', 'customerLedger')->name('customer-ledger.index');
        Route::post('/customer-ledger/payments', 'storeCustomerLedgerPayment')->name('customer-ledger.payments.store');

        // Tax & VAT (TDS / VDS) Deduction Register & Monthly Reports (উৎসে কর ও মূসক কর্তন রেজিস্টার)
        Route::get('/tax-vat-deductions', [\App\Http\Controllers\Admin\TaxVatDeductionController::class, 'index'])->name('tax-vat-deductions.index');
        Route::get('/tax-vat-deductions/export', [\App\Http\Controllers\Admin\TaxVatDeductionController::class, 'export'])->name('tax-vat-deductions.export');
        Route::post('/tax-vat-deductions/settings', [\App\Http\Controllers\Admin\TaxVatDeductionController::class, 'settings'])->name('tax-vat-deductions.settings');
        Route::post('/tax-vat-deductions/bulk', [\App\Http\Controllers\Admin\TaxVatDeductionController::class, 'bulk'])->name('tax-vat-deductions.bulk');
        Route::put('/tax-vat-deductions/{payment}', [\App\Http\Controllers\Admin\TaxVatDeductionController::class, 'update'])->whereNumber('payment')->name('tax-vat-deductions.update');

        // Who ordered before the goods came, and the clean bill / invoice / challan of any sale
        Route::controller(\App\Http\Controllers\Admin\PreOrderController::class)->group(function () {
            Route::get('/pre-orders', 'index')->name('pre-orders.index');
            Route::get('/pre-orders/export', 'export')->middleware('throttle:20,1,pre-order-export')->name('pre-orders.export');
            Route::post('/pre-orders/mark', 'mark')->middleware('throttle:60,1,pre-order-mark')->name('pre-orders.mark');
            Route::post('/pre-orders/{key}/deliver', 'deliver')->where('key', '(order|invoice|bill|pos)-[0-9]+')->middleware('throttle:60,1,pre-order-deliver')->name('pre-orders.deliver');
            Route::get('/paper/{source}/{id}', 'paper')->whereIn('source', ['order', 'invoice', 'bill', 'pos'])->whereNumber('id')->name('paper');
        });

        // Financial & P&L Reports (Daily, Weekly, Monthly, Yearly)
        Route::get('/reports', 'reports')->name('reports.index');

        // Employees & Staff Payroll Management
        Route::get('/employees', 'employees')->name('employees.index');
        Route::post('/employees', 'storeEmployee')->name('employees.store');
        Route::post('/employees/quick-status', 'quickStatusEmployee')->name('employees.quick-status');
        Route::get('/employees/{employee}/quick-details', 'quickDetailsEmployee')->name('employees.quick-details');
        Route::put('/employees/{employee}', 'updateEmployee')->name('employees.update');
        Route::delete('/employees/{employee}', 'destroyEmployee')->name('employees.destroy');
        Route::get('/employees/{employee}/ledger', 'employeeLedger')->name('employees.ledger');
        Route::get('/employees/{employee}/work-logs', 'employeeLedger')->name('employees.work-logs.index');
        Route::post('/employees/{employee}/work-logs', 'storeWorkLog')->name('employees.work-logs.store');
        Route::delete('/employees/work-logs/{workLog}', 'destroyWorkLog')->name('employees.work-logs.destroy');

        // Salary Disbursement & Pay Slips
        Route::get('/salary', 'salaryDisbursements')->name('salary.index');
        Route::post('/salary', 'storeSalaryPayment')->name('salary.store');
        Route::get('/salary/{salary}/slip', 'salarySlip')->name('salary.slip');
        Route::put('/salary/{salary}', 'updateSalaryPayment')->whereNumber('salary')->name('salary.update');
        Route::delete('/salary/{salary}', 'destroySalaryPayment')->whereNumber('salary')->name('salary.destroy');
    });

    Route::get('/orders', [AdminController::class, 'orders'])->name('orders');
    Route::get('/ecommerce-orders', [AdminController::class, 'ecommerceOrders'])->name('ecommerce-orders');
    Route::get('/ecommerce-orders/pulse', [AdminController::class, 'ecommerceOrdersPulse'])->name('ecommerce-orders.pulse');
    Route::prefix('ecommerce-orders')->name('ecommerce-orders.')->controller(\App\Http\Controllers\Admin\OrderToolsController::class)->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/create', 'store')->name('store');
        Route::get('/items', 'items')->name('items');
        Route::get('/export', 'export')->name('export');
        Route::post('/bulk', 'bulk')->name('bulk');
        Route::post('/attempts/{attempt}', 'attemptDone')->whereNumber('attempt')->name('attempt');
        Route::post('/{order}/return', 'answerReturn')->name('return');
        Route::post('/{id}/restore', 'restore')->whereNumber('id')->name('restore');
        Route::delete('/{id}/forever', 'destroyForever')->whereNumber('id')->name('forever');
    });
    Route::get('/ecommerce-orders/{order}', [AdminController::class, 'showEcommerceOrder'])->name('ecommerce-orders.show');
    Route::put('/ecommerce-orders/{order}', [AdminController::class, 'updateEcommerceOrder'])->name('ecommerce-orders.update');
    Route::patch('/ecommerce-orders/{order}/status', [AdminController::class, 'updateEcommerceOrderStatus'])->name('ecommerce-orders.status');
    Route::patch('/ecommerce-orders/{order}/payment', [AdminController::class, 'updateEcommerceOrderPayment'])->name('ecommerce-orders.payment');
    Route::delete('/ecommerce-orders/{order}', [AdminController::class, 'destroyEcommerceOrder'])->name('ecommerce-orders.destroy');
    Route::get('/ecommerce-orders/{order}/paper', [\App\Http\Controllers\Admin\PreOrderController::class, 'orderPaper'])->whereNumber('order')->name('ecommerce-orders.paper');
    Route::get('/ecommerce-orders/{order}/invoice', [AdminController::class, 'ecommerceOrderInvoice'])->name('ecommerce-orders.invoice');
    Route::get('/ecommerce-orders/{order}/reprice', [AdminController::class, 'ecommerceOrderRepricePreview'])->name('ecommerce-orders.reprice-preview');
    Route::post('/ecommerce-orders/{order}/reprice', [AdminController::class, 'ecommerceOrderReprice'])->name('ecommerce-orders.reprice');
    Route::get('/ecommerce-orders/{order}/slip', [AdminController::class, 'ecommerceOrderSlip'])->name('ecommerce-orders.slip');
    Route::get('/book-requests', [\App\Http\Controllers\BookRequestController::class, 'index'])->name('book-requests.index');
    Route::post('/book-requests/admin-store', [\App\Http\Controllers\BookRequestController::class, 'storeAdmin'])->name('book-requests.admin-store');
    Route::patch('/book-requests/{id}', [\App\Http\Controllers\BookRequestController::class, 'updateStatus'])->name('book-requests.update');
    Route::post('/book-requests/{id}/notes', [\App\Http\Controllers\BookRequestController::class, 'updateNotes'])->name('book-requests.notes');
    Route::delete('/book-requests/{id}', [\App\Http\Controllers\BookRequestController::class, 'destroy'])->name('book-requests.destroy');
    Route::post('/book-requests/bulk-action', [\App\Http\Controllers\BookRequestController::class, 'bulkAction'])->name('book-requests.bulk-action');
    // Visitors & security (admin only: the rows hold IP addresses)
    Route::get('/visitor-reports', [\App\Http\Controllers\Admin\VisitorReportController::class, 'index'])->name('visitor-reports');
    Route::prefix('visitor-reports')->name('visitor-reports.')->controller(\App\Http\Controllers\Admin\VisitorReportController::class)->group(function () {
        Route::get('/data', 'data')->middleware('throttle:60,1,data-53a2e7')->name('data');
        Route::get('/live', 'live')->middleware('throttle:60,1,live-86477b')->name('live');
        Route::get('/ip', 'ip')->middleware('throttle:60,1,ip-e9e7b2')->name('ip');
        Route::get('/export', 'exportCsv')->middleware('throttle:20,1,export-7c1d2e')->name('export');
        Route::post('/block', 'block')->middleware('throttle:30,1,block-4a710d')->name('block');
        Route::post('/block-bulk', 'blockBulk')->middleware('throttle:10,1,block-bulk-9a2e41')->name('block-bulk');
        Route::post('/unblock', 'unblock')->middleware('throttle:30,1,unblock-65675b')->name('unblock');
        Route::post('/cleanup', 'cleanupLogs')->middleware('throttle:6,1,cleanup-4f8b12')->name('cleanup');
    });
    Route::get('/reports/print', [AdminController::class, 'printReport'])->name('reports.print');
    Route::post('/books/quick-stock', [AdminController::class, 'quickUpdateStock'])->name('books.quick-stock');
    Route::post('/books/quick-update', [AdminController::class, 'quickUpdateBook'])->name('books.quick-update');
    Route::post('/books/quick-store', [AdminController::class, 'quickStoreBook'])->name('books.quick-store');
    Route::get('/customers', [AdminController::class, 'customers'])->name('customers');
    Route::redirect('/customer-registrations', '/admin/customers')->name('customer-registrations');
    Route::post('/customers/{user}/toggle-verification', [AdminController::class, 'toggleCustomerVerification'])->name('customers.toggle-verification');
    Route::post('/customers/broadcast-message', [AdminController::class, 'broadcastMessage'])->name('customers.broadcast');

    // Content management — the admin creates, edits, approves, rejects and
    // deletes any book / ebook / author / publisher / blog post / webzine, and
    // can file it on behalf of a contributor who cannot register online.
    Route::get('/moderation', [ContentController::class, 'queue'])->name('moderation');

    Route::prefix('content/{type}')->name('content.')->controller(ContentController::class)
        ->where(['type' => implode('|', ContentTypes::keys()), 'id' => '[0-9]+'])
        ->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->name('show');
            Route::get('/{id}/edit', 'edit')->name('edit');
            Route::put('/{id}', 'update')->name('update');
            Route::delete('/{id}', 'destroy')->name('destroy');
            Route::patch('/{id}/approve', 'approve')->name('approve');
            Route::patch('/{id}/reject', 'reject')->name('reject');
            Route::patch('/{id}/restore', 'restore')->name('restore');
        });

    // Sub-admin & seller accounts, managed from under the site admin dashboard
    // Income and expense of the sales representatives
    Route::prefix('seller-ledger')->name('seller-ledger.')->controller(\App\Http\Controllers\SellerLedgerController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/close', 'close')->middleware('throttle:10,1,ledger-close')->name('close');
        Route::post('/reopen', 'reopen')->middleware('throttle:10,1,ledger-reopen')->name('reopen');
        Route::post('/discount-limit', [\App\Http\Controllers\Seller\SellerDeskController::class, 'saveDiscountLimit'])->name('discount-limit');
        Route::post('/requests/{sellerRequest}', [\App\Http\Controllers\Seller\SellerDeskController::class, 'answer'])->whereNumber('sellerRequest')->name('requests.answer');
        Route::get('/{user}', 'show')->withTrashed()->name('show');
        Route::post('/{user}/entry', 'entry')->withTrashed()->middleware('throttle:60,1,ledger-entry')->name('entry');
        Route::post('/{user}/entry/{entry}', 'review')->withTrashed()->middleware('throttle:60,1,ledger-review')->name('review');
        Route::get('/{user}/entry/{entry}/receipt', 'receipt')->withTrashed()->middleware('throttle:60,1,ledger-admin-receipt')->name('receipt');
        Route::post('/{user}/stock', 'stock')->middleware('throttle:120,1,ledger-stock')->name('stock');
        Route::post('/{user}/stock/{stockEntry}/void', 'voidStock')->middleware('throttle:60,1,ledger-stock-void')->name('stock-void');
        Route::post('/{user}/attendance', 'attendance')->middleware('throttle:120,1,ledger-attendance')->name('attendance');
    });
    // Answers, limits, races, messages and the last account of the sellers
    Route::prefix('seller-control')->name('seller-control.')->controller(\App\Http\Controllers\Admin\SellerControlController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/common', 'saveCommon')->name('common');
        Route::post('/broadcast', 'broadcast')->middleware('throttle:10,1,seller-broadcast')->name('broadcast');
        Route::post('/contests', 'contest')->name('contest');
        Route::delete('/contests/{contest}', 'contestDelete')->name('contest-delete');
        Route::post('/guides', 'guide')->name('guide');
        Route::delete('/guides/{guide}', 'guideDelete')->name('guide-delete');
        Route::post('/assistants/{assistant}', 'assistant')->name('assistant');
        Route::delete('/badges/{badge}', 'badgeDelete')->name('badge-delete');
        Route::get('/compare', 'compare')->name('compare');
        Route::get('/clearance/{clearance}', 'clearance')->name('clearance');
        Route::get('/{user}', 'show')->whereNumber('user')->name('show');
        Route::post('/{user}', 'save')->whereNumber('user')->name('save');
        Route::post('/{user}/badge', 'badge')->whereNumber('user')->name('badge');
        Route::post('/{user}/clear', 'clear')->whereNumber('user')->middleware('throttle:10,1,seller-clear')->name('clear');
    });
    Route::prefix('sub-admins')->name('sub-admins.')->controller(SubAdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{user}', 'show')->name('show');
        Route::patch('/{user}/toggle', 'toggle')->name('toggle');
        Route::delete('/{user}', 'destroy')->name('destroy');
    });

    // Event & Campaign Registrations (Admin-managed specialized dynamic registration forms)
    Route::prefix('event-campaigns')->name('event-campaigns.')->controller(\App\Http\Controllers\Admin\EventCampaignAdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::get('/pathagar', 'pathagar')->name('pathagar');
        Route::post('/', 'store')->name('store');
        Route::get('/{campaign}', 'show')->name('show');
        Route::get('/{campaign}/edit', 'edit')->name('edit');
        Route::put('/{campaign}', 'update')->name('update');
        Route::delete('/{campaign}', 'destroy')->name('destroy');
        Route::post('/{campaign}/clone', 'clone')->name('clone');
        Route::match(['patch', 'post'], '/{campaign}/toggle-status', 'toggleStatus')->name('toggle-status');
        Route::match(['patch', 'post'], '/{campaign}/update-title', 'updateTitle')->name('update-title');
        Route::post('/{campaign}/table-settings', 'updateTableSettings')->name('table-settings');
        Route::post('/{campaign}/card-design', 'updateCardDesign')->name('card-design');
        Route::match(['post', 'patch', 'put'], '/{campaign}/logo-settings', 'updateLogoSettings')->name('logo-settings');
        Route::match(['post', 'patch', 'put'], '/{campaign}/form-customizer', 'updateFormCustomizer')->name('form-customizer');
        Route::post('/{campaign}/upload-object', 'uploadCardObject')->name('upload-object');
        Route::post('/{campaign}/registrations', 'storeRegistration')->name('registrations.store');
        Route::match(['put', 'patch'], '/registrations/{registration}', 'updateRegistration')->name('registrations.update');
        Route::delete('/registrations/{registration}', 'destroyRegistration')->name('registrations.destroy');
        Route::match(['post', 'patch'], '/registrations/{registration}/toggle-scholarship', 'toggleScholarship')->name('registrations.toggle-scholarship');
        Route::match(['post', 'patch'], '/registrations/{registration}/toggle-approval', 'toggleApproval')->name('registrations.toggle-approval');
        Route::match(['post', 'patch'], '/registrations/{registration}/quick-status', 'toggleApproval')->name('registrations.quick-status');
        Route::post('/registrations/{registration}/sync-user-phone', 'syncUserPhone')->name('registrations.sync-user-phone');
        Route::post('/registrations/{registration}/resolve-geo-conflict', 'resolveGeoConflict')->name('registrations.resolve-geo-conflict');
        Route::post('/{campaign}/bulk-resolve-geo', 'bulkResolveGeoConflicts')->name('bulk-resolve-geo');
        Route::post('/registrations/{registration}/viva-evaluation', 'updateVivaEvaluation')->name('registrations.viva-evaluation');
        Route::get('/registrations/{registration}/dialogs', 'registrationDialogs')->name('registrations.dialogs');
        Route::get('/{campaign}/tab/{tab}', 'tab')->whereIn('tab', ['geo', 'littlemag', 'form', 'card'])->name('tab');
        Route::get('/registrations/{registration}/print', 'printRegistration')->name('registrations.print');
        Route::get('/registrations/{registration}/pdf', 'pdfRegistration')->name('registrations.pdf');
        Route::get('/{campaign}/export-csv', 'exportCsv')->name('export');
        Route::get('/{campaign}/print-all', 'printAll')->name('print-all');
        Route::get('/{campaign}/download-all-cards', 'downloadAllCards')->name('cards.download-all');
        Route::get('/{campaign}/coupons', 'printCoupons')->name('coupons');
        Route::get('/registrations/{registration}/coupon', 'printSingleCoupon')->name('registrations.coupon');
        Route::post('/registrations/{registration}/send-sms', 'sendCustomSms')->name('registrations.send-sms');
        Route::post('/registrations/{registration}/convert-to-writer', 'convertToWriter')->name('registrations.convert-to-writer');
        Route::post('/{campaign}/bulk-action', 'bulkAction')->name('bulk-action');
        Route::post('/{campaign}/broadcast-sms', 'broadcastSms')->name('broadcast-sms');
    });

    // Library & Book Grant Management (Admin Dedicated Dashboard)
    Route::prefix('libraries')->name('libraries.')->controller(\App\Http\Controllers\Admin\LibraryRegistrationAdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/settings', 'updateSettings')->middleware('throttle:20,1,library-settings')->name('settings');
        Route::get('/export', 'exportCsv')->name('export');
        Route::post('/bulk', 'bulk')->middleware('throttle:30,1,bulk-2512bc')->name('bulk');
        Route::post('/{registration}/dispatch', 'updateDispatch')->name('dispatch');
        Route::post('/{registration}/acknowledgment', 'updateAcknowledgment')->name('acknowledgment');
        Route::match(['post', 'patch'], '/{registration}/toggle-approval', 'toggleApproval')->name('toggle-approval');
        Route::get('/{registration}/print', 'printSlip')->name('print');
        Route::get('/{registration}/pdf', 'downloadPdf')->name('pdf');
    });

    // Registration approval (admin only)
    Route::prefix('registrations')->name('registrations.')->controller(RegistrationApprovalController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/authors', 'authors')->name('authors');
        Route::get('/publishers', 'publishers')->name('publishers');
        Route::get('/sellers', 'sellers')->name('sellers');
        Route::get('/customers', 'customers')->name('customers');
        Route::get('/approvals', 'approvals')->name('approvals');
        Route::post('/bulk-delete', 'bulkDelete')->middleware('throttle:30,1,registration-bulk-delete')->name('bulk-delete');   // before POST /{user}
        Route::get('/{user}/details', 'details')->name('details');
        Route::get('/{user}/print', 'printApplication')->middleware('throttle:30,1,registration-print')->name('print');
        Route::get('/{user}/document/preview', 'previewDocument')->middleware('throttle:30,1,registration-preview')->name('document-preview');
        Route::get('/{user}/document', 'document')->middleware('throttle:60,1,registration-document')->name('document');
        Route::get('/{user}', 'show')->name('show');
        Route::get('/{user}/edit', 'edit')->name('edit');
        Route::put('/{user}', 'update')->name('update');
        Route::post('/{user}/quick-update', 'quickUpdate')->name('quick-update');
        Route::post('/{user}/pay-plan', 'payPlan')->middleware('throttle:30,1,seller-pay-plan')->name('pay-plan');
        Route::controller(\App\Http\Controllers\Admin\AppointmentLetterController::class)->group(function () {
            Route::get('/{user}/appointment', 'edit')->name('appointment');
            Route::post('/{user}/appointment', 'save')->middleware('throttle:30,1,appointment-save')->name('appointment.save');
            Route::post('/{user}/appointment/preview', 'preview')->middleware('throttle:60,1,appointment-preview')->name('appointment.preview');
            Route::post('/{user}/appointment/issue', 'issue')->middleware('throttle:30,1,appointment-issue')->name('appointment.issue');
            Route::post('/{user}/appointment/request-done', 'requestDone')->middleware('throttle:30,1,appointment-request-done')->name('appointment.request-done');
            Route::get('/{user}/appointment/version/{version}', 'oldVersion')->whereNumber('version')->middleware('throttle:30,1,appointment-version')->name('appointment.old');
            Route::post('/{user}/appointment/withdraw', 'withdraw')->middleware('throttle:10,1,appointment-withdraw')->name('appointment.withdraw');
            Route::post('/{user}/appointment/extend', 'extend')->middleware('throttle:10,1,appointment-extend')->name('appointment.extend');
            Route::post('/{user}/appointment/forget-signature', 'forgetSignature')->middleware('throttle:10,1,appointment-forget')->name('appointment.forget-signature');
            Route::post('/{user}/appoint', 'appoint')->middleware('throttle:30,1,appoint')->name('appoint');
            Route::get('/{user}/appointment/print', 'print')->middleware('throttle:30,1,appointment-print')->name('appointment-print');
        });
        Route::controller(\App\Http\Controllers\SellerPayController::class)->group(function () {
            Route::get('/{user}/pay', 'manage')->withTrashed()->name('pay');
            Route::post('/{user}/verify-bills', 'verify')->withTrashed()->middleware('throttle:60,1,seller-verify')->name('verify-bills');
            Route::post('/{user}/payout', 'pay')->withTrashed()->middleware('throttle:30,1,seller-payout')->name('payout');
            Route::post('/{user}/payout/{payout}/void', 'void')->withTrashed()->middleware('throttle:30,1,seller-payout-void')->name('payout-void');
            Route::post('/{user}/payout/{payout}/correct', 'correct')->withTrashed()->middleware('throttle:30,1,seller-payout-correct')->name('payout-correct');
            Route::get('/{user}/payouts.csv', 'payoutsCsv')->withTrashed()->name('payouts-csv');
            Route::get('/{user}/payout/{payout}', 'receipt')->withTrashed()->name('receipt');
            Route::get('/{user}/seller-document/{key}', 'document')->middleware('throttle:60,1,seller-document')->name('seller-document');
        });
        Route::post('/{user}/sync-author', 'syncAuthor')->name('sync-author');
        Route::post('/{user}/status', 'changeStatus')->name('status');
        Route::match(['post', 'patch'], '/{user}/approve', 'approve')->name('approve');
        Route::match(['post', 'patch'], '/{user}/reject', 'reject')->name('reject');
        Route::match(['post', 'patch'], '/{user}/toggle-status', 'toggleStatus')->name('toggle-status');
        Route::post('/{user}', 'cancel')->name('cancel');
        Route::delete('/{user}', 'cancel')->name('destroy');
    });

    // Payment management & gateways
    Route::get('/payments', [PaymentAdminController::class, 'index'])->name('payments.index');
    Route::match(['post', 'put', 'patch'], '/payments', [PaymentAdminController::class, 'updateGateways'])->name('payments.update');
    Route::patch('/payments/{order}/status', [PaymentAdminController::class, 'updateStatus'])->name('payments.status');

    // Bulk SMS & Email Management, Live Gateway Balance & Messaging Hub
    Route::prefix('sms')->name('sms.')->controller(\App\Http\Controllers\Admin\AdminSmsController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/balance', 'getBalance')->middleware('throttle:30,1,balance-07fd05')->name('balance');
        Route::post('/send-test', 'sendTest')->middleware('throttle:10,1,send-test-7a04ec')->name('send-test');
        Route::post('/campaign', 'campaign')->middleware('throttle:6,1,campaign-7c4cfc')->name('campaign');
        Route::post('/campaigns/tick', 'campaignsTick')->middleware('throttle:40,1,campaigns.tick-64f5b8')->name('campaigns.tick');
        Route::post('/campaigns/{campaign}/action', 'campaignAction')->middleware('throttle:20,1,campaigns.action-23fc27')->name('campaigns.action');
        Route::post('/settings', 'updateSettings')->middleware('throttle:20,1,sms-settings')->name('settings');
        Route::post('/settings/verify', 'verifySettings')->middleware('throttle:10,1,settings.verify-dfa244')->name('settings.verify');
        Route::post('/send-email-test', 'sendEmailTest')->middleware('throttle:10,1,send-email-test-c60780')->name('send-email-test');
        Route::post('/smtp-settings', 'updateSmtpSettings')->name('smtp-settings');
        Route::post('/send-otp-test', 'sendOtpTest')->middleware('throttle:10,1,send-otp-test-c625ae')->name('send-otp-test');
        Route::get('/transactions/export', 'exportTransactions')->name('transactions.export');
        Route::post('/restrictions/release', 'releaseNumber')->name('restrictions.release');
        Route::post('/restrictions/block', 'blockNumber')->name('restrictions.block');
        Route::post('/templates', 'storeTemplate')->name('templates.store');
        Route::delete('/templates/{id}', 'deleteTemplate')->name('templates.delete');
        Route::post('/logs/clear', 'clearLogs')->name('logs.clear');
        Route::get('/logs/export', 'exportLogs')->name('logs.export');
    });

    // Quick AJAX resource creators for books/ebooks/blog forms
    Route::post('/quick/category', [\App\Http\Controllers\Admin\QuickResourceController::class, 'quickStoreCategory'])->name('quick.category');
    Route::post('/quick/blog-category', [\App\Http\Controllers\Admin\QuickResourceController::class, 'quickStoreBlogCategory'])->name('quick.blog-category');
    Route::post('/quick/author', [\App\Http\Controllers\Admin\QuickResourceController::class, 'quickStoreAuthor'])->name('quick.author');
    Route::post('/quick/publisher', [\App\Http\Controllers\Admin\QuickResourceController::class, 'quickStorePublisher'])->name('quick.publisher');

    // Enterprise IAM, Dynamic Roles & Granular Permissions Access Control Hub
    Route::get('/roles-permissions', [AdminAccessController::class, 'rolesPermissions'])->name('roles.index');
    Route::post('/roles-permissions', [AdminAccessController::class, 'updatePermissions'])->name('roles.update');
    Route::post('/roles/store', [AdminAccessController::class, 'storeRole'])->name('roles.store');
    Route::put('/roles/{role}', [AdminAccessController::class, 'updateRole'])->name('roles.edit');
    Route::delete('/roles/{role}', [AdminAccessController::class, 'deleteRole'])->name('roles.destroy');
    Route::post('/roles/{role}/clone', [AdminAccessController::class, 'cloneRole'])->name('roles.clone');
    
    // Subordinate Staff IAM Access & Security Controls (অধীনস্থ লোক নিয়ন্ত্রণ ও নিয়োগ/বাতিল)
    Route::post('/users/{user}/assign-role', [AdminAccessController::class, 'assignUserRole'])->name('users.assign-role');
    Route::post('/users/{user}/revoke-role', [AdminAccessController::class, 'revokeUserRole'])->name('users.revoke-role');
    Route::get('/staff-iam/{user}/inspector', [AdminAccessController::class, 'userPermissionsInspector'])->name('staff.inspector');
    Route::post('/staff-iam/{user}/direct-permissions', [AdminAccessController::class, 'updateUserDirectPermissions'])->name('staff.direct-permissions');
    Route::post('/staff-iam/{user}/toggle-status', [AdminAccessController::class, 'toggleStaffStatus'])->name('staff.toggle-status');
    Route::post('/staff-iam/{user}/terminate-sessions', [AdminAccessController::class, 'terminateStaffSessions'])->name('staff.terminate-sessions');
    Route::post('/staff-iam/{user}/force-password-reset', [AdminAccessController::class, 'forceStaffPasswordReset'])->name('staff.force-password-reset');
    Route::post('/staff-iam/{user}/update-role', [AdminAccessController::class, 'updateStaffRole'])->name('staff.update-role');

    Route::get('/activity-logs', [AdminAccessController::class, 'activityLogs'])->name('activity-logs');
    Route::get('/audit-logs', [AdminAccessController::class, 'activityLogs'])->name('audit-logs.index');
    Route::get('/system-settings', [AdminAccessController::class, 'systemSettings'])->name('system-settings');
    Route::post('/system-settings', [AdminAccessController::class, 'updateSystemSettings'])->name('system-settings.update');
    Route::post('/system-settings/clear-cache', [AdminAccessController::class, 'clearCache'])->name('system-settings.clear-cache');
    Route::get('/system-settings/health', [AdminAccessController::class, 'health'])->name('system-settings.health');
    Route::get('/system-settings/export', [AdminAccessController::class, 'exportSettings'])->middleware('throttle:10,1,system-settings.export-18e8e5')->name('system-settings.export');
    Route::post('/system-settings/import', [AdminAccessController::class, 'importSettings'])->middleware('throttle:10,1,system-settings.import-4a4e6e')->name('system-settings.import');
    Route::get('/system-settings/history', [AdminAccessController::class, 'settingsHistory'])->name('system-settings.history');
    Route::post('/system-settings/history/{id}/restore', [AdminAccessController::class, 'restoreSettings'])->middleware('throttle:10,1,system-settings.restore-d279f2')->where('id', '[a-z0-9]{6,16}')->name('system-settings.restore');
    Route::post('/theme/update', [AdminAccessController::class, 'updateTheme'])->name('theme.update');
    Route::post('/theme/reset', [AdminAccessController::class, 'resetTheme'])->name('theme.reset');

    // Cache management & optimizations
    Route::prefix('cache')->name('cache.')->controller(\App\Http\Controllers\Admin\AdminCacheController::class)->group(function () {
        Route::get('/manage', 'index')->name('manage');
        Route::get('/storage', 'storage')->middleware('throttle:20,1,storage-7c51a6')->name('storage');
        Route::post('/storage/clean', 'storageClean')->middleware('throttle:10,1,storage-clean-853268')->name('storage-clean');
        Route::post('/clear-all', 'clearAll')->name('clear-all');
        Route::post('/clear-views', 'clearViews')->name('clear-views');
        Route::post('/clear-app', 'clearApp')->name('clear-app');
        Route::post('/clear-config', 'clearConfig')->name('clear-config');
        Route::post('/clear-routes', 'clearRoutes')->name('clear-routes');
        Route::post('/clear-events', 'clearEvents')->name('clear-events');
        Route::post('/clear-opcache', 'clearOpcache')->name('clear-opcache');
        Route::post('/clear-images', 'clearImages')->middleware('throttle:6,1,clear-images-5f858c')->name('clear-images');
        Route::post('/scan-images', 'scanImages')->middleware('throttle:10,1,scan-images-b7e1c3')->name('scan-images');
        Route::post('/restore-images', 'restoreImages')->name('restore-images');
        Route::post('/delete-image-batch', 'deleteImageBatch')->name('delete-image-batch');
        Route::post('/warmup', 'warmup')->name('warmup');
        Route::post('/warm-key', 'warmKey')->name('warm-key');
        Route::post('/delete-key', 'deleteKey')->name('delete-key');
        Route::post('/bulk-delete-keys', 'bulkDeleteKeys')->name('bulk-delete-keys');
        Route::post('/inspect-key', 'inspectKey')->name('inspect-key');
        Route::get('/stats-json', 'statsJson')->name('stats-json');
        Route::post('/optimize', 'optimize')->name('optimize');
        Route::post('/run-artisan', 'runArtisan')->middleware('throttle:10,1,run-artisan-bc63a4')->name('run-artisan');
    });

    // Money receipts: honorarium paid to writers and bill money received
    Route::prefix('receipts')->name('receipts.')->controller(\App\Http\Controllers\Admin\MoneyReceiptController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/lookup', 'lookup')->name('lookup')->middleware('throttle:120,1,receipt-lookup');
        Route::post('/', 'store')->name('store')->middleware('throttle:30,1,receipt-store');
        Route::get('/{receipt}/print', 'print')->name('print');
        Route::delete('/{receipt}', 'destroy')->name('destroy')->middleware('throttle:30,1,receipt-delete');
    });

    // Enterprise Disaster Recovery & Master ZIP Backup Hub
    Route::prefix('backup')->name('backup.')->controller(\App\Http\Controllers\Admin\AdminBackupController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/create', 'create')->middleware('throttle:6,1,create-48389d')->name('create');
        Route::post('/upload', 'upload')->middleware('throttle:10,1,upload-c562ac')->name('upload');
        Route::post('/optimize', 'optimize')->middleware('throttle:6,1,optimize-ce0028')->name('optimize');
        Route::post('/integrity-check', 'integrityCheck')->middleware('throttle:6,1,backup-integrity')->name('integrity');
        Route::post('/settings', 'updateSettings')->middleware('throttle:20,1,backup-settings')->name('settings');
        Route::post('/bulk-delete', 'bulkDelete')->middleware('throttle:20,1,backup-bulk-delete')->name('bulk-delete');
        Route::post('/cleanup-storage', 'cleanupStorage')->middleware('throttle:10,1,backup-cleanup')->name('cleanup-storage');
        Route::get('/inspect/{filename}', 'inspect')->middleware('throttle:60,1,backup-inspect')->name('inspect');
        Route::get('/diff/{filename}', 'diff')->middleware('throttle:20,1,backup-diff')->name('diff');
        Route::post('/dry-run/{filename}', 'dryRun')->middleware('throttle:20,1,backup-dry-run')->name('dry-run');
        Route::post('/selective-restore/{filename}', 'selectiveRestore')->middleware('throttle:5,1,selective-restore-913be5')->name('selective-restore');
        Route::post('/export-anonymized', 'exportAnonymized')->middleware('throttle:4,1,export-anonymized-97cecc')->name('export-anonymized');
        Route::post('/test-notification', 'testNotification')->middleware('throttle:10,1,test-notification-f5fe93')->name('test-notification');
        Route::post('/email/{filename}', 'sendEmail')->middleware('throttle:6,1,email-1e73b8')->name('email');
        Route::post('/restore/{filename}', 'restore')->middleware('throttle:5,1,restore-35a5e4')->name('restore');
        Route::get('/download/{filename}', 'download')->middleware('throttle:30,1,backup-download')->name('download');
        Route::delete('/{filename}', 'destroy')->middleware('throttle:60,1,backup-destroy')->name('destroy');
    });

    // Media & Asset Studio Library
    Route::prefix('media')->name('media.')->controller(\App\Http\Controllers\Admin\AdminMediaController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/items', 'items')->name('items')->middleware('throttle:240,1,media-list');
        Route::get('/unused', 'unused')->name('unused')->middleware('throttle:20,1,media-unused');
        Route::post('/refresh-cards', 'refreshCards')->name('refresh-cards')->middleware('throttle:60,1,media-cards');
        Route::post('/upload', 'upload')->name('upload')->middleware('throttle:60,1,media-upload');
        Route::post('/bulk-action', 'bulkAction')->name('bulk-action')->middleware('throttle:120,1,media-bulk');
        Route::post('/save-customized', 'saveCustomized')->name('save-customized')->middleware('throttle:30,1,media-edit');
        Route::post('/rename', 'renameFile')->name('rename')->middleware('throttle:60,1,media-rename');
        Route::post('/download-zip', 'downloadZip')->name('download-zip')->middleware('throttle:20,1,media-zip');
        Route::post('/replace', 'replaceFile')->name('replace')->middleware('throttle:30,1,media-replace');
        Route::delete('/', 'destroy')->name('destroy')->middleware('throttle:120,1,media-delete');
    });

    // Book genres: one list shared by the admin book form, the publisher portal and validation
    Route::prefix('genres')->name('genres.')->controller(\App\Http\Controllers\Admin\GenreAdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:30,1,store-d07865')->name('store');
        Route::post('/reorder', 'reorder')->middleware('throttle:60,1,reorder-48b8f6')->name('reorder');
        Route::put('/{genre}', 'update')->middleware('throttle:60,1,update-8c7d8c')->name('update');
        Route::delete('/{genre}', 'destroy')->middleware('throttle:30,1,destroy-aa763d')->name('destroy');
    });

    // User Management Security, One-Time Password (OTP) & IP Block Cleaner
    Route::prefix('users/security')->name('users.security.')->controller(\App\Http\Controllers\Admin\UserSecurityAdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/live-stats', 'liveStats')->name('live-stats');
        Route::get('/lookup', 'lookup')->middleware('throttle:60,1,lookup-053511')->name('lookup');
        Route::get('/export', 'export')->middleware('throttle:10,1,export-d1edef')->name('export');
        Route::middleware('throttle:30,1,throttle-30-1-d0de05')->group(function () {
            Route::post('/generate-otp', 'generateOtp')->name('generate-otp');
            Route::post('/auto-generate-password', 'autoGeneratePassword')->name('auto-generate-password');
            Route::post('/unblock-ip', 'unblockIp')->name('unblock-ip');
            Route::post('/block-ip', 'blockIp')->name('block-ip');
            Route::post('/bulk', 'bulk')->name('bulk');
            Route::post('/force-logout', 'forceLogout')->name('force-logout');
            Route::post('/clean-expired', 'cleanExpired')->name('clean-expired');
        });
    });

    // Multi-Currency & Global FX Exchange Rates
    Route::prefix('currencies')->name('currencies.')->controller(\App\Http\Controllers\Admin\AdminCurrencyController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{currency}', 'update')->name('update');
        Route::delete('/{currency}', 'destroy')->name('destroy');
        Route::post('/sync', 'syncRates')->name('sync');
    });

    // Subscriptions & Kindle Unlimited Reading Club
    Route::prefix('subscriptions')->name('subscriptions.')->controller(\App\Http\Controllers\Admin\SubscriptionAdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/plans', 'storePlan')->name('plans.store');
        Route::put('/plans/{plan}', 'updatePlan')->name('plans.update');
        Route::post('/plans/{plan}/toggle', 'togglePlan')->name('plans.toggle');
        Route::delete('/plans/{plan}', 'destroyPlan')->name('plans.destroy');
        Route::post('/grant', 'grantSubscription')->name('grant');
        Route::post('/cancel/{subscription}', 'cancelSubscription')->name('cancel');
        Route::post('/approve/{subscription}', 'approveSubscription')->name('approve');
    });

    // Amar Ekushey Boi Mela Stall POS
    Route::prefix('pos')->name('pos.')->middleware(\App\Http\Middleware\SellerAtCounter::class)->controller(\App\Http\Controllers\Admin\PosAdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/search', 'searchBooks')->name('search');
        Route::get('/offline-catalog', 'offlineCatalog')->name('offline-catalog');
        Route::post('/offline-sync', 'syncOfflineSales')->name('offline-sync');
        Route::get('/customers/search', 'searchCustomers')->name('customers.search');
        Route::post('/checkout', 'checkout')->name('checkout');
        Route::get('/receipt/{id}', 'receipt')->name('receipt');
        Route::post('/void/{id}', 'voidSale')->name('void');
        Route::post('/seller/{id}', 'setSeller')->name('seller');
        Route::get('/today', 'today')->name('today');
        Route::get('/bills', 'bills')->name('bills');
        Route::post('/beat', 'beat')->name('beat');
        Route::get('/exchange/{id}', 'exchange')->whereNumber('id')->name('exchange');
        Route::post('/deliver/{id}', 'deliver')->whereNumber('id')->name('deliver');
        Route::post('/register/use', 'useRegister')->name('register.use');
        Route::get('/shift-report', 'shiftReport')->name('shift-report');
        Route::post('/register/close', 'closeRegister')->name('register.close');
        Route::post('/register/open', 'openRegister')->name('register.open');
        Route::post('/settings', 'saveSettings')->name('settings');
        // বইমেলা / স্টলের হিসাব: every day a stall was open under one name
        Route::get('/stall-report', [\App\Http\Controllers\Admin\StallReportController::class, 'index'])->name('stall-report');
        // what is left at a stall's stock place goes back to the warehouse in one transfer
        Route::post('/stall-report/return', [\App\Http\Controllers\Admin\StallReportController::class, 'returnStock'])->name('stall-report.return');
        // the seller's own stall: what it sold and what still lies there
        Route::get('/my-stall', [\App\Http\Controllers\Admin\StallReportController::class, 'mine'])->name('my-stall');
        Route::post('/my-stall/take', [\App\Http\Controllers\Admin\StallReportController::class, 'take'])->middleware('throttle:30,1')->name('my-stall.take');
        // books other publishers hand over at a stall for us to sell
        Route::controller(\App\Http\Controllers\Admin\FairReceiptController::class)->prefix('stalls')->name('stalls.receipts')->group(function () {
            Route::get('/{stall}/receipts', 'index')->whereNumber('stall');
            Route::post('/{stall}/receipts', 'store')->whereNumber('stall')->name('.store');
            Route::get('/{stall}/receipts/books', 'books')->whereNumber('stall')->name('.books');
            Route::get('/receipts/{receipt}', 'show')->whereNumber('receipt')->name('.show');
            Route::post('/receipts/{receipt}/return', 'giveBack')->whereNumber('receipt')->name('.return');
            Route::post('/receipts/{receipt}/bill', 'bill')->whereNumber('receipt')->name('.bill');
            Route::delete('/receipts/{receipt}', 'destroy')->whereNumber('receipt')->name('.destroy');
        });
        // book-fair stalls: their books, and which seller stands where and when
        Route::controller(\App\Http\Controllers\Admin\FairStallController::class)->prefix('stalls')->name('stalls.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{stall}', 'show')->whereNumber('stall')->name('show');
            Route::post('/{stall}', 'update')->whereNumber('stall')->name('update');
            Route::post('/{stall}/books', 'books')->whereNumber('stall')->name('books');
            Route::post('/{stall}/postings', 'post')->whereNumber('stall')->name('postings');
            Route::post('/{stall}/match', 'match')->whereNumber('stall')->middleware('throttle:60,1,stall-match')->name('match');
            Route::post('/handover/{delivery}', 'handover')->whereNumber('delivery')->name('handover');
            Route::get('/{stall}/settlement', 'settlement')->whereNumber('stall')->name('settlement');
            Route::post('/postings/{posting}/start', 'startNow')->whereNumber('posting')->name('postings.start');
            Route::delete('/postings/{posting}', 'unpost')->whereNumber('posting')->name('postings.destroy');
            Route::post('/registers/{register}/count', 'count')->whereNumber('register')->name('count');
            Route::get('/notice/{notice}', 'notice')->whereNumber('notice')->name('notice');
            Route::post('/notices/read', 'readAll')->name('notices.read');
        });
    });

    // Wholesale / library / agent prices
    Route::prefix('price-tiers')->name('price-tiers.')->controller(\App\Http\Controllers\Admin\PriceTierController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/buyers', 'assign')->name('assign');
        Route::put('/{tier}', 'update')->name('update');
        Route::delete('/{tier}', 'destroy')->name('destroy');
    });

    // Books running low
    Route::prefix('stock-alerts')->name('stock-alerts.')->controller(\App\Http\Controllers\Admin\StockAlertController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/settings', 'settings')->name('settings');
        Route::put('/books/{book}', 'level')->whereNumber('book')->name('level');
        Route::put('/products/{product}', 'productLevel')->whereNumber('product')->name('product-level');
    });

    // Consignment: books left with a shop that pays for what it sells
    Route::prefix('consignments')->name('consignments.')->controller(\App\Http\Controllers\Admin\ConsignmentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{consignment}', 'show')->name('show');
        Route::post('/{consignment}/sold', 'sold')->name('sold');
        Route::post('/{consignment}/returned', 'returned')->name('returned');
        Route::post('/{consignment}/toggle', 'toggle')->name('toggle');
    });

    // Affiliate Marketing & Influencers Network
    Route::prefix('affiliates')->name('affiliates.')->controller(\App\Http\Controllers\Admin\AffiliateAdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/{affiliate}/payout', 'recordPayout')->name('payout');
        Route::put('/{affiliate}', 'update')->name('update');
    });

    Route::prefix('coupons')->name('coupons.')->controller(\App\Http\Controllers\Admin\CouponController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{coupon}', 'update')->name('update');
        Route::delete('/{coupon}', 'destroy')->name('destroy');
    });
    Route::get('/reviews', [\App\Http\Controllers\Admin\ReviewAdminController::class, 'index'])->name('reviews.index');
    Route::post('/reviews', [\App\Http\Controllers\Admin\ReviewAdminController::class, 'decide'])->name('reviews.decide');
    Route::get('/subscribers', [\App\Http\Controllers\Admin\SubscriberController::class, 'index'])->name('subscribers.index');
    Route::get('/subscribers/export', [\App\Http\Controllers\Admin\SubscriberController::class, 'export'])->name('subscribers.export');
    Route::delete('/subscribers/{subscriber}', [\App\Http\Controllers\Admin\SubscriberController::class, 'destroy'])->name('subscribers.destroy');

    // Combos, Book Bundles & Pre-Orders
    Route::prefix('bundles')->name('bundles.')->controller(\App\Http\Controllers\Admin\BundleAdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'storeBundle')->name('store');
        Route::put('/{bundle}', 'updateBundle')->whereNumber('bundle')->name('update');
        Route::post('/{bundle}/toggle', 'toggleBundle')->whereNumber('bundle')->name('toggle');
        Route::delete('/{bundle}', 'destroyBundle')->whereNumber('bundle')->name('destroy');
        Route::patch('/pre-orders/{preOrder}/status', 'updatePreOrderStatus')->name('pre-orders.status');
    });

    // Helpdesk & Customer 360 Support Tickets
    Route::prefix('tickets')->name('tickets.')->controller(\App\Http\Controllers\Admin\SupportTicketAdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{ticket}', 'show')->name('show');
        Route::post('/{ticket}/reply', 'reply')->name('reply');
        Route::patch('/{ticket}/status', 'updateStatus')->name('status');
    });

    // Multi-Language Localization & i18n Translation Manager
    Route::prefix('translations')->name('translations.')->controller(\App\Http\Controllers\Admin\TranslationAdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store')->middleware('throttle:60,1,tr-store');
        Route::get('/export', 'export')->name('export');
        Route::post('/sync', 'sync')->name('sync')->middleware('throttle:10,1,tr-sync');
        Route::post('/fill', 'fill')->name('fill')->middleware('throttle:10,1,tr-fill');
        Route::post('/auto-translate', 'autoTranslate')->name('auto-translate')->middleware('throttle:120,1,tr-suggest');
        Route::put('/{translation}', 'update')->name('update')->middleware('throttle:240,1,tr-update');
        Route::delete('/{translation}', 'destroy')->name('destroy')->middleware('throttle:60,1,tr-delete');
    });

    // Inquiries from the website contact form (sending SMS / e-mail lives in admin/sms only)
    Route::prefix('communication')->name('communication.')->controller(\App\Http\Controllers\Admin\CommunicationAdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'list')->middleware('throttle:120,1,list-d476e4')->name('list');
        Route::get('/poll', 'poll')->middleware('throttle:60,1,poll-2c2b0c')->name('poll');
        Route::get('/export', 'export')->middleware('throttle:5,1,export-bd1354')->name('export');
        Route::post('/bulk', 'bulk')->middleware('throttle:30,1,bulk-2512bcx')->name('bulk');
        Route::get('/{id}', 'show')->whereNumber('id')->middleware('throttle:120,1,show-7eb391')->name('show');
        Route::post('/{id}/status', 'status')->whereNumber('id')->middleware('throttle:120,1,inbox-status')->name('status');
        Route::post('/{id}/star', 'star')->whereNumber('id')->middleware('throttle:120,1,inbox-star')->name('star');
        Route::post('/{id}/note', 'note')->whereNumber('id')->middleware('throttle:120,1,inbox-note')->name('note');
        Route::post('/{id}/reply', 'reply')->whereNumber('id')->middleware('throttle:20,1,reply-45ffe7')->name('reply');
        Route::post('/{id}/log', 'logContact')->whereNumber('id')->middleware('throttle:120,1,inbox-log')->name('log');
        Route::post('/{id}/restore', 'restore')->whereNumber('id')->middleware('throttle:120,1,inbox-restore')->name('restore');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->middleware('throttle:60,1,inbox-destroy')->name('destroy');
    });

    // Admin Profile & Multi-Dimensional Customization Hub
    Route::prefix('profile')->name('profile')->controller(\App\Http\Controllers\Admin\AdminProfileController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/update', 'updateProfile')->name('.update');
        Route::post('/password', 'updatePassword')->name('.password');
        Route::post('/preferences', 'updatePreferences')->name('.preferences');
        Route::post('/signature', 'updateSignature')->name('.signature');
        Route::delete('/signature', 'removeSignature')->name('.signature.remove');
        Route::delete('/avatar', 'removeAvatar')->name('.avatar.remove');
        Route::post('/logout-others', 'logoutOtherDevices')->name('.logout-others');
        Route::controller(\App\Http\Controllers\Auth\TwoStepController::class)->middleware('throttle:10,1,two-step-setup')->group(function () {
            Route::post('/two-step/start', 'start')->name('.two-step.start');
            Route::post('/two-step/confirm', 'confirm')->name('.two-step.confirm');
            Route::post('/two-step/off', 'off')->name('.two-step.off');
        });
    });
});

// --- Sub-admin / Seller panel ---------------------------------------------
Route::prefix('seller')->name('subadmin.')->middleware(['auth', 'seller.desk', 'portal.approved', 'role:sub_admin,seller,admin'])->group(function () {
    // selling: quick page, offline bills, drafts, one press from quotation to bill
    Route::controller(\App\Http\Controllers\Seller\BillExtrasController::class)->group(function () {
        Route::get('/quick', 'quick')->name('quick');
        Route::get('/books', 'books')->name('books');
        Route::get('/api/token', 'token')->name('token');
        Route::get('/api/books/all', 'offlineBooks')->middleware('throttle:20,1,seller-books')->name('books.offline');
        Route::post('/bills/estimate', 'estimate')->middleware('throttle:120,1,seller-estimate')->name('bills.estimate');
        Route::post('/bills/drafts', 'saveDraft')->middleware('throttle:60,1,seller-draft')->name('drafts.store');
        Route::delete('/bills/drafts/{draft}', 'destroyDraft')->name('drafts.destroy');
        Route::post('/bills/ask-discount', 'askDiscount')->middleware('throttle:10,1,seller-discount')->name('bills.ask-discount');
        Route::post('/bills/{bill}/convert', 'convert')->middleware('throttle:30,1,bill-convert')->name('bills.convert');
        Route::post('/bills/{bill}/exchange', 'exchange')->middleware('throttle:30,1,bill-exchange')->name('bills.exchange');
        Route::post('/bills/{bill}/sms', 'sms')->middleware('throttle:10,1,bill-sms')->name('bills.sms');
    });
    Route::controller(\App\Http\Controllers\Seller\CustomerController::class)->prefix('customers')->name('customers')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'save')->middleware('throttle:60,1,seller-customer')->name('.save');
        Route::post('/merge', 'merge')->middleware('throttle:20,1,seller-merge')->name('.merge');
        Route::post('/import', 'import')->middleware('throttle:6,1,seller-import')->name('.import');
        Route::post('/sms', 'sms')->middleware('throttle:6,1,seller-sms')->name('.sms');
        Route::get('/statement', 'statement')->name('.statement');
    });
    Route::controller(\App\Http\Controllers\Seller\StockController::class)->prefix('stock')->name('stock')->group(function () {
        Route::get('/', 'index');
        Route::post('/ask', 'ask')->middleware('throttle:30,1,seller-stock')->name('.ask');
        Route::post('/count', 'count')->middleware('throttle:10,1,seller-count')->name('.count');
        Route::post('/{entry}/receive', 'receive')->middleware('throttle:60,1,seller-receive')->name('.receive');
    });
    Route::controller(\App\Http\Controllers\Seller\MoneyController::class)->prefix('money')->name('money')->group(function () {
        Route::get('/', 'index');
        Route::post('/advance', 'advance')->middleware('throttle:10,1,seller-advance')->name('.advance');
        Route::post('/account', 'account')->middleware('throttle:10,1,seller-account')->name('.account');
        Route::post('/close-day', 'closeDay')->middleware('throttle:20,1,seller-close-day')->name('.close-day');
        Route::get('/slip', 'slip')->name('.slip');
        Route::get('/certificate', 'certificate')->name('.certificate');
    });
    Route::controller(\App\Http\Controllers\Seller\ShopController::class)->prefix('shop')->name('shop')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'save')->middleware('throttle:30,1,seller-shop')->name('.save');
        Route::get('/poster', 'poster')->name('.poster');
        Route::post('/coupon', 'coupon')->middleware('throttle:10,1,seller-coupon')->name('.coupon');
        Route::post('/order', 'order')->middleware('throttle:20,1,seller-order')->name('.order');
    });
    Route::controller(\App\Http\Controllers\Seller\GoalController::class)->prefix('goals')->name('goals')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store')->middleware('throttle:30,1,seller-goal')->name('.store');
        Route::delete('/{goal}', 'destroy')->name('.destroy');
        Route::get('/certificate/{badge}', 'certificate')->name('.certificate');
    });
    Route::controller(\App\Http\Controllers\Seller\ReportController::class)->prefix('reports')->name('reports')->group(function () {
        Route::get('/', 'index');
        Route::get('/month', 'printMonth')->name('.month');
        Route::post('/mail', 'mail')->middleware('throttle:10,1,seller-mail')->name('.mail');
    });
    Route::controller(\App\Http\Controllers\Seller\FieldController::class)->prefix('field')->name('field')->group(function () {
        Route::get('/', 'index');
        Route::post('/check-in', 'checkIn')->middleware('throttle:10,1,seller-checkin')->name('.check-in');
        Route::post('/leave', 'leave')->middleware('throttle:10,1,seller-leave')->name('.leave');
        Route::post('/visits', 'visit')->middleware('throttle:60,1,seller-visit')->name('.visit');
        Route::post('/visits/{visit}', 'visitUpdate')->middleware('throttle:60,1,seller-visit-up')->name('.visit-update');
        Route::get('/visits/{visit}/photo', 'photo')->middleware('throttle:60,1,seller-visit-photo')->name('.photo');
        Route::post('/tasks', 'task')->middleware('throttle:60,1,seller-task')->name('.task');
        Route::post('/tasks/{task}', 'taskUpdate')->middleware('throttle:60,1,seller-task-up')->name('.task-update');
        Route::post('/fairs', 'fair')->middleware('throttle:20,1,seller-fair')->name('.fair');
        Route::post('/fairs/{fair}/expense', 'fairExpense')->middleware('throttle:30,1,seller-fair-cost')->name('.fair-expense');
    });
    Route::controller(\App\Http\Controllers\Seller\OfficeController::class)->prefix('office')->name('office')->group(function () {
        Route::get('/', 'index');
        Route::post('/message', 'message')->middleware('throttle:20,1,seller-message')->name('.message');
        Route::post('/documents', 'document')->middleware('throttle:20,1,seller-document')->name('.document');
        Route::delete('/documents/{document}', 'documentDelete')->name('.document-delete');
        Route::post('/assistants', 'assistant')->middleware('throttle:6,1,seller-assistant')->name('.assistant');
        Route::post('/assistants/{assistant}', 'assistantUpdate')->middleware('throttle:20,1,seller-assistant-up')->name('.assistant-update');
        Route::post('/devices/{device}/end', 'endDevice')->middleware('throttle:20,1,seller-device')->name('.device-end');
        Route::post('/push', 'push')->middleware('throttle:10,1,seller-push')->name('.push');
        Route::get('/latest', 'latest')->middleware('throttle:60,1,seller-latest')->name('.latest');
    });

    Route::get('/dashboard', [\App\Http\Controllers\Seller\SellerDashboardController::class, 'dashboard'])->name('dashboard');
    Route::get('/bills', [BillingController::class, 'index'])->name('bills.index');
    Route::get('/bills/export', [BillingController::class, 'exportCsv'])->name('bills.export');
    Route::post('/bills/bulk-action', [BillingController::class, 'bulkAction'])->name('bills.bulk-action');
    Route::get('/bills/create', [BillingController::class, 'create'])->name('bills.create');
    Route::post('/bills', [BillingController::class, 'store'])->name('bills.store');
    Route::get('/bills/{bill}', [BillingController::class, 'show'])->name('bills.show');
    Route::get('/bills/{bill}/receipt', [BillingController::class, 'receipt'])->name('bills.receipt');
    Route::post('/bills/{bill}/quick-pay', [BillingController::class, 'quickPay'])->name('bills.quick-pay');
    Route::post('/bills/{bill}/return', [BillingController::class, 'returnBooks'])->middleware('throttle:30,1,bill-return')->name('bills.return');
    Route::post('/bills/{bill}/payments/{collection}/undo', [BillingController::class, 'undoPayment'])->middleware('throttle:30,1,bill-undo')->name('bills.undo-payment');
    Route::get('/bills/{bill}/edit', [BillingController::class, 'edit'])->name('bills.edit');
    Route::put('/bills/{bill}', [BillingController::class, 'update'])->name('bills.update');
    Route::delete('/bills/{bill}', [BillingController::class, 'destroy'])->name('bills.destroy');
    Route::get('/accounts', [BillingController::class, 'sellerAccounts'])->name('accounts');
    Route::post('/requests', [\App\Http\Controllers\Seller\SellerDeskController::class, 'ask'])->middleware('throttle:10,1,seller-request')->name('requests.store');
    Route::post('/notices/read', [\App\Http\Controllers\Seller\SellerDeskController::class, 'readNotices'])->name('notices.read');
    Route::get('/pay', [\App\Http\Controllers\SellerPayController::class, 'mine'])->name('pay');
    Route::get('/pay/receipt/{payout}', [\App\Http\Controllers\SellerPayController::class, 'myReceipt'])->name('pay.receipt');
    Route::get('/ledger', [\App\Http\Controllers\SellerLedgerController::class, 'mine'])->name('ledger');
    Route::post('/ledger', [\App\Http\Controllers\SellerLedgerController::class, 'submit'])->middleware('throttle:30,1,ledger-submit')->name('ledger.submit');
    Route::get('/ledger/receipt/{entry}', [\App\Http\Controllers\SellerLedgerController::class, 'myReceipt'])->middleware('throttle:60,1,ledger-receipt')->name('ledger.receipt');
    Route::get('/api/books/search', [BillingController::class, 'searchBooks'])->name('books.search');
});

// --- Dynamic Event / Donation Campaign Public Direct Routes (e.g. ideaabd.com/rsutshab, ideaabd.com/jshikkhabritti) ---
Route::controller(\App\Http\Controllers\PublicEventRegistrationController::class)->group(function () {
    Route::get('/pathagar/acknowledgment/{registrationNumber}', 'showAcknowledgment')->name('pathagar.acknowledgment.show');
    Route::post('/pathagar/acknowledgment/{registrationNumber}', 'submitAcknowledgment')->middleware('throttle:10,1,pathagar-ack')->name('pathagar.acknowledgment.submit');
    Route::get('/pathagar/slip/{registrationNumber}', 'printLibrarySlip')->name('pathagar.slip.print');
    Route::post('/event-registration/{registrationNumber}/unlock', 'unlockRegistration')->middleware('throttle:8,1')->name('event.registration.unlock');
    
    // Event Registration / Invitation Card Print & PDF Routes (with friendly aliases)
    Route::get('/event-registration/{registrationNumber}/print', 'print')->name('event.registration.print');
    Route::get('/event/registration/print/{registrationNumber}', 'print');
    Route::get('/event/card/{registrationNumber}', 'print');
    Route::get('/rsu/card/{registrationNumber}', 'print');
    Route::get('/card/{registrationNumber}', 'print');

    Route::get('/event-registration/{registrationNumber}/pdf', 'downloadPdf')->name('event.registration.pdf');
    Route::get('/event/registration/pdf/{registrationNumber}', 'downloadPdf');
    Route::get('/rsu/pdf/{registrationNumber}', 'downloadPdf');

    // Event Food & Raffle Draw Coupons (w8in x h2in, 5 columns)
    Route::get('/event-registration/{registrationNumber}/coupon', 'printCoupon')->name('event.registration.coupon');
    Route::get('/event/registration/coupon/{registrationNumber}', 'printCoupon');
    Route::get('/event/coupon/{registrationNumber}', 'printCoupon');
    Route::get('/rsu/coupon/{registrationNumber}', 'printCoupon');
    Route::get('/coupon/{registrationNumber}', 'printCoupon');

    // Event Attendance Verification & Check-in (Scan QR Code or Click Link)
    Route::get('/event/verify/{registrationNumber}', 'verifyAttendance')->name('event.attendance.verify');
    Route::get('/event/attend/{registrationNumber}', 'verifyAttendance')->name('event.attendance.confirm');
    Route::get('/rsu/verify/{registrationNumber}', 'verifyAttendance');
    Route::get('/v/{registrationNumber}', 'verifyAttendance')->name('event.attendance.short');

    Route::get('/event-share/{slug}.jpg', 'shareImage')->name('event.share-image')->where('slug', '[a-zA-Z0-9\-_]+');
    Route::get('/event-confirmed/{slug}', 'success')->name('event.success');
    Route::post('/event-lookup/{slug}', 'lookup')->middleware('throttle:12,1,event.lookup-40df8b')->name('event.lookup')->where('slug', '[a-zA-Z0-9\-_]+');
    Route::get('/{slug}', 'show')->name('event.show')->where('slug', '[a-zA-Z0-9\-_]+');
    Route::post('/{slug}', 'submit')->middleware('throttle:60,1,event-submit')->name('event.submit')->where('slug', '[a-zA-Z0-9\-_]+');
});
