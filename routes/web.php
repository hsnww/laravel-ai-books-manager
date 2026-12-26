<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\FileManagerController;
use App\Http\Controllers\PdfViewerController;
use App\Http\Controllers\AiProcessorController;
use Illuminate\Support\Facades\Route;

Route::get('/', [App\Http\Controllers\HomeController::class, 'index'])->name('home');
Route::get('/books', [App\Http\Controllers\HomeController::class, 'books'])->name('books.index');
// فهرس المؤلفين بلغة الواجهة؛ وصفحة المؤلف بكل لغة نُشر بها أحد كتبه؛ الرابط بلا لغة يُحوَّل إلى لغة الواجهة
Route::get('/authors', [App\Http\Controllers\AuthorController::class, 'index'])->name('authors.index');
Route::get('/authors/{author}', [App\Http\Controllers\AuthorController::class, 'redirect'])->where('author', '[a-z0-9-]+')->name('authors.redirect');
Route::get('/authors/{author}/{lang}', [App\Http\Controllers\AuthorController::class, 'show'])->where(['author' => '[a-z0-9-]+', 'lang' => '[a-z]+'])->name('authors.show');
// البحث في محتوى الكتب (الحدود والحماية داخل المتحكم)
Route::get('/search', [App\Http\Controllers\SearchController::class, 'index'])->name('search');

// الصفحات القانونية
Route::view('/privacy', 'pages.privacy')->name('privacy');
Route::view('/terms', 'pages.terms')->name('terms');

// تواصل معنا، والقائمة البريدية (تأكيد مزدوج ثم Brevo)
Route::get('/contact', [App\Http\Controllers\ContactController::class, 'show'])->name('contact');
Route::post('/contact', [App\Http\Controllers\ContactController::class, 'store'])->middleware('throttle:5,10')->name('contact.store');
Route::post('/newsletter', [App\Http\Controllers\NewsletterController::class, 'store'])->middleware('throttle:6,10')->name('newsletter.store');
Route::get('/newsletter/confirm/{subscriber}', [App\Http\Controllers\NewsletterController::class, 'confirm'])->middleware('signed')->name('newsletter.confirm');

// التقييم بالنجوم (للجميع، تقييم لكل جهاز)، والتعليقات (للمسجلين المؤكَّدين)
Route::post('/ratings', [App\Http\Controllers\RatingController::class, 'store'])->middleware('throttle:30,1')->name('ratings.store');
Route::post('/comments', [App\Http\Controllers\CommentController::class, 'store'])->middleware(['auth', 'verified', 'throttle:5,10'])->name('comments.store');

// Book Routes
// تثبيت كتاب للمستخدم المسجل (وصول سريع)
Route::post('/book-pins/{bookIdentify}', [App\Http\Controllers\BookPinController::class, 'toggle'])
    ->middleware(['auth', 'throttle:60,1'])->name('book-pins.toggle');

