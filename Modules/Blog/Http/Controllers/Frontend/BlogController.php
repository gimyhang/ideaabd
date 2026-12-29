<?php

namespace Modules\Blog\Http\Controllers\Frontend;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Blog\Models\BlogPost;
use Modules\Blog\Models\BlogCategory;
use Modules\Blog\Models\BlogTag;
use Illuminate\Support\Facades\DB;

class BlogController extends Controller
{
    public function index(Request $request)
    {
        $statusFilter = function ($q) {
            $q->where(function ($sub) {
                $sub->where('status', 'published')
                    ->orWhere('status', 'approved')
                    ->orWhere('mod_status', 'approved')
                    ->orWhereNull('status');
            })->where(function ($sub) {
                $sub->whereNull('mod_status')
                    ->orWhere('mod_status', 'approved')
                    ->orWhere('mod_status', '!=', 'rejected');
            });
        };

        $query = BlogPost::with(['category', 'author', 'tags'])
            ->where($statusFilter);

        if ($request->filled('search')) {
            $search = $request->string('search')->trim()->value();
            $query->where(function ($sub) use ($search) {
                $sub->where('title', 'like', "%{$search}%")
                    ->orWhere('subtitle', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%")
                    ->orWhere('excerpt', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category')) {
            $catParam = $request->string('category')->trim()->value();
            $query->where(function($q) use ($catParam) {
                $q->whereHas('category', function ($sub) use ($catParam) {
                    $sub->where('slug', $catParam)
                        ->orWhere('name', $catParam)
                        ->orWhere('id', $catParam);
                })->orWhere('category_id', $catParam);
            });
        }

        if ($request->sort === 'popular') {
            $query->orderByDesc('view_count')->orderByDesc('id');
        } else {
            $query->orderByDesc('published_at')->latest('id');
        }

        $posts = $query->paginate(12)->withQueryString();
        
        $categories = BlogCategory::withCount(['posts' => function($q) use ($statusFilter) {
            $q->where($statusFilter);
        }])
        ->where(function($q) {
            $q->where('is_active', true)->orWhereNull('is_active');
        })
        ->orderByDesc('posts_count')
        ->get();

        $featured = BlogPost::with(['category', 'author'])
            ->where($statusFilter)
            ->where(function($q) {
                $q->where('is_featured', true)
                  ->orWhereNotNull('featured_image');
            })
            ->latest('published_at')
            ->latest('id')
            ->limit(5)
            ->get();

        // Hero post (the top featured post)
        $heroPost = $featured->first() ?: $posts->first();

        // Category-wise grouped posts for modern literary magazine structure
        $categoriesWithPosts = collect();
        if (!$request->filled('search') && !$request->filled('category') && !$request->filled('sort')) {
            $categoriesWithPosts = BlogCategory::where(function($q) {
                    $q->where('is_active', true)->orWhereNull('is_active');
                })
                ->whereHas('posts', function($q) use ($statusFilter) {
                    $q->where($statusFilter);
                })
                ->with(['posts' => function($q) use ($statusFilter) {
                    $q->where($statusFilter)
                      ->with(['author', 'category'])
                      ->latest('published_at')
                      ->latest('id')
                      ->take(6);
                }])
                ->withCount(['posts' => function($q) use ($statusFilter) {
                    $q->where($statusFilter);
                }])
                ->orderByDesc('posts_count')
                ->get();
        }

        return view('blog::index', compact('posts', 'categories', 'featured', 'heroPost', 'categoriesWithPosts'));
    }

    public function show($slug)
    {
        $post = BlogPost::with(['category', 'author', 'tags', 'reviews.user'])
            ->where('slug', $slug)
            ->orWhere('id', $slug)
            ->first();

        if (!$post) {
            $decoded = urldecode($slug);
            $post = BlogPost::with(['category', 'author', 'tags', 'reviews.user'])
                ->where('slug', $decoded)
                ->orWhere('slug', 'like', "%{$decoded}%")
                ->orWhere('title', 'like', "%{$decoded}%")
                ->first();
        }

        if (!$post) {
            abort(404, 'অনুরোধকৃত রচনা বা পোস্টটি পাওয়া যায়নি।');
        }

        // If post is not published yet, allow preview only for the author or admin
        $isPublished = ($post->status === 'published' || $post->status === 'approved' || $post->mod_status === 'approved');
        if (!$isPublished) {
            if (!auth()->check() || (auth()->id() !== $post->author_id && !auth()->user()->isAdmin())) {
                abort(404, 'এই লেখাটি এখনো পর্যালোচনার অপেক্ষায় রয়েছে এবং প্রকাশিত হয়নি।');
            }
        }

        $post->increment('view_count');

        $related = BlogPost::published()
            ->where('category_id', $post->category_id)
            ->where('id', '!=', $post->id)
            ->latest('published_at')
            ->limit(3)   // one full row
            ->get();

        return view('blog::show', compact('post', 'related'));
    }

    /**
     * Store reader comment / review for a blog post.
     */
    public function storeReview(Request $request, $id)
    {
        if (!auth()->check()) {
            session()->put('url.intended', url()->previous());
            return redirect()->route('login')->with('info', 'মন্তব্য বা রিভিউ দিতে অনুগ্রহ করে আপনার অ্যাকাউন্টে লগইন করুন।');
        }

        $request->validate([
            'comment' => 'required|string|max:2000',
            'rating'  => 'nullable|integer|min:1|max:5',
        ]);

        $post = BlogPost::findOrFail($id);

        \Modules\Review\Models\Review::create([
            'user_id'      => auth()->id(),
            'blog_post_id' => $post->id,
            'rating'       => (int) ($request->input('rating', 5)),
            'title'        => $request->input('title', 'পাঠক প্রতিক্রিয়া'),
            'comment'      => $request->input('comment'),
            'is_approved'  => false,   // shown after someone has read it (admin/reviews)
        ]);

        return redirect()->back()->with('success', 'ধন্যবাদ! মন্তব্যটি জমা হয়েছে, দেখে নিয়ে এখানে দেখানো হবে।');
    }

    /** One like per reader and article; the count is written without touching the model, so cached pages stay. */
    public function like(Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        BlogPost::published()->findOrFail($id);
        $new = \Illuminate\Support\Facades\Cache::add('post-like:' . $id . ':' . sha1((string) $request->ip()), 1, now()->addDays(60));
        if ($new) {
            \Illuminate\Support\Facades\DB::table('blog_posts')->where('id', $id)->increment('like_count');
        }

        return response()->json(['new' => $new, 'count' => (int) \Illuminate\Support\Facades\DB::table('blog_posts')->where('id', $id)->value('like_count')]);
    }

    public function category($slug)
    {
        $category = BlogCategory::where('slug', $slug)->firstOrFail();
        $posts = $category->posts()->published()->paginate(12);

        return view('blog::category', compact('category', 'posts'));
    }

    public function tag($slug)
    {
        $tag = BlogTag::where('slug', $slug)->firstOrFail();
        $posts = $tag->posts()->published()->paginate(12);

        return view('blog::tag', compact('tag', 'posts'));
    }

    /**
     * Serve dynamic high-resolution Open Graph photocard for WhatsApp / Facebook preview cards.
     */
    public function ogImage($slug)
    {
        $post = BlogPost::with(['category', 'author'])
            ->where('slug', $slug)
            ->orWhere('id', $slug)
            ->first();

        if (!$post) {
            $decoded = urldecode($slug);
            $post = BlogPost::with(['category', 'author'])
                ->where('slug', $decoded)
                ->first();
        }

        if (!$post) {
            abort(404);
        }

        return \Modules\Blog\Services\BlogPostOgImageService::serve($post);
    }
}
