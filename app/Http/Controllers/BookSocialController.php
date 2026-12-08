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
                $track = fn (string $u) => $u . (str_contains($u, '?') ? '&' : '?') . http_build_query([
                    'utm_source' => 'x', 'utm_medium' => 'social', 'utm_campaign' => 'thread-' . $thread->id,
                ]);
                $link = $track($url);
                $links = [
                    'book' => $track($this->site->url($book, $language, 'book')),
                    'chapter' => fn (int $n) => $track($this->chapterUrl($book, $language, $n) ?? $this->site->url($book, $language, 'book')),
                ];
                $tweets = array_map(fn ($t) => $this->fill($t, $link, $links), $thread->tweets());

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
            'handle' => \App\Support\Site::xHandle(),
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
    private function fill(string $tweet, string $link, array $links): string
    {
        $handle = \App\Support\Site::xHandle();
        // {book_link}: واجهة الكتاب (تغريدة التعريف)، {link:3}: صفحة الفصل 3 (تغريدة لكل فصل)
        $tweet = str_replace('{book_link}', $links['book'], $tweet);
        $tweet = preg_replace_callback('/\{link:(\d+)\}/u', fn ($m) => $links['chapter']((int) $m[1]), $tweet);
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

        // تغريدة لكل فصل: سلسلة عن الكتاب، وكل تغريدة برابط فصلها
        if (($thread->data['mode'] ?? null) === 'per_chapter') {
            // الترجمة لا تعرف أرقام الفصول: عددها تغريدات السلسلة عدا تغريدة التعريف
            $count = count((array) ($thread->data['chapters'] ?? [])) ?: max(0, count($thread->tweets()) - 1);

            return [$home, __('One post per chapter') . ' · ' . $count . ' ' . __('chapters')];
        }

        $number = $thread->chapterNumber();
        if ($number === null) {
            return [$home, count($thread->chapterNumbers()) > 1
                ? __('Chapters :list', ['list' => implode('، ', $thread->chapterNumbers())])
                : __('Whole book')];
        }

        $chapter = $this->chapter($book, $language, $number);
        if (! $chapter) {
            return [$home, __('Chapter :n', ['n' => $number])];
        }

        return [$this->chapterUrl($book, $language, $number) ?? $home, $chapter->title];
    }

    /** صفحة الفصل المنشورة: نصه إن كان منشورًا للعامة، وإلا ملخصه أو نقاطه */
    private function chapterUrl(Book $book, string $language, int $number): ?string
    {
        $chapter = $this->chapter($book, $language, $number);
        $page = match (true) {
            ! $chapter => null,
            $book->fullTextPublic() && $chapter->has_text => 'chapter',
            $chapter->has_summary => 'summary',
            $chapter->has_key_points => 'key_point',
            default => null,
        };

        return $page ? $this->site->url($book, $language, $page, $chapter) : null;
    }

    private array $outlines = [];

    private function chapter(Book $book, string $language, int $number): ?object
    {
        $this->outlines[$language] ??= $this->site->outline($book, $language);

        return $this->outlines[$language]->firstWhere('number', $number);
    }
}
