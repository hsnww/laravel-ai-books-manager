<?php

namespace App\Services;

use App\Models\Book;
use App\Models\SeoMeta;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * بيانات محركات البحث لصفحات موقع الكتاب.
 * كل قيمة تُولَّد من المحتوى تلقائيًا، وما يُحفظ في seo_metas (من لوحة الإدارة) يتقدّم عليها.
 */
class SeoService
{
    /** حد Google العملي لعرض الوصف في النتائج */
    private const DESCRIPTION_LENGTH = 160;

    /** ما تعرضه نتائج البحث من العنوان تقريبًا */
    private const TITLE_LENGTH = 60;

    /** @var array<string, Collection<string, SeoMeta>> */
    private array $overrides = [];

    public function __construct(private BookSiteService $site)
    {
    }

    /**
     * @param  array{
     *     title: string,
     *     description?: ?string,
     *     keywords?: array<int, ?string>,
     *     type?: string,
     *     canonical?: ?string,
     *     alternates?: array<string, string>,
     *     breadcrumbs?: array<int, array{0: string, 1: string}>,
     *     schema?: array<string, mixed>,
     *     noindex?: bool,
     *     published?: mixed,
     *     modified?: mixed,
     * }  $page
     */
    public function page(Book $book, string $language, string $type, string $key, array $page): object
    {
        $override = $this->override($book, $language, $type, $key);

        // عنوان كتبه المحرر يبقى كما هو؛ المولَّد يُكمَّل باسم المؤلف واسم الموقع
        $title = $this->clean($override?->title) ?: $this->completeTitle($book, $language, $this->clean($page['title']));
        $description = $this->clean($override?->description) ?: $this->clean($page['description'] ?? '');
        $keywords = $this->clean($override?->keywords)
            ?: collect($page['keywords'] ?? [])->map(fn ($k) => $this->clean($k))
                // كلمة بلا حروف ("---" مثلًا) ليست كلمة مفتاحية
                ->filter(fn ($k) => preg_match('/\p{L}/u', $k))->unique()->take(8)
                ->implode($language === 'Arabic' ? '، ' : ', ');

        $canonical = $page['canonical'] ?? url()->current();
        // hreflang يفيد فقط إن وُجدت للصفحة نسختان أو أكثر
        $alternates = count($page['alternates'] ?? []) > 1 ? $page['alternates'] : [];
        $code = $this->site->code($language);

        $cover = $book->coverFor($language, $this->site->normalizeLanguage($book->book_language));
        $main = $page['schema'] ?? null;
        if ($main && $cover && ! isset($main['image'])) {
            $main['image'] = $cover->url();
        }

        $schema = array_filter([
            $main,
            $this->breadcrumbSchema($page['breadcrumbs'] ?? []),
        ]);

        return (object) [
            'title' => $title,
            'image' => $cover?->url(),
            'description' => $this->limit($description),
            'keywords' => $keywords,
            'canonical' => $canonical,
            'robots' => ($override?->noindex || ($page['noindex'] ?? false)) ? 'noindex, follow' : 'index, follow',
            'type' => $page['type'] ?? 'website',
            'lang' => $code,
            'locale' => $this->ogLocale($code),
            // hreflang: نسخ الصفحة نفسها بلغات أخرى + x-default (لغة الكتاب الأصلية)
            'alternates' => $alternates,
            'xDefault' => $alternates[$this->site->code($this->site->normalizeLanguage($book->book_language) ?? $language)] ?? null,
            'published' => $page['published'] ?? null,
            'modified' => $page['modified'] ?? null,
            'schema' => $schema,
        ];
    }

    /**
     * عناوين الصفحات كانت قصيرة ("Summary of the book Hamlet"، 26 حرفًا) وBing يعدّها ضعيفة.
     * يُضاف اسم المؤلف (كلمة بحث شائعة) إن لم يكن في العنوان، ثم اسم الموقع، كلٌّ ما دام العنوان
     * لا يتجاوز ~60 حرفًا (ما تعرضه نتائج البحث). العنوان الطويل أصلًا يبقى كما هو.
     */
    public function completeTitle(Book $book, string $language, string $title): string
    {
        $author = $this->clean($this->site->info($book, $language)?->author);
        if ($author !== '' && mb_stripos($title, $author) === false
            && mb_strlen($title) + mb_strlen($author) + 3 <= self::TITLE_LENGTH) {
            $title .= " — {$author}";
        }

        $brand = $this->brand($language);
        if ($brand !== '' && mb_stripos($title, $brand) === false
            && mb_strlen($title) + mb_strlen($brand) + 3 <= self::TITLE_LENGTH) {
            $title .= " | {$brand}";
        }

        return $title;
    }

