<?php

use Illuminate\Support\Facades\Route;
use Modules\Blog\Http\Controllers\Admin\BlogController;

Route::resource('posts', BlogController::class);
Route::post('posts/{post}/publish', [BlogController::class, 'publish'])->middleware('throttle:60,1')->name('posts.publish');
Route::post('posts/{post}/unpublish', [BlogController::class, 'unpublish'])->middleware('throttle:60,1')->name('posts.unpublish');
Route::post('posts/{post}/feature', [BlogController::class, 'feature'])->middleware('throttle:60,1')->name('posts.feature');
Route::post('posts/{post}/unfeature', [BlogController::class, 'unfeature'])->middleware('throttle:60,1')->name('posts.unfeature');
