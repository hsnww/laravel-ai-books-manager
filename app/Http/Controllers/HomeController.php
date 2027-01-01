<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookInfo;
use App\Services\BookInfoService;
use App\Services\BookSiteService;
use Illuminate\Support\Facades\App;
use App\Helpers\LanguageHelper;
use App\Support\Site;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    protected $bookInfoService;

    public function __construct(BookInfoService $bookInfoService, private BookSiteService $site)
    {
        $this->bookInfoService = $bookInfoService;
    }

    /** عدد "أحدث الكتب" في الصفحة الرئيسية */
    private const HOME_BOOKS = 8; // صفّان من أربعة

    /** عدد الكتب في كل صفحة من المكتبة (مضاعف 3 لشبكة من 3 أعمدة) */
    public const BOOKS_PER_PAGE = 20; // خمسة صفوف من أربعة

    /**
     * الصفحة الرئيسية: أحدث الكتب (آخر ما أُضيف أولًا)
     */
    public function index()
    {
        // المخفي، والجديد بلا غلاف أو معلومات، لا يظهر؛ والكتاب متعدد الأجزاء ببطاقة واحدة
        $books = Book::with(['bookInfos', 'user'])->listed()->oneCardPerSeries()
            ->orderByDesc('created_at')
            ->orderByDesc('id') // كتب أُضيفت في اللحظة نفسها
            ->take(self::HOME_BOOKS)
            ->get();

        // Get books with preferred info based on browser language
        $books = $this->bookInfoService->getBooksWithPreferredInfo($books);

        // أرقام تهم القارئ: الكتب المنشورة كلها (لا المعروضة هنا فقط)، وما يقرؤه منها
        $totals = $this->site->siteTotals();

        $cards = $this->site->cards($books, App::getLocale());

        // كتب المستخدم المثبتة (وصول سريع أعلى الصفحة)
        $pinned = auth()->check()
            ? $this->site->cards(
                Book::with('bookInfos')->published()
                    ->join('book_pins', 'book_pins.book_id', '=', 'books.id')
                    ->where('book_pins.user_id', auth()->id())
                    ->orderByDesc('book_pins.created_at')
                    ->select('books.*')->get(),
                App::getLocale()
            )
            : collect();

        $featured = $this->featured();

        $seo = $this->homeSeo($totals);

        return view('welcome', compact('books', 'cards', 'totals', 'pinned', 'featured', 'seo'));
    }

    /** وسوم الصفحة الرئيسية بلغة الواجهة: لكل لغة رابطها القانوني، وبينهما hreflang */
    private function homeSeo(array $totals): object
    {
        $locale = App::getLocale();
        $home = route('home');
        $canonical = Site::homeUrl($locale);
        $name = Site::name();

        // العنوان كان اسم الموقع وحده (14 حرفًا) والوصف قصيرًا: يضاف الشعار وأرقام المكتبة
        $title = trim($name . (Site::tagline() !== '' ? ' — ' . Site::tagline() : ''));
        $description = trim(Site::description() . ' ' . __(':books books in :languages languages, with :summaries summaries.', [
            'books' => number_format($totals['books']), 'languages' => $totals['languages'], 'summaries' => number_format($totals['summaries']),
        ]));

        return (object) [
            'title' => $title,
            'description' => $description,
            'canonical' => $canonical,
            'locale' => $locale === 'ar' ? 'ar_AR' : 'en_US',
            'alternates' => collect(Site::LOCALES)->map(fn ($label, $code) => Site::homeUrl($code))->all(),
            'xDefault' => $home,
            // يولّدها tools/build-brand-images.sh
            'image' => asset("images/og-home-{$locale}.png"),
            'schema' => [
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'WebSite',
                        '@id' => "{$home}/#website",
                        'url' => $canonical,
                        'name' => Site::shortName(),
                        'alternateName' => collect(array_keys(Site::LOCALES))
                            ->flatMap(fn ($code) => explode('|', Site::name($code)))
                            ->map(fn ($n) => trim($n))->unique()->reject(fn ($n) => $n === '' || $n === Site::shortName())->values()->all(),
                        'description' => Site::description(),
                        'inLanguage' => $locale,
                        'publisher' => ['@id' => "{$home}/#organization"],
                    ],
                    array_filter([
                        '@type' => 'Organization',
                        '@id' => "{$home}/#organization",
                        'name' => Site::shortName(),
                        'url' => $home,
                        'logo' => asset('images/logo-512.png'),
                        'sameAs' => array_values(Site::social()),
                    ]),
                ],
            ],
        ];
    }

    /**
     * المكتبة: كل الكتب، الأحدث أولًا، بصفحات
     */
    public function books(Request $request)
    {
        // اللغة يحددها SetLocale middleware (?lang ثم الجلسة) — لا نعيد تعيينها هنا

        // البحث (العنوان، العنوان الفرعي، المؤلف بأي لغة) والتصنيف
        $search = trim(mb_substr((string) $request->query('q', ''), 0, 100));
        $category = \App\Models\Category::where('slug', (string) $request->query('category'))->first();

        $books = Book::with(['bookInfos', 'user'])->listed() // المخفي، والجديد بلا غلاف أو معلومات، لا يظهر
            ->when($search !== '', fn ($q) => $q->whereHas('bookInfos', fn ($i) => $i
                ->where('title', 'like', '%' . addcslashes($search, '%_\\') . '%')
                ->orWhere('subtitle', 'like', '%' . addcslashes($search, '%_\\') . '%')
                ->orWhere('author', 'like', '%' . addcslashes($search, '%_\\') . '%')))
            ->when($category, fn ($q) => $q->whereHas('categories', fn ($c) => $c->where('categories.id', $category->id)))
            // بطاقة واحدة لكل كتاب متعدد الأجزاء، إلا عند البحث (قد يُبحث عن جزء بعينه)
            ->when($search === '', fn ($q) => $q->oneCardPerSeries())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::BOOKS_PER_PAGE)
            ->withQueryString(); // يحتفظ بـ ?lang و?q و?category عند التنقل بين الصفحات

        // Get books with preferred info based on browser language using BookInfoService
        $books->getCollection()->transform(function ($book) {
            $book->preferred_book_info = $this->bookInfoService->getBookWithPreferredInfo($book);
            return $book;
        });

        $cards = $this->site->cards($books->getCollection(), App::getLocale());

        // التصنيفات وعدد الكتب الظاهرة في كل منها (لشريط التصفية)
        // تُعرض التصنيفات التي فيها كتب ظاهرة فقط (والمختار حاليًا وإن فرغ، ليمكن إلغاؤه)
        $categories = \App\Models\Category::ordered()
            ->withCount(['books' => fn ($q) => $q->listed()])->get()
            ->filter(fn ($c) => $c->books_count > 0 || $category?->is($c))
            ->values();

        // كتب المستخدم المثبتة: أعلى الصفحة الأولى (وصول سريع)، ما لم يكن يبحث أو يصفّي
        $pinned = collect();
        if ($request->user() && $search === '' && ! $category && $books->currentPage() === 1) {
            $pinned = $this->site->cards(
                Book::with('bookInfos')->published()
                    ->join('book_pins', 'book_pins.book_id', '=', 'books.id')
                    ->where('book_pins.user_id', $request->user()->id)
                    ->orderByDesc('book_pins.created_at')
                    ->select('books.*')->get(),
                App::getLocale()
            );
        }

        // المثبتة من الإدارة: أعلى الصفحة الأولى، ما لم يكن الزائر يبحث أو يصفّي
        $featured = $search === '' && ! $category && $books->currentPage() === 1 ? $this->featured() : collect();

        return view('books.index', compact('books', 'cards', 'categories', 'category', 'search', 'pinned', 'featured'));
    }

    /** الكتب التي ثبّتها المدير لكل الزوار (الأحدث تثبيتًا أولًا)؛ جزء من كتاب متعدد الأجزاء يظهر بجزئه الأول */
    private function featured(): \Illuminate\Support\Collection
    {
        $books = Book::with(['bookInfos', 'user'])->listed()->whereNotNull('featured_at')
            ->orderByDesc('featured_at')->orderByDesc('id')->get();
        $heads = Book::with(['bookInfos', 'user'])->listed()->whereIn('series_id', $books->pluck('series_id')->filter()->unique())
            ->oneCardPerSeries()->get()->keyBy('series_id');
        $books = $books->map(fn (Book $b) => $b->series_id ? ($heads[$b->series_id] ?? $b) : $b)->unique('id')->values();

        return $this->site->cards($books, App::getLocale());
    }
} 