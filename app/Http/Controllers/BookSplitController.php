<?php

namespace App\Http\Controllers;

use App\Jobs\ExtractBookPartJob;
use App\Models\Book;
use App\Models\BookPart;
use App\Services\BookSiteService;
use App\Services\Ocr\OcrEngines;
use App\Services\PdfToolsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * تقسيم PDF الكتاب يدويًا إلى أجزاء، ثم قراءة نص كل جزء في الخلفية بالمحرك المختار
 * (القارئ المجاني Tesseract، أو Gemini، أو Claude)، مع الاحتفاظ بنسخة لكل محرك.
 */
class BookSplitController extends Controller
{
    public function __construct(private PdfToolsService $pdf, private OcrEngines $engines)
    {
    }

    public function show(string $bookIdentify, BookSiteService $site): View
    {
        $book = $this->book($bookIdentify);
        $source = $this->sourcePdf($book);
        $base = $this->workDir($book);

        // الصور المصغرة تُولَّد مرة واحدة (نحو ثانيتين لـ 300 صفحة)
        $pageCount = $this->pdf->thumbnails($source, Storage::disk('public')->path("{$base}/thumbs"))['pages'];

        $parts = $book->parts()->orderBy('number')->get();

        return view('books.split', [
            'book' => $book,
            'bookTitle' => $site->info($book, 'Arabic')?->title ?: $book->book_identify,
            'pageCount' => $pageCount,
            'thumbBase' => Storage::disk('public')->url("{$base}/thumbs"),
            'parts' => $parts->map(fn (BookPart $p) => $this->present($p)),
            'engines' => $this->engines->describe(),
        ]);
    }

    /** صورة كبيرة لصفحة واحدة للمعاينة */
    public function preview(string $bookIdentify, int $page): BinaryFileResponse
    {
        $book = $this->book($bookIdentify);
        // دقة عالية (1800px) حتى يبقى النص مقروءًا عند التكبير في نافذة المعاينة
        $path = Storage::disk('public')->path(sprintf('%s/preview1800/p%04d.png', $this->workDir($book), $page));

        if (! file_exists($path)) {
            File::ensureDirectoryExists(dirname($path));
            $this->pdf->renderPage($this->sourcePdf($book), $page, $path, 1800);
        }

        return response()->file($path, ['Cache-Control' => 'public, max-age=86400']);
    }

    public function store(Request $request, string $bookIdentify): JsonResponse
    {
        $book = $this->book($bookIdentify);
        $source = $this->sourcePdf($book);
        $pageCount = $this->pdf->pageCount($source);

        $data = $request->validate([
            'parts' => ['required', 'array', 'min:1', 'max:500'],
            'parts.*.start' => ['required', 'integer', 'min:1', "max:{$pageCount}"],
            'parts.*.title' => ['required', 'string', 'max:200'],
            'parts.*.skip' => ['boolean'],
            'extract' => ['boolean'],
            'engine' => ['required_if:extract,true', 'nullable', 'in:' . implode(',', $this->engines->availableKeys())],
        ]);

        $starts = array_map('intval', array_column($data['parts'], 'start'));
        if ($starts[0] !== 1 || $starts !== array_values(array_unique($starts)) || $starts !== collect($starts)->sort()->values()->all()) {
            throw ValidationException::withMessages(['parts' => __('Part start pages must begin at page 1 and increase.')]);
        }

        if ($book->parts()->whereIn('status', ['queued', 'processing'])->exists()) {
            throw ValidationException::withMessages(['parts' => __('Wait until the current extraction finishes.')]);
        }

        $disk = Storage::disk('public');
        $base = $this->workDir($book);

        // تقسيم جديد يستبدل القديم: نحذف ملفات الأجزاء السابقة ونحفظ النصوص الحالية في نسخة احتياطية
        $book->parts()->delete();
        File::deleteDirectory($disk->path("{$base}/parts"));
        File::deleteDirectory($disk->path("{$base}/texts"));
        $this->backupExtractedTexts($book);

        $parts = DB::transaction(function () use ($book, $data, $pageCount, $base) {
            $rows = [];
            foreach ($data['parts'] as $i => $input) {
                $end = isset($data['parts'][$i + 1]) ? $data['parts'][$i + 1]['start'] - 1 : $pageCount;
                $part = new BookPart([
                    'book_id' => $book->id,
                    'number' => $i + 1,
                    'title' => trim($input['title']),
                    'start_page' => (int) $input['start'],
                    'end_page' => $end,
                    'status' => ! empty($input['skip']) ? 'skipped' : 'pending',
                ]);
                $part->pdf_path = "{$base}/parts/{$part->baseName()}.pdf";
                $part->save();
                $rows[] = $part;
            }

            return $rows;
        });

        $this->pdf->split($source, array_map(fn (BookPart $p) => [
            'start' => $p->start_page,
            'end' => $p->end_page,
            'out' => $disk->path($p->pdf_path),
        ], $parts));

        if (! empty($data['extract'])) {
            foreach ($parts as $part) {
                if ($part->status === 'pending') {
                    $this->queue($part->id, $data['engine']);
                }
            }
        }

        return response()->json(['parts' => array_map(fn ($p) => $this->present($p->fresh()), $parts)]);
    }

