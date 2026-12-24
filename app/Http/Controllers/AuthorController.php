<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Author\Models\Author;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AuthorController extends Controller
{
    /**
     * Display a comprehensive modern listing of authors with rich filters, categories, and search.
     */
    public function index(Request $request)
    {
        // only books the shop really shows are counted or offered
        $live = fn ($q) => $q->where('books.is_active', true);

        $query = Author::query()
            ->withCount(['books' => $live])
            ->with(['user', 'books' => function ($q) {
                $q->select('books.id', 'books.title', 'books.slug', 'books.cover_image', 'books.price', 'books.sales_count')
                  ->where('books.is_active', true)
                  ->orderByDesc('books.sales_count')
                  ->latest('books.id')
                  ->take(3);
            }])
            ->where('is_active', true);

        // Keyword search (Name, Bio, Slug, or Book Titles)
        if ($request->filled('q') || $request->filled('search')) {
            $term = trim($request->input('q') ?: $request->input('search'));
            // an English spelling of a Bangla name: compare consonants, so "rabindranath" finds the slug "rbindrnath-…"
            $skeleton = fn (?string $v) => preg_replace('/[^b-df-hj-np-tv-z]/', '', strtolower((string) $v));
            $wanted = preg_match('/^[A-Za-z .\-]+$/', $term) ? $skeleton($term) : '';
            $soundsLike = strlen($wanted) < 3 ? [] : Author::where('is_active', true)->get(['id', 'slug', 'name_en'])
                ->filter(fn ($a) => str_contains($skeleton($a->slug), $wanted) || str_contains($skeleton($a->name_en), $wanted))
                ->modelKeys();

            $query->where(function ($sub) use ($term, $soundsLike) {
                $sub->whereIn('id', $soundsLike)
                    ->orWhere('name', 'like', '%' . $term . '%')
                    ->orWhere('name_bn', 'like', '%' . $term . '%')
                    ->orWhere('name_en', 'like', '%' . $term . '%')
                    ->orWhere('slug', 'like', '%' . $term . '%')
                    ->orWhere('bio', 'like', '%' . $term . '%')
                    ->orWhereHas('books', function ($bq) use ($term) {
                        $bq->where('books.title', 'like', '%' . $term . '%');
                    });
            });
        }

        // Alphabetical & Bengali Character Filter
        if ($request->filled('letter')) {
            $letter = trim($request->letter);
            $letterMap = [
                'ই' => ['ই', 'ঈ'],
                'উ' => ['উ', 'ঊ'],
                'ঋ' => ['ঋ'],
                'এ' => ['এ', 'ঐ'],
                'ও' => ['ও', 'ঔ'],
                'জ' => ['জ', 'ঝ'],
                'ট' => ['ট', 'ঠ'],
                'ড' => ['ড', 'ঢ'],
                'শ' => ['শ', 'ষ'],
            ];
            $letters = $letterMap[$letter] ?? [$letter];

            $query->where(function ($lq) use ($letters) {
                foreach ($letters as $l) {
                    $lq->orWhere('name', 'like', "{$l}%")
                       ->orWhere('name_bn', 'like', "{$l}%")
                       ->orWhere('name_en', 'like', "{$l}%");
                }
            });
        }

        // Category Filter (Authors who published books in a specific Category)
        if ($request->filled('category_id')) {
            $catId = (int) $request->category_id;
            $query->whereHas('books', function ($bq) use ($catId) {
                $bq->where('books.category_id', $catId);
            });
        }

        // Filters narrow the list; only "sort" decides the order
        match ($request->input('filter')) {
            'verified'   => $query->where('is_verified', true),
            'with_books' => $query->has('books'),
            default      => null,
        };

        // Sorting (an old "recently active" link still sorts that way)
        $sort = $request->input('sort', $request->input('filter') === 'recent_active' ? 'updated' : 'popular');
        $bangla = 'CASE WHEN ' . \App\Support\BookSearch::isBangla('authors.name') . ' THEN 0 ELSE 1 END';
        match ($sort) {
            'name_asc'  => $query->orderByRaw($bangla)->orderBy('name'),
            'name_desc' => $query->orderByRaw($bangla)->orderByDesc('name'),
            'latest'    => $query->latest('created_at'),
            'updated'   => $query->latest('updated_at'),
            default     => $query->orderByDesc('books_count')->latest('id'),
        };

        // Per page
        $perPage = in_array((int) $request->input('per_page'), [12, 18, 24, 36, 48], true) ? (int) $request->input('per_page') : 18;
        $authors = $query->paginate($perPage)->withQueryString();

        // If AJAX request for live search autocomplete
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'total'   => $authors->total(),
                'data'    => collect($authors->items())->map(fn (Author $a) => [
                    'id' => $a->id, 'name' => $a->name, 'slug' => $a->slug, 'avatar_url' => $a->avatar_url,
                    'initials' => $a->initials, 'is_verified' => (bool) $a->is_verified, 'books_count' => (int) $a->books_count,
                ])->all(),
            ]);
        }

        // a page past the end is not a page
        if ($authors->total() > 0 && $authors->currentPage() > $authors->lastPage()) {
            return redirect($authors->url($authors->lastPage()));
        }

        // Sidebar Data: Top Authors by book count, in the same order as the list itself
        $topAuthors = Author::withCount(['books' => $live])->with('user')
            ->where('is_active', true)
            ->orderByDesc('books_count')->latest('id')
            ->limit(6)
            ->get();

        // Popular Categories with book/author connections
        $popularCategories = collect();
        if (Schema::hasTable('categories') && Schema::hasTable('books')) {
            $popularCategories = DB::table('categories')
                ->join('books', 'categories.id', '=', 'books.category_id')
                ->where('categories.is_active', true)
                ->where('books.is_active', true)
                ->whereNull('books.deleted_at')
                ->join('book_author', 'book_author.book_id', '=', 'books.id')
                ->join('authors', 'authors.id', '=', 'book_author.author_id')
                ->where('authors.is_active', true)
                ->whereNull('authors.deleted_at')
                // authors in the category, not books: this is a list of authors
                ->select('categories.id', 'categories.name', 'categories.slug', DB::raw('COUNT(DISTINCT authors.id) as total_authors'))
                ->groupBy('categories.id', 'categories.name', 'categories.slug')
                ->orderByDesc('total_authors')
                ->limit(8)
                ->get();
        }

        // Directory Global Stats
        $stats = [
            'total_authors'  => Author::where('is_active', true)->count(),
            'verified_count' => Author::where('is_active', true)->where('is_verified', true)->count(),
            'total_books'    => Schema::hasTable('book_author') ? \Modules\Book\Models\Book::where('books.is_active', true)
                ->whereIn('books.id', DB::table('book_author')->join('authors', 'authors.id', '=', 'book_author.author_id')
                    ->where('authors.is_active', true)->whereNull('authors.deleted_at')->select('book_author.book_id'))->count() : 0,
        ];

        return view('authors.index', compact('authors', 'topAuthors', 'popularCategories', 'stats', 'sort'));
    }

    /**
     * Display the specified author, their full biography, published books, ebooks & blog articles.
     */
    public function show($author)
    {
        // 1. Resolve author model or resolve smartly from string/ID
        if ($author instanceof Author) {
            $authorRecord = $author;
        } else {
            $raw = trim((string) $author);
            $decoded = trim(urldecode($raw));

            // Layer A: Direct match on Slug, ID, or exact Name
            $authorRecord = Author::where('is_active', true)
                ->where(function ($q) use ($raw, $decoded) {
                    if (is_numeric($raw)) {
                        $q->where('id', (int) $raw);
                    }
                    $q->orWhere('slug', $raw)
                      ->orWhere('slug', $decoded)
                      ->orWhere('name', $raw)
                      ->orWhere('name', $decoded);
                })
                ->first();

            // Layer B: Transliterated English slug match
            if (!$authorRecord) {
                $transliterated = Author::generateUniqueSlug($decoded);
                $authorRecord = Author::where('is_active', true)
                    ->where('slug', $transliterated)
                    ->first();
            }

            // Layer C: Consonant Skeleton Match (Stripping Bengali vowel diacritics)
            if (!$authorRecord) {
                $vowels = ['া', 'ি', 'ী', 'ু', 'ূ', 'ৃ', 'ে', 'ৈ', 'ো', 'ৌ', '্', 'ঁ', 'ং', 'ঃ', '্', '়'];
                $cleanDecoded = str_replace($vowels, '', preg_replace('/[-_\s]+/u', '', $decoded));
                
                if (!empty($cleanDecoded)) {
                    $allAuthors = Author::where('is_active', true)->get();
                    foreach ($allAuthors as $candidate) {
                        $authorSkeleton = str_replace($vowels, '', preg_replace('/[-_\s]+/u', '', $candidate->name));
                        if ($authorSkeleton === $cleanDecoded || str_contains($authorSkeleton, $cleanDecoded) || str_contains($cleanDecoded, $authorSkeleton)) {
                            $authorRecord = $candidate;
                            break;
                        }
                    }
                }
            }

            // Final fallback or 404
            if (!$authorRecord) {
                abort(404, 'লেখক প্রোফাইল খুঁজে পাওয়া যায়নি।');
            }

            // Canonical 301 Redirect: If visited via legacy Bengali URL, decoded string, or numeric ID, redirect to clean English slug
            if ($raw !== $authorRecord->slug && $decoded !== $authorRecord->slug) {
                return redirect()->route('authors.show', $authorRecord->slug, 301);
            }
        }

        // Paginate author books
        $books = $authorRecord->books()
            ->where('books.is_active', true)
            ->orderByDesc('books.id')
            ->paginate(12);

        // Load author ebooks if Ebook relation exists
        $ebooks = collect();
        try {
            $ebooks = $authorRecord->ebooks()->where('is_active', true)->take(6)->get();
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        // Load author blog posts / Ideapatra articles (connected through author_id, user_id, submitted_by, or owner_name)
        $blogPosts = collect();
        try {
            $blogPosts = $authorRecord->getBlogPostsQuery()->take(12)->get();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Could not load author blog posts: " . $e->getMessage());
        }

        // Load author Webzine / Webmag articles
        $webzineArticles = collect();
        if (class_exists(\Modules\Webzine\Models\WebzineArticle::class)) {
            try {
                $webzineArticles = \Modules\Webzine\Models\WebzineArticle::with('webzine')
                    ->where('author_id', $authorRecord->id)
                    ->latest()
                    ->take(8)
                    ->get();
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Could not load author webzine articles: " . $e->getMessage());
            }
        }

        // Related Authors (Other authors in similar genres or top authors)
        $relatedAuthors = Author::withCount('books')
            ->where('is_active', true)
            ->where('id', '!=', $authorRecord->id)
            ->orderByDesc('books_count')
            ->limit(5)
            ->get();

        return view('authors.show', [
            'author'          => $authorRecord,
            'books'           => $books,
            'ebooks'          => $ebooks,
            'blogPosts'       => $blogPosts,
            'webzineArticles' => $webzineArticles,
            'relatedAuthors'  => $relatedAuthors,
            'editorsPicks'    => [],
        ]);
    }
}
