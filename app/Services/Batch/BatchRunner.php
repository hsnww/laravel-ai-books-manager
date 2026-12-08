<?php

namespace App\Services\Batch;

use App\Jobs\ProcessTaskJob;
use App\Models\ProcessingRun;
use App\Models\ProcessingTask;
use App\Services\AiProcessorService;
use Illuminate\Support\Facades\DB;

/**
 * يدير التشغيلة: يرسل المهام الجاهزة إلى الطابور، وينفذ المهمة، ويحدّث العدّادات والتكلفة.
 * المهمة جاهزة حين:
 *   - مصدرها (للترجمة) منجز أو متخطى لوجوده، أو فشل وله نسخة محفوظة من معالجة سابقة،
 *   - ولمهام "من الملخصات": انتهت كل ملخصات اللغة الأساسية في التشغيلة.
 */
class BatchRunner
{
    public function __construct(private InputBuilder $inputs)
    {
    }

    public function start(ProcessingRun $run): void
    {
        $run->update(['status' => 'running']);
        $this->advance($run);
    }

    /** بعد كل مهمة (وعند البدء): إرسال الجاهز، وإنهاء التشغيلة إن اكتملت */
    public function advance(ProcessingRun $run): void
    {
        $toDispatch = DB::transaction(function () use ($run) {
            $run = ProcessingRun::lockForUpdate()->find($run->id); // عاملان ينهيان مهمتين معًا
            $tasks = $run->tasks()->get()->keyBy('id');

            if ($run->status === 'cancelled') {
                $run->tasks()->whereIn('status', ['pending', 'queued'])->update(['status' => 'cancelled']);
                $this->refreshCounters($run);

                return [];
            }
            // موقوفة مؤقتًا: لا يُرسل شيء، وما يُعالج الآن يكمل
            if ($run->status === 'paused') {
                $this->refreshCounters($run);

                return [];
            }

            $summariesPending = $tasks->contains(fn ($t) => $t->type === 'summarize' && $t->language === $run->primary_language
                && ! $t->isFinished());

            $ready = [];
            foreach ($tasks->where('status', 'pending') as $task) {
                $source = $task->depends_on ? $tasks->get($task->depends_on) : null;
                // فشل المصدر في هذه التشغيلة ولا نسخة محفوظة منه من قبل: لا شيء يُترجم
                if ($source && in_array($source->status, ['failed', 'cancelled'], true) && ! $this->hasSavedSource($run, $task)) {
                    $task->update(['status' => 'failed', 'error' => __('The source output failed, so it could not be translated.'), 'finished_at' => now()]);
                    continue;
                }
                if ($source && ! in_array($source->status, ['done', 'skipped', 'failed', 'cancelled'], true)) {
                    continue;
                }
                if ($task->input_kind === 'summaries' && $summariesPending) {
                    continue;
                }
                // تحديث مشروط: لا تُرسل المهمة مرتين
                if (ProcessingTask::where('id', $task->id)->where('status', 'pending')->update(['status' => 'queued'])) {
                    $ready[] = $task->id;
                }
            }

            $this->refreshCounters($run);

            return $ready;
        });

        foreach ($toDispatch as $id) {
            ProcessTaskJob::dispatch($id)->onQueue(self::queueFor($run->provider));
        }
    }

    /**
     * النموذج المحلي على طابور خاص بعامل واحد: الجهاز يعالج طلبًا واحدًا في كل مرة، وانتظاره
     * (دقائق أحيانًا) لا يحجز عمّال Gemini.
     */
    public static function queueFor(?string $provider): string
    {
        return $provider === 'local' ? 'ai-local' : 'ai';
    }

    /**
     * ينفذ مهمة واحدة (يستدعيه ProcessTaskJob)
     *
     * @return array{success: bool, error: ?string, input_tokens: int, output_tokens: int, retryable: bool}
     */
    public function execute(ProcessingTask $task): array
    {
        $run = $task->run;
        $book = $run->book;
        $ai = app(AiProcessorService::class)->useProvider($run->provider);
        // مقال الكتاب يستخدم توجيه المقال نفسه، ومدخله الملخصات
        $type = $task->type === 'book_article' ? 'blog_article' : $task->type;

        try {
            if ($type === 'x_thread') {
                $ai->threadOptions($run->options['x_thread'] ?? null);
            }
            if ($task->input_kind === 'summaries' && $type === 'x_thread') {
                // تغريدة لكل فصل: الفصول الواردة فعلًا (ما له ملخص) بأرقامها
                $text = $this->inputs->summaries($book, (array) $task->input_files, $run->primary_language, numbered: true);
                preg_match_all('/^## \[(\d+)\]/mu', $text, $m);
                $ai->threadOptions(['mode' => 'per_chapter', 'chapters' => array_map('intval', $m[1])] + ($run->options['x_thread'] ?? []));

                return $ai->runTask($text, $type, $task->language, $book->book_identify, $task->original_file);
            }

            return match ($task->input_kind) {
                'chapter' => $ai->runTask($this->inputs->chapter($book, $task->original_file), $type, $task->language, $book->book_identify, $task->original_file),
                'opening' => $ai->runTask($this->inputs->opening($book, (array) $task->input_files), $type, $task->language, $book->book_identify, $task->original_file),
                'summaries' => $ai->runTask($this->inputs->summaries($book, (array) $task->input_files, $run->primary_language), $type, $task->language, $book->book_identify, $task->original_file),
                'translate_of' => $ai->translateTask(
                    $this->inputs->primaryOutput($book, $task->type, $task->original_file, $run->primary_language),
                    $type, $run->primary_language, $task->language, $book->book_identify, $task->original_file
                ),
            };
        } catch (\RuntimeException $e) {
            return ['success' => false, 'error' => $e->getMessage(), 'input_tokens' => 0, 'output_tokens' => 0, 'retryable' => false];
        }
    }