    public function status(string $bookIdentify): JsonResponse
    {
        $book = $this->book($bookIdentify);

        return response()->json([
            'parts' => $book->parts()->orderBy('number')->get()->map(fn ($p) => $this->present($p)),
        ]);
    }

    /** يقرأ جزءًا واحدًا بالمحرك المختار (أول مرة، أو بمحرك آخر للمقارنة، أو إعادة بعد فشل) */
    public function extract(Request $request, string $bookIdentify, BookPart $part): JsonResponse
    {
        $book = $this->book($bookIdentify);
        abort_unless($part->book_id === $book->id, 404);
        $engine = $this->engine($request);

        // تحويل ذرّي إلى queued: طلبان متزامنان (نقرة مزدوجة) لا يُرسلان مهمتين
        if (! $this->queue($part->id, $engine)) {
            throw ValidationException::withMessages(['part' => __('This part is already queued or being read.')]);
        }

        return response()->json(['part' => $this->present($part->fresh())]);
    }

    /** يقرأ كل الأجزاء التي لم تُقرأ أو فشلت (دون المتخطّاة والمكتملة) */
    public function extractAll(Request $request, string $bookIdentify): JsonResponse
    {
        $book = $this->book($bookIdentify);
        $engine = $this->engine($request);

        $queued = 0;
        foreach ($book->parts()->whereIn('status', ['pending', 'failed'])->orderBy('number')->pluck('id') as $id) {
            $queued += $this->queue($id, $engine) ? 1 : 0;
        }

        return response()->json([
            'queued' => $queued,
            'parts' => $book->parts()->orderBy('number')->get()->map(fn ($p) => $this->present($p)),
        ]);
    }

    /** صفحة قراءة ومقارنة نسخ الجزء (Claude / Gemini / المجاني) مع صور الصفحات الأصلية */
    public function compare(string $bookIdentify, BookPart $part, BookSiteService $site): View
    {
        $book = $this->book($bookIdentify);
        abort_unless($part->book_id === $book->id, 404);

        $disk = Storage::disk('public');
        $versions = collect($this->engines->keys())
            ->filter(fn ($key) => isset($part->versions[$key]) && $disk->exists($part->versions[$key]['path']))
            ->map(fn ($key) => [
                'engine' => $key,
                'model' => $part->versions[$key]['model'],
                'text' => $disk->get($part->versions[$key]['path']),
                'url' => $disk->url($part->versions[$key]['path']),
            ])->values();

        $siblings = $book->parts()->orderBy('number')->get(['id', 'number', 'title', 'versions']);
        $index = $siblings->search(fn ($p) => $p->id === $part->id);
        $language = $site->normalizeLanguage($book->book_language) ?? 'Arabic';

        return view('books.compare', [
            'book' => $book,
            'bookTitle' => $site->info($book, 'Arabic')?->title ?: $book->book_identify,
            'part' => $part,
            'versions' => $versions,
            'active' => $part->engine,
            'pages' => range($part->start_page, $part->end_page),
            'dir' => $site->direction($language),
            'previous' => $siblings[$index - 1] ?? null,
            'next' => $siblings[$index + 1] ?? null,
        ]);
    }

    /**
     * تعديل عنوان جزء. العنوان جزء من أسماء الملفات (0006_العنوان)، فتُعاد تسمية:
     * ملف PDF للجزء، ونسخ كل محرك، والنص المعتمد في extracted_texts،
     * ومراجع اسم الملف في نتائج معالجة الذكاء الاصطناعي حتى لا تنفصل عن الفصل.
     */
    public function rename(Request $request, string $bookIdentify, BookPart $part): JsonResponse
    {
        $book = $this->book($bookIdentify);
        abort_unless($part->book_id === $book->id, 404);
        if (in_array($part->status, ['queued', 'processing'], true)) {
            throw ValidationException::withMessages(['title' => __('Wait until the current extraction finishes.')]);
        }

        $title = trim($request->validate(['title' => ['required', 'string', 'max:200']])['title']);
        $disk = Storage::disk('public');

        $oldBase = $part->baseName();
        $part->title = $title;
        $newBase = $part->baseName();

        if ($oldBase === $newBase) {
            $part->save();

            return response()->json(['part' => $this->present($part)]);
        }

        $swap = fn (?string $path) => $path ? str_replace($oldBase, $newBase, $path) : null;
        $moves = array_filter([$part->pdf_path, $part->text_path, ...array_column($part->versions ?? [], 'path')]);
        foreach ($moves as $from) {
            if ($disk->exists($from) && ! $disk->exists($swap($from))) {
                $disk->move($from, $swap($from));
            }
        }

        DB::transaction(function () use ($part, $book, $oldBase, $newBase, $swap) {
            $part->pdf_path = $swap($part->pdf_path);
            $part->text_path = $swap($part->text_path);
            $part->versions = collect($part->versions ?? [])->map(fn ($v) => ['path' => $swap($v['path'])] + $v)->all();
            $part->save();

            foreach (['enhanced_texts', 'summarized_texts', 'translated_texts', 'formatting_improved_texts', 'processing_history'] as $table) {
                DB::table($table)->where('book_id', $book->id)
                    ->where('original_file', "{$oldBase}.txt")
                    ->update(['original_file' => "{$newBase}.txt"]);
            }
        });

        return response()->json(['part' => $this->present($part)]);
    }

