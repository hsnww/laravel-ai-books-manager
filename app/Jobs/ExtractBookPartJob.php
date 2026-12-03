<?php

namespace App\Jobs;

use App\Models\BookPart;
use App\Services\BookSiteService;
use App\Services\Ocr\OcrEngines;
use App\Services\PdfToolsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * يقرأ نص جزء واحد من الكتاب بالمحرك المختار (tesseract | gemini | claude)، على دفعات من الصفحات.
 *
 * كل قراءة تُحفظ كنسخة مستقلة: book_parts/{book}/texts/{0001_عنوان}.{engine}.txt
 * وآخر قراءة تُعتمد: تُنسخ إلى extracted_texts/{book}/{0001_عنوان}.txt حيث يقرأها مدير الملفات.
 */
class ExtractBookPartJob implements ShouldQueue
{
    use Queueable;

    /** محاولة واحدة: إعادة المحاولة التلقائية تعني دفع تكلفة الـ API مرتين */
    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public int $partId, public string $engine)
    {
    }

    public function handle(PdfToolsService $pdf, OcrEngines $engines, BookSiteService $site): void
    {
        // استلام ذرّي: عامل واحد فقط ينقل الجزء من queued إلى processing.
        // نسخة مكررة من المهمة (نقرة مزدوجة، أو عاملان معًا) تجد 0 صفوف فتنسحب دون أي تكلفة.
        $claimed = BookPart::whereKey($this->partId)
            ->where('status', 'queued')
            ->update(['status' => 'processing', 'pages_done' => 0, 'error' => null]);
        if ($claimed === 0) {
            Log::info('Book part job skipped: not queued (duplicate or already running)', ['part' => $this->partId, 'engine' => $this->engine]);

            return;
        }

        $part = BookPart::with('book')->findOrFail($this->partId);
        $engine = $engines->get($this->engine);

        $disk = Storage::disk('books');
        $language = $site->normalizeLanguage($part->book->book_language) ?? 'Arabic';
        // مجلد مؤقت خاص بهذا التشغيل: لا يتشارك ملفاته مع أي مهمة أخرى
        $tmpDir = storage_path("app/private/ocr_tmp/part_{$part->id}_{$this->engine}_" . bin2hex(random_bytes(4)));

        $batches = [];
        for ($start = 1; $start <= $part->pageCount(); $start += $engine->pagesPerBatch()) {
            $end = min($part->pageCount(), $start + $engine->pagesPerBatch() - 1);
            $batches[] = ['start' => $start, 'end' => $end, 'out' => "{$tmpDir}/batch_{$start}.pdf"];
        }

        try {
            $pdf->split($disk->path($part->pdf_path), $batches);

            $pages = [];
            $tokensIn = $tokensOut = 0;
            $model = null;
            foreach ($batches as $batch) {
                $result = $engine->transcribe($batch['out'], $batch['end'] - $batch['start'] + 1, $language);
                $pages = array_merge($pages, $result['pages']);
                $tokensIn += $result['input_tokens'];
                $tokensOut += $result['output_tokens'];
                $model = $result['model'];

                // المجموع التراكمي للاستهلاك يُحدَّث مع كل دفعة (حتى لو فشلت دفعة لاحقة)
                $part->update([
                    'pages_done' => count($pages),
                    'input_tokens' => $part->input_tokens + $result['input_tokens'],
                    'output_tokens' => $part->output_tokens + $result['output_tokens'],
                ]);
            }

            $text = implode("\n\n", array_filter($pages, fn ($p) => $p !== '')) . "\n";
            $base = "book_parts/{$part->book->book_identify}";
            $versionPath = "{$base}/texts/{$part->baseName()}.{$this->engine}.txt";
            $disk->put($versionPath, $text);

            $versions = $part->versions ?? [];
            $versions[$this->engine] = [
                'path' => $versionPath,
                'model' => $model,
                'input_tokens' => $tokensIn,
                'output_tokens' => $tokensOut,
                'read_at' => now()->toIso8601String(),
            ];

            $activePath = "extracted_texts/{$part->book->book_identify}/{$part->baseName()}.txt";
            $disk->put($activePath, $text);
            ReindexBookJob::schedule($part->book->id);

            $part->update([
                'status' => 'done',
                'engine' => $this->engine,
                'model' => $model,
                'text_path' => $activePath,
                'versions' => $versions,
            ]);

            Log::info('Book part extracted', [
                'part' => $part->id, 'engine' => $this->engine, 'model' => $model,
                'pages' => count($pages), 'input_tokens' => $tokensIn, 'output_tokens' => $tokensOut,
            ]);
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function failed(?Throwable $e): void
    {
        // مهمة انقطعت (أُعيد تشغيل العامل أثناءها) ثم التُقطت مجددًا بعد استنفاد محاولتها الوحيدة
        $message = $e instanceof MaxAttemptsExceededException
            ? 'انقطعت القراءة قبل اكتمالها (أُعيد تشغيل الخادم أثناءها) — أعد المحاولة'
            : ($e?->getMessage() ?? 'unknown error');

        BookPart::whereKey($this->partId)->update([
            'status' => 'failed',
            'error' => mb_substr($message, 0, 1000),
        ]);
    }
}
