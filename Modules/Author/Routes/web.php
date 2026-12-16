<?php

use Illuminate\Support\Facades\Route;
use Modules\Author\Http\Controllers\Frontend\AuthorController;

Route::prefix('authors')->name('author.')->group(function () {
    Route::get('/', [AuthorController::class, 'index'])->name('index');
    Route::get('/register', [AuthorController::class, 'register'])->name('register');
    Route::post('/register', [AuthorController::class, 'storeRegistration'])->middleware('throttle:15,1')->name('store-registration');
    // The editor's link was printed site-wide with a misspelt slug; send it to the real profile.
    Route::get('/sakil-masud', fn() => redirect('/authors/shakil-masud', 301));
    Route::get('/{slug}', [AuthorController::class, 'show'])->name('show');
});
