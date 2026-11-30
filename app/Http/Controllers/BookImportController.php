<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Services\AiProcessorService;
use App\Services\BookSiteService;
use App\Services\ChapterFilesService;
use App\Services\ChapterTitleService;
use App\Services\TextImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

/**
 * صفحة تقسيم كتاب مستورد من ملف نصي (txt / docx) إلى فصول.
 * بديل "معالجة PDF" للكتب التي نصها متاح أصلًا: لا قراءة آلية، فقط تقسيم ثم المعالج الذكي.
 */
class BookImportController extends Controller
{
    public function __construct(private TextImportService $import, private ChapterFilesService $chapters)
    {
    }

    public function show(string $bookIdentify, BookSiteService $site): View
    {
        $book = $this->book($bookIdentify);
        $path = $this->source($book);

        try {
            $paragraphs = $this->import->paragraphs($path);
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }

        $own = $site->normalizeLanguage($book->book_language) ?? 'Arabic';
        $current = $this->chapters->locateIn($book->book_identify, $paragraphs);

        return view('books.import', [
            'book' => $book,
            'bookTitle' => $site->info($book, $own)?->title ?: $book->book_identify,
            'contentDir' => $site->direction($own),
            'fileName' => basename($path),
            // للواجهة: معاينة قصيرة وعدد الكلمات فقط، والنص الكامل يُقرأ من الملف عند الحفظ
            'paragraphs' => array_map(fn ($p) => [
                'p' => mb_strlen($p['t']) > 220 ? mb_substr($p['t'], 0, 220) . '…' : $p['t'],
                'h' => $p['h'],
                's' => $p['s'],
                'w' => count(preg_split('/\s+/u', trim($p['t']))),
            ], $paragraphs),
            'existingCount' => $current['total'],
            // التقسيم الحالي (ملفات الفصول التي يعمل عليها المعالج) إن أمكن مطابقته مع النص الأصلي
            'current' => [
                'starts' => (object) collect($current['parts'])->pluck('title', 'start')->all(),
                'matched' => $current['matched'],
                'total' => $current['total'],
            ],
            'linkedOutputs' => $current['total'] ? $this->chapters->linkedOutputs($book) : 0,
        ]);
    }

    public function store(Request $request, string $bookIdentify): JsonResponse
    {
        $book = $this->book($bookIdentify);
        $path = $this->source($book);
        $count = count($this->import->paragraphs($path));

        $data = $request->validate([
            'parts' => ['required', 'array', 'min:1', 'max:1000'],
            'parts.*.start' => ['required', 'integer', 'min:0', 'max:' . ($count - 1)],
            'parts.*.title' => ['required', 'string', 'max:200'],
            'mode' => ['nullable', 'in:rename,rewrite'],
        ]);

        $starts =array_map('intval', array_column($data['parts'], 'start'));
        if ($starts[0] !== 0 || $starts !== array_values(array_unique($starts)) || $starts !== collect($starts)->sort()->values()->all()) {
            throw ValidationException::withMessages(['parts' => __('Chapters must start at the first paragraph and follow the text order.')]);
        }

        $parts = array_map(fn ($p) => ['start' => (int) $p['start'], 'title' => trim($p['title'])], $data['parts']);

        // وضع الحفظ: "rename" حين تعرض الصفحة التقسيم الحالي نفسه، فتتغير العناوين فقط:
        // تُطبَّق على الملفات بالترتيب، فتبقى التعديلات اليدوية ومخرجات المعالجة مرتبطة بفصولها.
        // "rewrite" يعيد كتابة الفصول من الملف الأصلي. الصفحات القديمة لا ترسل الوضع:
        // نعاملها كإعادة تسمية إن تساوى العدد، ولا نعيد الكتابة فوق ملفات قائمة دون طلب صريح.
        $mode = $request->input('mode');
        $currentFiles = $this->chapters->files($book->book_identify);
        $renameOnly = $currentFiles !== [] && $mode !== 'rewrite';

        if ($renameOnly && count($parts) !== count($currentFiles)) {
            return response()->json(['message' => __('The book files changed since this page was opened. Reload the page.')], 409);
        }

        if ($renameOnly) {
            $titles = [];
            foreach ($currentFiles as $n => $file) {
                $titles[$file['file']] = $parts[$n]['title'];
            }
            try {
                $renamed = $this->chapters->rename($book, $titles);
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['parts' => $e->getMessage()]);
            }
            app(\App\Services\FileManagerService::class)->syncBook($book->book_identify);

            return response()->json([
                'message' => __(':count files renamed. Processing outputs stay linked to their chapters.', ['count' => count($renamed)]),
                'files' => array_values($renamed),
                'process_url' => route('ai-processor.show', $book->book_identify),
                'files_url' => route('file-manager.show', $book->book_identify),
            ]);
        }

        $files = $this->import->write($book->book_identify, $path, $parts);
        app(\App\Services\FileManagerService::class)->syncBook($book->book_identify);

        return response()->json([
            'message' => __(':count chapter files were created.', ['count' => count($files)]),
            'files' => $files,
            'process_url' => route('ai-processor.show', $book->book_identify),
            'files_url' => route('file-manager.show', $book->book_identify),
        ]);
    }

    /** عناوين وصفية مقترحة بالذكاء الاصطناعي للفصول المحددة حاليًا (لا يُحفظ شيء) */
    public function titles(Request $request, string $bookIdentify, ChapterTitleService $titles, BookSiteService $site, AiProcessorService $ai): JsonResponse
    {
        $book = $this->book($bookIdentify);
        $paragraphs = $this->import->paragraphs($this->source($book));

        $data = $request->validate([
            'parts' => ['required', 'array', 'min:1', 'max:1000'],
            'parts.*.start' => ['required', 'integer', 'min:0', 'max:' . (count($paragraphs) - 1)],
            'parts.*.title' => ['nullable', 'string', 'max:200'],
        ]);

        $parts = collect($data['parts'])
            ->map(fn ($p) => ['start' => (int) $p['start'], 'title' => trim((string) ($p['title'] ?? ''))])
            ->unique('start')->sortBy('start')->values()->all();

        $provider = $ai->defaultProvider();
        abort_unless($provider, 422, __('No AI provider is configured.'));

        try {
            $result = $titles->suggest($paragraphs, $parts, $site->normalizeLanguage($book->book_language) ?? 'Arabic', $provider);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        return response()->json([
            'titles' => (object) $result,
            'provider' => $ai->providers()[$provider]['label'] . ' (' . $ai->providers()[$provider]['model'] . ')',
        ]);
    }

    private function book(string $bookIdentify): Book
    {
        return Book::with('bookInfos')->where('book_identify', $bookIdentify)->firstOrFail();
    }

    private function source(Book $book): string
    {
        $path = Book::sourceTextPath($book->book_identify);
        abort_unless($path, 404, __('The original text file for this book was not found.'));

        return Storage::disk('books')->path($path);
    }
}
