<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchRequest;
use App\Models\Book;
use App\Models\Category;
use App\Models\SearchLog;
use App\Rules\Recaptcha;
use App\Services\BookSiteService;
use App\Services\Search\SearchService;
use App\Support\SearchText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Lottery;

/**
 * البحث في محتوى الكتب: كتاب واحد، أو كتب تصنيف، أو كل الكتب.
 *
 * الحماية بالترتيب: صلاحية الكلمات (3 أحرف لكل كلمة، 6 كلمات، 100 حرف) ← reCAPTCHA للزائر
 * (مرة كل 30 دقيقة) ← حدود المعدل (للزائر أضيق، ولبحث كل الكتب أضيق) ← منع تكرار الاستعلام
 * نفسه ← نتائج مخزنة 10 دقائق ← زمن أقصى للاستعلام. كل محاولة (ناجحة أو مرفوضة) تُسجل.
 */
class SearchController extends Controller
{
    /** [الاسم، الحد، المدة بالثواني] */
    private const LIMITS = [
        'manager' => [['minute', 60, 60]],
        'user' => [['minute', 20, 60], ['day', 400, 86400]],
        'guest' => [['minute', 6, 60], ['day', 60, 86400]],
    ];

    /** بحث كل الكتب للزائر: أغلى، فحده أضيق */
    private const GUEST_ALL_PER_MINUTE = 3;

    /** تكرار الاستعلام نفسه من المصدر نفسه */
    private const REPEAT_MAX = 10;

    private const REPEAT_SECONDS = 600;

    private const CACHE_SECONDS = 600;

    private const VERIFIED_MINUTES = 30;

    /** عمليات البحث في الفهرس معًا على مستوى الموقع (الخادم نواة واحدة) */
    private const CONCURRENT_SEARCHES = 2;

    /** أقصى مدة لحجز مكان البحث إن لم يُحرَّر (انهيار الطلب) */
    private const SLOT_SECONDS = 90;

    private SearchService $search;

    private BookSiteService $site;

