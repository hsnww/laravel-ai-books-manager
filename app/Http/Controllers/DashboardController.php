<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookPart;
use App\Models\ProcessingHistory;
use App\Models\SummarizedText;
use App\Services\BookSiteService;
use Illuminate\Support\Facades\App;
use Illuminate\View\View;

/**
 * لوحة التحكم بعد تسجيل الدخول: نظرة عامة على الكتب وأدواتها وآخر المعالجات.
 */
class DashboardController extends Controller
{
    /** أسماء أنواع المعالجة للعرض */
    private const TYPES = [
        'enhance' => 'Text Enhancement',
        'translate' => 'Text Translation',
        'summarize' => 'Text Summarization',
        'improve_format' => 'Bullet Points Summary',
        'improve_formatting' => 'Bullet Points Summary',
        'extract_book_info' => 'Book Information Extraction',
        'blog_article' => 'Professional Blog Article',
    ];

    public function __invoke(BookSiteService $site): View
    {
        $books = Book::with('bookInfos')->orderByDesc('created_at')->get();
        $cards = $site->cards($books, App::getLocale());

        $recent = ProcessingHistory::query()
            ->whereIn('processing_status', ['success', 'failed'])
            ->latest('id')
            ->limit(8)
            ->get();
        $identifiers = Book::whereIn('id', $recent->pluck('book_id'))->pluck('book_identify', 'id');

        return view('dashboard', [
            'cards' => $cards,
            'stats' => [
                'books' => $books->count(),
                'ready' => $cards->where('ready', true)->count(),
                'chapters' => $cards->sum('chapters'),
                'summaries' => SummarizedText::count(),
                'processed' => ProcessingHistory::where('processing_status', 'success')->count(),
                'pdf_pending' => BookPart::whereIn('status', ['pending', 'failed'])->count(),
            ],
            'recent' => $recent->map(fn ($h) => (object) [
                'type' => self::TYPES[$h->processing_type] ?? $h->processing_type,
                'success' => $h->processing_status === 'success',
                'file' => $this->fileLabel($h->original_file),
                'language' => $h->target_language,
                'book' => $identifiers[$h->book_id] ?? null,
                'when' => $h->created_at,
                'error' => $h->error_message,
            ]),
        ]);
    }

    /** "0004_مدينة_العريش.txt" ← "4. مدينة العريش"؛ والملفات المدمجة ← "الكتاب كاملًا" */
    private function fileLabel(?string $file): string
    {
        if (! $file) {
            return '—';
        }
        if (str_starts_with($file, 'merged_files_')) {
            return __('Whole book (merged)');
        }
        $base = pathinfo($file, PATHINFO_FILENAME);

        return preg_match('/^(\d+)_(.+)$/u', $base, $m)
            ? ((int) $m[1]) . '. ' . str_replace('_', ' ', $m[2])
            : str_replace('_', ' ', $base);
    }
}
