<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Services\BookSiteService;
use App\Services\SeoService;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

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

    /** الفهرس: الرابط الوحيد الذي يُضاف في Google Search Console؛ يشير إلى خريطة لكل لغة */
    public function __invoke(): Response
    {
        $groups = $this->data();
        $files = ['pages' => null];
        foreach ($groups as $group) {
            foreach ($group['versions'] as $code => $page) {
                $name = $code === '' ? 'pages' : $code;
                if (! array_key_exists($name, $files) || ($page['lastmod'] && $page['lastmod'] > $files[$name])) {
                    $files[$name] = $page['lastmod'] ?? ($files[$name] ?? null);
                }
            }
        }

        return response(view('sitemap-index', ['files' => $files])->render(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /** خريطة فرعية: "pages" (الصفحات العامة) أو رمز لغة (ar، en...) بكل صفحات الكتب بتلك اللغة */
    public function part(string $name): Response
    {
        $entries = [];
        foreach ($this->data() as $group) {
            foreach ($group['versions'] as $code => $page) {
                if (($code === '' ? 'pages' : $code) !== $name) {
                    continue;
                }
                $entries[] = [
                    'page' => $page,
                    // روابط النسخ اللغوية للصفحة نفسها (كل الخرائط)، و x-default بلغة الكتاب الأصلية
                    'alternates' => count($group['versions']) > 1 ? $group['versions'] : [],
                    'default' => count($group['versions']) > 1 && $group['default'] ? $group['versions'][$group['default']]['loc'] ?? null : null,
                ];
            }
        }
        abort_if($entries === [] && $name !== 'pages', 404);

        return response(view('sitemap', ['entries' => $entries])->render(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /** بيانات الخريطة (تُخزن نصف ساعة؛ تُمسح عند إخفاء كتاب أو تغيير غلاف أو إعدادات SEO) */
    private function data(): array
    {
        return Cache::remember('sitemap.xml', now()->addMinutes(30), fn () => $this->groups());
    }

    /**
     * كل روابط الخريطة مع تاريخ آخر تعديل (لـ IndexNow)
     *
     * @return array<string, ?string> الرابط ← lastmod
     */
    public function entries(): array
    {
        $urls = [];
        foreach ($this->data() as $group) {
            foreach ($group['versions'] as $page) {
                $urls[$page['loc']] = $page['lastmod'];
            }
        }

        return $urls;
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
        $lines = app()->isProduction()
            ? [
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
     * @return array<int, array{versions: array<string, array{loc: string, lastmod: ?string, images: array}>, default: ?string}>
     */
    private function groups(): array
    {
        $static = fn (string $loc, array $images = []) => ['versions' => ['' => ['loc' => $loc, 'lastmod' => null, 'images' => $images]], 'default' => null];
        $groups = [
            $static(route('home')),
            $static(route('privacy')),
            $static(route('terms')),
            // صفحة المكتبة تعرض كل الأغلفة
            // أغلفة الكتب الظاهرة فقط (المخفي لا تُكشف صورته أيضًا)
            $static(route('books.index'), \App\Models\BookCover::whereHas('book', fn ($q) => $q->published())->orderBy('id')->get()->map->url()->all()),
        ];

        foreach (Book::with(['bookInfos', 'covers'])->published()->orderBy('id')->get() as $book) {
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

        return $groups;
    }
}
