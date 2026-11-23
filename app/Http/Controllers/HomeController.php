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

    /**
     * Show the home page with oldest books first (for demo/judging purposes)
     */
    public function index()
    {
        // Get oldest 9 books with their info (for demo/judging purposes)
        $books = Book::with(['bookInfos', 'user'])
            ->orderBy('created_at', 'asc')
            ->take(9)
            ->get();

        // Get books with preferred info based on browser language
        $books = $this->bookInfoService->getBooksWithPreferredInfo($books);

        // Get statistics
        $totalFiles = \App\Models\FileManager::count();
        $supportedLanguages = 16; // Number of supported languages
        $processingTypes = 5; // Number of processing types

        $cards = $this->site->cards($books, App::getLocale());

        return view('welcome', compact('books', 'cards', 'totalFiles', 'supportedLanguages', 'processingTypes'));
    }

    /**
     * Show all books with pagination (oldest first for demo/judging purposes)
     */
    public function books(Request $request)
    {
        // اللغة يحددها SetLocale middleware (?lang ثم الجلسة) — لا نعيد تعيينها هنا

        // Get books with pagination (oldest first for demo/judging purposes)
        $books = Book::with(['bookInfos', 'user'])
            ->orderBy('created_at', 'asc')
            ->paginate(12); // 12 books per page (3 cards × 4 rows)

        // Get books with preferred info based on browser language using BookInfoService
        $books->getCollection()->transform(function ($book) {
            $book->preferred_book_info = $this->bookInfoService->getBookWithPreferredInfo($book);
            return $book;
        });

        $cards = $this->site->cards($books->getCollection(), App::getLocale());

        return view('books.index', compact('books', 'cards'));
    }
} 