    /** يسجل نتيجة المهمة وتكلفتها، ثم يتقدم بالتشغيلة */
    public function complete(ProcessingTask $task, array $result): void
    {
        $task->update([
            'status' => $result['success'] ? 'done' : 'failed',
            'error' => $result['success'] ? null : mb_substr((string) $result['error'], 0, 1000),
            'input_tokens' => $task->input_tokens + $result['input_tokens'],
            'output_tokens' => $task->output_tokens + $result['output_tokens'],
            'cost' => $task->cost + BatchPlanner::cost($task->run->provider, $result['input_tokens'], $result['output_tokens']),
            'finished_at' => now(),
        ]);

        $this->advance($task->run);
    }

    /** إعادة المهام الفاشلة (ومهام الترجمة التي فشلت بسببها) إلى الانتظار */
    public function retry(ProcessingRun $run, ?int $taskId = null): int
    {
        $count = $run->tasks()->where('status', 'failed')->when($taskId, fn ($q) => $q->where('id', $taskId))
            // إعادة يدوية: محاولات جديدة كاملة (الحد يُحسب من محاولات المهمة)
            ->update(['status' => 'pending', 'error' => null, 'finished_at' => null, 'attempts' => 0]);
        if ($count) {
            // الموقوفة تبقى موقوفة: تُرسل المهام المعادة عند الاستئناف
            $run->update(['status' => $run->status === 'paused' ? 'paused' : 'running', 'finished_at' => null]);
            $this->advance($run);
        }

        return $count;
    }

    /**
     * إيقاف مؤقت: لا تُرسل مهام جديدة، والمرسلة إلى الطابور تعود إلى الانتظار حين يصلها العامل
     * (ProcessTaskJob)، وما يُعالج الآن يكمل. لا شيء يُحذف.
     */
    public function pause(ProcessingRun $run): bool
    {
        return (bool) ProcessingRun::whereKey($run->id)->whereIn('status', ['queued', 'running'])->update(['status' => 'paused']);
    }

    /** استئناف الموقوفة: ترسل ما ينتظر من حيث توقفت */
    public function resume(ProcessingRun $run): bool
    {
        if (! ProcessingRun::whereKey($run->id)->where('status', 'paused')->update(['status' => 'running', 'finished_at' => null])) {
            return false;
        }
        $this->advance($run->fresh());

        return true;
    }

    public function cancel(ProcessingRun $run): void
    {
        $run->update(['status' => 'cancelled']);
        $this->advance($run);
    }

    /** للمهمة المترجمة: مُخرج أساسي محفوظ من معالجة سابقة (فتُترجم منه وإن فشلت إعادة توليده الآن) */
    private function hasSavedSource(ProcessingRun $run, ProcessingTask $task): bool
    {
        if ($task->input_kind !== 'translate_of') {
            return false;
        }
        try {
            $this->inputs->primaryOutput($run->book, $task->type, $task->original_file, $run->primary_language);

            return true;
        } catch (\RuntimeException) {
            return false;
        }
    }

    private function refreshCounters(ProcessingRun $run): void
    {
        $stats = $run->tasks()->selectRaw('status, COUNT(*) n, SUM(input_tokens) i, SUM(output_tokens) o, SUM(cost) c')
            ->groupBy('status')->get()->keyBy('status');
        $active = collect(['pending', 'queued', 'processing'])->sum(fn ($s) => (int) ($stats[$s]->n ?? 0));

        $run->fill([
            'tasks_done' => (int) ($stats['done']->n ?? 0),
            'tasks_failed' => (int) ($stats['failed']->n ?? 0),
            'tasks_skipped' => (int) ($stats['skipped']->n ?? 0),
            'input_tokens' => (int) $stats->sum('i'),
            'output_tokens' => (int) $stats->sum('o'),
            'actual_cost' => (float) $stats->sum('c'),
        ]);
        if ($active === 0 && $run->status !== 'cancelled') {
            $run->status = 'done';
            $run->finished_at ??= now();
        } elseif ($active === 0 && $run->status === 'cancelled') {
            $run->finished_at ??= now();
        }
        $run->save();
    }
}
