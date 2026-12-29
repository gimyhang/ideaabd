<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HomeController extends Controller
{
    public function index(Request $request)
    {
        $bookTablesCacheKey = 'db_has_books_tables_v2';
        $canUseBooks = \Illuminate\Support\Facades\Cache::get($bookTablesCacheKey);
        if (!is_bool($canUseBooks)) {
            try {
                $canUseBooks = \App\Support\SchemaCache::has('books') && \App\Support\SchemaCache::has('categories');
            } catch (\Throwable) {
                $canUseBooks = false;
            }
            \Illuminate\Support\Facades\Cache::put($bookTablesCacheKey, $canUseBooks, $canUseBooks ? 86400 : 60);
        }

        $sharedHomeData = \Illuminate\Support\Facades\Cache::remember('home_page_shared_data_v3', 180, function () use ($canUseBooks) {
            $books = collect();
            $recentlySold = collect();
            $bestSellerEbooks = collect();
            $flashSales = collect();
            $ideaSpecialBooks = collect();
            $preOrderBooks = collect();
            $dynamicCategories = collect();
            $sidebarAuthors = collect();
            $sidebarPublishers = collect();
            $topSeller = null;
            $blogPosts = collect();
            $latestBlogPosts = collect();
            $mostReadBlogPosts = collect();
            $topHonorariumBlogPosts = collect();
            $blogCategories = collect();
            $categoryBooks = [];
            $categoryGridCards = collect();
            $ebooks = collect();
            $electronicsProducts = collect();
            $stationeryProducts = collect();
            $groceryProducts = collect();
            $applianceProducts = collect();

            try {
                if (\App\Support\SchemaCache::has('blog_posts')) {
                    $blogBaseQuery = fn() => \Modules\Blog\Models\BlogPost::query()
                        ->with(['category', 'author'])
                        ->where(function($q) {
                            $q->where('status', 'published')
                              ->orWhere('mod_status', 'approved');
                        });

                    // Column 1: Latest Published Posts
                    $latestBlogPosts = $blogBaseQuery()
                        ->latest('published_at')
                        ->latest('id')
                        ->take(4)
                        ->get();
                    $blogPosts = $latestBlogPosts;

                    // Column 2.1: Most Read Posts
                    $mostReadBlogPosts = $blogBaseQuery()
                        ->orderByDesc('view_count')
                        ->latest('id')
                        ->take(3)
                        ->get();

                    // Column 2.2: Top Honorarium Posts
                    try {
                        $topHonorariumBlogPosts = $blogBaseQuery()
                            ->withSum(['honorariums' => fn($q) => $q->where('payment_status', 'completed')], 'amount')
                            ->orderByDesc('honorariums_sum_amount')
                            ->latest('id')
                            ->take(3)
                            ->get();
                    } catch (\Throwable) {
                        $topHonorariumBlogPosts = collect();
                    }

                    if ($topHonorariumBlogPosts->isEmpty() || ($topHonorariumBlogPosts->first()->honorariums_sum_amount ?? 0) <= 0) {
                        $topHonorariumBlogPosts = $blogBaseQuery()
                            ->where('is_featured', true)
                            ->latest('id')
                            ->take(3)
                            ->get();
                        if ($topHonorariumBlogPosts->isEmpty()) {
                            $topHonorariumBlogPosts = $latestBlogPosts->slice(1, 3);
                        }
                    }

                    // Column 3: Category with articles
                    if (\App\Support\SchemaCache::has('blog_categories')) {
                        $blogCategories = \Modules\Blog\Models\BlogCategory::query()
                            ->whereHas('posts', function($sq) {
                                $sq->where('status', 'published')
                                   ->orWhere('mod_status', 'approved');
                            })
                            ->withCount(['posts' => function($q) {
                                $q->where(function($sq) {
                                    $sq->where('status', 'published')
                                       ->orWhere('mod_status', 'approved');
                                });
                            }])
                            ->with(['posts' => function($q) {
                                $q->where(function($sq) {
                                    $sq->where('status', 'published')
                                       ->orWhere('mod_status', 'approved');
                                })->latest('id')->take(2);
                            }])
                            ->orderByDesc('posts_count')
                            ->take(6)
                            ->get();
                    }
                }
            } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

            try {
                if (\App\Support\SchemaCache::has('ebooks')) {
                    $ebooks = \Modules\Ebook\Models\Ebook::query()
                        ->with(['category', 'author'])
                        ->where('is_active', true)
                        ->latest('id')
                        ->take(12)
                        ->get();
                }
            } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

            if ($canUseBooks) {
                try {
                    $availableBooks = fn () => \Modules\Book\Models\Book::query()
                        ->where('is_active', true)
                        ->where(function ($q) {
                            $q->whereNull('stock_status')
                                ->orWhere('stock_status', '!=', 'pre_order');
                        });

                    $books = \Modules\Book\Models\Book::query()
                        ->with(['category', 'authors', 'publisher'])
                        ->withAvg('reviews', 'rating')
                        ->withCount('reviews')
                        ->where('is_active', true)
                        ->latest('id')
                        ->take(12)
                        ->get();

                    $recentlySold = $availableBooks()
                        ->with(['category', 'authors', 'publisher'])
                        ->withAvg('reviews', 'rating')
                        ->withCount('reviews')
                        ->orderByDesc('sales_count')
                        ->latest('id')
                        ->take(12)
                        ->get();

                    $bestSellerEbooks = $availableBooks()
                        ->with(['category', 'authors', 'publisher'])
                        ->withAvg('reviews', 'rating')
                        ->withCount('reviews')
                        ->where('format', 'ebook')
                        ->orderByDesc('sales_count')
                        ->latest('id')
                        ->take(12)
                        ->get();

                    $flashSales = $availableBooks()
                        ->with(['category', 'authors', 'publisher'])
                        ->withAvg('reviews', 'rating')
                        ->withCount('reviews')
                        ->whereNotNull('discount_price')
                        ->where('discount_price', '>', 0)
                        ->whereColumn('discount_price', '<', 'price')
                        ->latest('id')
                        ->take(12)
                        ->get();

                    $ideaSpecialBooks = $availableBooks()
                        ->with(['category', 'authors', 'publisher'])
                        ->withAvg('reviews', 'rating')
                        ->withCount('reviews')
                        ->where(function($q) {
                            $q->whereHas('publisher', fn($pq) => $pq->where('name', 'LIKE', '%আইডিয়া%')->orWhere('name', 'LIKE', '%Idea%'))
                              ->orWhere('author_name', 'LIKE', '%আইডিয়া%');
                        })
                        ->latest('id')
                        ->take(12)
                        ->get();

                    // বিষয়ভিত্তিক ডায়নামিক ক্যাটাগরিগুলো (উপন্যাস, ইসলামি বই, শিশু-কিশোর ইত্যাদি)
                    $dynamicCategories = \Modules\Book\Models\Category::query()
                        ->where('is_active', true)
                        ->whereHas('books', fn($q) => $q->where('is_active', true))
                        ->withCount(['books' => fn($q) => $q->where('is_active', true)])
                        ->orderByDesc('books_count')
                        ->take(24)
                        ->get();

                    $sidebarAuthors = \Modules\Author\Models\Author::query()
                        ->withCount('books')
                        ->orderByDesc('books_count')
                        ->take(16)
                        ->get();

                    $sidebarPublishers = \Modules\Publisher\Models\Publisher::query()
                        ->withCount('books')
                        ->orderByDesc('books_count')
                        ->take(24)
                        ->get();

                    $preOrderBooks = \Modules\Book\Models\Book::query()
                        ->with(['category', 'authors', 'publisher'])
                        ->withAvg('reviews', 'rating')
                        ->withCount('reviews')
                        ->where('is_active', true)
                        ->where('stock_status', 'pre_order')
                        ->latest('id')
                        ->take(12)
                        ->get();

                    $topSeller = $recentlySold->first() ?: $availableBooks()
                        ->with(['authors', 'category'])
                        ->withAvg('reviews', 'rating')
                        ->withCount('reviews')
                        ->orderByDesc('sales_count')
                        ->first();

                    // Map books by category in a single batch query instead of 24 N+1 queries
                    $catIds = $dynamicCategories->pluck('id')->all();
                    if (!empty($catIds)) {
                        $allCatBooks = \Modules\Book\Models\Book::query()
                            ->with(['category', 'authors', 'publisher'])
                            ->withAvg('reviews', 'rating')
                            ->withCount('reviews')
                            ->where('is_active', true)
                            ->whereIn('category_id', $catIds)
                            ->latest('id')
                            ->get()
                            ->groupBy('category_id');

                        foreach ($catIds as $cid) {
                            if (isset($allCatBooks[$cid]) && $allCatBooks[$cid]->isNotEmpty()) {
                                $categoryBooks[$cid] = $allCatBooks[$cid]->take(12)->values();
                            }
                        }
                    }
                } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }
            }

            try {
                if (\App\Support\SchemaCache::has('products')) {
                    $electronicsProducts = \App\Models\Product::electronics()
                        ->active()
                        ->with('category')
                        ->orderBy('sort_order')
                        ->latest('id')
                        ->take(14)
                        ->get();

                    $applianceProducts = \App\Models\Product::where('type', 'appliance')->active()->with('category')->orderBy('sort_order')->latest('id')->take(14)->get();

                    $groceryProducts = \App\Models\Product::where('type', 'grocery')
                        ->active()
                        ->with('category')
                        ->orderBy('sort_order')
                        ->latest('id')
                        ->take(14)
                        ->get();

                    $stationeryProducts = \App\Models\Product::stationery()
                        ->active()
                        ->with('category')
                        ->orderBy('sort_order')
                        ->latest('id')
                        ->take(14)
                        ->get();
                }
            } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

            return compact(
                'books', 'recentlySold', 'bestSellerEbooks', 'ebooks', 'flashSales', 'ideaSpecialBooks', 'preOrderBooks',
                'dynamicCategories', 'categoryBooks', 'categoryGridCards',
                'blogPosts', 'latestBlogPosts', 'mostReadBlogPosts', 'topHonorariumBlogPosts', 'blogCategories',
                'sidebarAuthors', 'sidebarPublishers', 'topSeller',
                'electronicsProducts', 'stationeryProducts', 'groceryProducts', 'applianceProducts'
            );
        });

        extract($sharedHomeData);

        $recentlyViewedBooks = collect();
        if ($canUseBooks) {
            try {
                $recentlyViewedIds = session()->get('recently_viewed_books', []);
                if (!empty($recentlyViewedIds)) {
                    $recentlyViewedBooks = \Modules\Book\Models\Book::query()
                        ->with(['category', 'authors', 'publisher'])
                        ->withAvg('reviews', 'rating')
                        ->withCount('reviews')
                        ->whereIn('id', $recentlyViewedIds)
                        ->where('is_active', true)
                        ->get()
                        ->sortBy(function($b) use ($recentlyViewedIds) {
                            return array_search($b->id, $recentlyViewedIds);
                        });
                }
            } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }
        }

        // Live Sale books alias
        $liveSaleBooks = $flashSales;

        // AJAX response for snappy instant on-page category / tab switching
        if ($request->ajax() && ($request->filled('tab') || $request->filled('category'))) {
            $tab = (string) ($request->input('tab') ?: $request->input('category'));
            $tabBooks = collect();
            $title = 'সকল বই';
            $viewAllUrl = route('book.index');

            if ($tab === 'live_sale' || $tab === 'flash_sale') {
                $tabBooks = $liveSaleBooks;
                $title = 'লাইভ সেল ও বিশেষ অফার';
                $viewAllUrl = route('book.index', ['filter' => 'live_sale']);
            } elseif ($tab === 'pre_order') {
                $tabBooks = $preOrderBooks;
                $title = 'প্রি-অর্ডার বইসমূহ';
                $viewAllUrl = route('book.index', ['stock_status' => 'pre_order']);
            } elseif ($tab === 'all') {
                $tabBooks = $books;
                $title = 'সকল বই';
                $viewAllUrl = route('book.index');
            } else {
                $cat = \Modules\Book\Models\Category::where('slug', $tab)
                    ->orWhere('id', is_numeric($tab) ? (int)$tab : 0)
                    ->orWhere('name', $tab)
                    ->first();
                if ($cat) {
                    $tabBooks = $categoryBooks[$cat->id] ?? \Modules\Book\Models\Book::query()
                        ->with(['category', 'authors', 'publisher'])
                        ->withAvg('reviews', 'rating')
                        ->withCount('reviews')
                        ->where('is_active', true)
                        ->where('category_id', $cat->id)
                        ->latest('id')
                        ->take(12)
                        ->get();
                    $title = $cat->name;
                    $viewAllUrl = route('book.index', ['category' => $cat->slug]);
                }
            }

            return response()->json([
                'success' => true,
                'count' => $tabBooks->count(),
                'title' => $title,
                'view_all_url' => $viewAllUrl,
                'html' => view('frontend.partials.category-books-grid', [
                    'books' => $tabBooks,
                    'tab' => $tab,
                    'title' => $title,
                    'viewAllUrl' => $viewAllUrl
                ])->render()
            ]);
        }

        return view('frontend.home', compact(
            'books', 'recentlySold', 'bestSellerEbooks', 'ebooks', 'flashSales', 'liveSaleBooks', 'ideaSpecialBooks', 'preOrderBooks',
            'recentlyViewedBooks', 'dynamicCategories', 'categoryBooks', 'categoryGridCards',
            'blogPosts', 'latestBlogPosts', 'mostReadBlogPosts', 'topHonorariumBlogPosts', 'blogCategories',
            'sidebarAuthors', 'sidebarPublishers', 'topSeller',
            'electronicsProducts', 'stationeryProducts', 'groceryProducts', 'applianceProducts'
        ));
    }
}