Route::prefix('books')->group(function () {
    // JSON endpoints (used by the home page language switcher)
    // تعيد نصوصًا كاملة (محسّنة/مترجمة): لمن يدير الكتب فقط
    Route::middleware(['auth', 'can:manage-books', App\Http\Middleware\EnsureCanViewBookText::class])->group(function () {
        Route::get('/{bookIdentify}/text/{textId}/{type}', [App\Http\Controllers\BookController::class, 'getProcessedText'])->name('books.text');
        Route::get('/{bookIdentify}/texts/{type}/{language}', [App\Http\Controllers\BookController::class, 'getTextsByType'])->name('books.texts-by-type');
    });
    Route::get('/{bookIdentify}/stats/{language}', [App\Http\Controllers\BookController::class, 'getProcessingStatsByLanguage'])->name('books.stats-by-language');
    Route::get('/{bookIdentify}/info/{language}', [App\Http\Controllers\BookController::class, 'getBookInfoByLanguage'])->name('books.info-by-language');

    // المحادثة مع الكتاب (BookChatService::canUse يحدد من يستعملها، ومنهم الزائر غير المسجل إن فُتحت له
    // من إعدادات الموقع). throttle حماية إضافية فوق حدود الخدمة
    Route::middleware('throttle:30,1')->controller(App\Http\Controllers\BookChatController::class)
        ->where(['lang' => '[a-z]+', 'chat' => '[0-9]+'])->group(function () {
            Route::post('/{bookIdentify}/{lang}/chat', 'ask')->name('books.chat.ask');
            Route::get('/{bookIdentify}/{lang}/chat/{chat}', 'show')->name('books.chat.show');
        });

    // Book site: every book is a small standalone site
    Route::controller(App\Http\Controllers\BookSiteController::class)
        ->where(['lang' => '[a-z]+', 'number' => '[0-9]+', 'article' => '[0-9]+'])
        ->group(function () {
            Route::get('/{bookIdentify}', 'show')->name('books.show');
            Route::get('/{bookIdentify}/{lang}', 'home')->name('books.site.home');
            // {slug} اختياري: جزء مقروء من العنوان لمحركات البحث، والرابط بدونه يُحوَّل إليه (301)
            Route::get('/{bookIdentify}/{lang}/chapters/{number}/{slug?}', 'chapter')->name('books.site.chapter');
            Route::get('/{bookIdentify}/{lang}/summary', 'summaries')->name('books.site.summary');
            Route::get('/{bookIdentify}/{lang}/summary/{number}/{slug?}', 'summaryItem')->name('books.site.summary.item');
            Route::get('/{bookIdentify}/{lang}/key-points', 'keyPoints')->name('books.site.key-points');
            Route::get('/{bookIdentify}/{lang}/key-points/{number}/{slug?}', 'keyPointsItem')->name('books.site.key-points.item');
            Route::get('/{bookIdentify}/{lang}/articles', 'articles')->name('books.site.articles');
            Route::get('/{bookIdentify}/{lang}/reading-guide', 'readingGuide')->name('books.site.reading-guide');
            Route::get('/{bookIdentify}/{lang}/glossary', 'glossary')->name('books.site.glossary');
            Route::get('/{bookIdentify}/{lang}/articles/{article}/{slug?}', 'article')->name('books.site.article');
        });
});

// استيراد كتاب نصي (txt / docx): تقسيم النص إلى فصول بدل معالجة PDF
Route::prefix('book-import')->middleware(['auth', 'can:manage-books', App\Http\Middleware\EnsureCanViewBookText::class])->controller(App\Http\Controllers\BookImportController::class)->group(function () {
    Route::get('/{bookIdentify}', 'show')->name('book-import.show');
    Route::post('/{bookIdentify}', 'store')->name('book-import.store');
    Route::post('/{bookIdentify}/titles', 'titles')->middleware('throttle:10,1')->name('book-import.titles');
    // طلب لكل نافذة من الفصل: كتاب طويل قد يحتاج عشرات الطلبات المتتالية
    Route::post('/{bookIdentify}/sections', 'sections')->middleware('throttle:120,1')->name('book-import.sections');
});

// أغلفة الكتب (PNG 400×600 بتصميم Claude أو مجاني)
Route::prefix('book-covers')->middleware(['auth', 'can:manage-books'])->controller(App\Http\Controllers\BookCoverController::class)->group(function () {
    Route::get('/{bookIdentify}', 'show')->name('book-covers.show');
    Route::post('/{bookIdentify}', 'store')->name('book-covers.store');
    Route::delete('/{bookIdentify}/{cover}', 'destroy')->whereNumber('cover')->name('book-covers.destroy');
    Route::patch('/{bookIdentify}/{cover}', 'restyle')->whereNumber('cover')->name('book-covers.restyle');
});

