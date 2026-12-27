<?php

namespace App\Models;

use App\Services\BookSiteService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * مؤلف أو مترجم. الأسماء والنبذة والجنسية لكل لغة بأسماء اللغات كما في books_info.language
 * (Arabic، English، Urdu...)، فتُعرض صفحته بكل لغة نُشر بها أحد كتبه.
 */
class Author extends Model
{
    public const ROLES = ['author', 'translator'];

    protected $fillable = [
        'slug', 'wikidata_qid', 'names', 'bio', 'nationality',
        'birth_year', 'death_year', 'birth_year_hijri', 'death_year_hijri', 'language',
    ];

    protected $casts = [
        'names' => 'array',
        'bio' => 'array',
        'nationality' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (Author $author) {
            $author->slug = $author->slug ?: static::uniqueSlug($author->names ?? []);
        });

        // رابط تغيّر: القديم يُحوَّل إلى المؤلف؛ ورابط صار مستعملًا لا يبقى تحويلًا
        static::updated(function (Author $author) {
            $old = (string) $author->getOriginal('slug');
            if ($author->wasChanged('slug') && $old !== '') {
                static::rememberSlug($old, $author->id);
            }
        });
        static::saved(fn (Author $author) => DB::table('author_slug_redirects')->where('slug', $author->slug)->delete());

