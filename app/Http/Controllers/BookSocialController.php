<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookExtra;
use App\Services\BookSiteService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

/**
 * سلاسل تغريدات X التي كتبها المعالج الذكي: جاهزة للنسخ أو للفتح في X (أداة تسويق لمن يدير الكتب).
 * الرمز {link} في التغريدة الأخيرة يُستبدل هنا برابط الصفحة المنشورة مع معرّفات تتبع (utm).
 */
class BookSocialController extends Controller
{
    public function __construct(private BookSiteService $site)
    {
    }

    public function show(string $bookIdentify): View
    {
        $book = Book::with('bookInfos')->where('book_identify', $bookIdentify)->firstOrFail();
        $this->site->ensureSlug($book);
        $own = $this->site->normalizeLanguage($book->book_language) ?? 'Arabic';

        $threads = BookExtra::where('book_id', $book->id)->where('type', 'x_thread')
            ->orderByDesc('updated_at')->get()
            ->map(function (BookExtra $thread) use ($book) {
                $language = $this->site->normalizeLanguage($thread->language) ?? 'Arabic';
                [$url, $scope] = $this->target($book, $language, $thread);
                $link = $url . (str_contains($url, '?') ? '&' : '?') . http_build_query([
                    'utm_source' => 'x', 'utm_medium' => 'social', 'utm_campaign' => 'thread-' . $thread->id,
                ]);
                $tweets = array_map(fn ($t) => $this->fill($t, $link), $thread->tweets());

                return (object) [
                    'id' => $thread->id,
                    'title' => $thread->title,
                    'language' => $this->site->nativeName($language),
                    'dir' => $this->site->direction($language),
                    'scope' => $scope,
                    'link' => $link,
                    'updated' => $thread->updated_at?->diffForHumans(),
                    'tweets' => array_map(fn ($t) => ['text' => $t, 'length' => BookExtra::xLength($t)], $tweets),
                ];
            });

        return view('books.social', [
            'book' => $book,
            'bookTitle' => $this->site->info($book, $own)?->title ?: $book->book_identify,
            'threads' => $threads,
            'handle' => config('services.x.handle'),
        ]);
    }

    public function destroy(string $bookIdentify, int $thread): JsonResponse
    {
        $book = Book::where('book_identify', $bookIdentify)->firstOrFail();
        BookExtra::where('book_id', $book->id)->where('type', 'x_thread')->findOrFail($thread)->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * الرابط والحساب الحاليان مكان الرمزين. بلا حساب مضبوط تُحذف عبارة الحساب ولا يبقى الرمز ظاهرًا.
     */
    private function fill(string $tweet, string $link): string
    {
        $handle = trim((string) config('services.x.handle'));
        $tweet = str_replace('{link}', $link, $tweet);
        $tweet = $handle !== '' ? str_replace('{handle}', $handle, $tweet) : str_replace('{handle}', '', $tweet);

        return trim(preg_replace('/[ 	]{2,}/u', ' ', $tweet));
    }

    /**
     * الصفحة المنشورة التي تدعو إليها السلسلة: نص الفصل إن كان منشورًا للعامة، وإلا ملخصه أو نقاطه،
     * وللسلسلة عن الكتاب كله: واجهة الكتاب.
     *
     * @return array{0: string, 1: string}
     */
    private function target(Book $book, string $language, BookExtra $thread): array
    {
        $home = $this->site->url($book, $language, 'book');

        $number = $thread->chapterNumber();
        if ($number === null) {
            return [$home, count($thread->chapterNumbers()) > 1
                ? __('Chapters :list', ['list' => implode('، ', $thread->chapterNumbers())])
                : __('Whole book')];
        }

        $chapter = $this->site->outline($book, $language)->firstWhere('number', $number);
        if (! $chapter) {
            return [$home, __('Chapter :n', ['n' => $number])];
        }

        $page = match (true) {
            $book->fullTextPublic() && $chapter->has_text => 'chapter',
            $chapter->has_summary => 'summary',
            $chapter->has_key_points => 'key_point',
            default => null,
        };

        return [$page ? $this->site->url($book, $language, $page, $chapter) : $home, $chapter->title];
    }
}
