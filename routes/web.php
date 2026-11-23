<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\FileManagerController;
use App\Http\Controllers\PdfViewerController;
use App\Http\Controllers\AiProcessorController;
use App\Http\Controllers\AiTrialController;
use Illuminate\Support\Facades\Route;

Route::get('/', [App\Http\Controllers\HomeController::class, 'index'])->name('home');
Route::get('/books', [App\Http\Controllers\HomeController::class, 'books'])->name('books.index');

// Book Routes
Route::prefix('books')->group(function () {
    // JSON endpoints (used by the home page language switcher)
    Route::get('/{bookIdentify}/text/{textId}/{type}', [App\Http\Controllers\BookController::class, 'getProcessedText'])->name('books.text');
    Route::get('/{bookIdentify}/texts/{type}/{language}', [App\Http\Controllers\BookController::class, 'getTextsByType'])->name('books.texts-by-type');
    Route::get('/{bookIdentify}/stats/{language}', [App\Http\Controllers\BookController::class, 'getProcessingStatsByLanguage'])->name('books.stats-by-language');
    Route::get('/{bookIdentify}/info/{language}', [App\Http\Controllers\BookController::class, 'getBookInfoByLanguage'])->name('books.info-by-language');

    // Book site: every book is a small standalone site
    Route::controller(App\Http\Controllers\BookSiteController::class)
        ->where(['lang' => '[a-z]+', 'number' => '[0-9]+', 'article' => '[0-9]+'])
        ->group(function () {
            Route::get('/{bookIdentify}', 'show')->name('books.show');
            Route::get('/{bookIdentify}/{lang}', 'home')->name('books.site.home');
            Route::get('/{bookIdentify}/{lang}/summary', 'summary')->name('books.site.summary');
            Route::get('/{bookIdentify}/{lang}/chapters/{number}', 'chapter')->name('books.site.chapter');
            Route::get('/{bookIdentify}/{lang}/articles/{article}', 'article')->name('books.site.article');
        });
});

// File Manager Routes - Protected by authentication
Route::prefix('file-manager')->middleware('auth')->group(function () {
    Route::get('/{bookId}', [FileManagerController::class, 'show'])->name('file-manager.show');
    Route::post('/edit-file', [FileManagerController::class, 'editFile'])->name('file-manager.edit-file');
    Route::post('/split-file', [FileManagerController::class, 'splitFile'])->name('file-manager.split-file');
    Route::post('/merge-files', [FileManagerController::class, 'mergeFiles'])->name('file-manager.merge-files');
    Route::post('/reorder-chapters', [FileManagerController::class, 'reorderChapters'])->name('file-manager.reorder-chapters');
    Route::post('/delete-multiple', [FileManagerController::class, 'deleteMultipleFiles'])->name('file-manager.delete-multiple');
    Route::get('/{bookId}/files', [FileManagerController::class, 'getBookFiles'])->name('file-manager.get-files');
});

// PDF splitter + Claude text extraction - Protected by authentication
Route::prefix('book-split')->middleware('auth')->controller(App\Http\Controllers\BookSplitController::class)->group(function () {
    Route::get('/{bookIdentify}', 'show')->name('book-split.show');
    Route::get('/{bookIdentify}/preview/{page}', 'preview')->whereNumber('page')->name('book-split.preview');
    Route::post('/{bookIdentify}', 'store')->name('book-split.store');
    Route::get('/{bookIdentify}/status', 'status')->name('book-split.status');
    Route::post('/{bookIdentify}/parts/{part}/extract', 'extract')->name('book-split.extract');
    Route::post('/{bookIdentify}/extract-all', 'extractAll')->name('book-split.extract-all');
    Route::post('/{bookIdentify}/parts/{part}/activate', 'activate')->name('book-split.activate');
    Route::get('/{bookIdentify}/parts/{part}/compare', 'compare')->name('book-split.compare');
    Route::patch('/{bookIdentify}/parts/{part}', 'rename')->name('book-split.rename');
});

// PDF Viewer Routes
Route::prefix('pdf-viewer')->group(function () {
    Route::get('/{id}', [PdfViewerController::class, 'show'])->name('pdf-viewer.show');
    Route::get('/{id}/download', [PdfViewerController::class, 'download'])->name('pdf-viewer.download');
});

// AI Processor Routes - Protected by authentication
Route::prefix('ai-processor')->middleware('auth')->group(function () {
    Route::get('/{bookId}', [AiProcessorController::class, 'show'])->name('ai-processor.show');
    Route::post('/process-files', [AiProcessorController::class, 'processFiles'])->name('ai-processor.process');
    Route::get('/{bookId}/history', [AiProcessorController::class, 'getProcessingHistory'])->name('ai-processor.history');
    Route::get('/{bookId}/processed-texts', [AiProcessorController::class, 'getProcessedTexts'])->name('ai-processor.processed-texts');
});

// AI Trial Routes - Protected by authentication and email verification
Route::prefix('ai-trial')->middleware(['auth', 'verified'])->group(function () {
    Route::get('/', [AiTrialController::class, 'index'])->name('ai-trial.index');
    Route::post('/process', [AiTrialController::class, 'process'])->name('ai-trial.process');
});

// Breeze Routes
Route::get('/dashboard', App\Http\Controllers\DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
