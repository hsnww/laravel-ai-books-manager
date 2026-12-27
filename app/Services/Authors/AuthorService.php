<?php

namespace App\Services\Authors;

use App\Models\Author;
use App\Models\AuthorSuggestion;
use App\Support\PageCache;
use Illuminate\Support\Facades\DB;

/** مطابقة المؤلفين وإنشاؤهم ودمجهم واعتماد الاقتراحات */
class AuthorService
{
    public function __construct(private WikidataService $wikidata) {}

    /**
     * يطبّع الاسم للمقارنة: بلا تشكيل، والهمزات ألفًا، والتاء المربوطة هاءً، و"بن/ابن" كلمة واحدة،
     * وبلا علامات ترقيم ولا فرق في حالة الأحرف.
     */
    public static function normalize(string $name): string
    {
        $s = mb_strtolower(trim($name));
        $s = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $s);           // التشكيل والتطويل
        $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي']);
        $s = preg_replace('/(^|\s)(ابن|بن)(?=\s)/u', '$1ابن', $s);
        $s = class_exists(\Normalizer::class) ? preg_replace('/\p{Mn}/u', '', \Normalizer::normalize($s, \Normalizer::FORM_D)) : $s;
        $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s);

        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    /** مؤلف موجود: بالرمز في Wikidata أولًا، ثم بأي اسم مطابق بعد التطبيع */
    public function match(?string $qid, array $names): ?Author
    {
        if ($qid && ($author = Author::where('wikidata_qid', $qid)->first())) {
            return $author;
        }
        $wanted = collect($names)->filter()->map(fn ($n) => self::normalize((string) $n))->filter()->unique()->all();
        if (! $wanted) {
            return null;
        }

        // المؤلفون قليلون (مئات): المقارنة في الذاكرة أبسط وأدق من LIKE على JSON
        return Author::all()->first(function (Author $a) use ($wanted, $qid) {
            if ($qid && $a->wikidata_qid && $a->wikidata_qid !== $qid) {
                return false; // شخصان مختلفان في Wikidata وإن تشابه الاسم
            }

            return (bool) array_intersect($wanted, array_map(fn ($n) => self::normalize((string) $n), (array) $a->names));
        });
    }

    /** ينشئ مؤلفًا من شخص في الاقتراح (أو يعيد الموجود إن سبق إنشاؤه) */
    public function createFromPerson(array $p): Author
    {
        if ($existing = $this->match($p['qid'] ?? null, $p['names'] ?? [])) {
            return $existing;
        }

        return Author::create([
            'wikidata_qid' => ($p['qid'] ?? null) ?: null,
            'names' => array_filter((array) ($p['names'] ?? [])),
            'nationality' => array_filter((array) ($p['nationality'] ?? [])) ?: null,
            'birth_year' => $p['birth_year'] ?? null,
            'death_year' => $p['death_year'] ?? null,
            'birth_year_hijri' => $p['birth_year_hijri'] ?? null,
            'death_year_hijri' => $p['death_year_hijri'] ?? null,
            'language' => $p['language'] ?? null,
        ]);
    }

    /** يملأ الحقول الفارغة من Wikidata (بالرمز، أو بالاسم الإنجليزي ثم العربي). لا يمس ما ملأه المدير */
    public function refreshFromWikidata(Author $author): bool
    {
        $data = $author->wikidata_qid
            ? $this->wikidata->get($author->wikidata_qid)
            : ($this->wikidata->findPerson((string) ($author->names['English'] ?? ''), 'en', $author->death_year)
                ?? $this->wikidata->findPerson((string) ($author->names['Arabic'] ?? ''), 'ar', $author->death_year));
        if (! $data) {
            return false;
        }
        if (! $author->wikidata_qid && Author::where('wikidata_qid', $data['qid'])->where('id', '!=', $author->id)->exists()) {
            return false; // الرمز لمؤلف آخر مسجل: مكرر يُدمج يدويًا
        }

        $author->wikidata_qid ??= $data['qid'];
        $author->names = array_filter((array) $author->names) + $data['names'];
        $author->nationality = array_filter((array) $author->nationality) + $data['nationality'] ?: null;
        foreach (['birth_year', 'death_year', 'birth_year_hijri', 'death_year_hijri', 'language'] as $field) {
            $author->{$field} ??= $data[$field];
        }
        $author->save();

        return true;
    }

    /** يدمج المكرر في الأصلي: تنتقل كتبه وتُكمَّل الحقول الفارغة ثم يُحذف */
    public function merge(Author $duplicate, Author $target): void
    {
        DB::transaction(function () use ($duplicate, $target) {
            $rows = DB::table('book_author')->where('author_id', $duplicate->id)->get();
            foreach ($rows as $row) {
                DB::table('book_author')->insertOrIgnore([
                    'book_id' => $row->book_id, 'author_id' => $target->id, 'role' => $row->role, 'position' => $row->position,
                ]);
                PageCache::bumpBook($row->book_id);
            }
            foreach (['names', 'bio', 'nationality'] as $field) {
                $target->{$field} = array_filter((array) $target->{$field}) + array_filter((array) $duplicate->{$field}) ?: null;
            }
            foreach (['birth_year', 'death_year', 'birth_year_hijri', 'death_year_hijri', 'language'] as $field) {
                $target->{$field} ??= $duplicate->{$field};
            }
            $qid = $duplicate->wikidata_qid;
            $oldSlugs = DB::table('author_slug_redirects')->where('author_id', $duplicate->id)->pluck('slug')->push($duplicate->slug);
            $duplicate->delete();
            // روابط المكرر (الحالي والقديمة) تُحوَّل إلى المؤلف الباقي
            foreach ($oldSlugs as $slug) {
                Author::rememberSlug($slug, $target->id);
            }
            $target->wikidata_qid ??= $qid;
            $target->save();
        });
    }

    /** يربط كتبًا بمؤلف بدور (لا يكرر ربطًا موجودًا) */
    public function link(int $bookId, int $authorId, string $role, int $position = 0): void
    {
        DB::table('book_author')->insertOrIgnore([
            'book_id' => $bookId, 'author_id' => $authorId,
            'role' => in_array($role, Author::ROLES, true) ? $role : 'author', 'position' => $position,
        ]);
        PageCache::bumpBook($bookId);
    }

    /**
     * يعتمد اقتراحات الكتب: ينشئ المؤلفين الجدد (أو يستعمل المطابَق) ويربطهم، ثم يحذف الاقتراح.
     * replace: يفك ربط المؤلفين والمترجمين الحاليين أولًا. يعيد [عدد الكتب، عدد المؤلفين الجدد، كل المؤلفين المربوطين].
     *
     * @return array{0: int, 1: int, 2: array<int, int>}
     */
    public function approve(array $bookIds, bool $replace): array
    {
        $suggestions = AuthorSuggestion::whereIn('book_id', $bookIds)->get();
        $created = [];
        $touched = [];

        foreach ($suggestions as $suggestion) {
            DB::transaction(function () use ($suggestion, $replace, &$created, &$touched) {
                if ($replace) {
                    DB::table('book_author')->where('book_id', $suggestion->book_id)->delete();
                }
                foreach (array_values((array) $suggestion->people) as $i => $p) {
                    $author = ! empty($p['author_id']) ? Author::find($p['author_id']) : null;
                    if (! $author) {
                        $before = Author::max('id');
                        $author = $this->createFromPerson($p);
                        if ($author->id > $before) {
                            $created[$author->id] = true;
                        }
                    }
                    $touched[$author->id] = $author->id;
                    $this->link($suggestion->book_id, $author->id, $p['role'] ?? 'author', $i);
                }
                $suggestion->delete();
            });
        }
        PageCache::bumpListing();

        return [$suggestions->count(), count($created), array_values($touched)];
    }
}
