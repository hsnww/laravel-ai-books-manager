<?php

namespace App\Services;

use App\Models\BlogArticle;
use App\Models\Book;
use App\Models\BookInfo;
use App\Models\EnhancedText;
use App\Models\SummarizedText;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * يبني "موقع الكتاب" من مخرجات المعالجة المخزّنة:
 * الفصول = النصوص المحسّنة (لكل لغة)، ومعها ملخص الفصل والمقالات ومعلومات الكتاب.
 */
class BookSiteService
{
    /** لغات تُكتب من اليمين لليسار */
    private const RTL = ['Arabic', 'Persian', 'Urdu'];

    /** لغات بلا مسافات بين الكلمات: يُحسب وقت القراءة بالحروف */
    private const CJK = ['Chinese', 'Japanese'];

    /** عناوين عامة يولّدها النموذج بدل عنوان الفصل الحقيقي */
    private const GENERIC_TITLES = ['نص معالج', 'نص محسن', 'processed text', 'enhanced text'];

    private const LANGUAGE_CODES = [
        'ar' => 'Arabic', 'en' => 'English', 'fr' => 'French', 'es' => 'Spanish',
        'de' => 'German', 'it' => 'Italian', 'pt' => 'Portuguese', 'ru' => 'Russian',
        'zh' => 'Chinese', 'ja' => 'Japanese', 'ko' => 'Korean', 'tr' => 'Turkish',
        'fa' => 'Persian', 'ur' => 'Urdu', 'hi' => 'Hindi', 'bn' => 'Bengali',
    ];

    private const NATIVE_NAMES = [
        'Arabic' => 'العربية', 'English' => 'English', 'French' => 'Français', 'Spanish' => 'Español',
        'German' => 'Deutsch', 'Italian' => 'Italiano', 'Portuguese' => 'Português', 'Russian' => 'Русский',
        'Chinese' => '中文', 'Japanese' => '日本語', 'Korean' => '한국어', 'Turkish' => 'Türkçe',
        'Persian' => 'فارسی', 'Urdu' => 'اردو', 'Hindi' => 'हिन्दी', 'Bengali' => 'বাংলা',
    ];

    /** @var array<string, Collection> */
    private array $chapterCache = [];

    // ---------------------------------------------------------------------
    // اللغات
    // ---------------------------------------------------------------------

    /** "ar" أو "arabic" أو "Arabic" ← "Arabic" */
    public function normalizeLanguage(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = trim($value);

        return self::LANGUAGE_CODES[strtolower($value)] ?? Str::ucfirst(Str::lower($value));
    }

    public function slug(string $language): string
    {
        return Str::lower($language);
    }

    public function nativeName(string $language): string
    {
        return self::NATIVE_NAMES[$language] ?? $language;
    }

    public function isRtl(string $language): bool
    {
        return in_array($language, self::RTL, true);
    }

    public function direction(string $language): string
    {
        return $this->isRtl($language) ? 'rtl' : 'ltr';
    }

    /** لغة الواجهة المناسبة للغة المحتوى (الترجمات المتوفرة: ar و en) */
    public function interfaceLocale(string $language): string
    {
        return $language === 'Arabic' ? 'ar' : 'en';
    }

    /**
     * لغات المحتوى المتاحة للكتاب (التي لها فصول)، ولغة الكتاب الأصلية أولًا.
     *
     * @return Collection<int, string>
     */
    public function languages(Book $book): Collection
    {
        // كل لغة لها محتوى: نصوص محسّنة أو ملخصات فصول (لغة بملخصات فقط تُقرأ ملخصاتها)
        $languages = EnhancedText::where('book_id', $book->id)->distinct()->pluck('target_language')
            ->merge(SummarizedText::where('book_id', $book->id)->distinct()->pluck('target_language'))
            ->map(fn ($l) => $this->normalizeLanguage($l))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $own = $this->normalizeLanguage($book->book_language);

        // كتاب استُخرج نصه ولم يُحسَّن بعد: يُقرأ بلغته الأصلية من النصوص المستخرجة
        if ($own && ! $languages->contains($own) && $this->extractedFiles($book) !== []) {
            $languages->push($own);
        }

        return $languages->sortBy(fn ($l) => $l === $own ? 0 : 1)->values();
    }

