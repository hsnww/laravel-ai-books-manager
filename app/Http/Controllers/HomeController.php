<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookInfo;
use App\Services\BookInfoService;
use App\Services\BookSiteService;
use Illuminate\Support\Facades\App;
use App\Helpers\LanguageHelper;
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
        $books = Book::with(['bookInfos', 'user'])->published() // المخفي لا يظهر للزوار
            ->orderByDesc('created_at')
            ->orderByDesc('id') // كتب أُضيفت في اللحظة نفسها
            ->take(self::HOME_BOOKS)
            ->get();

        // Get books with preferred info based on browser language
        $books = $this->bookInfoService->getBooksWithPreferredInfo($books);

        // Get statistics
        $totalFiles = \App\Models\FileManager::count();
        $supportedLanguages = count($this->site->knownLanguages());
        $processingTypes = 5; // Number of processing types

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

        return view('welcome', compact('books', 'cards', 'totalFiles', 'supportedLanguages', 'processingTypes', 'pinned'));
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

        $books = Book::with(['bookInfos', 'user'])->published() // المخفي لا يظهر للزوار
            ->when($search !== '', fn ($q) => $q->whereHas('bookInfos', fn ($i) => $i
                ->where('title', 'like', '%' . addcslashes($search, '%_\\') . '%')
                ->orWhere('subtitle', 'like', '%' . addcslashes($search, '%_\\') . '%')
                ->orWhere('author', 'like', '%' . addcslashes($search, '%_\\') . '%')))
            ->when($category, fn ($q) => $q->whereHas('categories', fn ($c) => $c->where('categories.id', $category->id)))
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
            ->withCount(['books' => fn ($q) => $q->where('is_published', true)])->get()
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

        return view('books.index', compact('books', 'cards', 'categories', 'category', 'search', 'pinned'));
    }
} 