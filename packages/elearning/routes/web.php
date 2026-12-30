<?php

use Illuminate\Support\Facades\Route;
use Modules\Elearning\Http\Controllers\CourseController;
use Modules\Elearning\Http\Controllers\PublicCourseController;
use Modules\Elearning\Models\Course;

Route::model('course', Course::class);

Route::get('/corsi/{slug}', [PublicCourseController::class, 'show'])->middleware(['web', 'throttle:60,1'])->name('course-page.show');

Route::middleware(['web', 'auth', 'verified', 'permission:courses.follow|courses.manage'])->prefix('/courses')->name('courses.')->group(function () {
    Route::get('/', [CourseController::class, 'index'])->name('index');
    Route::get('/{course}', [CourseController::class, 'show'])->whereNumber('course')->name('show');
    Route::post('/{course}/lessons/{lesson}/complete', [CourseController::class, 'complete'])->whereNumber(['course', 'lesson'])->name('complete');

    Route::middleware('permission:courses.manage')->group(function () {
        Route::post('/', [CourseController::class, 'save'])->name('store');
        Route::put('/{course}', [CourseController::class, 'save'])->whereNumber('course')->name('update');
        Route::post('/{course}/lessons', [CourseController::class, 'lesson'])->whereNumber('course')->name('lessons.store');
        Route::put('/{course}/lessons/{lesson}', [CourseController::class, 'lesson'])->whereNumber(['course', 'lesson'])->name('lessons.update');
    });
});
