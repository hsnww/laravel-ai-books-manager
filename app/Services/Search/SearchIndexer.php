<?php

namespace App\Services\Search;

use App\Models\BlogArticle;
use App\Models\Book;
use App\Models\BookExtra;
use App\Models\BookInfo;
use App\Models\EnhancedText;
use App\Models\FormattingImprovedText;
use App\Models\SummarizedText;
use App\Models\TranslatedText;
use App\Services\BookSiteService;
use App\Support\SearchText;
use Illuminate\Support\Facades\DB;

/**
 * يبني قطع البحث (search_chunks) لكتاب: كل محتواه المنشور أو القابل للنشر.
 * الرؤية (نشر الكتاب وحقوقه) لا تُخزن هنا بل تُطبق وقت البحث، فتسري فورًا عند تغيّرها.
 */
class SearchIndexer
{
    /** طول القطعة المستهدف بالحروف */
    private const CHUNK = 1500;

    /** أنواع الإضافات التي لها صفحات عامة */
    private const EXTRAS = ['reading_guide', 'glossary'];

    public function __construct(private BookSiteService $site)
    {
    }

    /** @return int عدد القطع */
    public function indexBook(Book $book): int
    {
        $rows = [];
        $own = $this->site->normalizeLanguage($book->book_language) ?? 'Arabic';

        $add = function (string $kind, ?int $sourceId, ?string $file, ?string $language, ?string $title, ?string $text, bool $fullText = false) use (&$rows, $book) {
            $language = $this->site->normalizeLanguage($language);
            $text = SearchText::plain($text);
            if (! $language || $text === '') {
                return;
            }

            $chapter = $file ? $this->site->chapterNumber($file) : null;
            $hidden = $fullText && $chapter !== null && $book->isChapterHidden($chapter);
            $title = $this->site->cleanTitle($title) ?: ($file && ! str_starts_with($file, 'merged_files_') ? $this->site->titleFromFile($file) : '');

            foreach ($this->chunks($text) as $position => $chunk) {
                $rows[] = [
                    'book_id' => $book->id,
                    'kind' => $kind,
                    'source_id' => $sourceId,
                    'file' => $file,
                    'chapter' => $chapter,
                    'language' => $language,
                    'position' => $position,
                    'title' => mb_substr($title, 0, 500),
                    'full_text' => $fullText,
                    'hidden' => $hidden,
                    'text' => $chunk,
                    'norm' => SearchText::normalize($chunk),
                ];
            }
        };

        // النص الأصلي (ملفات الفصول) بلغة الكتاب
        foreach ($this->site->extractedFiles($book) as $path) {
            $add('original', null, basename($path), $own, null, (string) file_get_contents($path), true);
        }

        $outputs = [
            [EnhancedText::class, 'enhanced_text', 'enhanced', true, false],
            [TranslatedText::class, 'translated_text', 'translated', true, true],
            [SummarizedText::class, 'summarized_text', 'summary', false, false],
            [FormattingImprovedText::class, 'improved_text', 'key_points', false, false],
        ];
        foreach ($outputs as [$model, $body, $kind, $fullText, $skipMerged]) {
            $columns = ['id', 'original_file', 'title', 'target_language', $body];
            foreach ($this->site->latestOutputs($book, $model, $columns, null, $skipMerged) as $row) {
                $add($kind, $row->id, $row->original_file, $row->target_language, $row->title, $row->{$body}, $fullText);
            }
        }

        foreach (BlogArticle::where('book_id', $book->id)->get(['id', 'original_file', 'title', 'target_language', 'article_content']) as $article) {
            $add('article', $article->id, null, $article->target_language, $article->title, $article->article_content);
        }

        foreach (BookExtra::where('book_id', $book->id)->whereIn('type', self::EXTRAS)->get() as $extra) {
            $add($extra->type, $extra->id, $extra->original_file, $extra->language, $extra->title, $extra->content);
        }

        foreach (BookInfo::where('book_id', $book->id)->get() as $info) {
            $text = collect([$info->title, $info->subtitle ?? null, $info->author, $info->book_summary])->filter()->implode("\n\n");
            $add('info', $info->id, null, $info->language, $info->title, $text);
        }

        DB::transaction(function () use ($book, $rows) {
            DB::table('search_chunks')->where('book_id', $book->id)->delete();
            foreach (array_chunk($rows, 200) as $batch) {
                DB::table('search_chunks')->insert($batch);
            }
        });

        return count($rows);
    }

    public function forget(int $bookId): void
    {
        DB::table('search_chunks')->where('book_id', $bookId)->delete();
    }

    /**
     * يقسم النص إلى قطع نحو 1500 حرف عند حدود الفقرات؛ الفقرة الأطول تُقسم عند حدود الجمل.
     *
     * @return array<int, string>
     */
    private function chunks(string $text): array
    {
        $pieces = [];
        foreach (preg_split('/\n\s*\n|\r\n\s*\r\n/u', $text) as $paragraph) {
            $paragraph = trim(preg_replace('/\s+/u', ' ', $paragraph));
            if ($paragraph === '') {
                continue;
            }
            if (mb_strlen($paragraph) <= self::CHUNK) {
                $pieces[] = $paragraph;

                continue;
            }
            // فقرة طويلة: جمل، والجملة الأطول من القطعة تُقطع
            foreach (preg_split('/(?<=[.!?؟。…])\s+/u', $paragraph) as $sentence) {
                foreach (mb_str_split($sentence, self::CHUNK) as $part) {
                    $pieces[] = $part;
                }
            }
        }

        $chunks = [];
        $current = '';
        foreach ($pieces as $piece) {
            if ($current !== '' && mb_strlen($current) + mb_strlen($piece) + 1 > self::CHUNK) {
                $chunks[] = $current;
                $current = '';
            }
            $current = $current === '' ? $piece : $current . "\n" . $piece;
        }
        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }
}
