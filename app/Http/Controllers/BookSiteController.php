<?php

namespace App\Http\Controllers;

use App\Models\BlogArticle;
use App\Models\Book;
use App\Services\BookSiteService;
use App\Services\SeoService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\View\View;

/**
 * "موقع الكتاب": صفحات مستقلة لكل كتاب بروابط قابلة للمشاركة ومهيأة لمحركات البحث.
 * لغة المحتوى في الرابط تحدد لغة الواجهة واتجاهها.
 *
 * لكل نوع عرض (الفصول، الملخصات، أهم النقاط، المقالات) فهرس بالعناوين وصفحة لكل عنصر.
 * الرابط القانوني: /books/{slug الكتاب}/{اللغة}/{النوع}/{الرقم}/{slug العنوان}
 * وأي رابط آخر يصل للصفحة نفسها (المعرّف الداخلي، أو بلا slug) يُحوَّل إليه بـ 301.
 */
class BookSiteController extends Controller
{
    public function __construct(private BookSiteService $site, private SeoService $seo)
    {
    }

    /** /books/{book} ← واجهة الكتاب باللغة الافتراضية */
    public function show(string $bookIdentify): RedirectResponse|View
    {
        $book = $this->site->findBook($bookIdentify) ?? abort(404);
        $language = $this->site->defaultLanguage($book, App::getLocale());

        // كتاب لم تكتمل معالجته بعد: لا توجد لغات محتوى (صفحة لا تُفهرس)
        if ($language === null) {
            return view('books.site.pending', [
                'book' => $book,
                'info' => $this->site->info($book, null),
            ]);
        }

        $this->site->ensureSlug($book);

        return redirect($this->site->url($book, $language, 'book'));
    }

