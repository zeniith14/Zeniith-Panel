<?php

use Illuminate\Support\Facades\Route;
use Modules\Surveys\Http\Controllers\AnswerController;
use Modules\Surveys\Http\Controllers\SurveyController;
use Modules\Surveys\Models\Survey;

Route::model('survey', Survey::class);

Route::middleware(['web', 'throttle:60,1'])->prefix('/sondaggio')->name('survey-page.')->group(function () {
    Route::get('/{token}', [AnswerController::class, 'show'])->name('show');
    Route::post('/{token}', [AnswerController::class, 'store'])->middleware('throttle:5,1,survey')->name('store');
});

Route::middleware(['web', 'auth', 'verified', 'permission:surveys.view'])->prefix('/surveys')->name('surveys.')->group(function () {
    Route::get('/', [SurveyController::class, 'index'])->name('index');
    Route::get('/{survey}', [SurveyController::class, 'show'])->whereNumber('survey')->name('show');

    Route::middleware('permission:surveys.manage')->group(function () {
        Route::post('/', [SurveyController::class, 'store'])->name('store');
        Route::put('/{survey}', [SurveyController::class, 'update'])->whereNumber('survey')->name('update');
        Route::post('/{survey}/questions', [SurveyController::class, 'question'])->whereNumber('survey')->name('questions.store');
        Route::delete('/{survey}/questions/{question}', [SurveyController::class, 'removeQuestion'])->whereNumber(['survey', 'question'])->name('questions.destroy');
    });
});
