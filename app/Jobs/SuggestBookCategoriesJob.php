<?php

namespace App\Jobs;

use App\Models\Book;
use App\Models\Category;
use App\Models\CategorySuggestion;
use App\Services\AiProcessorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * يقترح تصنيفات لدفعة صغيرة من الكتب بطلب واحد للنموذج (العنوان والمؤلف وبداية الملخص).
 * يحفظ الاقتراح في book_category_suggestions فقط؛ لا يصل إلى تصنيفات الكتاب إلا باعتماد المدير.
 */
class SuggestBookCategoriesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** كتب كل طلب: طلب واحد لعشرة كتب أرخص وأسرع من عشرة طلبات */
    public const PER_REQUEST = 10;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public array $bookIds, public ?string $provider = null)
    {
        if ($provider === 'local') {
            $this->onQueue(\App\Services\Batch\BatchRunner::queueFor('local'));
            $this->timeout = 900;
        } else {
            $this->onQueue('ai');
        }
    }

    /** يقسّم الكتب إلى دفعات ويرسلها للطابور؛ يعيد عدد الدفعات */
    public static function dispatchFor(array $bookIds, ?string $provider = null): int
    {
        $chunks = array_chunk(array_values(array_unique(array_map('intval', $bookIds))), self::PER_REQUEST);
        foreach ($chunks as $chunk) {
            self::dispatch($chunk, $provider);
        }

        return count($chunks);
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(AiProcessorService $ai): void
    {
        $books = Book::with('bookInfos')->whereIn('id', $this->bookIds)->get();
        $categories = Category::ordered()->get();
        if ($books->isEmpty() || $categories->isEmpty()) {
            return;
        }

        $provider = $this->provider ?: $ai->defaultProvider();
        $ai->useProvider($provider);
        $result = $ai->completeLight($this->prompt($books, $categories));
        if (! ($result['success'] ?? false)) {
            throw new RuntimeException('Category suggestions: ' . ($result['error'] ?? 'unknown error'));
        }

        $slugToId = $categories->pluck('id', 'slug');
        $saved = 0;
        foreach ($this->parse((string) $result['text']) as $bookId => $slugs) {
            if (! $books->contains('id', $bookId)) {
                continue;
            }
            $ids = collect($slugs)->map(fn ($s) => $slugToId[trim((string) $s)] ?? null)->filter()->unique()->take(2)->values()->all();
            CategorySuggestion::updateOrCreate(['book_id' => $bookId], ['category_ids' => $ids, 'provider' => $provider]);
            $saved++;
        }

        Log::info("Category suggestions saved for {$saved} of {$books->count()} books ({$provider})");
    }

    private function prompt($books, $categories): string
    {
        $list = $categories->map(fn ($c) => $c->slug . ' = ' . ($c->names['ar'] ?? '') . ' / ' . ($c->names['en'] ?? $c->slug))->implode("\n");

        $entries = $books->map(function (Book $book) {
            // العربية أولًا إن وُجدت، ثم لغة الكتاب الأصلية
            $infos = $book->bookInfos->sortBy(fn ($i) => in_array(strtolower((string) $i->language), ['arabic', 'ar'], true) ? 0 : 1)->values();
            $lines = ["Book id: {$book->id}"];
            foreach ($infos->take(2) as $info) {
                $lines[] = "Title ({$info->language}): " . $info->fullTitle();
                if (trim((string) $info->author) !== '') {
                    $lines[] = "Author: {$info->author}";
                }
            }
            if ($infos->isEmpty()) {
                $lines[] = "Identifier: {$book->book_identify}";
            }
            $summary = trim((string) ($infos->first(fn ($i) => trim((string) $i->book_summary) !== '')?->book_summary ?? ''));
            if ($summary !== '') {
                $lines[] = 'Summary: ' . mb_substr(preg_replace('/\s+/u', ' ', strip_tags($summary)), 0, 600);
            }

            return implode("\n", $lines);
        })->implode("\n\n");

        return <<<PROMPT
        Classify each book below into the categories of an online library.

        Categories (slug = Arabic name / English name):
        {$list}

        Books:
        {$entries}

        Rules:
        - For each book give 1 or 2 slugs from the list above, the best fit first. Use a second slug only if the book clearly belongs to both.
        - Use only slugs from the list. If no category fits a book, give an empty list for it.
        - Judge from the title, author and summary; use what you know about the book or author when it is well known.

        Reply with JSON only, no code fences: {"books": [{"id": 123, "categories": ["slug"]}]}
        PROMPT;
    }

    /** @return array<int, array<string>> رقم الكتاب => الرموز */
    private function parse(string $text): array
    {
        $text = trim(preg_replace('/^```(?:json)?\s*|\s*```$/u', '', trim($text)));
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        $data = ($start !== false && $end !== false) ? json_decode(substr($text, $start, $end - $start + 1), true) : null;
        if (! is_array($data['books'] ?? null)) {
            throw new RuntimeException('Category suggestions: unreadable AI reply: ' . mb_substr($text, 0, 300));
        }

        $out = [];
        foreach ($data['books'] as $row) {
            if (is_array($row) && isset($row['id'])) {
                $out[(int) $row['id']] = array_values(array_filter((array) ($row['categories'] ?? []), 'is_string'));
            }
        }

        return $out;
    }
}
