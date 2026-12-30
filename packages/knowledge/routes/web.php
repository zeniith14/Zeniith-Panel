<?php

use Illuminate\Support\Facades\Route;
use Modules\Knowledge\Http\Controllers\KnowledgeController;
use Modules\Knowledge\Http\Controllers\PublicKbController;

// Portale Knowledge Base pubblico (solo spazi visibility=public e articoli status=published).
Route::middleware(['web', 'throttle:60,1'])->prefix('/kb')->name('knowledge.public.')->group(function () {
    Route::get('/', [PublicKbController::class, 'index'])->name('index');
    Route::get('/{spaceSlug}/{articleSlug}', [PublicKbController::class, 'show'])->name('show');
    Route::post('/{spaceSlug}/{articleSlug}/feedback', [PublicKbController::class, 'feedback'])->name('feedback');
});

Route::middleware(['web', 'auth', 'verified'])->prefix('/knowledge')->name('knowledge.')->group(function () {
    Route::get('/', [KnowledgeController::class, 'index'])->middleware('permission:knowledge.view')->name('index');

    Route::post('/spaces', [KnowledgeController::class, 'storeSpace'])->middleware('permission:knowledge.manage')->name('spaces.store');
    Route::delete('/spaces/{space}', [KnowledgeController::class, 'destroySpace'])->middleware('permission:knowledge.manage')->name('spaces.destroy');

    Route::get('/articles/create', [KnowledgeController::class, 'create'])->middleware('permission:knowledge.edit')->name('articles.create');
    Route::post('/articles', [KnowledgeController::class, 'store'])->middleware('permission:knowledge.edit')->name('articles.store');
    Route::get('/articles/{article}', [KnowledgeController::class, 'show'])->middleware('permission:knowledge.view')->name('articles.show');
    Route::get('/articles/{article}/edit', [KnowledgeController::class, 'edit'])->middleware('permission:knowledge.edit')->name('articles.edit');
    Route::put('/articles/{article}', [KnowledgeController::class, 'update'])->middleware('permission:knowledge.edit')->name('articles.update');
    Route::post('/articles/{article}/publish', [KnowledgeController::class, 'publish'])->middleware('permission:knowledge.publish')->name('articles.publish');
    Route::post('/articles/{article}/revisions/{revision}/restore', [KnowledgeController::class, 'restoreRevision'])->middleware('permission:knowledge.edit')->name('articles.revisions.restore');
    Route::post('/articles/{article}/feedback', [KnowledgeController::class, 'feedback'])->middleware('permission:knowledge.view')->name('articles.feedback');
    Route::delete('/articles/{article}', [KnowledgeController::class, 'destroy'])->middleware('permission:knowledge.manage')->name('articles.destroy');
});