    /** يعتمد نسخة محرك معيّن: تُنسخ إلى extracted_texts حيث يقرأها مدير الملفات */
    public function activate(Request $request, string $bookIdentify, BookPart $part): JsonResponse
    {
        $book = $this->book($bookIdentify);
        abort_unless($part->book_id === $book->id, 404);
        abort_if(in_array($part->status, ['queued', 'processing'], true), 422);

        $engine = $request->validate(['engine' => ['required', 'string']])['engine'];
        $version = $part->versions[$engine] ?? abort(404);

        $disk = Storage::disk('public');
        $disk->put($part->text_path, $disk->get($version['path']));
        $part->update(['engine' => $engine, 'model' => $version['model'], 'status' => 'done', 'error' => null]);

        return response()->json(['part' => $this->present($part)]);
    }

    // ---------------------------------------------------------------------

    /**
     * يضع الجزء في الانتظار ويُرسل مهمته مرة واحدة فقط.
     * التحديث مشروط بالحالة في استعلام واحد، فلا يفوز به إلا طلب واحد.
     * done مسموحة: قراءة الجزء بمحرك آخر للمقارنة.
     */
    private function queue(int $partId, string $engine): bool
    {
        $won = BookPart::whereKey($partId)
            ->whereIn('status', ['pending', 'failed', 'done'])
            ->update(['status' => 'queued', 'error' => null]);

        if ($won) {
            ExtractBookPartJob::dispatch($partId, $engine);
        }

        return (bool) $won;
    }

    private function engine(Request $request): string
    {
        return $request->validate([
            'engine' => ['required', 'in:' . implode(',', $this->engines->availableKeys())],
        ])['engine'];
    }

    private function book(string $bookIdentify): Book
    {
        return Book::with('bookInfos')->where('book_identify', $bookIdentify)->firstOrFail();
    }

    private function sourcePdf(Book $book): string
    {
        abort_unless(Book::hasSourcePdf($book->book_identify), 404, __('The original PDF for this book was not found.'));

        return Storage::disk('public')->path(Book::sourcePdfPath($book->book_identify));
    }

    private function workDir(Book $book): string
    {
        return "book_parts/{$book->book_identify}";
    }

    /** ينقل ملفات .txt الحالية للكتاب إلى backup_split_{وقت} قبل كتابة الأجزاء الجديدة */
    private function backupExtractedTexts(Book $book): void
    {
        $dir = Storage::disk('public')->path("extracted_texts/{$book->book_identify}");
        $files = glob("{$dir}/*.txt") ?: [];
        if (! $files) {
            return;
        }

        $backup = "{$dir}/backup_split_" . date('Y-m-d_H-i-s');
        File::ensureDirectoryExists($backup);
        foreach ($files as $file) {
            File::move($file, $backup . '/' . basename($file));
        }
    }

    private function present(BookPart $p): array
    {
        return [
            'id' => $p->id,
            'number' => $p->number,
            'title' => $p->title,
            'start' => $p->start_page,
            'end' => $p->end_page,
            'pages' => $p->pageCount(),
            'status' => $p->status,
            'pages_done' => $p->pages_done,
            'error' => $p->error,
            'input_tokens' => $p->input_tokens,
            'output_tokens' => $p->output_tokens,
            'engine' => $p->engine,
            'pdf_url' => Storage::disk('public')->url($p->pdf_path),
            'text_url' => $p->text_path ? Storage::disk('public')->url($p->text_path) : null,
            // نسخة لكل محرك قرأ الجزء، بترتيب المحركات (مجاني ← الأدق)
            'versions' => collect($this->engines->keys())
                ->filter(fn ($key) => isset($p->versions[$key]))
                ->map(fn ($key) => [
                    'engine' => $key,
                    'model' => $p->versions[$key]['model'],
                    'input_tokens' => $p->versions[$key]['input_tokens'],
                    'output_tokens' => $p->versions[$key]['output_tokens'],
                    'url' => Storage::disk('public')->url($p->versions[$key]['path']),
                    'active' => $p->engine === $key,
                ])->values(),
        ];
    }
}
