<?php

namespace App\Services\Batch;

use App\Models\Book;
use App\Services\BookOutputsService;
use App\Services\BookSiteService;
use App\Services\ChapterFilesService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * مدخلات مهام المعالجة الدفعية، بأقل نص يكفي لكل نوع:
 * - chapter: نص فصل واحد.
 * - opening: بداية الكتاب (لمعلومات الكتاب و"لمن هذا الكتاب").
 * - summaries: ملخصات الفصول بالترتيب (لدليل القراءة ومقال الكتاب: الكتاب كله بعُشر حجمه).
 * - translate_of: المُخرج الأساسي المراد ترجمته.
 */
class InputBuilder
{
    /** حجم بداية الكتاب بالأحرف */
    public const OPENING_CHARS = 12000;

    /** ملف أقصر من هذا في أول الكتاب صفحة تمهيدية (غلاف، حقوق، فهرس قصير) */
    private const FRONT_MATTER_CHARS = 400;

    /** نوع المعالجة ← نوعه في جداول المخرجات (BookOutputsService::KINDS) */
    public const OUTPUT_KIND = [
        'summarize' => 'summary', 'improve_format' => 'key_points', 'translate' => 'translation',
        'enhance' => 'enhanced', 'blog_article' => 'article', 'book_article' => 'article',
        'x_thread' => 'x_thread', 'reading_guide' => 'reading_guide', 'audience' => 'audience', 'glossary' => 'glossary',
    ];

    /** أنواع مُخرجها للكتاب كله (اسم ملفها merged_files_...) */
    public const BOOK_LEVEL_TYPES = ['audience', 'reading_guide', 'book_article'];

    public function __construct(private ChapterFilesService $files, private BookSiteService $site)
    {
    }

    public function chapter(Book $book, string $file): string
    {
        $path = $this->files->directory($book->book_identify) . '/' . basename($file);
        if (! is_file($path)) {
            throw new RuntimeException(__('The file :file no longer exists. Reload the page.', ['file' => $file]));
        }

        return (string) file_get_contents($path);
    }

    /**
     * ملفات بداية الكتاب: الفصول الأولى حتى OPENING_CHARS، متخطية الصفحات التمهيدية القصيرة
     *
     * @param  array<int, string>  $chapters  الفصول المختارة بالترتيب
     * @return array<int, string>
     */
    public function openingFiles(Book $book, array $chapters): array
    {
        $picked = [];
        $total = 0;
        foreach ($chapters as $file) {
            $len = mb_strlen($this->chapter($book, $file));
            if ($picked === [] && $len < self::FRONT_MATTER_CHARS && count($chapters) > 1) {
                continue;
            }
            $picked[] = $file;
            $total += $len;
            if ($total >= self::OPENING_CHARS) {
                break;
            }
        }

        return $picked ?: array_slice($chapters, 0, 1);
    }

    public function opening(Book $book, array $files): string
    {
        $text = '';
        foreach ($files as $file) {
            $text .= "\n\n=== " . $file . " ===\n\n" . $this->chapter($book, $file);
            if (mb_strlen($text) >= self::OPENING_CHARS) {
                break;
            }
        }

        return mb_substr(trim($text), 0, self::OPENING_CHARS);
    }

    /**
     * ملخصات الفصول المحددة بلغة معينة، بالترتيب ومع عناوين الفصول.
     * numbered: رقم الفصل بين قوسين في أول عنوانه ("## [3] العنوان")، لسلسلة X التي تربط كل تغريدة بصفحة فصلها.
     */
    public function summaries(Book $book, array $files, string $language, bool $numbered = false): string
    {
        $rows = DB::table('summarized_texts')->where('book_id', $book->id)
            ->whereIn('original_file', $files)
            ->get(['original_file', 'title', 'summarized_text', 'target_language', 'id'])
            ->filter(fn ($r) => $this->site->normalizeLanguage($r->target_language) === $language)
            ->sortByDesc('id')->unique('original_file')->keyBy('original_file');

        $parts = [];
        foreach ($files as $file) {
            if ($row = $rows->get($file)) {
                $title = trim((string) $row->title) ?: preg_replace(['/^\d+_/', '/\.txt$/', '/_/'], ['', '', ' '], $file);
                $number = $numbered && preg_match('/^(\d+)_/', basename($file), $m) ? '[' . (int) $m[1] . '] ' : '';
                $parts[] = "## {$number}{$title}\n\n" . trim($row->summarized_text);
            }
        }
        if ($parts === []) {
            throw new RuntimeException(__('No chapter summaries were found in :lang.', ['lang' => $language]));
        }

        return implode("\n\n", $parts);
    }

