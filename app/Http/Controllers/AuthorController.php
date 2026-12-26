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

    /** /authors/{slug}: إلى لغة الواجهة إن كانت من لغات صفحته، وإلا العربية */
    public function redirect(string $author)
    {
        $author = Author::where('slug', $author)->firstOrFail();
        $preferred = $this->site->normalizeLanguage(App::getLocale());
        $languages = $author->pageLanguages();

        return redirect()->to($author->url($languages->contains($preferred) ? $preferred : 'Arabic'));
    }

    public function show(string $author, string $lang)
    {
        $author = Author::where('slug', $author)->firstOrFail();
        $languages = $author->pageLanguages();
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
                        ['@type' => 'ListItem', 'position' => 2, 'name' => $name, 'item' => $url],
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
