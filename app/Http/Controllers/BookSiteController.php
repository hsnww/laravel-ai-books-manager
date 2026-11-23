<?php

namespace App\Http\Controllers;

use App\Models\BlogArticle;
use App\Models\Book;
use App\Services\BookSiteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\App;
use Illuminate\View\View;

/**
 * "موقع الكتاب": صفحات مستقلة لكل كتاب بروابط قابلة للمشاركة.
 * لغة المحتوى في الرابط تحدد لغة الواجهة واتجاهها.
 */
class BookSiteController extends Controller
{
    public function __construct(private BookSiteService $site)
    {
    }

    /** /books/{book} ← واجهة الكتاب باللغة الافتراضية */
    public function show(string $bookIdentify): RedirectResponse|View
    {
        $book = $this->findBook($bookIdentify);
        $language = $this->site->defaultLanguage($book, App::getLocale());

        // كتاب لم تكتمل معالجته بعد: لا توجد لغات محتوى
        if ($language === null) {
            return view('books.site.pending', [
                'book' => $book,
                'info' => $this->site->info($book, null),
            ]);
        }

        return redirect()->route('books.site.home', [$book->book_identify, $this->site->slug($language)]);
    }

    public function home(string $bookIdentify, string $lang): View
    {
        [$book, $language] = $this->resolve($bookIdentify, $lang);

        $chapters = $this->site->chapters($book, $language);

        return view('books.site.home', $this->shared($book, $language) + [
            'chapters' => $chapters,
            'stats' => $this->site->stats($book, $language),
            'articles' => $this->site->articles($book, $language),
            'bookSummary' => $this->site->bookSummary($book, $language),
        ]);
    }

    public function chapter(string $bookIdentify, string $lang, int $number): View
    {
        [$book, $language] = $this->resolve($bookIdentify, $lang);

        $chapters = $this->site->chapters($book, $language);
        $index = $chapters->search(fn ($c) => $c->number === $number);
        abort_if($index === false, 404);

        $chapter = $chapters[$index];

        return view('books.site.chapter', $this->shared($book, $language) + [
            'chapters' => $chapters,
            'chapter' => $chapter,
            'previous' => $chapters[$index - 1] ?? null,
            'next' => $chapters[$index + 1] ?? null,
            'position' => $index + 1,
            'bodyHtml' => $this->site->render($chapter->body),
            // لغة بملخصات فقط: رابط النص الكامل للفصل نفسه بلغة الكتاب الأصلية
            'fullTextUrl' => $this->fullTextUrl($book, $language, $chapter),
            'summaryHtml' => $this->site->render($chapter->summary),
            // تبديل اللغة يبقى في نفس الفصل إن كان مترجمًا
            'languageUrl' => fn (string $l) => $this->site->chapter($book, $l, $number)
                ? route('books.site.chapter', [$book->book_identify, $this->site->slug($l), $number])
                : route('books.site.home', [$book->book_identify, $this->site->slug($l)]),
        ]);
    }

    public function summary(string $bookIdentify, string $lang): View
    {
        [$book, $language] = $this->resolve($bookIdentify, $lang);

        $chapters = $this->site->chapters($book, $language)->whereNotNull('summary')->values();
        $bookSummary = $this->site->bookSummary($book, $language);
        abort_if($chapters->isEmpty() && ! $bookSummary, 404);

        return view('books.site.summary', $this->shared($book, $language) + [
            'chapters' => $chapters,
            'bookSummaryHtml' => $bookSummary ? $this->site->render($bookSummary->summarized_text) : null,
        ]);
    }

    public function article(string $bookIdentify, string $lang, int $article): View
    {
        [$book, $language] = $this->resolve($bookIdentify, $lang);

        $item = BlogArticle::where('book_id', $book->id)
            ->where('target_language', $language)
            ->findOrFail($article);

        return view('books.site.article', $this->shared($book, $language) + [
            'article' => $item,
            'articleHtml' => $this->site->render($item->article_content),
        ]);
    }

    // ---------------------------------------------------------------------

    private function fullTextUrl(Book $book, string $language, object $chapter): ?string
    {
        if ($chapter->body !== null) {
            return null;
        }

        $own = $this->site->normalizeLanguage($book->book_language);
        if (! $own || $own === $language || ! $this->site->chapter($book, $own, $chapter->number)) {
            return null;
        }

        return route('books.site.chapter', [$book->book_identify, $this->site->slug($own), $chapter->number]);
    }

    private function findBook(string $bookIdentify): Book
    {
        return Book::with('bookInfos')->where('book_identify', $bookIdentify)->firstOrFail();
    }

    /** @return array{0: Book, 1: string} */
    private function resolve(string $bookIdentify, string $slug): array
    {
        $book = $this->findBook($bookIdentify);
        $language = $this->site->resolveLanguage($book, $slug);
        abort_if($language === null, 404);

        // الواجهة تتبع لغة المحتوى (دون تغيير تفضيل الجلسة لبقية الموقع)
        App::setLocale($this->site->interfaceLocale($language));

        return [$book, $language];
    }

    /** بيانات يحتاجها قالب الموقع في كل صفحة */
    private function shared(Book $book, string $language): array
    {
        $info = $this->site->info($book, $language);

        return [
            'book' => $book,
            'language' => $language,
            'lang' => $this->site->slug($language),
            'info' => $info,
            'bookTitle' => $info?->title ?: $book->book_identify,
            'contentDir' => $this->site->direction($language),
            'languages' => $this->site->languages($book)->map(fn ($l) => (object) [
                'name' => $l,
                'slug' => $this->site->slug($l),
                'native' => $this->site->nativeName($l),
            ]),
            'hasSummaries' => $this->site->chapters($book, $language)->whereNotNull('summary')->isNotEmpty()
                || $this->site->bookSummary($book, $language) !== null,
            'site' => $this->site,
        ];
    }
}
