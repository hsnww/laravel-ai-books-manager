<?php

namespace App\Http\Middleware;

use App\Models\Book;
use App\Services\BookChatService;
use App\Services\RatingService;
use App\Support\PageCache;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * يقدّم الصفحات العامة من PageCache للزائر "العادي": غير مسجل، لم يقيّم ولم يستعمل المحادثة،
 * ولا رسالة جلسة تنتظره. هؤلاء (ومنهم كل الزواحف) يرون الصفحة نفسها حرفيًا، إلا رمز CSRF
 * الذي يُستبدل برمز جلستهم. غيرهم تُبنى صفحته كالمعتاد.
 */
class CachePublicPage
{
    private const LISTING_ROUTES = ['home', 'books.index', 'privacy', 'terms', 'authors.index', 'authors.show'];

    /** معاملات الرابط التي تغيّر الصفحة؛ رابط فيه غيرها (utm وغيره) لا يُخزن حتى لا تتضخم النسخ */
    private const QUERY = ['page', 'category', 'lang'];

    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        $key = $this->key($request);
        if ($key === null) {
            return $next($request);
        }
        [$key, $ttl, $isBook] = $key;

        // page-cache:warm يجدد النسخة قبل انتهائها: نسخة أقدم من هذا العمر تُبنى من جديد.
        // خاصية داخلية في الطلب، لا يستطيع زائر إرسالها
        $ttl = min($ttl, $request->attributes->getInt(PageCache::MAX_AGE, $ttl));

        if ($page = PageCache::get($key, $ttl)) {
            if ($isBook && BookChatService::canUse(null)) {
                // ما تفعله لوحة المحادثة للزائر: بعد التسجيل يعود إلى هذه الصفحة
                session(['url.intended' => url()->current()]);
            }

            $response = new Response(str_replace(PageCache::TOKEN, csrf_token(), $page['html']), 200, $page['headers']);
            $response->headers->set('X-Page-Cache', 'HIT');

            return $response;
        }

        $response = $next($request);

        if ($this->storable($response)) {
            $headers = collect($response->headers->all())
                ->except(['set-cookie', 'date', 'cache-control', 'x-page-cache'])
                ->map(fn ($values) => implode(', ', $values))
                ->all();
            PageCache::put($key, str_replace(csrf_token(), PageCache::TOKEN, $response->getContent()), $headers);
            $response->headers->set('X-Page-Cache', 'MISS');
        }

        return $response;
    }

    /** @return array{0: string, 1: int, 2: bool}|null مفتاح الصفحة ومدتها، أو null إن لم تُخزن */
    private function key(Request $request): ?array
    {
        if (! PageCache::enabled() || (! $request->isMethod('GET') && ! $request->isMethod('HEAD'))) {
            return null;
        }

        // الصفحة تحمل روابط مطلقة (canonical وhreflang وكل الروابط) مبنية من عنوان الطلب: طلب على
        // 127.0.0.1:8100 كان يخزّنها بروابط 127.0.0.1 فتُقدَّم هكذا لـ Google (2026-12-19).
        // فلا تُخزن ولا تُقدَّم من المخزن إلا على العنوان الرسمي APP_URL
        if (rtrim($request->getSchemeAndHttpHost(), '/') !== rtrim((string) config('app.url'), '/')) {
            return null;
        }

        $route = $request->route();
        $name = (string) $route?->getName();
        $isBook = str_starts_with($name, 'books.site.');
        if (! $isBook && ! in_array($name, self::LISTING_ROUTES, true)) {
            return null;
        }

        // صفحة المؤلف مع ?lang تُحوَّل إلى لغة الرابط: لا تُخزن ولا تُقدَّم نسخة مخزنة قديمة منها
        if ($name === 'authors.show' && $request->has('lang')) {
            return null;
        }

        if (! $this->plainVisitor($request, $isBook)) {
            return null;
        }

        $query = $request->query();
        if (array_diff(array_keys($query), self::QUERY) || array_filter($query, fn ($v) => ! is_string($v))) {
            return null;
        }
        ksort($query);

        if ($isBook) {
            $identify = (string) $route->parameter('bookIdentify');
            $bookId = Book::where('slug', $identify)->value('id') ?? Book::where('book_identify', $identify)->value('id');
            if (! $bookId) {
                return null;
            }
            $scope = 'book:' . $bookId;
        } else {
            $scope = 'listing';
        }

        // لغة الواجهة: في القوائم من الجلسة أو المتصفح، وفي موقع الكتاب يحددها المتحكم من لغة المحتوى
        $key = implode('|', [
            // صفحة المؤلف كموقع الكتاب: لغة الواجهة يحددها المتحكم من لغة الرابط
            $request->path(), http_build_query($query), $isBook || $name === 'authors.show' ? '' : App::getLocale(),
            PageCache::version('all'), $scope, PageCache::version($scope),
        ]);

        return [$key, $isBook ? PageCache::BOOK_TTL : PageCache::LISTING_TTL, $isBook];
    }

    /** زائر يرى الصفحة كما يراها أي زائر جديد */
    private function plainVisitor(Request $request, bool $isBook): bool
    {
        if ($request->user() || $request->cookie(RatingService::COOKIE)) {
            return false;
        }

        $session = $request->session();
        foreach (['book_chat_guest', 'comment_status', 'errors', 'status', '_flash.new', '_flash.old'] as $key) {
            if (filled($session->get($key))) {
                return false;
            }
        }

        // تجربة المحادثة تُحسب أيضًا بعنوان IP: من استهلك منها شيئًا يرى رصيده الحقيقي
        return ! $isBook || ! BookChatService::canUse(null)
            || BookChatService::guestTrialLeft(null) === BookChatService::guestTrial();
    }

    private function storable(SymfonyResponse $response): bool
    {
        return $response instanceof Response
            && $response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && is_string($response->getContent()) && $response->getContent() !== '';
    }
}
