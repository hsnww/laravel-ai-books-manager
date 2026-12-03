<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Services\AiProcessorService;
use App\Services\Batch\InputBuilder;
use App\Services\BookSiteService;
use App\Services\ChapterFilesService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * يقارن النموذج المحلي بالمخرجات المحفوظة (Gemini) لفصول كتاب، بالتوجيهات نفسها التي
 * تستعملها المعالجة الدفعية. لا يكتب شيئًا في قاعدة البيانات: النتائج في ملف HTML.
 *
 *   php artisan ai:compare-local ibn-tufail --chapters=3 --languages=English,Urdu
 */
class AiCompareLocal extends Command
{
    protected $signature = 'ai:compare-local
        {book : book_identify أو slug}
        {--chapters=3 : عدد الفصول من البداية (يُهمل إن حُدّد --file)}
        {--file=* : فصول بعينها (اسم الملف)}
        {--types=summarize,improve_format : الأنواع الأساسية}
        {--primary=Arabic : لغة المخرج الأساسي}
        {--languages=English,French,Spanish,Turkish,Urdu,Indonesian,Russian : لغات الترجمة (فارغ = بلا ترجمة)}';

    protected $description = 'Compare the local model with the saved (Gemini) outputs, without saving anything';

    public function handle(InputBuilder $inputs, ChapterFilesService $files, BookSiteService $site): int
    {
        if (! \App\Services\LocalAiRelay::mode()) {
            $this->error('اضبط LOCAL_AI_BASE_URL (اتصال مباشر، مثل http://192.168.1.20:11434/v1) أو LOCAL_AI_RELAY_TOKEN (عبر المرحّل) أولًا');

            return self::FAILURE;
        }

        $key = $this->argument('book');
        $book = Book::where('book_identify', $key)->orWhere('slug', $key)->first();
        if (! $book) {
            $this->error("الكتاب {$key} غير موجود");

            return self::FAILURE;
        }

        $all = array_column($files->files($book->book_identify), 'file');
        $chapters = $this->option('file')
            ? array_values(array_intersect($all, $this->option('file')))
            : array_slice($all, 0, max(1, (int) $this->option('chapters')));
        $types = array_filter(explode(',', (string) $this->option('types')));
        $primary = (string) $this->option('primary');
        $languages = array_values(array_diff(array_filter(explode(',', (string) $this->option('languages'))), [$primary]));

        $ai = app(AiProcessorService::class)->useProvider('local')->captureOnly();
        $rows = [];

        foreach ($chapters as $file) {
            $text = $inputs->chapter($book, $file);
            foreach ($types as $type) {
                $local = $this->timed($ai, fn () => $ai->runTask($text, $type, $primary, $book->book_identify, $file));
                $rows[] = $this->row($inputs, $book, $file, $type, $primary, $local, mb_strlen($text));

                if ($local['text'] === null) {
                    continue; // لا ترجمة لمخرج فاشل
                }
                foreach ($languages as $language) {
                    // كما في المعالجة الدفعية: الترجمة من المخرج المحفوظ (منظفًا، والعنوان بعلامة Title:)
                    $source = $ai->asTranslationSource($local['text']);
                    $translated = $this->timed($ai, fn () => $ai->translateTask($source, $type, $primary, $language, $book->book_identify, $file));
                    $rows[] = $this->row($inputs, $book, $file, $type, $language, $translated);
                }
            }
        }

        $path = 'ai-compare/' . $book->book_identify . '-' . now()->format('Ymd-His') . '.html';
        Storage::disk('local')->put($path, view('books.ai-compare', [
            'book' => $book,
            'model' => config('services.local_ai.model'),
            'rows' => $rows,
            'rtl' => fn (string $language) => in_array($site->code($language), ['ar', 'ur', 'fa', 'he'], true),
        ])->render());

        $ok = collect($rows)->whereNotNull('local');
        $seconds = $ok->sum('seconds');
        $this->newLine();
        $this->table(['', ''], [
            ['المهام', count($rows) . ' (' . (count($rows) - $ok->count()) . ' فشلت)'],
            ['الزمن', round($seconds / 60, 1) . ' دقيقة'],
            ['التوكنات', $ok->sum('input') . ' + ' . $ok->sum('output')],
            ['سرعة التوليد الفعلية', $seconds > 0 ? round($ok->sum('output') / $seconds, 1) . ' توكن/ث' : '-'],
        ]);
        $this->info('التقرير: ' . Storage::disk('local')->path($path));

        return self::SUCCESS;
    }

    /** ينفذ مهمة بالنموذج المحلي ويعيد نصها (أو خطأها) وزمنها وتوكناتها */
    private function timed(AiProcessorService $ai, callable $task): array
    {
        $started = microtime(true);
        $result = $task();
        $captured = $ai->takeCaptured();

        return [
            'text' => $result['success'] ? ($captured[0]['text'] ?? null) : null,
            'error' => $result['success'] ? null : $result['error'],
            'seconds' => round(microtime(true) - $started, 1),
            'input' => $result['input_tokens'],
            'output' => $result['output_tokens'],
        ];
    }

    private function row(InputBuilder $inputs, Book $book, string $file, string $type, string $language, array $local, ?int $chars = null): array
    {
        try {
            $saved = $inputs->primaryOutput($book, $type, $file, $language);
        } catch (\RuntimeException) {
            $saved = null;
        }

        $this->line(sprintf('%s %s · %s · %s — %ss, %d توكن%s',
            $local['text'] !== null ? '<info>✓</info>' : '<error>✗</error>',
            $file, $type, $language, $local['seconds'], $local['output'],
            $local['error'] ? ' — ' . $local['error'] : ''));

        return [
            'file' => $file, 'type' => $type, 'language' => $language, 'chars' => $chars,
            'local' => $local['text'], 'error' => $local['error'], 'saved' => $saved,
            'seconds' => $local['seconds'], 'input' => $local['input'], 'output' => $local['output'],
        ];
    }
}