    /**
     * ملفات النص المعتمدة للكتاب (extracted_texts/{book}/*.txt) مرتبة بالاسم.
     *
     * @return array<int, string> مسارات كاملة
     */
    public function extractedFiles(Book $book): array
    {
        $files = glob(Storage::disk('public')->path("extracted_texts/{$book->book_identify}/*.txt")) ?: [];
        sort($files);

        return $files;
    }

    /** ملخص الكتاب كاملًا (معالجة "ملف واحد مدمج")، إن وُجد بهذه اللغة */
    public function bookSummary(Book $book, string $language): ?SummarizedText
    {
        return SummarizedText::where('book_id', $book->id)
            ->where('target_language', $language)
            ->where('original_file', 'like', 'merged_files_%')
            ->latest('id')
            ->first();
    }

    /** يحوّل slug من الرابط إلى لغة متاحة، أو null */
    public function resolveLanguage(Book $book, string $slug): ?string
    {
        return $this->languages($book)->first(fn ($l) => $this->slug($l) === Str::lower($slug));
    }

    /** اللغة الافتراضية عند فتح الكتاب: لغة الواجهة الحالية إن توفرت، ثم لغة الكتاب */
    public function defaultLanguage(Book $book, string $locale): ?string
    {
        $languages = $this->languages($book);
        $preferred = self::LANGUAGE_CODES[$locale] ?? null;

        return $languages->contains($preferred) ? $preferred : $languages->first();
    }

    // ---------------------------------------------------------------------
    // الفصول
    // ---------------------------------------------------------------------

    /**
     * فصول الكتاب بلغة معينة، مرتبة حسب ملف المصدر.
     * رقم الفصل مأخوذ من بادئة الملف (0003_...) ليبقى ثابتًا بين اللغات.
     *
     * @return Collection<int, object>
     */
    public function chapters(Book $book, string $language): Collection
    {
        $key = $book->id . '|' . $language;

        if (isset($this->chapterCache[$key])) {
            return $this->chapterCache[$key];
        }

        $summaries = SummarizedText::where('book_id', $book->id)
            ->where('target_language', $language)
            ->orderByDesc('id')
            ->get(['id', 'original_file', 'title', 'summarized_text'])
            ->unique('original_file')
            ->keyBy('original_file');

        $own = $this->normalizeLanguage($book->book_language);

        $sources = EnhancedText::where('book_id', $book->id)
            ->where('target_language', $language)
            ->orderByDesc('id')
            ->get(['id', 'original_file', 'title', 'enhanced_text', 'updated_at'])
            ->unique('original_file')
            ->map(fn (EnhancedText $t) => (object) [
                'file' => $t->original_file, 'title' => $t->title, 'body' => $t->enhanced_text, 'updated_at' => $t->updated_at,
            ]);

        // لا نصوص محسّنة بلغة الكتاب الأصلية: نعرض النص المستخرج المعتمد لكل فصل
        if ($sources->isEmpty() && $language === $own) {
            $sources = collect($this->extractedFiles($book))->map(fn (string $path) => (object) [
                'file' => basename($path), 'title' => null, 'body' => file_get_contents($path),
                'updated_at' => \Illuminate\Support\Carbon::createFromTimestamp(filemtime($path)),
            ]);
        }

        // لغة أخرى بلا نص كامل لكن لها ملخصات فصول: الفصل = ملخصه (body فارغ)
        if ($sources->isEmpty()) {
            $sources = $summaries
                ->reject(fn ($s) => str_starts_with($s->original_file, 'merged_files_'))
                ->map(fn ($s) => (object) ['file' => $s->original_file, 'title' => null, 'body' => null, 'updated_at' => null])
                ->values();
        }

        $chapters = $sources
            ->sortBy('file')
            ->values()
            ->map(function (object $text, int $index) use ($summaries, $language, $own) {
                $summary = $summaries->get($text->file);

                return (object) [
                    'number' => $this->chapterNumber($text->file) ?? $index + 1,
                    'file' => $text->file,
                    'title' => $this->chapterTitle($text->title, $summary?->title, $text->file, $language === $own),
                    'body' => $text->body,
                    'summary' => $summary?->summarized_text,
                    // فصل بملخص فقط: وقت القراءة من الملخص
                    'words' => $this->wordCount($text->body ?? $summary?->summarized_text, $language),
                    'updated_at' => $text->updated_at,
                ];
            });

        return $this->chapterCache[$key] = $chapters;
    }

