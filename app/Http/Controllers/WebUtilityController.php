<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Handles lightweight utility, redirect, and storage fallback routes
 * so that `php artisan route:cache` can serialize the entire route table.
 */
class WebUtilityController extends Controller
{
    public function switchLocale(string $locale): RedirectResponse
    {
        if (in_array($locale, ['bn', 'en'], true)) {
            session()->put('locale', $locale);
        }

        return redirect()->back();
    }

    public function adsTxt(): Response
    {
        $content = "google.com, pub-4534355865737776, DIRECT, f08c47fec0942fa0\n";

        return response($content, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function redirectElectronics(string $slug): RedirectResponse
    {
        return redirect()->route('products.show', ['type' => 'electronics', 'slug' => $slug]);
    }

    public function redirectStationery(string $slug): RedirectResponse
    {
        return redirect()->route('products.show', ['type' => 'stationery', 'slug' => $slug]);
    }

    public function redirectGrocery(string $slug): RedirectResponse
    {
        return redirect()->route('products.show', ['type' => 'grocery', 'slug' => $slug]);
    }

    public function wishlistRedirect(): RedirectResponse
    {
        return redirect()->route('my-account', ['tab' => 'wishlist']);
    }

    public function cartCheckout(Request $request): mixed
    {
        if ($request->isMethod('get')) {
            return redirect()->route('cart');
        }

        return app(CartController::class)->checkout($request);
    }

    public function cartAddFallback(): RedirectResponse
    {
        return back();
    }

    public function webzineArchiveRedirect(): RedirectResponse
    {
        return redirect(route('webzine.index'));
    }

    public function serveStorage(Request $request, string $path): BinaryFileResponse
    {
        $cleanPath = ltrim(str_replace('\\', '/', $path), '/');
        if ($cleanPath === '' || str_contains($cleanPath, "\0") || preg_match('#(^|/)\.#', $cleanPath)
            || preg_match('#^(documents|kyc_documents)/#i', $cleanPath)
            || preg_match('#^ebooks/(?!covers/).*\.(epub|pdf)$#i', $cleanPath)
            || preg_match('/\.(php\d?|phtml|phar|env|ini|log|sql|sqlite|zip|gz|bak)$/i', $cleanPath)) {
            abort(404);
        }

        $roots = array_filter([realpath(storage_path('app/public')), realpath(public_path('storage'))]);
        $inside = function (string $file) use ($roots): bool {
            $real = realpath($file);
            foreach ($roots as $root) {
                if ($real && str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                    return true;
                }
            }

            return false;
        };

        foreach ([storage_path('app/public/' . $cleanPath), public_path('storage/' . $cleanPath)] as $candidate) {
            if (file_exists($candidate) && ! $inside($candidate)) {
                abort(404);
            }
        }

        $filePath = storage_path('app/public/' . $cleanPath);
        if (file_exists($filePath) && is_file($filePath)) {
            return $this->fileResponse($filePath);
        }

        $pubStoragePath = public_path('storage/' . $cleanPath);
        if (file_exists($pubStoragePath) && is_file($pubStoragePath)) {
            return $this->fileResponse($pubStoragePath);
        }

        $withoutExt = preg_replace('/\.[^.]+$/', '', $cleanPath);
        foreach (['.webp', '.png', '.jpg', '.jpeg', '.svg', '.avif', '.gif'] as $ext) {
            $altStorage = storage_path('app/public/' . $withoutExt . $ext);
            if (file_exists($altStorage) && is_file($altStorage)) {
                return $this->fileResponse($altStorage);
            }
            $altPubStorage = public_path('storage/' . $withoutExt . $ext);
            if (file_exists($altPubStorage) && is_file($altPubStorage)) {
                return $this->fileResponse($altPubStorage);
            }
        }

        if (str_contains($cleanPath, 'brand') || str_contains($cleanPath, 'logo')) {
            foreach (['images/logo.png', 'images/logo.webp', 'images/logo.svg'] as $brandCandidate) {
                $fullBrand = public_path($brandCandidate);
                if (file_exists($fullBrand) && is_file($fullBrand)) {
                    return $this->fileResponse($fullBrand, 'image/png');
                }
            }
        }

        if (str_contains($cleanPath, 'books') || str_contains($cleanPath, 'covers') || str_contains($cleanPath, 'ebooks')) {
            foreach (['images/book-placeholder.png', 'assets/images/book-placeholder.png', 'images/ebook-placeholder.png'] as $candidate) {
                $bookPlaceholder = public_path($candidate);
                if (is_file($bookPlaceholder)) {
                    try {
                        \Modules\SEO\Models\SeoBrokenLink::logHit($request->fullUrl(), $request->header('referer'), $request->userAgent(), $request->ip());
                    } catch (\Throwable $e) {
                        Log::warning(__METHOD__ . ' broken-link log failed', ['error' => $e->getMessage()]);
                    }

                    return response()->file($bookPlaceholder, [
                        'Content-Type' => 'image/png',
                        'X-Content-Type-Options' => 'nosniff',
                        'Cache-Control' => 'public, max-age=3600',
                    ]);
                }
            }
        }

        abort(404);
    }

    private function fileResponse(string $path, string $fallbackMime = 'application/octet-stream'): BinaryFileResponse
    {
        $mime = mime_content_type($path) ?: $fallbackMime;

        return response()->file($path, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function shopIndexRedirect(Request $request): RedirectResponse
    {
        $query = $request->getQueryString();

        return redirect('/books' . ($query ? '?' . $query : ''), 301);
    }

    public function booksCategoryRedirect(string $slug): RedirectResponse
    {
        return redirect('/books?category=' . urlencode($slug), 301);
    }

    public function shopShowRedirect(string $slug): RedirectResponse
    {
        return redirect('/books/' . $slug, 301);
    }

    public function shopPreviewRedirect(string $slug): RedirectResponse
    {
        return redirect('/books/' . $slug . '/preview', 301);
    }

    public function csrfToken(): JsonResponse
    {
        return response()->json(['csrf_token' => csrf_token()]);
    }

    public function registerRedirect(): RedirectResponse
    {
        return redirect('/login?mode=register');
    }

    public function registerAuthorRedirect(): RedirectResponse
    {
        return redirect('/login?mode=register&role=author');
    }

    public function registerPublisherRedirect(): RedirectResponse
    {
        return redirect('/login?mode=register&role=publisher');
    }

    public function registerTypeRedirect(string $type): RedirectResponse
    {
        return redirect('/login?mode=register&role=' . $type);
    }

    public function userPortalRedirect(): RedirectResponse
    {
        if (!auth()->check()) {
            return redirect()->guest(route('login'));
        }
        $user = auth()->user();
        if ($user->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }
        if ($user->isSeller() || $user->isSubAdmin()) {
            if (!$user->isApproved()) {
                return redirect()->route('pending.approval')->with('warning', 'আপনার সেলার অ্যাকাউন্টটি অ্যাডমিন অনুমোদনের অপেক্ষায় রয়েছে।');
            }

            return redirect()->route('subadmin.dashboard');
        }
        if ($user->isPublisher()) {
            if (!$user->isApproved()) {
                return redirect()->route('pending.approval')->with('warning', 'আপনার প্রকাশনী অ্যাকাউন্টটি অ্যাডমিন অনুমোদনের অপেক্ষায় রয়েছে।');
            }

            return redirect()->route('publisher.dashboard');
        }
        if ($user->isAuthor()) {
            if (!$user->isApproved()) {
                return redirect()->route('pending.approval')->with('warning', 'আপনার লেখক অ্যাকাউন্টটি অ্যাডমিন অনুমোদনের অপেক্ষায় রয়েছে।');
            }

            return redirect()->route('author.dashboard');
        }

        return redirect()->route('my-account');
    }

    public function companyPanelOverview(): RedirectResponse
    {
        return redirect()->route('publisher.dashboard', ['tab' => 'overview']);
    }

    public function companyPanelTodayPurchases(): RedirectResponse
    {
        return redirect()->route('publisher.dashboard', ['tab' => 'today-purchases', 'date_filter' => 'today']);
    }

    public function companyPanelBooks(): RedirectResponse
    {
        return redirect()->route('publisher.dashboard', ['tab' => 'books']);
    }

    public function companyPanelAddBook(): RedirectResponse
    {
        return redirect()->route('publisher.dashboard', ['tab' => 'add-book']);
    }
}