// سلاسل تغريدات X (أداة تسويق لمن يدير الكتب)
// المعالجة الدفعية: أنواع × لغات في طابور الخلفية
// طابور المعالجة لكل الكتب: ما ينتظر وما يُعالج الآن
Route::get('/processing-queue', App\Http\Controllers\ProcessingQueueController::class)->middleware(['auth', 'can:manage-books'])->name('processing-queue');

Route::prefix('book-batch')->middleware(['auth', 'can:manage-books'])->controller(App\Http\Controllers\BookBatchController::class)->group(function () {
    Route::get('/{bookIdentify}', 'show')->name('book-batch.show');
    Route::post('/{bookIdentify}/estimate', 'estimate')->name('book-batch.estimate');
    Route::post('/{bookIdentify}', 'store')->middleware('throttle:10,1')->name('book-batch.store');
    Route::get('/{bookIdentify}/runs/{run}', 'run')->whereNumber('run')->name('book-batch.run');
    Route::get('/{bookIdentify}/runs/{run}/status', 'status')->whereNumber('run')->name('book-batch.status');
    Route::post('/{bookIdentify}/runs/{run}/retry', 'retry')->whereNumber('run')->name('book-batch.retry');
    Route::post('/{bookIdentify}/runs/{run}/pause', 'pause')->whereNumber('run')->name('book-batch.pause');
    Route::post('/{bookIdentify}/runs/{run}/resume', 'resume')->whereNumber('run')->name('book-batch.resume');
    Route::post('/{bookIdentify}/runs/{run}/cancel', 'cancel')->whereNumber('run')->name('book-batch.cancel');
});

Route::prefix('book-outputs')->middleware(['auth', 'can:manage-books'])->controller(App\Http\Controllers\BookOutputsController::class)->group(function () {
    Route::get('/{bookIdentify}', 'show')->name('book-outputs.show');
    Route::get('/{bookIdentify}/item/{key}', 'item')->where('key', '[a-z_]+:\d+')->name('book-outputs.item');
    Route::delete('/{bookIdentify}', 'destroy')->name('book-outputs.destroy');
    Route::get('/{bookIdentify}/chapter', 'chapter')->name('book-outputs.chapter');
    Route::delete('/{bookIdentify}/chapter', 'destroyChapter')->name('book-outputs.chapter.destroy');
    Route::post('/{bookIdentify}/chapter/title', 'chapterTitle')->name('book-outputs.chapter.title');
    Route::post('/{bookIdentify}/chapter/title/suggest', 'suggestChapterTitle')->middleware('throttle:20,1')->name('book-outputs.chapter.title.suggest');
});

Route::prefix('book-social')->middleware(['auth', 'can:manage-books'])->controller(App\Http\Controllers\BookSocialController::class)->group(function () {
    Route::get('/{bookIdentify}', 'show')->name('book-social.show');
    Route::delete('/{bookIdentify}/{thread}', 'destroy')->whereNumber('thread')->name('book-social.destroy');
});

// محركات البحث
Route::get('/sitemap.xml', App\Http\Controllers\SitemapController::class)->name('sitemap');
// خرائط فرعية: pages.xml (الصفحات العامة) وخريطة لكل لغة (ar.xml، en.xml...)
Route::get('/sitemaps/{name}.xml', [App\Http\Controllers\SitemapController::class, 'part'])->where('name', '[a-z]{2,5}|pages')->name('sitemap.part');
Route::get('/robots.txt', [App\Http\Controllers\SitemapController::class, 'robots'])->name('robots');
// ملف مفتاح IndexNow: يثبت لمحركات البحث أن الإبلاغات صادرة عن الموقع نفسه
Route::get('/yandex_{code}.html', [App\Http\Controllers\SitemapController::class, 'yandexVerification'])->where('code', '[a-f0-9]+')->name('yandex.verification');
Route::get('/{key}.txt', [App\Http\Controllers\SitemapController::class, 'indexNowKey'])->where('key', '[a-f0-9]{32,128}')->name('indexnow.key');