    /** اسم الموقع القصير بلغة الصفحة: "نبراس | Nibras" ← "نبراس" */
    private function brand(string $language): string
    {
        return \App\Support\Site::shortName($language === 'Arabic' ? 'ar' : 'en');
    }

    /** هل منع المحرر فهرسة هذه الصفحة؟ (لخريطة الموقع) */
    public function isNoindex(Book $book, string $language, string $type, string $key = ''): bool
    {
        return (bool) $this->override($book, $language, $type, $key)?->noindex;
    }

    /** وصف من نص طويل: أوله حتى 160 حرفًا، بلا كلمة مبتورة */
    public function describe(?string $text): string
    {
        // نأخذ أطول من الحاجة: ترويسة المصدر تُحذف أولًا، ثم يُقصّ الباقي
        $plain = $this->site->excerpt($text, self::DESCRIPTION_LENGTH * 4);

        return $this->limit($this->withoutSourceHeader($plain));
    }

    /**
     * فصول الكتب الروسية المستوردة تبدأ بترويسة الموقع المصدر:
     * "الصفحة 17 Книги автора: … Онлайн книга «…» − 🔢 Страница 📃 Cтраница 17".
     * تُحذف من أول الوصف فقط (نص الفصل لا يُمس)، ولا يبقى الوصف فارغًا.
     */
    private function withoutSourceHeader(string $text): string
    {
        $clean = preg_replace(
            '/^(?:الصفحة\s+\d+\s+)?Книги автора:.{1,200}?Онлайн книга\s+«[^»]*»\s*(?:[−–-]\s*)?(?:🔢\s*Страница\s*)?(?:📃\s*)?(?:[CС]траница\s+\d+\s*)?/u',
            '',
            $text,
        );

        return trim((string) $clean) ?: $text;
    }

    /**
     * بعدد الحروف لا بعرضها: Str::limit يحسب الحرف الصيني أو الياباني أو الكوري حرفين،
     * فكانت أوصاف هذه اللغات نحو 80 حرفًا ويعدّها Bing قصيرة.
     */
    private function limit(string $text): string
    {
        if (mb_strlen($text) <= self::DESCRIPTION_LENGTH) {
            return $text;
        }

        $cut = mb_substr($text, 0, self::DESCRIPTION_LENGTH - 1);
        // إن وقع القص داخل كلمة نرجع إلى آخر مسافة قريبة (لغات بلا مسافات: تُقص حيث هي)
        if (mb_substr($text, self::DESCRIPTION_LENGTH - 1, 1) !== ' ') {
            $space = mb_strrpos($cut, ' ');
            if ($space !== false && $space >= self::DESCRIPTION_LENGTH - 40) {
                $cut = mb_substr($cut, 0, $space);
            }
        }

        return rtrim($cut, ' .,:;') . '…';
    }

    /** @param array<int, array{0: string, 1: string}> $items [الاسم، الرابط] */
    private function breadcrumbSchema(array $items): ?array
    {
        if (count($items) < 2) {
            return null;
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($items)->values()->map(fn ($item, $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $item[0],
                'item' => $item[1],
            ])->all(),
        ];
    }

    /** يفرّغ إعدادات SEO المحفوظة في الذاكرة (خريطة الموقع تمر على كل الكتب في طلب واحد) */
    public function forgetMemo(): void
    {
        $this->overrides = [];
    }

    private function override(Book $book, string $language, string $type, string $key): ?SeoMeta
    {
        $cacheKey = $book->id . '|' . $language;
        $this->overrides[$cacheKey] ??= SeoMeta::where('book_id', $book->id)
            ->where('language', $language)
            ->get()
            ->keyBy(fn (SeoMeta $m) => $m->page . '|' . $m->page_key);

        return $this->overrides[$cacheKey]->get($type . '|' . $key);
    }

    private function clean(?string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', strip_tags((string) $text)));
    }

    private function ogLocale(string $code): string
    {
        return [
            'ar' => 'ar_AR', 'en' => 'en_US', 'fr' => 'fr_FR', 'es' => 'es_ES', 'de' => 'de_DE',
            'it' => 'it_IT', 'pt' => 'pt_PT', 'ru' => 'ru_RU', 'zh' => 'zh_CN', 'ja' => 'ja_JP',
            'ko' => 'ko_KR', 'tr' => 'tr_TR', 'fa' => 'fa_IR', 'ur' => 'ur_PK', 'hi' => 'hi_IN', 'bn' => 'bn_BD',
            'id' => 'id_ID',
        ][$code] ?? $code;
    }
}
