<?php

use Illuminate\Support\Facades\Route;
use Modules\Forum\Http\Controllers\ForumController;
use Modules\Forum\Http\Controllers\PublicForumController;
use Modules\Forum\Models\Topic;

Route::model('forumTopic', Topic::class);

Route::middleware(['web', 'throttle:60,1'])->prefix('/domande')->name('questions.')->group(function () {
    Route::get('/', [PublicForumController::class, 'index'])->name('index');
    Route::post('/', [PublicForumController::class, 'store'])->middleware('throttle:5,1,forum')->name('store');
    Route::get('/{topic}', [PublicForumController::class, 'show'])->whereNumber('topic')->name('show');
    Route::post('/{topic}', [PublicForumController::class, 'reply'])->middleware('throttle:5,1,forum')->whereNumber('topic')->name('reply');
});

Route::middleware(['web', 'auth', 'verified', 'permission:forum.moderate'])->prefix('/forum')->name('forum.')->group(function () {
    Route::get('/', [ForumController::class, 'index'])->name('index');
    Route::post('/{forumTopic}', [ForumController::class, 'topic'])->whereNumber('forumTopic')->name('topic');
    Route::post('/{forumTopic}/answer', [ForumController::class, 'answer'])->whereNumber('forumTopic')->name('answer');
    Route::post('/{forumTopic}/replies/{reply}', [ForumController::class, 'reply'])->whereNumber(['forumTopic', 'reply'])->name('reply');
});
