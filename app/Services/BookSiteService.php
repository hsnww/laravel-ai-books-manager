<?php

namespace App\Services;

use App\Models\BlogArticle;
use App\Models\Book;
use App\Models\BookInfo;
use App\Models\EnhancedText;
use App\Models\FormattingImprovedText;
use App\Models\SummarizedText;
use App\Models\TranslatedText;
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
        'id' => 'Indonesian',
    ];

    private const NATIVE_NAMES = [
        'Arabic' => 'العربية', 'English' => 'English', 'French' => 'Français', 'Spanish' => 'Español',
        'German' => 'Deutsch', 'Italian' => 'Italiano', 'Portuguese' => 'Português', 'Russian' => 'Русский',
        'Chinese' => '中文', 'Japanese' => '日本語', 'Korean' => '한국어', 'Turkish' => 'Türkçe',
        'Persian' => 'فارسی', 'Urdu' => 'اردو', 'Hindi' => 'हिन्दी', 'Bengali' => 'বাংলা',
        'Indonesian' => 'Bahasa Indonesia',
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

    /** كل اللغات المعروفة: الاسم ← الاسم بلغته (لاختيار لغة الغلاف وغيره) */
    public function knownLanguages(): array
    {
        return self::NATIVE_NAMES;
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
        $visible = $this->textVisible($book);

        // كل لغة لها محتوى منشور: ملخصات أو نقاط فصول، ونص محسّن أو مترجم إن كان النص مرئيًا
        $languages = SummarizedText::where('book_id', $book->id)->distinct()->pluck('target_language')
            ->merge(FormattingImprovedText::where('book_id', $book->id)->distinct()->pluck('target_language'))
            ->when($visible, fn ($c) => $c
                ->merge(EnhancedText::where('book_id', $book->id)->distinct()->pluck('target_language'))
                ->merge(TranslatedText::where('book_id', $book->id)->distinct()->pluck('target_language')))
            ->map(fn ($l) => $this->normalizeLanguage($l))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $own = $this->normalizeLanguage($book->book_language);

        // كتاب استُخرج نصه ولم يُحسَّن بعد: يُقرأ بلغته الأصلية من النصوص المستخرجة
        if ($visible && $own && ! $languages->contains($own) && $this->extractedFiles($book) !== []) {
            $languages->push($own);
        }

        return $languages->sortBy(fn ($l) => $l === $own ? 0 : 1)->values();
    }

    /**
     * هل يرى المستخدم الحالي النص الكامل لهذا الكتاب؟
     * للعامة: فقط إن كان ملكًا عامًا أو بإذن. لمن يدير الكتب: دائمًا (بشارة "خاص" في الصفحة).
     * خريطة الموقع والطلبات بلا مستخدم ترى ما يراه الزائر.
     */
    public function textVisible(Book $book): bool
    {
        // المحمي: لرافعه والمدير العام فقط
        return $book->textVisibleTo(auth()->user());
    }

    /** النص ظاهر للمستخدم الحالي لكنه ليس منشورًا للعامة */
    public function privateView(Book $book): bool
    {
        return ! $book->fullTextPublic() && $this->textVisible($book);
    }

    /** أفضل صفحة لعنصر من الفهرس: نص الفصل إن كان مرئيًا، وإلا ملخصه، وإلا نقاطه */
    public function entryUrl(Book $book, string $language, object $chapter): ?string
    {
        return match (true) {
            $chapter->has_text => $this->url($book, $language, 'chapter', $chapter),
            $chapter->has_summary => $this->url($book, $language, 'summary', $chapter),
            $chapter->has_key_points => $this->url($book, $language, 'key_point', $chapter),
            default => null,
        };
    }

    /**
     * ملفات النص المعتمدة للكتاب (extracted_texts/{book}/*.txt) مرتبة بالاسم.
     *
     * @return array<int, string> مسارات كاملة
     */
    public function extractedFiles(Book $book): array
    {
        $files = glob(Storage::disk('books')->path("extracted_texts/{$book->book_identify}/*.txt")) ?: [];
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

    /** أهم نقاط الكتاب كاملًا (ملف مدمج)، إن وُجدت بهذه اللغة */
    public function bookKeyPoints(Book $book, string $language): ?FormattingImprovedText
    {
        return FormattingImprovedText::where('book_id', $book->id)
            ->where('target_language', $language)
            ->where('original_file', 'like', 'merged_files_%')
            ->latest('id')
            ->first();
    }

    // ---------------------------------------------------------------------
    // الروابط
    // ---------------------------------------------------------------------

    /** يجد الكتاب بالـ slug أو بالمعرّف الداخلي (الروابط القديمة) */
    public function findBook(string $key): ?Book
    {
        $book = Book::with('bookInfos')
            ->where(fn ($q) => $q->where('slug', $key)->orWhere('book_identify', $key))
            ->first();

        // الكتاب المخفي غير موجود للزوار (404)، ويراه المدير
        return $book?->visibleToViewer() ? $book : null;
    }

    /**
     * يعطي الكتاب slug مقروءًا من عنوانه (مرة واحدة، ثم يبقى ثابتًا حتى لا تنكسر الروابط).
     * يُعدَّل يدويًا من لوحة الإدارة إن لزم.
     */
    public function ensureSlug(Book $book): string
    {
        if ($book->slug) {
            return $book->slug;
        }

        $title = $this->info($book, $this->normalizeLanguage($book->book_language))?->title;
        $base = $this->slugify($title, 60) ?: $book->book_identify;
        $slug = $base;

        $taken = fn (string $s) => Book::where('id', '!=', $book->id)
            ->where(fn ($q) => $q->where('slug', $s)->orWhere('book_identify', $s))
            ->exists();

        for ($i = 2; $taken($slug); $i++) {
            $slug = "{$base}-{$i}";
        }

        // دون لمس updated_at: تعيين الرابط ليس تعديلًا على محتوى الكتاب
        DB::table('books')->where('id', $book->id)->update(['slug' => $slug]);
        $book->slug = $slug;

        return $slug;
    }

    /**
     * جزء رابط مقروء يحافظ على الحروف العربية وغيرها: "باب الأسد والثور" ← "باب-الأسد-والثور".
     * يحذف التشكيل والتطويل وعلامات الترقيم.
     */
    public function slugify(?string $text, int $max = 70): string
    {
        $text = mb_strtolower(trim((string) $text));
        $text = preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u', '', $text);
        $text = trim(preg_replace('/[^\p{L}\p{N}]+/u', '-', $text), '-');

        if (mb_strlen($text) > $max) {
            $cut = mb_substr($text, 0, $max);
            $text = rtrim(preg_replace('/-[^-]*$/u', '', $cut) ?: $cut, '-');
        }

        return $text;
    }

    /**
     * رابط أي صفحة من موقع الكتاب. مصدر واحد للروابط تستخدمه الصفحات وخريطة الموقع.
     *
     * @param  string  $page  book|chapter|summaries|summary|key_points|key_point|articles|article
     * @param  object|null  $item  الفصل (number, title) أو المقال (id, title)
     */
    public function url(Book $book, string $language, string $page, ?object $item = null): string
    {
        $base = [$book->siteKey(), $this->slug($language)];
        $slug = $item ? ($this->slugify($item->title) ?: null) : null;

        return match ($page) {
            'book' => route('books.site.home', $base),
            'chapter' => route('books.site.chapter', [...$base, $item->number, $slug]),
            'summaries' => route('books.site.summary', $base),
            'summary' => route('books.site.summary.item', [...$base, $item->number, $slug]),
            'key_points' => route('books.site.key-points', $base),
            'key_point' => route('books.site.key-points.item', [...$base, $item->number, $slug]),
            'articles' => route('books.site.articles', $base),
            'reading_guide' => route('books.site.reading-guide', $base),
            'glossary' => route('books.site.glossary', $base),
            'article' => route('books.site.article', [...$base, $item->id, $slug]),
        };
    }

    /** رمز اللغة لـ hreflang و lang: "Arabic" ← "ar" */
    public function code(string $language): string
    {
        return array_search($language, self::LANGUAGE_CODES, true) ?: Str::lower(Str::substr($language, 0, 2));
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
        return $this->build($book, $language, true);
    }

    /**
     * مثل chapters() لكن بلا نصوص (أرقام وعناوين وما يتوفر لكل فصل فقط): خفيف لروابط اللغات وخريطة الموقع.
     *
     * @return Collection<int, object>
     */
    /** يفرّغ فصول الكتب المحفوظة في الذاكرة (خريطة الموقع تمر على كل الكتب في طلب واحد) */
    public function forgetMemo(): void
    {
        $this->chapterCache = [];
    }

    public function outline(Book $book, string $language): Collection
    {
        if (isset($this->chapterCache[$book->id . '|' . $language . '|1'])) {
            return $this->chapterCache[$book->id . '|' . $language . '|1'];
        }

        return $this->build($book, $language, false);
    }

    private function build(Book $book, string $language, bool $withText): Collection
    {
        $visible = $this->textVisible($book);
        // من يدير الكتب يرى الفصول المخفية: جزء من المفتاح حتى لا تختلط النسختان
        $manager = (bool) auth()->user()?->canManageBooks();
        $key = $book->id . '|' . $language . '|' . (int) $withText . '|' . (int) $visible . '|' . (int) $manager;

        if (isset($this->chapterCache[$key])) {
            return $this->chapterCache[$key];
        }

        $columns = fn (string $body) => $withText
            ? ['id', 'original_file', 'title', $body, 'updated_at']
            : ['id', 'original_file', 'title', 'updated_at'];

        $latest = fn (string $model, string $body, bool $skipMerged = false) => $this
            ->latestOutputs($book, $model, $columns($body), $language, $skipMerged)
            ->keyBy('original_file');

        $summaries = $latest(SummarizedText::class, 'summarized_text');
        // "ملخص على شكل نقاط" (improve_format)
        $keyPoints = $latest(FormattingImprovedText::class, 'improved_text');

        $own = $this->normalizeLanguage($book->book_language);

        // نص الفصل: المحسّن أولًا، ثم المترجم، ثم المستخرج (بلغة الكتاب الأصلية)
        $text = fn ($t, string $body) => (object) [
            'file' => $t->original_file, 'title' => $t->title, 'body' => $withText ? $t->{$body} : null,
            'has_text' => true, 'updated_at' => $t->updated_at,
        ];

        // قائمة الفصول = اتحاد كل ما يخص الكتاب: ملفات الفصول، ونصوص هذه اللغة، وملخصاتها ونقاطها.
        // (كانت تُبنى من النصوص المترجمة وحدها إن وُجد بعضها، فترجمة 5 فصول كاملة تُخفي ملخصات
        // الفصول الـ17 الأخرى بالعربية). ولكل فصل نصه إن وُجد: المحسّن، ثم المترجم، ثم الأصلي بلغته.
        $enhanced = $visible ? $latest(EnhancedText::class, 'enhanced_text') : collect();
        $translated = $visible ? $latest(TranslatedText::class, 'translated_text', true) : collect();
        $extracted = collect($this->extractedFiles($book))->keyBy(fn (string $path) => basename($path));

        $sources = $extracted->keys()
            ->merge($enhanced->keys())->merge($translated->keys())
            ->merge($summaries->keys())->merge($keyPoints->keys())
            ->reject(fn ($file) => str_starts_with((string) $file, 'merged_files_'))
            ->unique()
            ->map(function (string $file) use ($enhanced, $translated, $extracted, $text, $visible, $language, $own, $withText) {
                if ($t = $enhanced->get($file)) {
                    return $text($t, 'enhanced_text');
                }
                if ($t = $translated->get($file)) {
                    return $text($t, 'translated_text');
                }
                // نص غير منشور (كتاب محمي): لا يُقرأ الأصل أصلًا
                if ($visible && $language === $own && ($path = $extracted->get($file))) {
                    return (object) [
                        'file' => $file, 'title' => null, 'body' => $withText ? file_get_contents($path) : null,
                        'has_text' => true,
                        'updated_at' => \Illuminate\Support\Carbon::createFromTimestamp(filemtime($path)),
                    ];
                }

                // فصل بلا نص بهذه اللغة: يظهر إن كان له ملخص أو نقاط (التصفية في الأسفل)
                return (object) ['file' => $file, 'title' => null, 'body' => null, 'has_text' => false, 'updated_at' => null];
            })
            ->values();

        // فصول مخفية في كتاب منشور (مقدمة محقق حديث مثلًا): بلا نص لمن لا يدير الكتب
        if ($visible && ! auth()->user()?->canManageBooks() && $book->hidden_chapters) {
            $sources = $sources->map(function (object $s) use ($book) {
                if ($book->isChapterHidden($this->chapterNumber($s->file) ?? 0)) {
                    $s->has_text = false;
                    $s->body = null;
                }

                return $s;
            });
        }

        $chapters = $sources
            ->sortBy('file')
            ->values()
            ->map(function (object $source, int $index) use ($summaries, $keyPoints, $language, $own, $withText) {
                $summary = $summaries->get($source->file);
                $points = $keyPoints->get($source->file);

                return (object) [
                    'number' => $this->chapterNumber($source->file) ?? $index + 1,
                    'file' => $source->file,
                    'title' => $this->chapterTitle($source->title, $summary?->title ?: $points?->title, $source->file, $language === $own),
                    'has_text' => $source->has_text,
                    'body' => $source->body,
                    'has_summary' => $summary !== null,
                    'summary' => $withText ? $summary?->summarized_text : null,
                    'has_key_points' => $points !== null,
                    'key_points' => $withText ? $points?->improved_text : null,
                    // فصل بلا نص: وقت القراءة من الملخص أو النقاط
                    'words' => $withText ? $this->wordCount($source->body ?? $summary?->summarized_text ?? $points?->improved_text, $language) : 0,
                    'updated_at' => $source->updated_at,
                    'summary_updated_at' => $summary?->updated_at,
                    'key_points_updated_at' => $points?->updated_at,
                ];
            })
            // فصل بلا شيء منشور (نص مخفي ولا ملخص) لا يظهر في الفهرس
            ->filter(fn ($c) => $c->has_text || $c->has_summary || $c->has_key_points)
            ->values();

        return $this->chapterCache[$key] = $chapters;
    }

    /**
     * أحدث مخرج لكل (لغة، ملف فصل) من جدول مخرجات (ملخصات، نصوص محسّنة...): إعادة المعالجة
     * تضيف صفًا جديدًا، والمعتمد هو الأحدث. تستعمله صفحات الكتاب وفهرس البحث بالقاعدة نفسها.
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     */
    public function latestOutputs(Book $book, string $model, array $columns, ?string $language = null, bool $skipMerged = false): Collection
    {
        return $model::where('book_id', $book->id)
            ->when($language !== null, fn ($q) => $q->where('target_language', $language))
            ->when($skipMerged, fn ($q) => $q->where('original_file', 'not like', 'merged_files_%'))
            ->orderByDesc('id')
            ->get($columns)
            ->unique(fn ($row) => ($language ?? $row->target_language) . '|' . $row->original_file)
            ->values();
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

    /**
     * دليل القراءة / لمن هذا الكتاب / المصطلحات بلغة معينة: ما كُتب عن الكتاب كله أولًا، ثم الفصول بترتيبها.
     *
     * @return Collection<int, \App\Models\BookExtra>
     */
    public function extras(Book $book, string $language, string $type): Collection
    {
        return \App\Models\BookExtra::where('book_id', $book->id)
            ->where('type', $type)
            ->whereIn('language', array_unique([$language, Str::lower($language)]))
            ->get()
            ->sortBy(fn ($e) => [$e->isWholeBook() ? 0 : 1, $e->original_file])
            ->values();
    }

    /** @return Collection<int, BlogArticle> */
    public function articles(Book $book, string $language): Collection
    {
        // عناوين المقالات المولّدة قد تبدأ بعلامات Markdown ("### مقدمة: ...")
        return BlogArticle::where('book_id', $book->id)
            ->where('target_language', $language)
            ->orderBy('id')
            ->get()
            ->each(fn (BlogArticle $a) => $a->title = $this->cleanTitle($a->title));
    }

    public function stats(Book $book, string $language): array
    {
        $chapters = $this->chapters($book, $language);
        $words = $chapters->sum('words');

        return [
            'chapters' => $chapters->count(),
            'languages' => $this->languages($book)->count(),
            'summaries' => $chapters->where('has_summary', true)->count(),
            'key_points' => $chapters->where('has_key_points', true)->count(),
            'articles' => BlogArticle::where('book_id', $book->id)->where('target_language', $language)->count(),
            'words' => $words,
            'minutes' => $this->readingMinutes($chapters, $language),
        ];
    }

    /**
     * أرقام الموقع للقارئ (الصفحة الرئيسية): من الكتب المنشورة وحدها، وبمنطق الفهرس المرئي نفسه.
     * تُحسب مرة كل ساعة: الفصول تُعد من فهرس كل كتاب.
     *
     * @return array{books: int, chapters: int, languages: int, summaries: int}
     */
    public function siteTotals(): array
    {
        // المدير ورافع الكتاب يريان نصوصًا لا يراها الزائر (textVisible)، فللمسجّل أرقامه، وللزوار جميعًا أرقام واحدة
        $audience = auth()->id() ?? 'guest';

        return \Illuminate\Support\Facades\Cache::remember("site:totals:v2:{$audience}", 3600, function () {
            $books = Book::published()->get();
            $chapters = 0;
            $languages = [];
            foreach ($books as $book) {
                $bookLanguages = $this->languages($book);
                if ($bookLanguages->isNotEmpty()) {
                    $chapters += $this->outline($book, $bookLanguages->first())->count();
                }
                foreach ($bookLanguages as $language) {
                    $languages[$language] = true;
                }
            }

            return [
                // عدد الكتب كما في المكتبة: الظاهر للزوار (بغلاف ومعلومات)، والكتاب متعدد الأجزاء كتاب واحد.
                // كان عدّ كل المنشور (كل جزء كتابًا) فتقول الرئيسية 89 والمكتبة 75
                'books' => Book::listed()->oneCardPerSeries()->count(),
                'chapters' => $chapters,
                'languages' => count($languages),
                'summaries' => SummarizedText::whereIn('book_id', $books->pluck('id'))->count(),
            ];
        });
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

        // الأغلفة دفعة واحدة: بلغة الواجهة، ثم بلغة الكتاب، ثم أي غلاف
        $covers = \App\Models\BookCover::whereIn('book_id', $ids)->get()->groupBy('book_id');

        // التصنيفات، وما ثبّته المستخدم الحالي من هذه الكتب
        $books->each(fn (Book $b) => $b->relationLoaded('categories') || $b->load('categories'));
        // المؤلفون المربوطون (روابط صفحاتهم في البطاقة) باستعلام واحد
        \Illuminate\Database\Eloquent\Collection::make($books->all())->loadMissing('people');
        $pinnedIds = auth()->id()
            ? DB::table('book_pins')->where('user_id', auth()->id())->whereIn('book_id', $ids)->pluck('book_id')->flip()
            : collect();

        // الكتب متعددة الأجزاء: عدد أجزائها الظاهرة، وأغلفة الأجزاء التالية (تُرسم خلف غلاف البطاقة)
        $seriesIds = $books->pluck('series_id')->filter()->unique();
        $volumes = $seriesIds->isEmpty() ? collect() : Book::listed()->whereIn('series_id', $seriesIds)
            ->with('covers')->orderByRaw('volume_number IS NULL')->orderBy('volume_number')->orderBy('id')->get()->groupBy('series_id');

        return $books->map(function (Book $book) use ($enhanced, $summaries, $articles, $preferred, $covers, $pinnedIds, $volumes) {
            $book->setRelation('covers', $covers->get($book->id, collect()));
            $info = $this->info($book, $preferred);
            // اللغات والفصول بنفس منطق موقع الكتاب: نص محسّن، أو نص مستخرج بلغته الأصلية، أو ملخصات
            $languages = $this->languages($book);
            // العدّ من الفهرس المرئي (لا من النصوص المخزنة) حتى لا يُحسب نص غير منشور
            $chapters = $languages->isNotEmpty() ? $this->outline($book, $languages->first())->count() : 0;
            $enhanced[$book->id] = (object) ['chapters' => $chapters, 'languages' => $languages->count()];
            $language = $this->normalizeLanguage($info?->language) ?? $this->normalizeLanguage($book->book_language) ?? 'English';

            // الرابط المباشر لصفحة الكتاب باللغة التي كان /books/{كتاب} سيحوّل إليها (كما في defaultLanguage):
            // الرابط العام يحوّل تحويلًا مؤقتًا، فتعدّه Google "صفحة تتضمن إعادة توجيه" ولا تفهرسه
            if ($languages->isNotEmpty()) {
                $this->ensureSlug($book);
                $url = $this->url($book, $languages->contains($preferred) ? $preferred : $languages->first(), 'book');
            }

            return (object) [
                'book' => $book,
                'info' => $info,
                'url' => $url ?? route('books.show', $book->siteKey()),
                'direction' => $this->direction($language),
                'original_language' => $this->normalizeLanguage($book->book_language),
                'chapters' => $chapters,
                'languages' => (int) ($enhanced[$book->id]->languages ?? 0),
                'summaries' => (int) ($summaries[$book->id] ?? 0),
                'articles' => (int) ($articles[$book->id] ?? 0),
                'ready' => $chapters > 0,
                'cover' => $book->coverFor($preferred, $this->normalizeLanguage($book->book_language)),
                'categories' => $book->categories,
                'pinned' => $pinnedIds->has($book->id),
                'featured' => $book->featured_at !== null,
                'volumes' => $book->series_id ? max(1, $volumes->get($book->series_id, collect())->count()) : 1,
                'stack' => $book->series_id
                    ? $volumes->get($book->series_id, collect())->reject(fn ($v) => $v->id === $book->id)->take(2)
                        ->map(fn ($v) => $v->coverFor($preferred, $this->normalizeLanguage($v->book_language)))->filter()->values()
                    : collect(),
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

    public function chapterNumber(string $file): ?int
    {
        return preg_match('/^(\d+)_/', $file, $m) ? (int) $m[1] : null;
    }

    /** العنوان من اسم الملف: "0003_مسألة_الصفات.txt" ← "مسألة الصفات" */
    public function titleFromFile(string $file): string
    {
        $name = preg_replace(['/^\d+_/', '/\.txt$/i'], '', $file);

        return trim(str_replace('_', ' ', $name));
    }

    private function chapterTitle(?string $title, ?string $summaryTitle, string $file, bool $isOriginalLanguage): string
    {
        $title = $this->cleanTitle($title);
        $summaryTitle = $this->cleanTitle($summaryTitle);

        $isGeneric = fn (string $t) => $this->isGenericTitle($t);
        $fromFile = $this->titleFromFile($file);
        // اسم ملف بلا عنوان (untitled، part): يأتي بعد عنوان الملخص لا قبله
        $fileUsable = ! $isGeneric($fromFile) && ! preg_match('/^(untitled|part|merged files.*)$/iu', $fromFile);

        if (! $isGeneric($title)) {
            return $title;
        }

        // في لغة الكتاب الأصلية اسم الملف هو عنوان الفصل كما كتبه المؤلف
        if ($isOriginalLanguage && $fileUsable) {
            return $fromFile;
        }
        if (! $isGeneric($summaryTitle)) {
            return $summaryTitle;
        }
        if ($fileUsable) {
            return $fromFile;
        }

        $number = $this->chapterNumber($file);

        return $number !== null ? __('Chapter :n', ['n' => $number]) : $fromFile;
    }

    /** عنوان فارغ، أو رموز وعلامات فقط ("***"، "—")، أو اسم عام ("نص معالج") */
    public function isGenericTitle(?string $title): bool
    {
        $title = trim((string) $title);

        return $title === ''
            || preg_match('/^[\p{P}\p{S}\s]+$/u', $title)
            || in_array(Str::lower($title), self::GENERIC_TITLES, true);
    }

    /** يزيل بقايا Markdown من العناوين المولّدة: "## عنوان" و"**عنوان**" و"[عنوان]" */
    public function cleanTitle(?string $title): string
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