    public function home(string $bookIdentify, string $lang): View
    {
        [$book, $language] = $this->resolve($bookIdentify, $lang);

        $chapters = $this->site->chapters($book, $language);
        $info = $this->site->info($book, $language);
        $bookSummary = $this->site->bookSummary($book, $language);
        $title = $this->bookTitle($book, $language);
        $url = $this->site->url($book, $language, 'book');
        $cover = $book->coverFor($language, $this->site->normalizeLanguage($book->book_language));

        $seo = $this->seo->page($book, $language, 'book', '', [
            // عنوان الصفحة يشمل العنوان الفرعي (كلمات بحث مهمة)، ويُقصّ عند الحاجة في SeoService
            'title' => ($info?->subtitle ? "{$title}: {$info->subtitle}" : $title) . ($info?->author ? " — {$info->author}" : ''),
            'description' => $this->seo->describe($info?->book_summary ?: $bookSummary?->summarized_text ?: $chapters->first()?->body),
            'keywords' => [$title, $info?->author, __('book'), __('Summary of the book :title', ['title' => $title]), $this->site->nativeName($language)],
            'type' => 'book',
            'alternates' => $this->alternates($book, fn (string $l) => $this->site->url($book, $l, 'book')),
            'breadcrumbs' => [[__('Library'), route('books.index')], [$title, $url]],
            'schema' => array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Book',
                'name' => $title,
                'alternativeHeadline' => $info?->subtitle ?: null,
                // المؤلفون المربوطون: بروابط صفحاتهم وWikidata (يربط Google الكتاب بالشخص)، وإلا النص
                'author' => ($linked = $book->people->where('pivot.role', 'author'))->isNotEmpty()
                    ? $linked->map(fn ($a) => array_filter(['@type' => 'Person', 'name' => $a->name($language),
                        'url' => $a->linkFrom($language, $book->isListed()), 'sameAs' => $a->wikidataUrl()]))->values()->all()
                    : ($info?->author ? ['@type' => 'Person', 'name' => $info->author] : null),
                'translator' => ($tr = $book->people->where('pivot.role', 'translator'))->isNotEmpty()
                    ? $tr->map(fn ($a) => ['@type' => 'Person', 'name' => $a->name($language), 'url' => $a->linkFrom($language, $book->isListed())])->values()->all()
                    : null,
                'inLanguage' => $this->site->code($language),
                'description' => $this->seo->describe($info?->book_summary),
                'url' => $url,
                'image' => $cover?->url(),
                'hasPart' => $chapters->take(50)->map(fn ($c) => array_filter([
                    '@type' => 'Chapter', 'name' => $c->title, 'position' => $c->number,
                    'url' => $this->site->entryUrl($book, $language, $c),
                ]))->values()->all(),
                'publisher' => $book->publisher ? ['@type' => 'Organization', 'name' => $book->publisher] : null,
                'datePublished' => $book->publication_year ? (string) $book->publication_year : null,
                'copyrightNotice' => $book->fullTextPublic() ? null : __('Summaries and reviews only; the full text is protected by copyright.'),
                // نجوم في نتائج البحث: من 3 تقييمات فأكثر فقط
                'aggregateRating' => ($r = app(\App\Services\RatingService::class)->summary($book->id, 'book', null, null))['count'] >= 3
                    ? ['@type' => 'AggregateRating', 'ratingValue' => $r['average'], 'ratingCount' => $r['count'], 'bestRating' => 5, 'worstRating' => 1]
                    : null,
            ]),
            'modified' => $chapters->max('updated_at'),
        ]);

        return view('books.site.home', $this->shared($book, $language, $seo) + [
            'chapters' => $chapters,
            'stats' => $this->site->stats($book, $language),
            'articles' => $this->site->articles($book, $language),
            'bookSummary' => $bookSummary,
            'cover' => $cover,
            'audience' => $this->site->extras($book, $language, 'audience')->first(),
        ]);
    }

    public function chapter(string $bookIdentify, string $lang, int $number, ?string $slug = null): View|RedirectResponse
    {
        [$book, $language] = $this->resolve($bookIdentify, $lang);

        $chapters = $this->site->chapters($book, $language);
        $index = $chapters->search(fn ($c) => $c->number === $number);
        abort_if($index === false, 404);

        $chapter = $chapters[$index];

        // النص غير منشور (كتاب محمي أو فصل مخفي): الفصل يُقرأ ملخصًا. تحويل مؤقت لأن النص قد يُنشر لاحقًا بإذن
        if (! $chapter->has_text) {
            $url = $this->site->entryUrl($book, $language, $chapter);
            abort_unless($url, 404);

            return redirect($url);
        }

        $this->canonicalSlug($slug, $chapter->title);

        $title = $this->bookTitle($book, $language);
        $url = $this->site->url($book, $language, 'chapter', $chapter);

        // فصل بلا نص بهذه اللغة: محتواه هو ملخصه، فالصفحة القانونية صفحة الملخص (تجنّب المحتوى المكرر)
        $canonical = $chapter->has_text ? $url : ($chapter->has_summary
            ? $this->site->url($book, $language, 'summary', $chapter)
            : ($chapter->has_key_points ? $this->site->url($book, $language, 'key_point', $chapter) : $url));

        $seo = $this->seo->page($book, $language, 'chapter', (string) $number, [
            'title' => $this->withBookTitle($chapter->title, $title, $chapter->title),
            // من نص الفصل نفسه: الملخص وصفُ صفحة الملخص، وتكراره هنا يجعل الصفحتين بوصف واحد
            'description' => $this->seo->describe($chapter->body ?? $chapter->summary ?? $chapter->key_points),
            'keywords' => [$chapter->title, $title, $this->site->info($book, $language)?->author, __('Chapter')],
            'type' => 'article',
            'canonical' => $canonical,
            'alternates' => $chapter->has_text ? $this->itemAlternates($book, 'chapter', $number, 'has_text') : [],
            'breadcrumbs' => [[__('Library'), route('books.index')], [$title, $this->site->url($book, $language, 'book')], [$chapter->title, $url]],
            'schema' => [
                '@context' => 'https://schema.org',
                '@type' => 'Chapter',
                'name' => $chapter->title,
                'position' => $number,
                'inLanguage' => $this->site->code($language),
                'url' => $url,
                'isPartOf' => ['@type' => 'Book', 'name' => $title, 'url' => $this->site->url($book, $language, 'book')],
            ],
            'modified' => $chapter->updated_at,
        ]);

        return view('books.site.chapter', $this->shared($book, $language, $seo) + [
            'chapters' => $chapters,
            'chapter' => $chapter,
            'previous' => $chapters[$index - 1] ?? null,
            'next' => $chapters[$index + 1] ?? null,
            'position' => $index + 1,
            'bodyHtml' => $this->site->render($chapter->body),
            // لغة بلا نص: رابط النص الكامل للفصل نفسه بلغة الكتاب الأصلية
            'fullTextUrl' => $this->fullTextUrl($book, $language, $chapter),
            'summaryHtml' => $chapter->has_text ? '' : $this->site->render($chapter->summary ?? $chapter->key_points),
            'languageUrl' => $this->languageUrl($book, 'chapter', $number, 'has_text'),
        ]);
    }

    // ---------------------------------------------------------------------
    // الملخصات وأهم النقاط: فهرس عناوين ثم صفحة لكل فصل
    // ---------------------------------------------------------------------

    public function summaries(string $bookIdentify, string $lang): View
    {
        return $this->section($bookIdentify, $lang, 'summary');
    }

    public function summaryItem(string $bookIdentify, string $lang, int $number, ?string $slug = null): View
    {
        return $this->entry($bookIdentify, $lang, 'summary', $number, $slug);
    }

    public function keyPoints(string $bookIdentify, string $lang): View
    {
        return $this->section($bookIdentify, $lang, 'key_point');
    }

    public function keyPointsItem(string $bookIdentify, string $lang, int $number, ?string $slug = null): View
    {
        return $this->entry($bookIdentify, $lang, 'key_point', $number, $slug);
    }

    // ---------------------------------------------------------------------
    // المقالات
    // ---------------------------------------------------------------------

    public function articles(string $bookIdentify, string $lang): View
    {
        [$book, $language] = $this->resolve($bookIdentify, $lang);

        $articles = $this->site->articles($book, $language);
        abort_if($articles->isEmpty(), 404);

        $title = $this->bookTitle($book, $language);
        $heading = __('Articles about :title', ['title' => $title]);
        $url = $this->site->url($book, $language, 'articles');

        $seo = $this->seo->page($book, $language, 'articles', '', [
            'title' => $heading,
            'description' => $this->seo->describe($articles->pluck('title')->implode('، ')),
            'keywords' => [$heading, $title, $this->site->info($book, $language)?->author, __('Articles')],
            'alternates' => $this->alternates($book, fn (string $l) => $this->site->articles($book, $l)->isNotEmpty()
                ? $this->site->url($book, $l, 'articles') : null),
            'breadcrumbs' => [[__('Library'), route('books.index')], [$title, $this->site->url($book, $language, 'book')], [__('Articles'), $url]],
            'schema' => $this->itemListSchema($heading, $url, $articles->map(fn ($a) => [$a->title, $this->site->url($book, $language, 'article', $a)])),
        ]);

        return view('books.site.section', $this->shared($book, $language, $seo) + [
            'kind' => 'article',
            'heading' => $heading,
            'intro' => null,
            'overviewHtml' => null,
            'items' => $articles->map(fn (BlogArticle $a) => (object) [
                'label' => null,
                'title' => $a->title,
                'excerpt' => $this->site->excerpt($a->article_content, 220),
                'url' => $this->site->url($book, $language, 'article', $a),
            ]),
        ]);
    }

    public function article(string $bookIdentify, string $lang, int $article, ?string $slug = null): View
    {
        [$book, $language] = $this->resolve($bookIdentify, $lang);

        $item = BlogArticle::where('book_id', $book->id)
            ->where('target_language', $language)
            ->findOrFail($article);
        $item->title = $this->site->cleanTitle($item->title);

        $this->canonicalSlug($slug, $item->title);

        $title = $this->bookTitle($book, $language);
        $url = $this->site->url($book, $language, 'article', $item);
        $keywords = array_map('trim', explode(',', (string) $item->seo_keywords));

        $seo = $this->seo->page($book, $language, 'article', (string) $item->id, [
            'title' => $this->withBookTitle($item->title, $title, $item->title),
            'description' => $this->seo->describe($item->article_content),
            'keywords' => [...$keywords, $title, __('Article')],
            'type' => 'article',
            'breadcrumbs' => [
                [__('Library'), route('books.index')], [$title, $this->site->url($book, $language, 'book')],
                [__('Articles'), $this->site->url($book, $language, 'articles')], [$item->title, $url],
            ],
            'schema' => [
                '@context' => 'https://schema.org',
                '@type' => 'BlogPosting',
                'headline' => $item->title,
                'inLanguage' => $this->site->code($language),
                'url' => $url,
                'wordCount' => $item->word_count,
                'keywords' => implode(', ', array_filter($keywords)),
                'datePublished' => $item->created_at?->toIso8601String(),
                'dateModified' => $item->updated_at?->toIso8601String(),
                'about' => ['@type' => 'Book', 'name' => $title, 'url' => $this->site->url($book, $language, 'book')],
            ],
            'published' => $item->created_at,
            'modified' => $item->updated_at,
        ]);

        return view('books.site.article', $this->shared($book, $language, $seo) + [
            'article' => $item,
            'articleHtml' => $this->site->render($item->article_content),
        ]);
    }

    // ---------------------------------------------------------------------
    // دليل القراءة والمصطلحات
    // ---------------------------------------------------------------------

    public function readingGuide(string $bookIdentify, string $lang): View
    {
        return $this->extraPage($bookIdentify, $lang, 'reading_guide');
    }

    public function glossary(string $bookIdentify, string $lang): View
    {
        return $this->extraPage($bookIdentify, $lang, 'glossary');
    }

    /** @param 'reading_guide'|'glossary' $type */
    private function extraPage(string $bookIdentify, string $lang, string $type): View
    {
        [$book, $language] = $this->resolve($bookIdentify, $lang);

        $entries = $this->site->extras($book, $language, $type);
        abort_if($entries->isEmpty(), 404);

        $title = $this->bookTitle($book, $language);
        $heading = $type === 'reading_guide'
            ? __('Reading guide: :title', ['title' => $title])
            : __('Glossary of the book :title', ['title' => $title]);
        $url = $this->site->url($book, $language, $type);
        $outline = $this->site->outline($book, $language);

        $seo = $this->seo->page($book, $language, $type, '', [
            'title' => $heading,
            'description' => $this->seo->describe($entries->first()->content),
            'keywords' => [$heading, $title, $this->site->info($book, $language)?->author,
                $type === 'reading_guide' ? __('Discussion questions') : __('Glossary')],
            'type' => 'article',
            'alternates' => $this->alternates($book, fn (string $l) => $this->site->extras($book, $l, $type)->isNotEmpty()
                ? $this->site->url($book, $l, $type) : null),
            'breadcrumbs' => [[__('Library'), route('books.index')], [$title, $this->site->url($book, $language, 'book')], [$heading, $url]],
            'schema' => [
                '@context' => 'https://schema.org',
                '@type' => $type === 'glossary' ? 'DefinedTermSet' : 'Article',
                'name' => $heading,
                'headline' => $heading,
                'inLanguage' => $this->site->code($language),
                'url' => $url,
                'about' => ['@type' => 'Book', 'name' => $title, 'url' => $this->site->url($book, $language, 'book')],
            ],
            'modified' => $entries->max('updated_at'),
        ]);

        return view('books.site.extras', $this->shared($book, $language, $seo) + [
            'type' => $type,
            'heading' => $heading,
            'entries' => $entries->map(fn ($e) => (object) [
                'title' => $e->title,
                // ما كُتب لفصل محدد يُعنون باسم الفصل
                'scope' => $e->chapterNumber() === null
                    ? null
                    : $outline->firstWhere('number', $e->chapterNumber())?->title,
                'html' => $this->site->render($e->content),
            ]),
            'languageUrl' => fn (string $l) => $this->site->extras($book, $l, $type)->isNotEmpty()
                ? $this->site->url($book, $l, $type) : $this->site->url($book, $l, 'book'),
        ]);
    }

    // ---------------------------------------------------------------------
    // صفحات الملخص/النقاط المشتركة
    // ---------------------------------------------------------------------

    /** @param 'summary'|'key_point' $kind */
    private function section(string $bookIdentify, string $lang, string $kind): View
    {
        [$book, $language] = $this->resolve($bookIdentify, $lang);

        $flag = $kind === 'summary' ? 'has_summary' : 'has_key_points';
        $field = $kind === 'summary' ? 'summary' : 'key_points';
        $page = $kind === 'summary' ? 'summaries' : 'key_points';

        $chapters = $this->site->chapters($book, $language)->where($flag, true)->values();
        $overview = $kind === 'summary' ? $this->site->bookSummary($book, $language) : $this->site->bookKeyPoints($book, $language);
        $overviewText = $kind === 'summary' ? $overview?->summarized_text : $overview?->improved_text;
        abort_if($chapters->isEmpty() && ! $overview, 404);

        $title = $this->bookTitle($book, $language);
        $heading = $kind === 'summary'
            ? __('Summary of the book :title', ['title' => $title])
            : __('Key points of the book :title', ['title' => $title]);
        $url = $this->site->url($book, $language, $page);

        // الواجهة بالعربية والإنجليزية فقط: في اللغات الأخرى يبدأ الوصف باسم الكتاب ومؤلفه لا بعبارة إنجليزية
        $author = $this->site->info($book, $language)?->author;
        $lead = in_array($language, ['Arabic', 'English'], true) ? $heading : $title . ($author ? " — {$author}" : '');

        $seo = $this->seo->page($book, $language, $page, '', [
            'title' => $heading,
            // بلا خلاصة للكتاب: عناوين الفصول (ملخص الفصل الأول وصفُ صفحته هو، فلا يتكرر هنا)
            'description' => $this->seo->describe($overviewText ?: $lead . ': ' . $chapters->pluck('title')->implode($language === 'Arabic' ? '، ' : ', ')),
            'keywords' => [$heading, $title, $this->site->info($book, $language)?->author, $kind === 'summary' ? __('Summary') : __('Key points')],
            'alternates' => $this->alternates($book, fn (string $l) => $this->site->outline($book, $l)->contains($flag, true)
                ? $this->site->url($book, $l, $page) : null),
            'breadcrumbs' => [[__('Library'), route('books.index')], [$title, $this->site->url($book, $language, 'book')], [$heading, $url]],
            'schema' => $this->itemListSchema($heading, $url, $chapters->map(fn ($c) => [$c->title, $this->site->url($book, $language, $kind, $c)])),
            'modified' => $chapters->max($kind === 'summary' ? 'summary_updated_at' : 'key_points_updated_at'),
        ]);

        return view('books.site.section', $this->shared($book, $language, $seo) + [
            'kind' => $kind,
            'heading' => $heading,
            'intro' => $chapters->isNotEmpty() ? __('Choose a chapter to read its :what.', ['what' => $kind === 'summary' ? __('summary') : __('key points')]) : null,
            'overviewHtml' => $overviewText ? $this->site->render($overviewText) : null,
            'items' => $chapters->map(fn ($c) => (object) [
                'label' => $c->number,
                'title' => $c->title,
                'excerpt' => $this->site->excerpt($c->{$field}, 220),
                'url' => $this->site->url($book, $language, $kind, $c),
            ]),
            'languageUrl' => fn (string $l) => $this->site->outline($book, $l)->contains($flag, true)
                ? $this->site->url($book, $l, $page) : $this->site->url($book, $l, 'book'),
        ]);
    }

    /** @param 'summary'|'key_point' $kind */
    private function entry(string $bookIdentify, string $lang, string $kind, int $number, ?string $slug): View
    {
        [$book, $language] = $this->resolve($bookIdentify, $lang);

        $flag = $kind === 'summary' ? 'has_summary' : 'has_key_points';
        $field = $kind === 'summary' ? 'summary' : 'key_points';

        $items = $this->site->chapters($book, $language)->where($flag, true)->values();
        $index = $items->search(fn ($c) => $c->number === $number);
        abort_if($index === false, 404);

        $chapter = $items[$index];
        $this->canonicalSlug($slug, $chapter->title);

        $title = $this->bookTitle($book, $language);
        $heading = $kind === 'summary'
            ? __('Summary of :title', ['title' => $chapter->title])
            : __('Key points of :title', ['title' => $chapter->title]);
        $sectionTitle = $kind === 'summary'
            ? __('Summary of the book :title', ['title' => $title])
            : __('Key points of the book :title', ['title' => $title]);
        $sectionUrl = $this->site->url($book, $language, $kind === 'summary' ? 'summaries' : 'key_points');
        $url = $this->site->url($book, $language, $kind, $chapter);
        $modified = $kind === 'summary' ? $chapter->summary_updated_at : $chapter->key_points_updated_at;

        $seo = $this->seo->page($book, $language, $kind, (string) $number, [
            'title' => $this->withBookTitle($heading, $title, $chapter->title),
            'description' => $this->seo->describe($chapter->{$field}),
            'keywords' => [$chapter->title, $title, $kind === 'summary' ? __('Summary') : __('Key points'), $this->site->info($book, $language)?->author],
            'type' => 'article',
            'alternates' => $this->itemAlternates($book, $kind, $number, $flag),
            'breadcrumbs' => [
                [__('Library'), route('books.index')], [$title, $this->site->url($book, $language, 'book')],
                [$sectionTitle, $sectionUrl], [$chapter->title, $url],
            ],
            'schema' => [
                '@context' => 'https://schema.org',
                '@type' => 'Article',
                'headline' => $heading,
                'inLanguage' => $this->site->code($language),
                'url' => $url,
                'dateModified' => $modified?->toIso8601String(),
                'about' => ['@type' => 'Chapter', 'name' => $chapter->title, 'isPartOf' => ['@type' => 'Book', 'name' => $title]],
            ],
            'modified' => $modified,
        ]);

        return view('books.site.entry', $this->shared($book, $language, $seo) + [
            'kind' => $kind,
            'heading' => $heading,
            'chapter' => $chapter,
            'items' => $items,
            'position' => $index + 1,
            'previous' => $items[$index - 1] ?? null,
            'next' => $items[$index + 1] ?? null,
            'contentHtml' => $this->site->render($chapter->{$field}),
            'sectionTitle' => $sectionTitle,
            'sectionUrl' => $sectionUrl,
            'chapterUrl' => $chapter->has_text ? $this->site->url($book, $language, 'chapter', $chapter) : null,
            // الوجه الآخر للفصل: من الملخص إلى النقاط والعكس
            'siblingUrl' => $kind === 'summary'
                ? ($chapter->has_key_points ? $this->site->url($book, $language, 'key_point', $chapter) : null)
                : ($chapter->has_summary ? $this->site->url($book, $language, 'summary', $chapter) : null),
            'languageUrl' => $this->languageUrl($book, $kind, $number, $flag),
        ]);
    }

    // ---------------------------------------------------------------------
    // أدوات
    // ---------------------------------------------------------------------

    /**
     * hreflang: نسخ الصفحة نفسها في كل لغة متاحة.
     *
     * @param  callable(string): ?string  $urlFor  رابط الصفحة بهذه اللغة، أو null إن لم تتوفر
     * @return array<string, string> رمز اللغة ← الرابط
     */
    private function alternates(Book $book, callable $urlFor): array
    {
        $languages = $this->site->languages($book);

        if ($languages->count() < 2) {
            return [];
        }

        return $languages
            ->mapWithKeys(fn (string $l) => [$this->site->code($l) => $urlFor($l)])
            ->filter()
            ->all();
    }

    /** hreflang لعنصر (فصل/ملخص/نقاط) موجود بلغات أخرى بالرقم نفسه */
    private function itemAlternates(Book $book, string $page, int $number, string $flag): array
    {
        return $this->alternates($book, function (string $l) use ($book, $page, $number, $flag) {
            $item = $this->site->outline($book, $l)->first(fn ($c) => $c->number === $number && $c->{$flag});

            return $item ? $this->site->url($book, $l, $page, $item) : null;
        });
    }

    /** تبديل اللغة يبقى في العنصر نفسه إن توفر بتلك اللغة، وإلا واجهة الكتاب */
    private function languageUrl(Book $book, string $page, int $number, string $flag): \Closure
    {
        $alternates = $this->itemAlternates($book, $page, $number, $flag);

        return fn (string $l) => $alternates[$this->site->code($l)] ?? $this->site->url($book, $l, 'book');
    }

    /** @param Collection<int, array{0: string, 1: string}> $items */
    private function itemListSchema(string $name, string $url, Collection $items): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $name,
            'url' => $url,
            'mainEntity' => [
                '@type' => 'ItemList',
                'numberOfItems' => $items->count(),
                'itemListElement' => $items->values()->map(fn ($item, $i) => [
                    '@type' => 'ListItem', 'position' => $i + 1, 'name' => $item[0], 'url' => $item[1],
                ])->all(),
            ],
        ];
    }

    private function fullTextUrl(Book $book, string $language, object $chapter): ?string
    {
        if ($chapter->has_text) {
            return null;
        }

        $own = $this->site->normalizeLanguage($book->book_language);
        $original = $own && $own !== $language
            ? $this->site->outline($book, $own)->first(fn ($c) => $c->number === $chapter->number && $c->has_text)
            : null;

        return $original ? $this->site->url($book, $own, 'chapter', $original) : null;
    }

    /**
     * "Hamlet - Scene II — Hamlet": اسم الكتاب لا يتكرر إن بدأ به عنوان الفصل (المساحة لاسم المؤلف).
     * البداية لا مجرد الورود: "Hamlet's first soliloquy" فصل لا يدل وحده على الكتاب.
     */
    private function withBookTitle(string $text, string $bookTitle, string $itemTitle): string
    {
        return $bookTitle === '' || mb_stripos(ltrim($itemTitle), $bookTitle) === 0 ? $text : "{$text} — {$bookTitle}";
    }

    private function bookTitle(Book $book, string $language): string
    {
        return $this->site->info($book, $language)?->title ?: $book->book_identify;
    }

    /** @return array{0: Book, 1: string} */
    private function resolve(string $bookIdentify, string $slug): array
    {
        $book = $this->site->findBook($bookIdentify) ?? abort(404);
        $language = $this->site->resolveLanguage($book, $slug);
        abort_if($language === null, 404);

        // الرابط القانوني يستعمل slug الكتاب لا معرّفه الداخلي
        if ($bookIdentify !== $this->site->ensureSlug($book)) {
            $this->redirectWith(['bookIdentify' => $book->slug]);
        }

        // الواجهة تتبع لغة المحتوى (دون تغيير تفضيل الجلسة لبقية الموقع)
        App::setLocale($this->site->interfaceLocale($language));

        return [$book, $language];
    }

    /** رابط بلا slug العنوان أو بـ slug قديم ← الرابط الحالي */
    private function canonicalSlug(?string $given, string $title): void
    {
        $expected = $this->site->slugify($title) ?: null;

        if ($given !== $expected) {
            $this->redirectWith(['slug' => $expected]);
        }
    }

    /** تحويل دائم (301) إلى المسار نفسه بمعاملات مصححة */
    private function redirectWith(array $changes): never
    {
        $route = request()->route();

        throw new HttpResponseException(
            redirect()->route($route->getName(), array_merge($route->parameters(), $changes), 301)
        );
    }

    /** بيانات يحتاجها قالب الموقع في كل صفحة */
    private function shared(Book $book, string $language, object $seo): array
    {
        $outline = $this->site->outline($book, $language);

        return [
            'book' => $book,
            'language' => $language,
            'lang' => $this->site->slug($language),
            'info' => $this->site->info($book, $language),
            'bookTitle' => $this->bookTitle($book, $language),
            'contentDir' => $this->site->direction($language),
            'languages' => $this->site->languages($book)->map(fn ($l) => (object) [
                'name' => $l,
                'slug' => $this->site->slug($l),
                'native' => $this->site->nativeName($l),
            ]),
            'hasSummaries' => $outline->contains('has_summary', true) || $this->site->bookSummary($book, $language) !== null,
            'hasKeyPoints' => $outline->contains('has_key_points', true) || $this->site->bookKeyPoints($book, $language) !== null,
            'hasArticles' => $this->site->articles($book, $language)->isNotEmpty(),
            'hasReadingGuide' => $this->site->extras($book, $language, 'reading_guide')->isNotEmpty(),
            'hasGlossary' => $this->site->extras($book, $language, 'glossary')->isNotEmpty(),
            'seo' => $seo,
            'site' => $this->site,
            // الحقوق: شارة الحالة، وإشارة المصدر، ورابط الشراء
            'rights' => $book->rights_status,
            'privateView' => $this->site->privateView($book),
            'purchaseUrl' => $book->purchase_url,
        ];
    }
}
