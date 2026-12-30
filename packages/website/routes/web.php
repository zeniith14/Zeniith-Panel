<?php

use Illuminate\Support\Facades\Route;
use Modules\Website\Http\Controllers\SiteController;
use Modules\Website\Http\Controllers\WebsiteController;
use Modules\Website\Models\Message;
use Modules\Website\Models\Page;

Route::model('sitePage', Page::class);
Route::model('siteMessage', Message::class);

Route::middleware(['web', 'throttle:60,1'])->prefix('/sito')->name('site.')->group(function () {
    Route::get('/', [SiteController::class, 'home'])->name('home');
    Route::get('/blog', [SiteController::class, 'blog'])->name('blog');
    Route::get('/contatti', [SiteController::class, 'contact'])->name('contact');
    Route::post('/contatti', [SiteController::class, 'send'])->middleware('throttle:5,1,site-contact')->name('send');
    Route::get('/{slug}', [SiteController::class, 'page'])->name('page');
});

Route::middleware(['web', 'auth', 'verified', 'permission:website.manage'])->prefix('/website')->name('website.')->group(function () {
    Route::get('/', [WebsiteController::class, 'index'])->name('index');
    Route::post('/pages', [WebsiteController::class, 'save'])->name('store');
    Route::put('/pages/{sitePage}', [WebsiteController::class, 'save'])->whereNumber('sitePage')->name('update');
    Route::delete('/pages/{sitePage}', [WebsiteController::class, 'destroy'])->whereNumber('sitePage')->name('destroy');
    Route::post('/messages/{siteMessage}/read', [WebsiteController::class, 'read'])->whereNumber('siteMessage')->name('read');
});