        // صفحاته وصفحات كتبه المخزنة تتبع أي تعديل (الاسم يظهر في صفحات الكتب)
        $bump = function (Author $author) {
            \App\Support\PageCache::bumpListing();
            foreach (\Illuminate\Support\Facades\DB::table('book_author')->where('author_id', $author->id)->pluck('book_id') as $bookId) {
                \App\Support\PageCache::bumpBook($bookId);
            }
        };
        static::saved($bump);
        static::deleting($bump);
    }

    public function books(): BelongsToMany
    {
        return $this->belongsToMany(Book::class, 'book_author')->withPivot('role', 'position');
    }

    /** الاسم بلغة معينة (اسم اللغة أو رمزها)، ثم الإنجليزية، ثم العربية، ثم أي اسم */
    public function name(?string $language = null): string
    {
        return self::pick((array) $this->names, $language) ?? $this->slug;
    }

    public function bioIn(string $language): ?string
    {
        $bio = trim((string) (((array) $this->bio)[self::languageName($language)] ?? ''));

        return $bio !== '' ? $bio : null;
    }

    public function nationalityIn(string $language): ?string
    {
        return self::pick((array) $this->nationality, $language);
    }

    /** لغة مكتملة: لها اسم ونبذة (تُفهرس صفحتها وتدخل خريطة الموقع) */
    public function isCompleteIn(string $language): bool
    {
        $language = self::languageName($language);

        return trim((string) (((array) $this->names)[$language] ?? '')) !== '' && $this->bioIn($language) !== null;
    }

    /**
     * لغات صفحته: كل لغة نُشر بها أحد كتبه الظاهرة، والعربية والإنجليزية دائمًا.
     *
     * @return Collection<int, string>
     */
    public function pageLanguages(): Collection
    {
        $site = app(BookSiteService::class);

        return $this->books()->listed()->get()
            ->flatMap(fn (Book $b) => $site->languages($b))
            ->merge(['Arabic', 'English'])
            ->unique()
            ->sortBy(fn ($l) => $l === 'Arabic' ? 0 : ($l === 'English' ? 1 : 2) . $l)
            ->values();
    }

    /** السنوات للعرض: "1332–1406" أو "ت 1406" (والهجري إن وُجد) */
    public function lifespan(bool $hijri = false): ?string
    {
        [$b, $d] = $hijri ? [$this->birth_year_hijri, $this->death_year_hijri] : [$this->birth_year, $this->death_year];
        $fmt = fn (?int $y) => $y === null ? null : ($y < 0 ? abs($y) . ' ' . __('BC') : (string) $y);

        return match (true) {
            $b !== null && $d !== null => $fmt($b) . '–' . $fmt($d),
            $d !== null => __('died :year', ['year' => $fmt($d)]),
            $b !== null => __('born :year', ['year' => $fmt($b)]),
            default => null,
        };
    }

    public function url(string $language): string
    {
        return route('authors.show', [$this->slug, app(BookSiteService::class)->slug(self::languageName($language))]);
    }

    /**
     * رابط صفحته من صفحة كتاب بلغة ما. الكتاب الظاهر بهذه اللغة يضمن أن للمؤلف صفحة بها؛
     * وإلا فالعربية أو الإنجليزية (موجودتان دائمًا)، فلا يقود الرابط إلى صفحة غير موجودة.
     */
    public function linkFrom(string $language, bool $bookListed = true): string
    {
        $language = self::languageName($language);

        return $this->url($bookListed || in_array($language, ['Arabic', 'English'], true) ? $language : 'English');
    }

    public function wikidataUrl(): ?string
    {
        return $this->wikidata_qid ? "https://www.wikidata.org/wiki/{$this->wikidata_qid}" : null;
    }

    /** يقبل اسم اللغة (Arabic) أو رمزها (ar) ويعيد الاسم */
    public static function languageName(?string $language): string
    {
        $site = app(BookSiteService::class);

        return $site->normalizeLanguage($language) ?? (string) $language;
    }

    private static function pick(array $values, ?string $language): ?string
    {
        $language = self::languageName($language ?? app()->getLocale());
        foreach ([$language, 'English', 'Arabic'] as $l) {
            if (trim((string) ($values[$l] ?? '')) !== '') {
                return trim($values[$l]);
            }
        }
        $first = collect($values)->first(fn ($v) => trim((string) $v) !== '');

        return $first !== null ? trim($first) : null;
    }

    /** رابط لاتيني من الاسم الإنجليزي (أو أي اسم)، فريد */
    public static function uniqueSlug(array $names, ?int $ignoreId = null): string
    {
        $base = Str::slug((string) ($names['English'] ?? '')) ?: Str::slug((string) collect($names)->first()) ?: 'author';
        $base = Str::limit($base, 100, '');
        $slug = $base;
        for ($i = 2; static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /** رابط قديم يُحوَّل إلى هذا المؤلف (عند تغيير الرابط أو دمج مؤلف مكرر فيه) */
    public static function rememberSlug(string $slug, int $authorId): void
    {
        DB::table('author_slug_redirects')->updateOrInsert(['slug' => $slug], ['author_id' => $authorId, 'updated_at' => now(), 'created_at' => now()]);
    }

    /**
     * رابط أُنشئ من حروف اسم غير إنجليزي (مؤلف بلا اسم إنجليزي وقت إنشائه) يُستبدل برابط من اسمه
     * الإنجليزي حين يتوفر، ويبقى القديم تحويلًا. رابط وضعه المدير بنفسه لا يتغير.
     */
    public function refreshSlugFromEnglish(): bool
    {
        $english = Str::slug((string) (((array) $this->names)['English'] ?? ''));
        if ($english === '' || $this->slug === null || str_starts_with($this->slug, Str::limit($english, 100, ''))) {
            return false;
        }
        $fromOther = collect((array) $this->names)->except('English')
            ->contains(fn ($n) => ($s = Str::slug((string) $n)) !== '' && preg_match('/^' . preg_quote($s, '/') . '(-\d+)?$/', $this->slug));
        if (! $fromOther) {
            return false;
        }
        $this->slug = static::uniqueSlug((array) $this->names, $this->id);
        $this->save();

        return true;
    }

    /** المؤلف برابطه الحالي، أو برابط قديم له (فيُحوَّل) */
    public static function findBySlug(string $slug): array
    {
        if ($author = static::where('slug', $slug)->first()) {
            return [$author, false];
        }
        $id = DB::table('author_slug_redirects')->where('slug', $slug)->value('author_id');

        return [$id ? static::find($id) : null, true];
    }
}
