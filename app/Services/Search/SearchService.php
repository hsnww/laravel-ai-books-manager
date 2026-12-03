<?php

namespace App\Services\Search;

use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use App\Services\BookSiteService;
use App\Support\SearchText;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Normalizer;

/**
 * البحث في قطع المحتوى (search_chunks) بفهرس FULLTEXT، مع تطبيق قواعد الرؤية نفسها في صفحات الكتب:
 *  - الكتاب المخفي (is_published = 0): لمن يدير الكتب فقط.
 *  - النص الكامل (أصلي/محسّن/مترجم) لكتاب محمي: للمدير العام ورافع الكتاب فقط (Book::textVisibleTo).
 *  - الفصل المخفي (hidden_chapters): نصه لمن يدير الكتب فقط.
 */
class SearchService
{
    public const PER_PAGE = 20;

    public const MAX_PAGES = 5;

    /** أقصى عدد قطع مرشحة من قاعدة البيانات لكل بحث */
    private const CANDIDATES = 200;

    /** أقصى زمن للاستعلام (ملّي ثانية) */
    private const TIMEOUT_MS = 2000;

    public const KIND_GROUPS = [
        'text' => ['original', 'enhanced', 'translated'],
        'summaries' => ['summary', 'key_points', 'info'],
        'articles' => ['article', 'reading_guide', 'glossary'],
    ];

    /** وزن نوع المحتوى في الترتيب: النبذة والملخصات قبل النص الطويل */
    private const WEIGHTS = ['info' => 3, 'summary' => 2, 'key_points' => 2, 'article' => 1.5, 'reading_guide' => 1.2, 'glossary' => 1.2];

    public function __construct(private BookSiteService $site)
    {
    }

    /**
     * فئة الرؤية في مفتاح التخزين المؤقت: نتائج الزائر لا تختلط بنتائج المدير أو رافع الكتب.
     */
    public function visibilityKey(?User $user): string
    {
        if (! $user) {
            return 'public';
        }
        if ($user->hasRole('super_admin')) {
            return 'super';
        }
        if ($user->canManageBooks()) {
            return 'manager:' . $user->id;
        }

        return Book::where('user_id', $user->id)->exists() ? 'uploader:' . $user->id : 'public';
    }

    /**
     * القطع المطابقة مرتبة: [[id, score], ...]. null إن تجاوز الاستعلام الزمن المسموح.
     *
     * @param  array{book?: ?Book, category?: ?Category, language?: ?string, kind?: ?string}  $filters
     * @return array<int, array{0: int, 1: float}>|null
     */
    public function candidates(array $terms, array $filters, ?User $user): ?array
    {
        $boolean = SearchText::booleanQuery($terms);
        $weights = collect(self::WEIGHTS)->map(fn ($w, $kind) => "WHEN '{$kind}' THEN {$w}")->implode(' ');

        $query = DB::table('search_chunks as c')
            ->join('books as b', 'b.id', '=', 'c.book_id')
            ->selectRaw(
                '/*+ MAX_EXECUTION_TIME(' . self::TIMEOUT_MS . ') */ c.id, '
                . "MATCH(c.norm) AGAINST (? IN BOOLEAN MODE) * (CASE c.kind {$weights} ELSE 1 END) AS score",
                [$boolean]
            )
            ->whereRaw('MATCH(c.norm) AGAINST (? IN BOOLEAN MODE)', [$boolean]);

        $this->applyVisibility($query, $user);

        if ($book = $filters['book'] ?? null) {
            $query->where('c.book_id', $book->id);
        }
        if ($category = $filters['category'] ?? null) {
            $query->whereExists(fn ($q) => $q->selectRaw(1)->from('book_category as bc')
                ->whereColumn('bc.book_id', 'b.id')->where('bc.category_id', $category->id));
        }
        if ($language = $filters['language'] ?? null) {
            $query->where('c.language', $language);
        }
        if ($kinds = self::KIND_GROUPS[$filters['kind'] ?? ''] ?? null) {
            $query->whereIn('c.kind', $kinds);
        }

        try {
            return $query->orderByDesc('score')->orderBy('c.id')->limit(self::CANDIDATES)->get()
                ->map(fn ($row) => [(int) $row->id, round((float) $row->score, 4)])
                ->all();
        } catch (QueryException $e) {
            // 3024: تجاوز MAX_EXECUTION_TIME
            if ((int) ($e->errorInfo[1] ?? 0) === 3024) {
                return null;
            }
            throw $e;
        }
    }

    private function applyVisibility(\Illuminate\Database\Query\Builder $query, ?User $user): void
    {
        $super = $user?->hasRole('super_admin') ?? false;
        $manager = $super || ($user?->canManageBooks() ?? false);

        if (! $manager) {
            $query->where('b.is_published', true)->where('c.hidden', false);
        }

        if (! $super) {
            $query->where(function ($q) use ($user) {
                $q->where('c.full_text', false)
                    ->orWhereIn('b.rights_status', ['public_domain', 'licensed']);
                if ($user) {
                    $q->orWhere('b.user_id', $user->id);
                }
            });
        }
    }