    public function chapter(Book $book, string $language, int $number): ?object
    {
        return $this->chapters($book, $language)->firstWhere('number', $number);
    }

    // ---------------------------------------------------------------------
    // معلومات وإحصائيات
    // ---------------------------------------------------------------------

    /** معلومات الكتاب بلغة معينة، ثم بلغة الكتاب، ثم أي لغة */
    public function info(Book $book, ?string $language): ?BookInfo
    {
        $infos = $book->relationLoaded('bookInfos') ? $book->bookInfos : $book->bookInfos()->get();
        $own = $this->normalizeLanguage($book->book_language);

        return $infos->first(fn ($i) => $this->normalizeLanguage($i->language) === $language)
            ?? $infos->first(fn ($i) => $this->normalizeLanguage($i->language) === $own)
            ?? $infos->first();
    }

    /** @return Collection<int, BlogArticle> */
    public function articles(Book $book, string $language): Collection
    {
        return BlogArticle::where('book_id', $book->id)
            ->where('target_language', $language)
            ->orderBy('id')
            ->get();
    }

    public function stats(Book $book, string $language): array
    {
        $chapters = $this->chapters($book, $language);
        $words = $chapters->sum('words');

        return [
            'chapters' => $chapters->count(),
            'languages' => $this->languages($book)->count(),
            'summaries' => $chapters->whereNotNull('summary')->count(),
            'articles' => BlogArticle::where('book_id', $book->id)->where('target_language', $language)->count(),
            'words' => $words,
            'minutes' => $this->readingMinutes($chapters, $language),
        ];
    }

    /**
     * بطاقات المكتبة: معلومات الكتاب بلغة الواجهة + إحصائيات مجمّعة باستعلامات قليلة.
     *
     * @param  iterable<Book>  $books
     * @return Collection<int, object>
     */
    public function cards(iterable $books, string $locale): Collection
    {
        $books = collect($books);
        $ids = $books->pluck('id');
        $preferred = self::LANGUAGE_CODES[$locale] ?? 'English';

        $enhanced = EnhancedText::whereIn('book_id', $ids)
            ->select('book_id', DB::raw('COUNT(DISTINCT original_file) AS chapters'), DB::raw('COUNT(DISTINCT target_language) AS languages'))
            ->groupBy('book_id')->get()->keyBy('book_id');

        $summaries = SummarizedText::whereIn('book_id', $ids)
            ->select('book_id', DB::raw('COUNT(*) AS n'))->groupBy('book_id')->pluck('n', 'book_id');

        $articles = BlogArticle::whereIn('book_id', $ids)
            ->select('book_id', DB::raw('COUNT(*) AS n'))->groupBy('book_id')->pluck('n', 'book_id');

        return $books->map(function (Book $book) use ($enhanced, $summaries, $articles, $preferred) {
            $info = $this->info($book, $preferred);
            // اللغات والفصول بنفس منطق موقع الكتاب: نص محسّن، أو نص مستخرج بلغته الأصلية، أو ملخصات
            $languages = $this->languages($book);
            $chapters = (int) ($enhanced[$book->id]->chapters ?? 0);
            if ($chapters === 0 && $languages->isNotEmpty()) {
                $chapters = $this->chapters($book, $languages->first())->count();
            }
            $enhanced[$book->id] = (object) ['chapters' => $chapters, 'languages' => $languages->count()];
            $language = $this->normalizeLanguage($info?->language) ?? $this->normalizeLanguage($book->book_language) ?? 'English';

            return (object) [
                'book' => $book,
                'info' => $info,
                'direction' => $this->direction($language),
                'original_language' => $this->normalizeLanguage($book->book_language),
                'chapters' => $chapters,
                'languages' => (int) ($enhanced[$book->id]->languages ?? 0),
                'summaries' => (int) ($summaries[$book->id] ?? 0),
                'articles' => (int) ($articles[$book->id] ?? 0),
                'ready' => $chapters > 0,
            ];
        });
    }

