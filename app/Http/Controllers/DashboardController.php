<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookPart;
use App\Models\ProcessingHistory;
use App\Models\SummarizedText;
use App\Services\BookSiteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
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

    /** خيارات عدد الكتب في الصفحة */
    public const PER_PAGE = [10, 15];

    public function __invoke(Request $request, BookSiteService $site): View
    {
        $search = trim(mb_substr((string) $request->query('q', ''), 0, 100));
        $perPage = in_array($request->integer('per_page'), self::PER_PAGE, true) ? $request->integer('per_page') : self::PER_PAGE[0];

        // البحث بعنوان الكتاب أو اسم المؤلف (بأي لغة من معلوماته) أو معرّفه
        $books = Book::with('bookInfos')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $query->where(fn ($q) => $q->where('book_identify', 'like', $like)
                    ->orWhereHas('bookInfos', fn ($i) => $i->where('title', 'like', $like)->orWhere('author', 'like', $like)));
            })
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();
        // بطاقات الصفحة الحالية فقط (كل بطاقة تبني فهرس الكتاب)
        $cards = $site->cards($books->getCollection(), App::getLocale());

        $recent = ProcessingHistory::query()
            ->whereIn('processing_status', ['success', 'failed'])
            ->latest('id')
            ->limit(8)
            ->get();
        $identifiers = Book::whereIn('id', $recent->pluck('book_id'))->pluck('book_identify', 'id');

        return view('dashboard', [
            'cards' => $cards,
            'books' => $books,
            'search' => $search,
            'perPage' => $perPage,
            'stats' => $this->stats($site),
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

    /**
     * إحصائيات كل الكتب (لا الصفحة الحالية). "جاهز" و"الفصول" تحتاج فهرس كل كتاب، فتُحفظ دقائق
     * بدل أن تُبنى مع كل فتح للوحة وكل صفحة وبحث.
     */
    private function stats(BookSiteService $site): array
    {
        $outlines = Cache::remember('dashboard:outline-stats:' . App::getLocale(), now()->addMinutes(10), function () use ($site) {
            $cards = collect();
            Book::with('bookInfos')->chunkById(50, function ($chunk) use ($site, &$cards) {
                $cards = $cards->merge($site->cards($chunk, App::getLocale())->map(fn ($c) => ['ready' => $c->ready, 'chapters' => $c->chapters]));
            });

            return ['ready' => $cards->where('ready', true)->count(), 'chapters' => $cards->sum('chapters')];
        });

        return [
            'books' => Book::count(),
            'ready' => $outlines['ready'],
            'chapters' => $outlines['chapters'],
            'summaries' => SummarizedText::count(),
            'processed' => ProcessingHistory::where('processing_status', 'success')->count(),
            'pdf_pending' => BookPart::whereIn('status', ['pending', 'failed'])->count(),
        ];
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
