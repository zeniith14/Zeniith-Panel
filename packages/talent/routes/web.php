<?php

use Illuminate\Support\Facades\Route;
use Modules\Talent\Http\Controllers\TalentController;
use Modules\Talent\Models\Review;

Route::model('talentReview', Review::class);

Route::middleware(['web', 'auth', 'verified', 'permission:talent.self'])->prefix('/talent')->name('talent.')->group(function () {
    Route::get('/', [TalentController::class, 'index'])->name('index');
    Route::put('/reviews/{talentReview}', [TalentController::class, 'write'])->whereNumber('talentReview')->name('reviews.write');

    Route::middleware('permission:talent.manage')->group(function () {
        Route::post('/skills', [TalentController::class, 'skill'])->name('skills.store');
        Route::post('/levels', [TalentController::class, 'level'])->name('levels.store');
        Route::post('/reviews', [TalentController::class, 'store'])->name('reviews.store');
    });
});
