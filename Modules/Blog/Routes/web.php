<?php

use Illuminate\Support\Facades\Route;
use Modules\Blog\Http\Controllers\Frontend\BlogController;
use App\Http\Controllers\AuthorBlogController;

Route::prefix('blog')->name('blog.')->group(function () {
    Route::get('/', [BlogController::class, 'index'])->name('index');
    Route::get('/write', [AuthorBlogController::class, 'writeGateway'])->name('write');
    Route::post('/{id}/review', [BlogController::class, 'storeReview'])->middleware('throttle:20,1')->name('review.store');
    Route::get('/category/{slug}', [BlogController::class, 'category'])->name('category');
    Route::get('/tag/{slug}', [BlogController::class, 'tag'])->name('tag');
    Route::get('/{slug}/og-image', [BlogController::class, 'ogImage'])->name('og-image');
    Route::get('/{slug}', [BlogController::class, 'show'])->name('show');
});