    // ---------------------------------------------------------------------
    // عرض النص
    // ---------------------------------------------------------------------

    /**
     * يحوّل نص النموذج إلى HTML آمن.
     * النصوص فقرات مفصولة بسطر واحد مع Markdown خفيف أحيانًا؛ نجعل كل سطر فقرة.
     */
    public function render(?string $text): string
    {
        if ($text === null || trim($text) === '') {
            return '';
        }

        $text = str_replace(["\r\n", "\r"], "\n", $text);
        // سطر مفرد بين فقرتين ← فقرة مستقلة (دون المساس بعناصر القوائم المتتالية)
        $text = preg_replace('/(?<!\n)\n(?!\n|\s*[-*+]\s|\s*\d+\.\s)/u', "\n\n", $text);

        return Str::markdown($text, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }

    /** نص عادي مختصر (Blade يتولى الهروب، لذا نفك كيانات HTML التي يولدها Markdown) */
    public function excerpt(?string $text, int $length = 180): string
    {
        $html = Str::markdown((string) $text, ['html_input' => 'strip']);
        $plain = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return Str::limit(trim(preg_replace('/\s+/u', ' ', $plain)), $length);
    }

    // ---------------------------------------------------------------------
    // أدوات داخلية
    // ---------------------------------------------------------------------

    private function chapterNumber(string $file): ?int
    {
        return preg_match('/^(\d+)_/', $file, $m) ? (int) $m[1] : null;
    }

    /** العنوان من اسم الملف: "0003_مسألة_الصفات.txt" ← "مسألة الصفات" */
    private function titleFromFile(string $file): string
    {
        $name = preg_replace(['/^\d+_/', '/\.txt$/i'], '', $file);

        return trim(str_replace('_', ' ', $name));
    }

    private function chapterTitle(?string $title, ?string $summaryTitle, string $file, bool $isOriginalLanguage): string
    {
        $title = $this->cleanTitle($title);
        $summaryTitle = $this->cleanTitle($summaryTitle);

        $isGeneric = fn (string $t) => $t === '' || in_array(Str::lower($t), self::GENERIC_TITLES, true);

        if (! $isGeneric($title)) {
            return $title;
        }

        // في لغة الكتاب الأصلية اسم الملف هو عنوان الفصل كما كتبه المؤلف
        if ($isOriginalLanguage) {
            return $this->titleFromFile($file);
        }

        return $isGeneric($summaryTitle) ? $this->titleFromFile($file) : $summaryTitle;
    }

    /** يزيل بقايا Markdown من العناوين المولّدة: "## عنوان" و"**عنوان**" و"[عنوان]" */
    private function cleanTitle(?string $title): string
    {
        $title = trim((string) $title);
        $title = preg_replace('/^#{1,6}\s*/u', '', $title);
        $title = trim(str_replace(['**', '__'], '', $title));

        // أقواس معقوفة تحيط بالعنوان كاملًا فقط (لا التي داخل النص)
        if (preg_match('/^\[([^\[\]]+)\]$/u', $title, $m)) {
            $title = trim($m[1]);
        }

        return $title;
    }

    private function wordCount(?string $text, string $language): int
    {
        $text = trim((string) $text);

        if ($text === '') {
            return 0;
        }

        if (in_array($language, self::CJK, true)) {
            return mb_strlen(preg_replace('/\s+/u', '', $text));
        }

        return count(preg_split('/\s+/u', $text));
    }

    private function readingMinutes(Collection $chapters, string $language): int
    {
        // كلمات/حروف في الدقيقة: تقدير قراءة متأنية
        $perMinute = in_array($language, self::CJK, true) ? 400 : 200;

        return (int) max(1, ceil($chapters->sum('words') / $perMinute));
    }
}
