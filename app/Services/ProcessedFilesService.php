<?php

namespace App\Services;

use App\Models\BlogArticle;
use App\Models\Book;
use App\Models\BookExtra;
use App\Models\EnhancedText;
use App\Models\FormattingImprovedText;
use App\Models\ProcessingHistory;
use App\Models\SummarizedText;
use App\Models\TranslatedText;

/**
 * ما سبقت معالجته من ملفات الكتاب: لكل ملف، أنواع المعالجة ولغاتها.
 * المصدر هو المخرجات المحفوظة نفسها (لا سجل منفصل)، فما يظهر "معالجًا" له ناتج موجود فعلًا.
 *
 * المعالجة المدمجة (مقال، معلومات، دليل...) تُحفظ باسم "merged_files_<أسماء الملفات>"؛
 * فيُحسب كل ملف ورد اسمه فيه معالجًا، وتُعرض أيضًا على مستوى الكتاب.
 */
class ProcessedFilesService
{
    /** أنواع تعالج كل ملف وحده: يمكن تخطي ما سبق منها دون تغيير الناتج */
    public const PER_FILE_TYPES = ['enhance', 'translate', 'summarize', 'improve_format', 'x_thread', 'glossary'];

    public function __construct(private BookSiteService $site)
    {
    }

    /**
     * @return array{files: array<string, array<string, array<int, string>>>, book: array<string, array<int, string>>}
     *               files: الملف ← النوع ← اللغات؛ book: النوع ← اللغات (للمعالجة المدمجة)
     */
    public function map(Book $book): array
    {
        $rows = collect()
            ->merge($this->rows(EnhancedText::class, $book, 'enhance'))
            ->merge($this->rows(TranslatedText::class, $book, 'translate'))
            ->merge($this->rows(SummarizedText::class, $book, 'summarize'))
            ->merge($this->rows(FormattingImprovedText::class, $book, 'improve_format'))
            ->merge($this->rows(BlogArticle::class, $book, 'blog_article'))
            ->merge(BookExtra::where('book_id', $book->id)->get(['original_file', 'language', 'type'])
                ->map(fn ($r) => [$r->original_file, $r->type, $r->language]))
            // معلومات الكتاب لا تُحفظ باسم الملف، فمصدرها سجل المعالجة الناجحة
            ->merge(ProcessingHistory::where('book_id', $book->id)
                ->whereIn('processing_type', ['extract_book_info', 'extract_info'])
                ->where('processing_status', 'success')
                ->get(['original_file', 'target_language'])
                ->map(fn ($r) => [$r->original_file, 'extract_info', $r->target_language]));

        $files = [];
        $bookLevel = [];

        foreach ($rows as [$file, $type, $language]) {
            $language = $this->site->normalizeLanguage($language) ?? $language;

            if (str_starts_with((string) $file, 'merged_files_')) {
                $members = $this->filesInMerged($file);
                // مدمج من فصل واحد (اختيار "ملف واحد" لفصل) ليس معالجة للكتاب كله
                if (count($members) !== 1) {
                    $bookLevel[$type][$language] = true;
                }
                // كل ملف ورد اسمه في الاسم المدمج
                foreach ($members as $member) {
                    $files[$member][$type][$language] = true;
                }
            } else {
                $files[$file][$type][$language] = true;
            }
        }

        $flatten = fn (array $byType) => array_map(fn ($langs) => array_keys($langs), $byType);

        return [
            'files' => array_map($flatten, $files),
            'book' => $flatten($bookLevel),
        ];
    }

    /**
     * الأنواع المطلوبة التي لم تُعالج بعد لهذا الملف بهذه اللغة (من الأنواع القابلة للتخطي فقط).
     *
     * @param  array<int, string>  $types
     * @return array<int, string>
     */
    public function missingTypes(array $map, string $file, array $types, string $language): array
    {
        $language = $this->site->normalizeLanguage($language) ?? $language;

        return array_values(array_filter($types, fn ($type) => ! in_array($type, self::PER_FILE_TYPES, true)
            || ! in_array($language, $map['files'][$file][$type] ?? [], true)));
    }

    /** @return array<int, array{0: string, 1: string, 2: string}> */
    private function rows(string $model, Book $book, string $type)
    {
        return $model::where('book_id', $book->id)
            ->get(['original_file', 'target_language'])
            ->map(fn ($r) => [$r->original_file, $type, $r->target_language]);
    }

    /** "merged_files_0001_أ.txt_0002_ب.txt" ← ["0001_أ.txt", "0002_ب.txt"] */
    private function filesInMerged(string $merged): array
    {
        preg_match_all('/(\d{1,4}_.+?\.txt)(?=_\d{1,4}_|$)/u', substr($merged, strlen('merged_files_')), $m);

        return $m[1];
    }
}
