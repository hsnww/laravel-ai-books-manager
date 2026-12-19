<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Services\AiProcessorService;
use App\Services\BookSiteService;
use App\Services\ChapterFilesService;
use App\Services\ChapterTitleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * إعادة تسمية ملفات الفصول الحالية من صفحة ملفات الكتاب: يدويًا أو بعناوين يقترحها الذكاء الاصطناعي.
 * رقم الفصل يبقى كما هو، ومخرجات المعالجة تبقى مرتبطة بفصولها.
 */
class ChapterTitlesController extends Controller
{
    public function __construct(private ChapterFilesService $files)
    {
    }

    /** الملفات الحالية بعناوينها (لنافذة إعادة التسمية) */
    public function index(string $bookIdentify): JsonResponse
    {
        $book = $this->book($bookIdentify);

        return response()->json([
            'files' => $this->files->files($book->book_identify),
            'linked_outputs' => $this->files->linkedOutputs($book),
        ]);
    }

    /** عناوين مقترحة بالذكاء الاصطناعي (لا يُحفظ شيء) */
    public function suggest(string $bookIdentify, ChapterTitleService $titles, BookSiteService $site, AiProcessorService $ai): JsonResponse
    {
        $book = $this->book($bookIdentify);
        $provider = $ai->defaultProvider();
        abort_unless($provider, 422, __('No AI provider is configured.'));

        try {
            $result = $titles->suggestForFiles($book->book_identify, $this->files, $site->normalizeLanguage($book->book_language) ?? 'Arabic', $provider);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        $info = $ai->providers()[$provider];

        return response()->json(['titles' => (object) $result, 'provider' => "{$info['label']} ({$info['model']})"]);
    }

    /** عناوين مستعادة من أول أسطر الفصول للملفات التي قطّعت التسمية القديمة حروفها (لا يُحفظ شيء) */
    public function restore(string $bookIdentify): JsonResponse
    {
        $book = $this->book($bookIdentify);

        return response()->json($this->files->restoreTitles($book->book_identify));
    }

    /** تطبيق العناوين: إعادة تسمية الملفات وتحديث روابط المخرجات */
    public function update(Request $request, string $bookIdentify): JsonResponse
    {
        $book = $this->book($bookIdentify);
        $data = $request->validate([
            'titles' => ['required', 'array', 'max:2000'],
            'titles.*' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $renamed = $this->files->rename($book, $data['titles']);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        app(\App\Services\FileManagerService::class)->syncBook($book->book_identify);

        return response()->json([
            'message' => __(':count files renamed. Processing outputs stay linked to their chapters.', ['count' => count($renamed)]),
            'renamed' => $renamed,
        ]);
    }

    /** سجل الكتاب، أو المجلد وحده إن لم يكن له سجل (مجلدات قديمة): تعمل التسمية على الملفات فقط */
    private function book(string $bookIdentify): Book
    {
        $bookIdentify = basename($bookIdentify);
        $book = Book::where('book_identify', $bookIdentify)->first();
        if ($book) {
            return $book;
        }
        abort_unless(is_dir($this->files->directory($bookIdentify)), 404);

        $folder = new Book();
        $folder->book_identify = $bookIdentify;

        return $folder;
    }
}
