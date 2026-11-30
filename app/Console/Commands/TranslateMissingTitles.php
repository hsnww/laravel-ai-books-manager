<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Services\AiProcessorService;
use App\Services\Batch\BatchPlanner;
use App\Services\Batch\InputBuilder;
use App\Services\BookSiteService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * يترجم العناوين الناقصة ("نص معالج") في المخرجات المترجمة، من عنوان النسخة الأصلية للمُخرج نفسه
 * (الملف نفسه والنوع نفسه بلغة أخرى لها عنوان حقيقي، والعربية أولًا).
 * طلب صغير واحد لكل لغة، يترجم كل عناوينها دفعة واحدة.
 *
 *   php artisan outputs:translate-titles book6563_... --dry-run   ← ما سيُترجم وعدد الطلبات، بلا تكلفة
 *   php artisan outputs:translate-titles book6563_...             ← التنفيذ
 */
class TranslateMissingTitles extends Command
{
    protected $signature = 'outputs:translate-titles {book : معرّف الكتاب} {--dry-run : عرض ما سيُترجم دون طلبات} {--provider= : claude أو gemini}';

    protected $description = 'Translate the missing titles of translated outputs from their original-language titles';

    /** الجداول التي تُترجم مخرجاتها، مع عمود اللغة */
    private const TABLES = [
        'summarized_texts' => 'target_language',
        'formatting_improved_texts' => 'target_language',
        'blog_articles' => 'target_language',
        'book_extras' => 'language',
    ];

    public function handle(AiProcessorService $ai, BookSiteService $site): int
    {
        $book = Book::where('book_identify', $this->argument('book'))->firstOrFail();
        $provider = $this->option('provider') ?: $ai->defaultProvider();
        $ai->useProvider($provider);

        // لغة ← [مفتاح السجل ← العنوان الأصلي]
        $byLanguage = [];
        foreach (self::TABLES as $table => $langColumn) {
            $rows = DB::table($table)->where('book_id', $book->id)
                ->get(array_filter(['id', 'original_file', 'title', $langColumn, $table === 'book_extras' ? 'type' : null]));
            $groups = $rows->groupBy(fn ($r) => $r->original_file . '|' . ($r->type ?? ''));

            foreach ($groups as $group) {
                $source = $group->filter(fn ($r) => InputBuilder::hasRealTitle($r->title))
                    ->sortBy(fn ($r) => $site->normalizeLanguage($r->{$langColumn}) === 'Arabic' ? 0 : 1)->first();
                if (! $source) {
                    continue;
                }
                foreach ($group as $r) {
                    if (! InputBuilder::hasRealTitle($r->title)) {
                        $lang = $site->normalizeLanguage($r->{$langColumn}) ?? $r->{$langColumn};
                        $byLanguage[$lang]["{$table}:{$r->id}"] = trim($source->title);
                    }
                }
            }
        }

        $total = array_sum(array_map('count', $byLanguage));
        $this->info("{$total} titles in " . count($byLanguage) . ' languages → ' . count($byLanguage) . " requests ({$provider})");
        foreach ($byLanguage as $lang => $items) {
            $this->line("  {$lang}: " . count($items));
        }
        if ($this->option('dry-run') || $total === 0) {
            return self::SUCCESS;
        }

        $done = 0;
        $in = $out = 0;
        foreach ($byLanguage as $lang => $items) {
            // العناوين المتكررة (الملخص والنقاط للفصل نفسه) تُترجم مرة واحدة
            $unique = array_values(array_unique($items));
            $list = json_encode(array_combine(range(1, count($unique)), $unique), JSON_UNESCAPED_UNICODE);
            $prompt = "Translate each of these book section titles into {$lang}. Use the conventional spelling of names in {$lang}. "
                . "Reply with JSON only (no code fences): an object with the same keys and the translated titles as values.\n\n{$list}";

            $result = $ai->completeLight($prompt);
            $in += $result['input_tokens'] ?? 0;
            $out += $result['output_tokens'] ?? 0;
            if (! $result['success']) {
                $this->error("  {$lang}: " . $result['error']);
                continue;
            }
            $text = trim(preg_replace('/^```(?:json)?\s*|\s*```$/u', '', trim($result['text'])));
            $map = json_decode(substr($text, (int) strpos($text, '{'), strrpos($text, '}') - (int) strpos($text, '{') + 1), true);
            if (! is_array($map)) {
                $this->error("  {$lang}: unreadable reply");
                continue;
            }
            $translated = [];
            foreach ($unique as $i => $title) {
                if (! empty($map[(string) ($i + 1)])) {
                    $translated[$title] = mb_substr(trim($map[(string) ($i + 1)]), 0, 500);
                }
            }
            foreach ($items as $key => $title) {
                if (isset($translated[$title])) {
                    [$table, $id] = explode(':', $key);
                    DB::table($table)->where('id', (int) $id)->update(['title' => $translated[$title]]);
                    $done++;
                }
            }
            $this->line("  {$lang}: " . count($translated) . ' / ' . count($unique));
        }

        $this->info("{$done} titles updated. Tokens {$in} + {$out} ≈ $" . BatchPlanner::cost($provider, $in, $out));

        return self::SUCCESS;
    }
}