    public function index(SearchRequest $request): Response|RedirectResponse
    {
        // نسخ جديدة لكل طلب: نسخة المتحكم قد تبقى بين الطلبات، وفي الخدمتين ذاكرة مؤقتة تختلف باختلاف المستخدم
        // البحث في المحتوى متوقف: إلى بحث المكتبة بالعنوان والمؤلف، بالكلمات والتصنيف نفسيهما
        if (! config('site.content_search')) {
            return redirect()->route('books.index', array_filter([
                'q' => trim(mb_substr((string) $request->input('q', ''), 0, 100)),
                'category' => is_string($request->input('category')) ? $request->input('category') : null,
            ]));
        }

        $this->search = app(SearchService::class);
        $this->site = app(BookSiteService::class);

        $user = $request->user();
        $query = trim((string) $request->input('q', ''));
        $locale = app()->getLocale();

        // النطاق: الكتاب والتصنيف يُعتمدان فقط إن كانا موجودين ومرئيين
        $book = ($key = $request->input('book')) ? $this->site->findBook($key) : null;
        $book = $book?->visibleToViewer() ? $book : null;
        $category = ($slug = $request->input('category')) ? Category::where('slug', $slug)->first() : null;
        $scope = $request->input('scope') ?: ($book ? 'book' : ($category ? 'category' : 'all'));
        $scope = match (true) {
            $scope === 'book' && $book => 'book',
            $scope === 'category' && $category => 'category',
            default => 'all',
        };
        if ($scope !== 'book') {
            $book = null;
        }
        if ($scope !== 'category') {
            $category = null;
        }

        $language = $this->site->normalizeLanguage($request->input('language'));
        $language = $language && array_key_exists($language, $this->site->knownLanguages()) ? $language : null;
        $kind = $request->input('kind') ?: null;

        $view = [
            'query' => $query,
            'scope' => $scope,
            'book' => $book,
            'bookTitle' => $book ? ($this->site->info($book, $this->site->defaultLanguage($book, $locale))?->title ?: $book->book_identify) : null,
            'category' => $category,
            'categories' => Category::orderBy('sort')->get(),
            'language' => $language,
            'languages' => $this->site->knownLanguages(),
            'kind' => $kind,
            'results' => null,
            'total' => 0,
            'error' => null,
            'notice' => null,
            'needsCaptcha' => ! $user && Recaptcha::enabled() && ! $this->verified($request),
        ];

        if ($query === '') {
            return $this->page($view);
        }

        $scopeKey = $book?->siteKey() ?? $category?->slug;
        $log = fn (array $data) => $this->log($request, $query, $scope, $scopeKey, $data);

        // 1) صلاحية الكلمات
        $terms = SearchText::terms($query);
        if ($reason = SearchText::rejection($query, $terms)) {
            $log(['rejected' => 'invalid']);

            return $this->page([...$view, 'error' => $this->reasonMessage($reason)], 422);
        }

        // 2) reCAPTCHA للزائر: مرة كل 30 دقيقة، ثم يُحذف الرمز من الرابط
        $token = $request->input('g-recaptcha-response');
        if ($view['needsCaptcha']) {
            if (! is_string($token) || $token === '') {
                return $this->page([...$view, 'notice' => __('Press Search to confirm and show the results.')]);
            }
            if (Validator::make(['t' => $token], ['t' => [new Recaptcha('search')]])->fails()) {
                $log(['rejected' => 'captcha']);

                return $this->page([...$view, 'error' => __('The security check did not complete. Reload the page and try again.')], 422);
            }
            $request->session()->put('search_verified_until', now()->addMinutes(self::VERIFIED_MINUTES)->timestamp);
        }
        if ($request->has('g-recaptcha-response')) {
            return redirect()->to($request->fullUrlWithoutQuery(['g-recaptcha-response']));
        }

        // 3) حدود المعدل ومنع التكرار
        $filters = ['book' => $book, 'category' => $category, 'language' => $language, 'kind' => $kind];
        $signature = sha1(json_encode([$terms, $book?->id, $category?->id, $language, $kind]));
        if ($limited = $this->throttle($request, $scope, $signature)) {
            [$reason, $seconds] = $limited;
            $log(['rejected' => $reason]);
            $message = $reason === 'repeated'
                ? __('You repeated the same search too often. Try again in :m minutes.', ['m' => max(1, (int) ceil($seconds / 60))])
                : __('You have searched too often. Try again in :s seconds.', ['s' => $seconds]);
            if ($seconds > 120 && $reason !== 'repeated') {
                $message = __('You have reached the search limit. Try again in :h hours, or sign in for a higher limit.', ['h' => max(1, (int) ceil($seconds / 3600))]);
            }

            return $this->page([...$view, 'error' => $message], 429, ['Retry-After' => $seconds]);
        }

        // 4) النتائج: مخزنة 10 دقائق لكل (كلمات، نطاق، فئة رؤية)
        $started = microtime(true);
        $cacheKey = 'search:' . $signature . ':' . sha1($this->search->visibilityKey($user));
        $candidates = Cache::get($cacheKey);
        $cached = $candidates !== null;
        $tooLong = fn () => $this->page([...$view, 'error' => __('The search took too long. Try more specific words.')], 503);
        if (! $cached) {
            // بحث تجاوز الزمن قبل قليل: لا يُرسل إلى MySQL مرة أخرى (كان المستخدم يعيده فيتراكم)
            if (Cache::has($cacheKey . ':slow')) {
                $log(['rejected' => 'timeout', 'cached' => true, 'ms' => 0]);

                return $tooLong();
            }
            // عدد محدود من عمليات البحث في الفهرس معًا: الاستعلام الثقيل لا يتوقف عند مهلته مع ngram،
            // فتراكمها استنزف ذاكرة الخادم كله (2026-12-11)
            if (! $slot = $this->acquireSlot()) {
                $log(['rejected' => 'busy']);

                return $this->page([...$view, 'error' => __('The search is busy right now. Try again in a moment.')], 503, ['Retry-After' => 10]);
            }
            try {
                $candidates = $this->search->candidates($terms, $filters, $user);
            } catch (\Illuminate\Database\QueryException $e) {
                $code = (int) ($e->errorInfo[1] ?? 0);
                // 188: النتائج الوسيطة تجاوزت ft_result_cache_limit (كلمة شائعة جدًا): كالبطء، رسالة لا صفحة خطأ
                if ($code === 188) {
                    Cache::put($cacheKey . ':slow', true, self::CACHE_SECONDS);
                    $log(['rejected' => 'timeout', 'ms' => (int) ((microtime(true) - $started) * 1000)]);

                    return $tooLong();
                }
                // 1191: لا فهرس الآن لأنه يُعاد بناؤه (search:rebuild-fulltext)
                if ($code !== 1191) {
                    throw $e;
                }
                $log(['rejected' => 'busy']);

                return $this->page([...$view, 'error' => __('The search is busy right now. Try again in a moment.')], 503, ['Retry-After' => 600]);
            } finally {
                $slot->release();
            }
            if ($candidates === null) {
                Cache::put($cacheKey . ':slow', true, self::CACHE_SECONDS);
                $log(['rejected' => 'timeout', 'ms' => (int) ((microtime(true) - $started) * 1000)]);

                return $tooLong();
            }
            Cache::put($cacheKey, $candidates, self::CACHE_SECONDS);
        }

        $groups = $this->search->results($candidates, $terms);
        $page = (int) $request->input('page', 1);
        $path = route('search');
        $params = $request->except(['page', 'g-recaptcha-response']);

        // كتاب واحد: قائمة تطابقات. غير ذلك: كتب، ولكل كتاب أفضل 3 تطابقات
        $items = $scope === 'book'
            ? $groups->flatMap(fn ($g) => array_map(fn ($m) => [...$m, 'group' => $g], $g['matches']))
            : $groups->map(fn ($g) => [...$g, 'more' => max(0, count($g['matches']) - 3), 'matches' => array_slice($g['matches'], 0, 3)]);
        $items = $items->take(SearchService::PER_PAGE * SearchService::MAX_PAGES);
        $total = $scope === 'book' ? $items->count() : $groups->sum(fn ($g) => count($g['matches']));

        $results = (new LengthAwarePaginator($items->forPage($page, SearchService::PER_PAGE)->values(), $items->count(), SearchService::PER_PAGE, $page, ['path' => $path]))
            ->appends($params);

        $log(['results' => $total, 'cached' => $cached, 'ms' => (int) ((microtime(true) - $started) * 1000)]);

        return $this->page([...$view, 'results' => $results, 'total' => $total, 'terms' => $terms, 'needsCaptcha' => false]);
    }

