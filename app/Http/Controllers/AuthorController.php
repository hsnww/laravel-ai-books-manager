<?php

namespace App\Http\Controllers;

use App\Models\Author;
use App\Models\Book;
use App\Services\BookSiteService;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;

/**
 * صفحة المؤلف بكل لغة نُشر بها أحد كتبه: الاسم والسنوات والجنسية والنبذة، وكتبه بتلك اللغة.
 * اللغة التي لم تكتمل نبذتها بعد تعمل لكنها لا تُفهرس ولا تظهر في hreflang وخريطة الموقع.
 */
class AuthorController extends Controller
{
    public function __construct(private BookSiteService $site) {}

    /**
     * فهرس المؤلفين بلغة الواجهة (كالمكتبة): من له كتاب ظاهر، مرتبين أبجديًا ومجمّعين بالحرف الأول.
     * رابط كل مؤلف إلى صفحته بلغة الواجهة (العربية والإنجليزية موجودتان لكل مؤلف).
     */
    public function index()
    {
        $language = $this->site->normalizeLanguage(App::getLocale()) ?? 'Arabic';
        $collator = class_exists(\Collator::class) ? new \Collator($this->site->code($language)) : null;

        $authors = Author::whereHas('books', fn ($q) => $q->listed())
            ->withCount(['books as books_count' => fn ($q) => $q->listed()->where('book_author.role', 'author')])
            ->withCount(['books as translations_count' => fn ($q) => $q->listed()->where('book_author.role', 'translator')])
            ->get()
            ->map(function (Author $a) use ($language) {
                $name = $a->name($language);
                $key = \App\Services\Authors\AuthorService::normalize($name);

                return (object) [
                    'name' => $name,
                    'key' => $key,
                    // الحرف الأول بعد التطبيع (أ وإ وآ تحت «ا»)، وللاتيني حرفه الكبير
                    'letter' => mb_strtoupper(mb_substr($key, 0, 1)) ?: '#',
                    'url' => $a->url($language),
                    'lifespan' => $a->lifespan(),
                    'nationality' => $a->nationalityIn($language),
                    'books' => $a->books_count,
                    'translations' => $a->translations_count,
                ];
            })
            ->sort(fn ($x, $y) => $collator ? $collator->compare($x->key, $y->key) : strcmp($x->key, $y->key))
            ->values();

        $groups = $authors->groupBy('letter');
        $url = route('authors.index');
        $title = __('Authors') . ' | ' . \App\Support\Site::shortName();

        $seo = (object) [
            'lang' => $this->site->code($language),
            'title' => $title,
            'description' => __('Authors and translators of the books on :site: biographies, dates and their available books.', ['site' => \App\Support\Site::shortName()]),
            'canonical' => $url,
            'schema' => [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'CollectionPage',
                    'name' => __('Authors'),
                    'url' => $url,
                    'inLanguage' => $this->site->code($language),
                    'mainEntity' => [
                        '@type' => 'ItemList',
                        'numberOfItems' => $authors->count(),
                        'itemListElement' => $authors->values()->map(fn ($a, $i) => [
                            '@type' => 'ListItem', 'position' => $i + 1, 'name' => $a->name, 'url' => $a->url,
                        ])->all(),
                    ],
                ],
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => __('Library'), 'item' => route('books.index')],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => __('Authors'), 'item' => $url],
                    ],
                ],
            ],
        ];

        return view('authors.index', compact('authors', 'groups', 'seo'));
    }

    /** /authors/{slug}: إلى لغة الواجهة إن كانت من لغات صفحته، وإلا العربية */
    public function redirect(string $author)
    {
        [$author] = Author::findBySlug($author);
        abort_if($author === null, 404);
        $preferred = $this->site->normalizeLanguage(App::getLocale());
        $languages = $author->pageLanguages();

        return redirect()->to($author->url($languages->contains($preferred) ? $preferred : 'Arabic'));
    }

    public function show(\Illuminate\Http\Request $request, string $author, string $lang)
    {
        [$author, $moved] = Author::findBySlug($author);
        abort_if($author === null, 404);
        if ($moved) {
            // رابط قديم: إلى رابطه الحالي باللغة نفسها (أو صفحته الافتراضية إن لم تعد له هذه اللغة)
            $target = $author->pageLanguages()->first(fn ($l) => $this->site->slug($l) === Str::lower($lang));

            return redirect()->to($target ? $author->url($target) : route('authors.redirect', $author->slug), 301);
        }
        $languages = $author->pageLanguages();

        // مبدّل لغة الواجهة في الرأس يضيف ?lang=ar|en: لغة هذه الصفحة من رابطها، فيُحوَّل إلى صفحته
        // بتلك اللغة (العربية والإنجليزية موجودتان لكل مؤلف). SetLocale حفظ الاختيار في الجلسة
        if (is_string($request->query('lang'))) {
            $wanted = $this->site->normalizeLanguage($request->query('lang'));

            return redirect()->to($languages->contains($wanted) ? $author->url($wanted) : url()->current());
        }
        $language = $languages->first(fn ($l) => $this->site->slug($l) === Str::lower($lang));
        abort_if($language === null, 404);
        App::setLocale($this->site->interfaceLocale($language));

        // كتبه الظاهرة: المتاحة بلغة الصفحة أولًا (وإن لم يكن منها شيء فكلها، بروابط لغاتها)
        $books = $author->books()->listed()->with(['bookInfos', 'categories'])->get();
        $inLanguage = $books->filter(fn (Book $b) => $this->site->languages($b)->contains($language));
        $shown = $inLanguage->isNotEmpty() ? $inLanguage : $books;
        $cards = $this->site->cards($shown, $this->site->code($language))->keyBy(fn ($c) => $c->book->id);
        $groups = collect(['author' => __('Books'), 'translator' => __('Translated by :name', ['name' => $author->name($language)])])
            ->map(fn ($label, $role) => (object) [
                'label' => $label,
                'cards' => $shown->filter(fn (Book $b) => $b->pivot->role === $role)->map(fn (Book $b) => $cards[$b->id])->values(),
            ])
            ->filter(fn ($g) => $g->cards->isNotEmpty());

        $complete = $languages->filter(fn ($l) => $author->isCompleteIn($l))->values();
        $name = $author->name($language);
        $bio = $author->bioIn($language);
        $lifespan = $author->lifespan();
        $url = $author->url($language);
        $default = $complete->contains($author->language) ? $author->language : ($complete->contains('English') ? 'English' : $complete->first());

        $description = $bio
            ? Str::limit(preg_replace('/\s+/u', ' ', $bio), 160)
            : __(':name: biography and books on :site.', ['name' => $name, 'site' => \App\Support\Site::shortName()]);

        $seo = (object) [
            'lang' => $this->site->code($language),
            // «نبذة عنه وكتبه» مترجمة للعربية والإنجليزية فقط: في غيرهما يبقى العنوان بلغة واحدة
            'title' => $name . ($lifespan ? " ({$lifespan})" : '')
                . (in_array($language, ['Arabic', 'English'], true) ? ' — ' . __('Biography and books') : '')
                . ' | ' . \App\Support\Site::shortName(),
            'description' => $description,
            'robots' => $author->isCompleteIn($language) ? 'index, follow' : 'noindex, follow',
            'canonical' => $url,
            'alternates' => $complete->count() > 1 ? $complete->mapWithKeys(fn ($l) => [$this->site->code($l) => $author->url($l)])->all() : [],
            'xDefault' => $default ? $author->url($default) : null,
            'schema' => [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'ProfilePage',
                    'url' => $url,
                    'inLanguage' => $this->site->code($language),
                    'mainEntity' => array_filter([
                        '@type' => 'Person',
                        'name' => $name,
                        'alternateName' => collect((array) $author->names)->reject(fn ($n) => $n === $name)->unique()->values()->take(10)->all() ?: null,
                        'description' => $bio ? Str::limit(preg_replace('/\s+/u', ' ', $bio), 300) : null,
                        'birthDate' => $author->birth_year > 0 ? (string) $author->birth_year : null,
                        'deathDate' => $author->death_year > 0 ? (string) $author->death_year : null,
                        'nationality' => $author->nationalityIn($language),
                        'sameAs' => $author->wikidataUrl() ? [$author->wikidataUrl()] : null,
                        'url' => $url,
                    ]),
                ],
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => __('Library'), 'item' => route('books.index')],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => __('Authors'), 'item' => route('authors.index')],
                        ['@type' => 'ListItem', 'position' => 3, 'name' => $name, 'item' => $url],
                    ],
                ],
            ],
        ];

        return view('authors.show', [
            'author' => $author,
            'language' => $language,
            'name' => $name,
            'bio' => $bio,
            'lifespan' => $lifespan,
            'hijri' => $author->lifespan(hijri: true),
            'nationality' => $author->nationalityIn($language),
            'direction' => $this->site->direction($language),
            'groups' => $groups,
            'otherLanguage' => $inLanguage->isEmpty() && $books->isNotEmpty(),
            'languages' => $languages->map(fn ($l) => (object) [
                'name' => $this->site->nativeName($l), 'url' => $author->url($l), 'current' => $l === $language,
            ]),
            'seo' => $seo,
            'site' => $this->site,
        ]);
    }
}
