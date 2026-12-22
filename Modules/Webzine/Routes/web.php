<?php

use Illuminate\Support\Facades\Route;
use Modules\Webzine\Http\Controllers\Frontend\WebzineController;

Route::prefix('webzines')->name('webzine.')->group(function () {
    Route::get('/', [WebzineController::class, 'index'])->name('index');
    // "archive" is a fixed page (routes/web.php); this module loads first, so keep it out of the slug.
    Route::get('/{slug}', [WebzineController::class, 'show'])->where('slug', '^(?!archive$)[^/]+$')->name('show');
    Route::get('/{slug}/read', [WebzineController::class, 'read'])->name('read');
});

// Singular form was used by hero-slide buttons ("/webzine"): keep those links alive.
Route::get('/webzine', fn() => redirect('/webzines', 301));
Route::get('/webzine/{slug}', fn($slug) => redirect('/webzines/' . $slug, 301));

Route::prefix('magazines')->group(function () {
    Route::get('/', fn() => redirect('/webzines', 301))->name('magazine.index');
    Route::get('/{slug}', fn($slug) => redirect('/webzines/' . $slug, 301))->name('magazine.show');
    Route::get('/{slug}/read', fn($slug) => redirect('/webzines/' . $slug . '/read', 301))->name('magazine.read');
});