    /**
     * يحوّل القطع المرشحة إلى نتائج جاهزة للعرض (رابط الصفحة، والعنوان، والمقتطف)،
     * مجمّعة حسب الكتاب بترتيب أفضل تطابق. القطع التي لا صفحة لها عند هذا المستخدم تسقط.
     *
     * @param  array<int, array{0: int, 1: float}>  $candidates
     * @return Collection<int, array{book: Book, title: string, url: string, cover: mixed, language: string, matches: array}>
     */
    public function results(array $candidates, array $terms): Collection
    {
        if ($candidates === []) {
            return collect();
        }

        $scores = collect($candidates)->mapWithKeys(fn ($c) => [$c[0] => $c[1]]);
        $chunks = DB::table('search_chunks')->whereIn('id', $scores->keys())->get()
            ->sortByDesc(fn ($c) => $scores[$c->id])
            ->values();

        $books = Book::with(['bookInfos', 'covers'])->whereIn('id', $chunks->pluck('book_id')->unique())->get()->keyBy('id');
        $pattern = SearchText::pattern($terms);

        $groups = [];
        $seen = [];
        foreach ($chunks as $chunk) {
            $book = $books->get($chunk->book_id);
            if (! $book || ! $book->visibleToViewer()) {
                continue;
            }
            if (! $this->site->languages($book)->contains($chunk->language)) {
                continue;
            }

            [$url, $title] = $this->target($book, $chunk) ?? [null, null];
            if (! $url || isset($seen[$url])) {
                continue; // لا صفحة، أو الصفحة نفسها من قطعة أعلى ترتيبًا
            }
            $seen[$url] = true;

            $groups[$book->id] ??= $this->group($book, $chunk->language);
            $groups[$book->id]['matches'][] = [
                'kind' => $chunk->kind,
                'title' => $title,
                'snippet' => SearchText::snippet($chunk->text, $terms),
                'url' => $url . $this->fragment($chunk->text, $pattern),
                'language' => $chunk->language,
                'dir' => $this->site->direction($chunk->language),
            ];
        }

        return collect(array_values($groups));
    }

    /** رابط الصفحة التي تعرض القطعة وعنوانها، أو null إن لم تكن لها صفحة عند هذا المستخدم */
    private function target(Book $book, object $chunk): ?array
    {
        $language = $chunk->language;
        $chapter = $chunk->chapter !== null
            ? $this->site->outline($book, $language)->firstWhere('number', (int) $chunk->chapter)
            : null;

        return match ($chunk->kind) {
            'original', 'enhanced', 'translated' => $chapter?->has_text
                ? [$this->site->url($book, $language, 'chapter', $chapter), $chapter->title]
                : null,
            // ملخص الكتاب كله (merged_files_...) يُعرض في الصفحة الرئيسية للكتاب
            'summary' => $chapter
                ? ($chapter->has_summary ? [$this->site->url($book, $language, 'summary', $chapter), $chapter->title] : null)
                : [$this->site->url($book, $language, 'book'), __('Book summary')],
            'key_points' => $chapter
                ? ($chapter->has_key_points ? [$this->site->url($book, $language, 'key_point', $chapter), $chapter->title] : null)
                : [$this->site->url($book, $language, 'book'), __('Key points')],
            'article' => $chunk->source_id
                ? [$this->site->url($book, $language, 'article', (object) ['id' => $chunk->source_id, 'title' => $chunk->title]), $chunk->title]
                : null,
            'reading_guide' => [$this->site->url($book, $language, 'reading_guide'), __('Reading guide')],
            'glossary' => [$this->site->url($book, $language, 'glossary'), __('Glossary')],
            'info' => [$this->site->url($book, $language, 'book'), __('About the book')],
            default => null,
        };
    }

    private function group(Book $book, string $language): array
    {
        $own = $this->site->normalizeLanguage($book->book_language);

        return [
            'book' => $book,
            'title' => $this->site->info($book, $language)?->title ?: $book->book_identify,
            'url' => $this->site->url($book, $language, 'book'),
            'cover' => $book->coverFor($language, $own),
            'language' => $language,
            'dir' => $this->site->direction($language),
            'matches' => [],
        ];
    }

    /** Text Fragment: يمرّر المتصفح إلى أول تطابق في الصفحة ويظلله */
    private function fragment(string $text, ?string $pattern): string
    {
        if (! $pattern) {
            return '';
        }
        $nfd = Normalizer::normalize($text, Normalizer::FORM_D) ?: $text;
        if (! preg_match($pattern, $nfd, $m)) {
            return '';
        }
        $match = Normalizer::normalize($m[0], Normalizer::FORM_C) ?: $m[0];

        // "-" و"," و"&" فواصل في صيغة Text Fragment
        return '#:~:text=' . str_replace('-', '%2D', rawurlencode($match));
    }
}
