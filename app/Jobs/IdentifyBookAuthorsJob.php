<?php

namespace App\Jobs;

use App\Models\AuthorSuggestion;
use App\Models\Book;
use App\Models\SourceBook;
use App\Services\AiProcessorService;
use App\Services\Authors\AuthorService;
use App\Services\Authors\WikidataService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * يحدد مؤلفي الكتب ومترجميها: النموذج يتعرف على الشخص من صيغ اسمه في لغات الكتاب، وWikidata
 * تعطي الحقائق (الرمز والتواريخ والجنسية واللغة والأسماء). النتيجة اقتراح ينتظر اعتماد المدير.
 * كتب المصادر (Standard Ebooks وLoveRead) فيها المؤلفون من Wikidata أصلًا، فلا تحتاج النموذج.
 */
class IdentifyBookAuthorsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const PER_REQUEST = 5;

    public int $tries = 3;

    public int $timeout = 600;

    public function __construct(public array $bookIds, public ?string $provider = null)
    {
        if ($provider === 'local') {
            $this->onQueue(\App\Services\Batch\BatchRunner::queueFor('local'));
            $this->timeout = 900;
        } else {
            $this->onQueue('ai');
        }
    }

    public static function dispatchFor(array $bookIds, ?string $provider = null): int
    {
        $chunks = array_chunk(array_values(array_unique(array_map('intval', $bookIds))), self::PER_REQUEST);
        foreach ($chunks as $chunk) {
            self::dispatch($chunk, $provider);
        }

        return count($chunks);
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(AiProcessorService $ai, WikidataService $wikidata, AuthorService $authors): void
    {
        $books = Book::with('bookInfos')->whereIn('id', $this->bookIds)->get();
        $sources = SourceBook::whereIn('book_id', $books->pluck('id'))->get()->keyBy('book_id');

        // كتب المصادر: المؤلفون والمترجمون من بياناتها مباشرة
        $needAi = collect();
        foreach ($books as $book) {
            $people = $this->fromSource($sources->get($book->id), $wikidata);
            $people ? $this->save($book->id, $people, 'wikidata', $authors) : $needAi->push($book);
        }
        if ($needAi->isEmpty()) {
            return;
        }

        $provider = $this->provider ?: $ai->defaultProvider();
        $ai->useProvider($provider);
        $result = $ai->completeLight($this->prompt($needAi));
        if (! ($result['success'] ?? false)) {
            throw new RuntimeException('Identify authors: ' . ($result['error'] ?? 'unknown error'));
        }

        $saved = 0;
        foreach ($this->parse((string) $result['text']) as $bookId => $people) {
            if (! $needAi->contains('id', $bookId)) {
                continue;
            }
            $resolved = collect($people)->map(fn ($p) => $this->resolve($p, $wikidata))->filter()->values()->all();
            $this->save($bookId, $resolved, $provider, $authors);
            $saved++;
        }

        Log::info("Author suggestions saved for {$saved} of {$needAi->count()} books ({$provider})");
    }

    /** شخص من جواب النموذج ← بيانات Wikidata إن وُجد، وإلا ما قاله النموذج فقط */
    private function resolve(array $p, WikidataService $wikidata): ?array
    {
        $names = array_filter([
            'English' => trim((string) ($p['name_en'] ?? '')),
            'Arabic' => trim((string) ($p['name_ar'] ?? '')),
        ]);
        if (! $names) {
            return null;
        }
        $deathHint = is_numeric($p['death_year'] ?? null) ? (int) $p['death_year'] : null;
        $search = trim((string) ($p['search'] ?? '')) ?: ($names['English'] ?? '');

        $wd = $search !== '' ? $wikidata->findPerson($search, 'en', $deathHint) : null;
        $wd ??= isset($names['Arabic']) ? $wikidata->findPerson($names['Arabic'], 'ar', $deathHint) : null;

        return [
            'role' => ($p['role'] ?? '') === 'translator' ? 'translator' : 'author',
            'qid' => $wd['qid'] ?? null,
            // الاسم العربي والإنجليزي كما في الكتاب أولًا (قد تختلف تسمية Wikidata قليلًا)، ثم بقية لغاته
            'names' => $names + ($wd['names'] ?? []),
            'birth_year' => $wd['birth_year'] ?? null,
            'death_year' => $wd['death_year'] ?? $deathHint,
            'birth_year_hijri' => $wd['birth_year_hijri'] ?? null,
            'death_year_hijri' => $wd['death_year_hijri'] ?? (is_numeric($p['death_year_hijri'] ?? null) ? (int) $p['death_year_hijri'] : null),
            'nationality' => $wd['nationality'] ?? [],
            // لغة الكتابة: ما قاله النموذج إن كان من لغات الشخص في Wikidata (ترتيبها هناك عشوائي)، وإلا الأولى
            'language' => in_array($aiLanguage = app(\App\Services\BookSiteService::class)->normalizeLanguage($p['language'] ?? null), $wd['languages'] ?? [], true)
                ? $aiLanguage : ($wd['language'] ?? $aiLanguage),
        ];
    }

    /** أشخاص كتاب المصدر (authors/translators فيها الاسم وname_ar والتواريخ والرمز أحيانًا) */
    private function fromSource(?SourceBook $source, WikidataService $wikidata): array
    {
        if (! $source || ! $source->authors) {
            return [];
        }
        $people = [];
        foreach (['author' => $source->authors ?? [], 'translator' => $source->translators ?? []] as $role => $list) {
            foreach ($list as $a) {
                $name = trim((string) ($a['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $wd = ! empty($a['wikidata']) ? $wikidata->get($a['wikidata'])
                    : $wikidata->findPerson($name, $source->isLoveRead() ? 'ru' : 'en', $a['death'] ?? null);
                $people[] = [
                    'role' => $role,
                    'qid' => $wd['qid'] ?? null,
                    'names' => array_filter(['English' => $source->isLoveRead() ? ($wd['names']['English'] ?? null) : $name,
                        'Arabic' => trim((string) ($a['name_ar'] ?? '')) ?: null,
                        'Russian' => $source->isLoveRead() ? $name : null]) + ($wd['names'] ?? []),
                    'birth_year' => $wd['birth_year'] ?? ($a['birth'] ?? null),
                    'death_year' => $wd['death_year'] ?? ($a['death'] ?? null),
                    'birth_year_hijri' => $wd['birth_year_hijri'] ?? null,
                    'death_year_hijri' => $wd['death_year_hijri'] ?? null,
                    'nationality' => $wd['nationality'] ?? [],
                    'language' => $wd['language'] ?? null,
                ];
            }
        }

        return $people;
    }

    /** يحفظ الاقتراح، مع المؤلف المطابق إن كان مسجلًا */
    private function save(int $bookId, array $people, string $provider, AuthorService $authors): void
    {
        foreach ($people as &$p) {
            $p['author_id'] = $authors->match($p['qid'] ?? null, $p['names'] ?? [])?->id;
        }
        AuthorSuggestion::updateOrCreate(['book_id' => $bookId], ['people' => $people, 'provider' => $provider]);
    }

    private function prompt($books): string
    {
        $entries = $books->map(function (Book $book) {
            $lines = ["Book id: {$book->id}"];
            // العنوان والمؤلف بلغة الكتاب الأصلية والعربية والإنجليزية، وصيغ الاسم المختلفة في بقية اللغات
            $infos = $book->bookInfos;
            $own = app(\App\Services\BookSiteService::class)->normalizeLanguage($book->book_language);
            foreach ($infos->filter(fn ($i) => in_array($i->language, array_filter([$own, 'Arabic', 'English']), true)) as $info) {
                $lines[] = "Title ({$info->language}): " . $info->fullTitle();
            }
            $forms = $infos->pluck('author')->map(fn ($a) => trim((string) $a))->filter()->unique()->take(6);
            if ($forms->isNotEmpty()) {
                $lines[] = 'Author as written in the book details: ' . $forms->implode(' | ');
            }
            $summary = trim((string) ($infos->firstWhere('language', 'English')?->book_summary ?? $infos->first()?->book_summary ?? ''));
            if ($summary !== '') {
                $lines[] = 'Summary: ' . mb_substr(preg_replace('/\s+/u', ' ', strip_tags($summary)), 0, 400);
            }

            return implode("\n", $lines);
        })->implode("\n\n");

        return <<<PROMPT
        Identify the author(s) and translator(s) of each book below. The author field may mix several people, contain the translator, or use different spellings in different languages.

        {$entries}

        For each person give:
        - "role": "author" or "translator" (translator only if the book is clearly a translation and the translator is named).
        - "name_en": the name as commonly written in English (e.g. "Ibn Khaldun").
        - "name_ar": the name as commonly written in Arabic (e.g. "ابن خلدون"), full and correctly spelled, without honorifics.
        - "search": the best name to find this person on Wikidata (usually the English name).
        - "death_year": the death year AD if you know it, else null (negative for BC). Used only to tell apart people with the same name.
        - "death_year_hijri": the death year AH only for authors of the Islamic heritage whose AH date is well known, else null.
        - "language": the language the person mainly wrote in, in English (e.g. "Arabic").
        Do not invent people: if a name is unknown to you, still return it as written, with death_year null.

        Reply with JSON only, no code fences: {"books": [{"id": 123, "people": [{"role": "author", "name_en": "...", "name_ar": "...", "search": "...", "death_year": 1406, "death_year_hijri": 808, "language": "Arabic"}]}]}
        PROMPT;
    }

    /** @return array<int, array<int, array>> */
    private function parse(string $text): array
    {
        $data = \App\Support\AiJson::decode($text);
        if (! is_array($data['books'] ?? null)) {
            // النموذج المحلي يخطئ أحيانًا في الأقواس (]]} زائدة): كل شخص كائن مسطح، فيُلتقط وحده
            // ويُنسب إلى آخر "id" قبله
            $out = [];
            preg_match_all('/\{[^{}]*"role"[^{}]*\}/u', $text, $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[0] as [$json, $offset]) {
                $person = json_decode($json, true);
                if (is_array($person) && preg_match_all('/"id"\s*:\s*(\d+)/', substr($text, 0, $offset), $ids)) {
                    $out[(int) end($ids[1])][] = $person;
                }
            }
            if (! $out) {
                throw new RuntimeException('Identify authors: unreadable AI reply: ' . mb_substr($text, 0, 300));
            }

            return $out;
        }

        $out = [];
        foreach ($data['books'] as $row) {
            if (is_array($row) && isset($row['id'])) {
                $out[(int) $row['id']] = array_values(array_filter((array) ($row['people'] ?? []), 'is_array'));
            }
        }

        return $out;
    }
}
