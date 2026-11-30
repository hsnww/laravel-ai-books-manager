<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Services\BookOutputsService;
use App\Services\BookSiteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** صفحة مخرجات الكتاب: مراجعة كل ما أنتجته المعالجة وحذف غير المرغوب */
class BookOutputsController extends Controller
{
    public function __construct(private BookOutputsService $outputs)
    {
    }

    public function show(string $bookIdentify, BookSiteService $site): View
    {
        $book = Book::with('bookInfos')->where('book_identify', $bookIdentify)->firstOrFail();
        $own = $site->normalizeLanguage($book->book_language) ?? 'Arabic';
        $rows = $this->outputs->all($book);

        // الفصول للتصفية: ملفات الفصول ومخرجات الفصول المنفردة (فصل حُذف ملفه وبقيت مخرجاته يظهر أيضًا)
        $chapters = collect($site->extractedFiles($book))->map(fn ($p) => basename($p))
            ->merge($rows->pluck('file')->reject(fn ($f) => $f === '' || str_starts_with($f, 'merged_files_')))
            ->unique()->sort()->values()
            ->map(fn ($f) => [
                'file' => $f,
                'label' => preg_match('/^(\d+)_(.*)\.txt$/u', $f, $m)
                    ? __('Chapter :n', ['n' => (int) $m[1]]) . ' · ' . str_replace('_', ' ', $m[2])
                    : $f,
            ]);

        return view('books.outputs', [
            'book' => $book,
            'chapters' => $chapters,
            'initialFile' => (string) request('file', ''),
            'bookTitle' => $site->info($book, $own)?->title ?: $book->book_identify,
            'labels' => BookOutputsService::labels(),
            // للواجهة: معاينة قصيرة، والنص الكامل يُعرض عند الطلب
            'rows' => $rows->map(fn ($r) => [
                'key' => $r->key,
                'kind' => $r->kind,
                'file' => $r->file,
                'scope' => $r->scope,
                'title' => $r->title,
                'language' => $r->language,
                'words' => $r->words,
                'date' => (string) $r->created_at,
                'preview' => Str::limit(preg_replace('/\s+/u', ' ', $r->body), 220),
                'shared' => $r->shared_with,
            ])->values(),
        ]);
    }

    /** ما سيُحذف مع الفصل (للتأكيد قبل الحذف) */
    public function chapter(Request $request, string $bookIdentify): JsonResponse
    {
        $book = Book::where('book_identify', $bookIdentify)->firstOrFail();
        $file = $this->chapterFile($request);

        return response()->json($this->outputs->chapterSummary($book, $file) + [
            'titles' => $this->outputs->chapterTitles($book, $file),
        ]);
    }

    /** تعديل عنوان الفصل بلغة واحدة */
    public function chapterTitle(Request $request, string $bookIdentify): JsonResponse
    {
        $book = Book::where('book_identify', $bookIdentify)->firstOrFail();
        $file = $this->chapterFile($request);
        $data = $request->validate([
            'language' => ['required', 'string', 'max:40'],
            'title' => ['required', 'string', 'max:200'],
        ]);

        $title = trim(preg_replace('/\s+/u', ' ', $data['title']));
        abort_if(app(BookSiteService::class)->isGenericTitle($title), 422, __('Write a real title, not only symbols.'));

        try {
            $result = $this->outputs->setChapterTitle($book, $file, $data['language'], $title);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($result + [
            'titles' => $this->outputs->chapterTitles($book, $result['file']),
            'message' => __('Chapter title saved.'),
        ]);
    }

    /** اقتراح عنوان بالذكاء الاصطناعي (طلب صغير: بداية الفصل فقط) */
    public function suggestChapterTitle(Request $request, string $bookIdentify, \App\Services\ChapterTitleService $titles): JsonResponse
    {
        $book = Book::where('book_identify', $bookIdentify)->firstOrFail();
        $file = $this->chapterFile($request);
        $data = $request->validate([
            'language' => ['required', 'string', 'max:40'],
            'current' => ['nullable', 'string', 'max:200'],
            'provider' => ['nullable', 'in:claude,gemini'],
        ]);

        $excerpt = $this->outputs->chapterExcerpt($book, $file, $data['language']);
        if (mb_strlen($excerpt) < 20) {
            return response()->json(['message' => __('This chapter has almost no text to name it from. Consider deleting it.')], 422);
        }

        try {
            $title = $titles->suggestOne((string) ($data['current'] ?? ''), $excerpt, $data['language'], $data['provider'] ?? null);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message' => $e->getMessage()], 502);
        }

        return $title
            ? response()->json(['title' => $title])
            : response()->json(['message' => __('The AI reply could not be read. Try again.')], 502);
    }

    /** حذف فصل غير صالح كاملًا: ملفه ومخرجاته بكل اللغات */
    public function destroyChapter(Request $request, string $bookIdentify): JsonResponse
    {
        $book = Book::where('book_identify', $bookIdentify)->firstOrFail();
        $file = $this->chapterFile($request);
        $result = $this->outputs->deleteChapter($book, $file);

        return response()->json($result + [
            'message' => __('Chapter deleted: :count outputs removed, and its file moved to the backup folder.', ['count' => $result['outputs']]),
        ]);
    }

    private function chapterFile(Request $request): string
    {
        // ملف فصل فقط (0003_عنوان.txt)، لا مخرجات «عدة فصول» ولا مسارات
        $file = $request->validate([
            'file' => ['required', 'string', 'max:255', 'regex:/^\d{1,5}_.*\.txt$/u'],
        ])['file'];
        abort_if($file !== basename($file) || str_contains($file, '\\'), 422);

        return $file;
    }

    /** النص الكامل لمُخرج واحد (يُحمَّل عند فتحه، فلا تثقل الصفحة بمئات النصوص) */
    public function item(string $bookIdentify, string $key): JsonResponse
    {
        $book = Book::where('book_identify', $bookIdentify)->firstOrFail();
        $row = $this->outputs->find($book, $key);
        abort_unless($row, 404);
        // الترجمة الكاملة والنص المحسّن هما نص الكتاب كاملًا: لرافع الكتاب المحمي والمدير العام فقط
        if (in_array(explode(':', $key)[0], ['translation', 'enhanced'], true) && ! $book->textVisibleTo(auth()->user())) {
            abort(403, __('Only the uploader of this protected book and the super admin can open its full text.'));
        }

        return response()->json(['body' => $row->body]);
    }

    public function destroy(Request $request, string $bookIdentify): JsonResponse
    {
        $book = Book::where('book_identify', $bookIdentify)->firstOrFail();
        $data = $request->validate([
            'keys' => ['required', 'array', 'min:1', 'max:1000'],
            'keys.*' => ['string', 'max:40', 'regex:/^[a-z_]+:\d+$/'],
        ]);

        $count = $this->outputs->delete($book, $data['keys']);

        return response()->json([
            'deleted' => $count,
            'message' => __(':count outputs deleted. They can be processed again.', ['count' => $count]),
        ]);
    }
}
