<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Services\AiProcessorService;
use App\Services\BookSiteService;
use App\Services\ChapterFilesService;
use App\Services\ChapterSectionService;
use App\Services\ChapterTitleService;
use App\Services\LocalAiRelay;
use App\Services\TextImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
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

    public function show(string $bookIdentify, BookSiteService $site, AiProcessorService $ai): Response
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

        // no-store: زر الرجوع في المتصفح يعرض النسخة المخزنة من الصفحة (بالتقسيم قبل الحفظ) ما لم نمنع تخزينها
        return response()->view('books.import', [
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
            'titleProviders' => $this->titleProviders($ai),
            'defaultTitleProvider' => $ai->defaultProvider(),
        ])->header('Cache-Control', 'no-store, private');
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

        // إعادة كتابة فصول كتاب معالَج: مخرجاته للفصول القديمة تُحذف (بعد تحذير ونسخة احتياطية)
        // ثم تُعالج الفصول الجديدة
        $reset = app(\App\Services\OutputsResetService::class);
        $reprocess = null;
        if ($currentFiles !== []) {
            try {
                $reset->assertIdle($book);
            } catch (RuntimeException $e) {
                return response()->json(['message' => $e->getMessage()], 409);
            }
            if ($confirm = $reset->guard($request, $book)) {
                return $confirm;
            }
            $reprocess = $reset->reprocessOptions($request, $book);
        }

        $files = $this->import->write($book->book_identify, $path, $parts);
        app(\App\Services\FileManagerService::class)->syncBook($book->book_identify);

        $message = __(':count chapter files were created.', ['count' => count($files)]);
        $runUrl = null;
        if ($currentFiles !== [] && $request->boolean('reset.confirmed')) {
            $backup = collect(glob($this->chapters->directory($book->book_identify) . '/backup_import_*', GLOB_ONLYDIR) ?: [])->sort()->last()
                ?? $this->chapters->directory($book->book_identify) . '/backup_import_' . date('Y-m-d_H-i-s');
            $after = $reset->afterSplit($book, $backup, $reprocess, auth()->id());
            $message = trim($message . ' ' . $after['message']);
            $runUrl = $after['run_url'];
        }

        return response()->json([
            'message' => $message,
            'run_url' => $runUrl,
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
            'provider' => ['nullable', 'in:claude,gemini,local'],
        ]);

        $parts = collect($data['parts'])
            ->map(fn ($p) => ['start' => (int) $p['start'], 'title' => trim((string) ($p['title'] ?? ''))])
            ->unique('start')->sortBy('start')->values()->all();

        $options = $this->titleProviders($ai);
        $provider = $data['provider'] ?? $ai->defaultProvider();
        abort_unless($provider && ($options[$provider]['ready'] ?? false), 422, __('No AI provider is configured.'));
        if ($options[$provider]['online'] === false) {
            return response()->json(['message' => __('Processing machine is offline: connect it, or choose another assistant')], 422);
        }

        try {
            $result = $titles->suggest($paragraphs, $parts, $site->normalizeLanguage($book->book_language) ?? 'Arabic', $provider);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        return response()->json([
            'titles' => (object) $result,
            // فصول بقيت بعناوينها الحالية (دفعات فشلت أو انتهى الوقت)
            'missing' => $titles->missing,
            'provider' => $options[$provider]['label'] . ' (' . $options[$provider]['model'] . ')',
        ]);
    }

    /**
     * تقسيم موضوعي مقترح لنافذة من فصل طويل: حدود الأقسام وعناوينها (لا يُحفظ شيء).
     * الصفحة تكرر الطلب بـ from = next حتى يعود next فارغًا.
     */
    public function sections(Request $request, string $bookIdentify, ChapterSectionService $sections, BookSiteService $site, AiProcessorService $ai): JsonResponse
    {
        $book = $this->book($bookIdentify);
        $paragraphs = $this->import->paragraphs($this->source($book));
        $count = count($paragraphs);

        $data = $request->validate([
            'from' => ['required', 'integer', 'min:0', 'max:' . ($count - 1)],
            'to' => ['required', 'integer', 'gt:from', 'max:' . $count],
            'target' => ['required', 'integer', 'in:1500,3000,5000'],
            'previous' => ['nullable', 'string', 'max:200'],
            'continued' => ['nullable', 'boolean'],
            'provider' => ['nullable', 'in:claude,gemini,local'],
        ]);

        $options = $this->titleProviders($ai);
        $provider = $data['provider'] ?? $ai->defaultProvider();
        abort_unless($provider && ($options[$provider]['ready'] ?? false), 422, __('No AI provider is configured.'));
        if ($options[$provider]['online'] === false) {
            return response()->json(['message' => __('Processing machine is offline: connect it, or choose another assistant')], 422);
        }

        try {
            $result = $sections->window(
                $paragraphs,
                (int) $data['from'],
                (int) $data['to'],
                (int) $data['target'],
                $site->normalizeLanguage($book->book_language) ?? 'Arabic',
                $provider,
                $data['previous'] ?? null,
                (bool) ($data['continued'] ?? false),
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        return response()->json($result + [
            'provider' => $options[$provider]['label'] . ' (' . $options[$provider]['model'] . ')',
        ]);
    }

    /**
     * المساعدات المتاحة لاقتراح العناوين: Gemini وClaude والنموذج المحلي (مباشرة أو عبر المرحّل)
     *
     * @return array<string, array{label: string, model: ?string, ready: bool, online: ?bool}>
     */
    private function titleProviders(AiProcessorService $ai): array
    {
        $all = $ai->providers();
        $mode = LocalAiRelay::mode();

        return [
            'gemini' => ['label' => 'Gemini', 'model' => $all['gemini']['model'], 'ready' => $all['gemini']['available'], 'online' => null],
            'claude' => ['label' => 'Claude', 'model' => $all['claude']['model'], 'ready' => $all['claude']['available'], 'online' => null],
            'local' => [
                'label' => $all['local']['label'] ?? (config('services.local_ai.label') ?: 'Local model'),
                'model' => config('services.local_ai.model'),
                'ready' => $mode !== null,
                // عبر المرحّل: هل جهاز المعالجة متصل الآن؟ (null: اتصال مباشر أو غير مضبوط)
                'online' => $mode === 'relay' ? app(LocalAiRelay::class)->isOnline() : null,
            ],
        ];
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