    /** يوجد ملخص لهذا الفصل بهذه اللغة؟ */
    public function hasSummary(Book $book, string $file, string $language): bool
    {
        return DB::table('summarized_texts')->where('book_id', $book->id)->where('original_file', $file)->get(['target_language'])
            ->contains(fn ($r) => $this->site->normalizeLanguage($r->target_language) === $language);
    }

    /**
     * نص المُخرج الأساسي المراد ترجمته (أحدث سجل لهذا النوع والملف واللغة).
     * معلومات الكتاب: من سجلها الحالي (قد يكون المدير عدّله يدويًا): عنوان، مؤلف، ملخص.
     */
    public function primaryOutput(Book $book, string $type, string $file, string $language): string
    {
        if ($type === 'extract_info') {
            $info = $book->bookInfos()->get()->first(fn ($i) => $this->site->normalizeLanguage($i->language) === $language);
            if (! $info) {
                throw new RuntimeException(__('The book details in :lang were not found.', ['lang' => $language]));
            }

            return trim($info->title) . "\n" . trim((string) $info->author) . "\n" . trim((string) $info->book_summary);
        }

        [$table, $column, $langColumn, $extraType] = BookOutputsService::KINDS[self::OUTPUT_KIND[$type]];
        $find = fn ($match, $accept) => DB::table($table)->where('book_id', $book->id)->where($match)
            ->when($extraType, fn ($q) => $q->where('type', $extraType))
            ->orderByDesc('id')
            ->get([$column, $langColumn, 'title', 'original_file'])
            ->first(fn ($r) => $this->site->normalizeLanguage($r->{$langColumn}) === $language
                && trim((string) $r->{$column}) !== '' && $accept($r));
        $row = $find(fn ($q) => $q->where('original_file', $file), fn () => true);
        // مخرج الكتاب (لمن هذا الكتاب، دليل القراءة، مقال الكتاب) يُحفظ باسم الملفات التي بُني منها،
        // وقد تختلف عن ملفات هذه التشغيلة (بداية كتاب أخرى، أو أعيد تقسيم النص). التخطيط يعدّه موجودًا
        // أيًا كان اسمه (ProcessedFilesService::map)، فيُترجم من أحدثه بدل أن تفشل ترجماته كلها.
        // المدمج من فصل واحد مقال فصل لا مقال كتاب، فلا يُحسب (كما في map).
        if (! $row && in_array($type, self::BOOK_LEVEL_TYPES, true)) {
            $row = $find(fn ($q) => $q->where('original_file', 'like', 'merged_files\_%'),
                fn ($r) => substr_count((string) $r->original_file, '.txt') !== 1);
        }
        $text = $row?->{$column};

        if (trim((string) $text) === '') {
            throw new RuntimeException(__('The :lang source output to translate was not found.', ['lang' => $language]));
        }

        // العنوان محفوظ منفصلًا عن النص (يُحذف منه عند الحفظ): يُرسل معه بعلامة ثابتة ليُترجم
        // ويُحفظ عنوانًا للمترجَم (كانت العناوين المترجمة "نص معالج" فتظهر أسماء الملفات الإنجليزية)
        $title = trim((string) $row?->title);

        return self::hasRealTitle($title) ? self::TITLE_MARKER . ' ' . $title . "\n\n" . $text : $text;
    }

    /** علامة سطر العنوان في نص الترجمة (يلتقطها حفظ المخرجات عنوانًا ويحذفها من النص) */
    public const TITLE_MARKER = 'Title:';

    /** عنوان حقيقي، لا البديل العام الذي يُحفظ حين لا يجد الحفظ عنوانًا */
    public static function hasRealTitle(?string $title): bool
    {
        $title = trim((string) $title);

        return $title !== '' && ! in_array($title, ['نص معالج', 'Processed text'], true);
    }

    /** اسم الملف للمخرجات على مستوى الكتاب: العرف الحالي merged_files_ + أول ثلاثة ملفات */
    public static function mergedName(array $files): string
    {
        return mb_substr('merged_files_' . implode('_', array_slice($files, 0, 3)), 0, 255);
    }
}
