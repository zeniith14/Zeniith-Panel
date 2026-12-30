<?php

use Illuminate\Support\Facades\Route;
use Modules\Recruitment\Http\Controllers\CareersController;
use Modules\Recruitment\Http\Controllers\RecruitmentController;
use Modules\Recruitment\Models\JobApplication;
use Modules\Recruitment\Models\JobPosition;

Route::model('jobPosition', JobPosition::class);
Route::model('jobApplication', JobApplication::class);

Route::middleware(['web', 'throttle:60,1'])->prefix('/lavora-con-noi')->name('careers.')->group(function () {
    Route::get('/', [CareersController::class, 'index'])->name('index');
    Route::get('/{slug}', [CareersController::class, 'show'])->name('show');
    Route::post('/{slug}', [CareersController::class, 'apply'])->middleware('throttle:5,1,careers')->name('apply');
});

Route::middleware(['web', 'auth', 'verified', 'permission:recruitment.refer'])->prefix('/referrals')->name('referrals.')->group(function () {
    Route::get('/', [RecruitmentController::class, 'referrals'])->name('index');
    Route::post('/', [RecruitmentController::class, 'refer'])->name('store');
});

Route::middleware(['web', 'auth', 'verified', 'permission:recruitment.view'])->prefix('/recruitment')->name('recruitment.')->group(function () {
    Route::get('/', [RecruitmentController::class, 'index'])->name('index');
    Route::get('/applications/{jobApplication}/cv', [RecruitmentController::class, 'cv'])->whereNumber('jobApplication')->name('cv');

    Route::middleware('permission:recruitment.manage')->group(function () {
        Route::post('/positions', [RecruitmentController::class, 'savePosition'])->name('positions.store');
        Route::put('/positions/{jobPosition}', [RecruitmentController::class, 'savePosition'])->whereNumber('jobPosition')->name('positions.update');
        Route::put('/applications/{jobApplication}', [RecruitmentController::class, 'update'])->whereNumber('jobApplication')->name('applications.update');
        Route::delete('/applications/{jobApplication}', [RecruitmentController::class, 'destroy'])->whereNumber('jobApplication')->name('applications.destroy');
    });
});