// File Manager Routes - Protected by authentication
Route::prefix('file-manager')->middleware(['auth', 'can:manage-books', App\Http\Middleware\EnsureCanViewBookText::class])->group(function () {
    Route::get('/{bookId}', [FileManagerController::class, 'show'])->name('file-manager.show');
    Route::post('/edit-file', [FileManagerController::class, 'editFile'])->name('file-manager.edit-file');
    Route::post('/split-file', [FileManagerController::class, 'splitFile'])->name('file-manager.split-file');
    Route::post('/merge-files', [FileManagerController::class, 'mergeFiles'])->name('file-manager.merge-files');
    Route::post('/reorder-chapters', [FileManagerController::class, 'reorderChapters'])->name('file-manager.reorder-chapters');
    Route::post('/delete-multiple', [FileManagerController::class, 'deleteMultipleFiles'])->name('file-manager.delete-multiple');
    Route::get('/{bookId}/files', [FileManagerController::class, 'getBookFiles'])->name('file-manager.get-files');
    Route::post('/{bookId}/import-whole', [FileManagerController::class, 'importWhole'])->name('file-manager.import-whole');
    Route::get('/{bookIdentify}/titles', [App\Http\Controllers\ChapterTitlesController::class, 'index'])->name('file-manager.titles');
    Route::post('/{bookIdentify}/titles/suggest', [App\Http\Controllers\ChapterTitlesController::class, 'suggest'])->middleware('throttle:10,1')->name('file-manager.titles.suggest');
    Route::post('/{bookIdentify}/titles/restore', [App\Http\Controllers\ChapterTitlesController::class, 'restore'])->name('file-manager.titles.restore');
    Route::post('/{bookIdentify}/titles', [App\Http\Controllers\ChapterTitlesController::class, 'update'])->name('file-manager.titles.update');
});

// PDF splitter + Claude text extraction - Protected by authentication
Route::prefix('book-split')->middleware(['auth', 'can:manage-books', App\Http\Middleware\EnsureCanViewBookText::class])->controller(App\Http\Controllers\BookSplitController::class)->group(function () {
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

// ملفات الكتب الخاصة (PDF، النصوص، صور الصفحات): خارج المجلد العام، ولمن يدير الكتب فقط
Route::get('/book-files/{path}', App\Http\Controllers\BookFileController::class)
    ->where('path', '.*')
    ->middleware(['auth', 'can:manage-books', App\Http\Middleware\EnsureCanViewBookText::class])
    ->name('book-files.show');

// PDF Viewer Routes: ملف الكتاب الأصلي كاملًا، فلا يُعرض إلا لمن يدير الكتب
Route::prefix('pdf-viewer')->middleware(['auth', 'can:manage-books', App\Http\Middleware\EnsureCanViewBookText::class])->group(function () {
    Route::get('/{id}', [PdfViewerController::class, 'show'])->name('pdf-viewer.show');
    Route::get('/{id}/download', [PdfViewerController::class, 'download'])->name('pdf-viewer.download');
});

// AI Processor Routes - Protected by authentication
Route::prefix('ai-processor')->middleware(['auth', 'can:manage-books', App\Http\Middleware\EnsureCanViewBookText::class])->group(function () {
    Route::get('/{bookId}', [AiProcessorController::class, 'show'])->name('ai-processor.show');
    Route::post('/process-files', [AiProcessorController::class, 'processFiles'])->name('ai-processor.process');
    Route::get('/{bookId}/history', [AiProcessorController::class, 'getProcessingHistory'])->name('ai-processor.history');
    Route::get('/{bookId}/processed-texts', [AiProcessorController::class, 'getProcessedTexts'])->name('ai-processor.processed-texts');
});


// Breeze Routes
Route::get('/dashboard', App\Http\Controllers\DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
