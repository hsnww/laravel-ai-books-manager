<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Services\BookSiteService;
use App\Services\SeoService;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;

/**
 * خريطة الموقع (sitemap.xml) و robots.txt.
 *
 * كل صفحة عامة من مواقع الكتب بكل لغاتها، مع روابط hreflang بين نسخ الصفحة نفسها،
 * وتاريخ آخر تعديل من المحتوى. الصفحات الممنوعة من الفهرسة (seo_metas.noindex) لا تدخل.
 * تُخزَّن نصف ساعة، وتُمسح عند تعديل بيانات SEO.
 */
class SitemapController extends Controller
{
    public function __construct(private BookSiteService $site, private SeoService $seo)
    {
    }

    /** علامة حداثة الملفات: تُمسح عند إخفاء كتاب أو تغيير غلاف أو إعدادات SEO فتُبنى الخريطة من جديد */
    public const FRESH_KEY = 'sitemap.xml';

    /** الفهرس: الرابط الوحيد الذي يُضاف في Google Search Console؛ يشير إلى خريطة لكل لغة */
    public function __invoke(): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        return $this->serve('index');
    }

    /** خريطة فرعية: "pages" (الصفحات العامة) أو رمز لغة (ar، en...) بكل صفحات الكتب بتلك اللغة */
    public function part(string $name): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        return $this->serve("part-{$name}");
    }

    /**
     * كل روابط الخريطة مع تاريخ آخر تعديل (لـ IndexNow)
     *
     * @return array<string, ?string> الرابط ← lastmod
     */
    public function entries(): array
    {
        $this->ensureBuilt(allowStale: false);

        return json_decode((string) @file_get_contents($this->path('entries', 'json')), true) ?: [];
    }

    /**
     * يبني ملفات الخريطة على القرص (الفهرس، وخريطة لكل لغة، وقائمة الروابط لـ IndexNow).
     * كانت بيانات الخريطة كلها تُخزن قطعةً واحدة في الكاش (16 ميغابايت لنحو 9000 صفحة) وتُفك في
     * الذاكرة مع كل طلب، فتجاوز بناؤها حد ذاكرة الطلب (خطأ 500 في ديسمبر 2026). الملفات تُقدَّم كما هي.
     */
    public function build(): void
    {
        @ini_set('memory_limit', '768M');
        @set_time_limit(300);

        // الروابط بعنوان الموقع (APP_URL) أيًّا كان الطلب الذي أطلق البناء: طلب من داخل الخادم
        // (127.0.0.1:8100) كان سيكتب ذلك العنوان في الخريطة كلها
        $root = rtrim((string) config('app.url'), '/');
        URL::forceRootUrl($root);
        URL::forceScheme(parse_url($root, PHP_URL_SCHEME) ?: 'https');
        try {
            $this->writeFiles();
        } finally {
            URL::forceRootUrl(null);
            URL::forceScheme(null);
        }
    }

    private function writeFiles(): void
    {
        $parts = ['pages' => []];
        $files = ['pages' => null];
        $urls = [];

        foreach ($this->groups() as $group) {
            $versions = $group['versions'];
            $many = count($versions) > 1;
            foreach ($versions as $code => $page) {
                $name = $group['part'] ?? ($code === '' ? 'pages' : $code);
                $parts[$name][] = [
                    'page' => $page,
                    // روابط النسخ اللغوية للصفحة نفسها (كل الخرائط)، و x-default بلغة الكتاب الأصلية
                    'alternates' => $many ? $versions : [],
                    'default' => $many && $group['default'] ? $versions[$group['default']]['loc'] ?? null : null,
                ];
                if (! array_key_exists($name, $files) || ($page['lastmod'] && $page['lastmod'] > $files[$name])) {
                    $files[$name] = $page['lastmod'] ?? ($files[$name] ?? null);
                }
                $urls[$page['loc']] = $page['lastmod'];
            }
        }

        $dir = $this->dir();
        $old = glob("{$dir}/part-*.xml") ?: [];
        $written = [];
        foreach ($parts as $name => $entries) {
            $written[] = $this->write("part-{$name}", 'xml', view('sitemap', ['entries' => $entries])->render());
        }
        $written[] = $this->write('entries', 'json', json_encode($urls, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->write('index', 'xml', view('sitemap-index', ['files' => $files])->render());

        // لغة لم يبق فيها محتوى: تُحذف خريطتها
        foreach (array_diff($old, $written) as $stale) {
            @unlink($stale);
        }

        Cache::put(self::FRESH_KEY, now()->toAtomString(), now()->addMinutes(30));
    }

    private function serve(string $file): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $this->ensureBuilt(allowStale: true);
        $path = $this->path($file, 'xml');
        abort_unless(is_file($path), 404);

        // بث من القرص: خريطة لغة قد تبلغ 20 ميغابايت، فلا تُحمَّل في ذاكرة الطلب
        return response()->file($path, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * أول مرة (لا ملفات): يُبنى الآن. ملفات قديمة: تُقدَّم فورًا وتُبنى من جديد بعد إرسال الرد،
     * فلا ينتظر الزاحف 30 ثانية. القفل يمنع بناءين معًا (زواحف كثيرة في اللحظة نفسها).
     */
    private function ensureBuilt(bool $allowStale): void
    {
        if (Cache::has(self::FRESH_KEY) && is_file($this->path('index', 'xml'))) {
            return;
        }

        $rebuild = function () {
            $lock = Cache::lock('sitemap:build', 600);
            if ($lock->get()) {
                try {
                    if (! Cache::has(self::FRESH_KEY) || ! is_file($this->path('index', 'xml'))) {
                        $this->build();
                    }
                } finally {
                    $lock->release();
                }
            }
        };

        if ($allowStale && is_file($this->path('index', 'xml'))) {
            app()->terminating($rebuild);

            return;
        }

        // لا ملفات بعد (أو IndexNow يحتاج الروابط الحالية): ننتظر من يبنيها إن كان أحد يبنيها، وإلا نبنيها نحن
        $lock = Cache::lock('sitemap:build', 600);
        try {
            $lock->block(120, function () {
                if (! Cache::has(self::FRESH_KEY) || ! is_file($this->path('index', 'xml'))) {
                    $this->build();
                }
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            abort(503);
        }
    }

    private function dir(): string
    {
        $dir = storage_path('app/sitemap');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);

        return $dir;
    }

    private function path(string $name, string $ext): string
    {
        return $this->dir() . "/{$name}.{$ext}";
    }

    /** كتابة ذرية: الزاحف لا يقرأ ملفًا نصف مكتوب */
    private function write(string $name, string $ext, string $content): string
    {
        $path = $this->path($name, $ext);
        $tmp = $path . '.' . getmypid() . '.tmp';
        file_put_contents($tmp, $content);
        rename($tmp, $path);

        return $path;
    }

    /** ملف التحقق من ملكية الموقع في Yandex Webmaster (بالنص الذي طلبه حرفيًا) */
    public function yandexVerification(string $code): Response
    {
        abort_unless(hash_equals((string) config('services.yandex.verification'), $code), 404);

        $html = "<html>\n    <head>\n        <meta http-equiv=\"Content-Type\" content=\"text/html; charset=UTF-8\">\n    </head>\n    <body>Verification: {$code}</body>\n</html>\n";

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /** ملف مفتاح IndexNow: يثبت لمحركات البحث أن الإبلاغات صادرة عن الموقع نفسه */
    public function indexNowKey(string $key): Response
    {
        abort_unless(hash_equals((string) config('services.indexnow.key'), $key), 404);

        return response($key, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function robots(): Response
    {
        // خارج بيئة الإنتاج (محلي/تجريبي): لا فهرسة إطلاقًا حتى لا تظهر نسخة الاختبار في نتائج البحث
        // زواحف لا تجلب زيارات وتستهلك السيرفر (ثلث الزحف تقريبًا في سجل ديسمبر 2026):
        // أدوات SEO التجارية، وجامعو بيانات تدريب النماذج. زواحف البحث والإجابة
        // (OAI-SearchBot وChatGPT-User وPerplexityBot وApplebot وbingbot) تبقى مسموحة.
        $blocked = [
            'MJ12bot', 'SemrushBot', 'AhrefsBot', 'DotBot',
            'GPTBot', 'meta-externalagent', 'Bytespider', 'CCBot',
            'MirendilBot', 'Reflectionbot',
        ];

        $lines = app()->isProduction()
            ? [
                ...array_merge(...array_map(fn ($bot) => ["User-agent: {$bot}", 'Disallow: /', ''], $blocked)),
                'User-agent: *',
                'Disallow: /admin',
                'Disallow: /dashboard',
                'Disallow: /profile',
                'Disallow: /file-manager',
                'Disallow: /book-split',
                'Disallow: /ai-processor',
                'Disallow: /pdf-viewer',
                'Disallow: /book-files',
                'Disallow: /livewire',
                'Disallow: /search',
                '',
                'Sitemap: ' . route('sitemap'),
            ]
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines) . "\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * صفحات مجمّعة: كل مجموعة = صفحة واحدة بنسخها اللغوية (للربط بينها بـ hreflang).
     *
     * @return array<int, array{part?: string, versions: array<string, array{loc: string, lastmod: ?string, images: array}>, default: ?string}>
     */
    private function groups(): array
    {
        $static = fn (string $loc, array $images = []) => ['versions' => ['' => ['loc' => $loc, 'lastmod' => null, 'images' => $images]], 'default' => null];
        $groups = [
            // للرئيسية نسختان (عربية وإنجليزية)، كلتاهما في خريطة الصفحات العامة
            [
                'part' => 'pages',
                'versions' => array_map(fn ($code) => ['loc' => \App\Support\Site::homeUrl($code), 'lastmod' => null, 'images' => []],
                    array_combine($locales = array_keys(\App\Support\Site::LOCALES), $locales)),
                'default' => 'ar',
            ],
            $static(route('privacy')),
            $static(route('terms')),
            $static(route('authors.index')),
            // صفحة المكتبة تعرض كل الأغلفة
            // أغلفة الكتب الظاهرة فقط (المخفي لا تُكشف صورته أيضًا)
            $static(route('books.index'), \App\Models\BookCover::whereHas('book', fn ($q) => $q->published())->orderBy('id')->get()->map->url()->all()),
        ];

        // دفعات من 100 كتاب، وتُفرَّغ ذاكرة الخدمات بعد كل كتاب: لا يتراكم في الذاكرة إلا الروابط
        foreach (Book::with(['bookInfos', 'covers'])->published()->lazyById(100) as $book) {
            $this->site->forgetMemo();
            $this->seo->forgetMemo();

            $languages = $this->site->languages($book);

            if ($languages->isEmpty()) {
                continue; // كتاب قيد المعالجة
            }

            $this->site->ensureSlug($book);
            $pages = [];

            foreach ($languages as $language) {
                $code = $this->site->code($language);
                $add = function (string $page, string $key, ?object $item, $lastmod, array $images = []) use (&$pages, $book, $language, $code) {
                    if (! $this->seo->isNoindex($book, $language, $page, $key)) {
                        $pages["{$page}|{$key}"][$code] = [
                            'loc' => $this->site->url($book, $language, $page, $item),
                            'lastmod' => $lastmod ? Carbon::parse($lastmod)->toAtomString() : null,
                            'images' => $images,
                        ];
                    }
                };

                $chapters = $this->site->outline($book, $language);
                $cover = $book->coverFor($language, $this->site->normalizeLanguage($book->book_language));
                $add('book', '', null, max($chapters->max('updated_at'), $cover?->updated_at), $cover ? [$cover->url()] : []);

                foreach ($chapters as $c) {
                    // فصل بلا نص بهذه اللغة صفحته القانونية هي ملخصه، فلا يدخل الخريطة
                    if ($c->has_text) {
                        $add('chapter', (string) $c->number, $c, $c->updated_at);
                    }
                }

                $summaries = $chapters->where('has_summary', true);
                if ($summaries->isNotEmpty() || $this->site->bookSummary($book, $language)) {
                    $add('summaries', '', null, $summaries->max('summary_updated_at'));
                }
                foreach ($summaries as $c) {
                    $add('summary', (string) $c->number, $c, $c->summary_updated_at);
                }

                $points = $chapters->where('has_key_points', true);
                if ($points->isNotEmpty() || $this->site->bookKeyPoints($book, $language)) {
                    $add('key_points', '', null, $points->max('key_points_updated_at'));
                }
                foreach ($points as $c) {
                    $add('key_point', (string) $c->number, $c, $c->key_points_updated_at);
                }

                foreach (['reading_guide', 'glossary'] as $type) {
                    $entries = $this->site->extras($book, $language, $type);
                    if ($entries->isNotEmpty()) {
                        $add($type, '', null, $entries->max('updated_at'));
                    }
                }

                $articles = $this->site->articles($book, $language);
                if ($articles->isNotEmpty()) {
                    $add('articles', '', null, $articles->max('updated_at'));
                }
                $seen = [];
                foreach ($articles as $a) {
                    // مقالان عن الفصل نفسه بلغة واحدة: الثاني لا يُعد نسخة لغوية من الأول
                    $key = (string) ($a->original_file ?: $a->id);
                    $key = isset($seen[$key]) ? $key . '#' . $a->id : $key;
                    $seen[$key] = true;
                    $add('article', $key, $a, $a->updated_at);
                }
            }

            // x-default: نسخة لغة الكتاب الأصلية (لمن لا تتوفر لغته)
            $own = $this->site->code($this->site->normalizeLanguage($book->book_language) ?? 'Arabic');
            foreach ($pages as $versions) {
                $groups[] = ['versions' => $versions, 'default' => isset($versions[$own]) ? $own : array_key_first($versions)];
            }
        }

        // صفحات المؤلفين بلغاتها المكتملة فقط (لغة بلا نبذة لا تُفهرس)، لمن له كتاب ظاهر
        foreach (\App\Models\Author::whereHas('books', fn ($q) => $q->listed())->lazyById(100) as $author) {
            $this->site->forgetMemo();
            $versions = [];
            foreach ($author->pageLanguages()->filter(fn ($l) => $author->isCompleteIn($l)) as $language) {
                $versions[$this->site->code($language)] = ['loc' => $author->url($language), 'lastmod' => $author->updated_at?->toAtomString(), 'images' => []];
            }
            if ($versions) {
                $own = $author->language ? $this->site->code($author->language) : null;
                $groups[] = ['versions' => $versions, 'default' => isset($versions[$own]) ? $own : (isset($versions['en']) ? 'en' : array_key_first($versions))];
            }
        }

        return $groups;
    }
}