    /** مكان شاغر لبحث في الفهرس، أو null إن كانت كل الأماكن مشغولة. ينتهي القفل وحده إن مات الطلب */
    private function acquireSlot(): ?\Illuminate\Contracts\Cache\Lock
    {
        for ($i = 1; $i <= self::CONCURRENT_SEARCHES; $i++) {
            $lock = Cache::lock("search:slot:{$i}", self::SLOT_SECONDS);
            if ($lock->get()) {
                return $lock;
            }
        }

        return null;
    }

    private function page(array $data, int $status = 200, array $headers = []): Response
    {
        return response()->view('search.index', $data, $status, $headers);
    }

    private function verified(Request $request): bool
    {
        return (int) $request->session()->get('search_verified_until', 0) > now()->timestamp;
    }

    /**
     * يسجل المحاولة في عدادات الحدود، ويعيد [السبب، الثواني المتبقية] إن تجاوز أحدها.
     */
    private function throttle(Request $request, string $scope, string $signature): ?array
    {
        $user = $request->user();
        $who = $user ? 'u' . $user->id : 'ip' . $request->ip();
        $class = $user ? ($user->canManageBooks() ? 'manager' : 'user') : 'guest';

        $limits = self::LIMITS[$class];
        if ($class === 'guest' && $scope === 'all') {
            $limits[] = ['all-minute', self::GUEST_ALL_PER_MINUTE, 60];
        }
        $limits[] = ['repeat:' . $signature, self::REPEAT_MAX, self::REPEAT_SECONDS];

        foreach ($limits as [$name, $max, $decay]) {
            $key = "search|{$name}|{$who}";
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return [str_starts_with($name, 'repeat:') ? 'repeated' : 'throttled', RateLimiter::availableIn($key)];
            }
        }
        foreach ($limits as [$name, $max, $decay]) {
            RateLimiter::hit("search|{$name}|{$who}", $decay);
        }

        return null;
    }

    private function log(Request $request, string $query, string $scope, ?string $scopeKey, array $data): void
    {
        SearchLog::create([
            'query' => mb_substr(SearchText::normalize($query) ?: $query, 0, 200),
            'scope' => $scope,
            'scope_key' => $scopeKey ? mb_substr($scopeKey, 0, 120) : null,
            'user_id' => $request->user()?->id,
            'ip_hash' => SearchLog::hashIp($request->ip()),
            ...$data,
        ]);

        // حذف السجلات الأقدم من 30 يومًا من حين لآخر (لا مُجدول في هذا الخادم)
        Lottery::odds(1, 200)->winner(fn () => SearchLog::prune())->choose();
    }

    private function reasonMessage(string $reason): string
    {
        return match ($reason) {
            'short' => __('Type at least one word of :n letters or more (shorter words are ignored).', ['n' => SearchText::MIN_TERM]),
            'too_many' => __('Use at most :n words.', ['n' => SearchText::MAX_TERMS]),
            'too_long' => __('The search text is too long (:n characters at most).', ['n' => SearchText::MAX_LENGTH]),
            default => __('Type words to search for.'),
        };
    }
}
