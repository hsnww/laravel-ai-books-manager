<?php

namespace App\Jobs;

use App\Models\Author;
use App\Models\Book;
use App\Services\AiProcessorService;
use App\Services\BookSiteService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * يكمل صفحة المؤلف بكل لغات كتبه بطلبين على الأكثر مهما كثرت اللغات:
 * 1) النبذة بالإنجليزية من حقائق Wikidata (إن لم تكن موجودة، أو بطلب إعادة الكتابة).
 * 2) ترجمة النبذة والاسم والجنسية إلى كل اللغات الناقصة دفعة واحدة.
 * لا يمس نصًا كتبه المدير في لغة ما (إلا النبذة عند إعادة الكتابة).
 */
class AuthorLanguagesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 600;

    public function __construct(public int $authorId, public ?string $provider = 'local', public bool $rewrite = false)
    {
        if ($provider === 'local') {
            $this->onQueue(\App\Services\Batch\BatchRunner::queueFor('local'));
            $this->timeout = 900;
        } else {
            $this->onQueue('ai');
        }
    }

    /**
     * نُشر محتوى كتاب بلغة: إن نقصت هذه اللغة عند أحد مؤلفيه يُطلب إكمالها (مرة في اليوم لكل مؤلف).
     * يُستدعى من أحداث حفظ المخرجات، فيبدأ بفحص رخيص في الكاش.
     */
    public static function queueForBook(int $bookId, ?string $language): void
    {
        $language = app(BookSiteService::class)->normalizeLanguage($language);
        if (! $language || ! Cache::add("author-languages:check:{$bookId}:{$language}", 1, now()->addDay())) {
            return;
        }
        $ids = DB::table('book_author')->where('book_id', $bookId)->pluck('author_id');
        foreach (Author::whereIn('id', $ids)->get() as $author) {
            if (! $author->isCompleteIn($language) && Cache::add("author-languages:queued:{$author->id}", 1, now()->addDay())) {
                self::dispatch($author->id, 'local')->delay(now()->addMinutes(10));
            }
        }
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(AiProcessorService $ai, BookSiteService $site): void
    {
        $author = Author::find($this->authorId);
        if (! $author) {
            return;
        }
        $languages = $author->pageLanguages();
        $provider = $this->provider ?: $ai->defaultProvider();
        $ai->useProvider($provider);

        $bio = (array) $author->bio;
        if ($this->rewrite || trim((string) ($bio['English'] ?? '')) === '') {
            $english = $this->ask($ai, $this->bioPrompt($author));
            $text = trim((string) ($english['bio'] ?? ''));
            if ($text === '') {
                throw new RuntimeException("Author {$author->id}: empty biography from the AI");
            }
            // إعادة الكتابة: كل اللغات تُترجم من جديد لتطابق النبذة الجديدة
            $bio = $this->rewrite ? ['English' => $text] : ['English' => $text] + $bio;
            $nationality = trim((string) ($english['nationality'] ?? ''));
            if ($nationality !== '' && trim((string) ($author->nationality['English'] ?? '')) === '') {
                $author->nationality = ['English' => $nationality] + (array) $author->nationality;
            }
            $author->bio = $bio;
        }

        $names = (array) $author->names;
        $nationalities = (array) $author->nationality;
        // الإنجليزية مصدر الترجمة لكن قد ينقصها الاسم (مؤلف بلا تسمية إنجليزية في Wikidata):
        // تدخل في الطلب حينها، والنبذة الموجودة لا تُستبدل
        $missing = $languages->filter(fn ($l) => trim((string) ($bio[$l] ?? '')) === ''
            || trim((string) ($names[$l] ?? '')) === '' || trim((string) ($nationalities[$l] ?? '')) === '')->values();

        if ($missing->isNotEmpty()) {
            $translated = $this->ask($ai, $this->translatePrompt($author, $missing->all(), $site));
            // الاسم من Wikidata أو المدير يبقى؛ الترجمة تملأ الناقص فقط
            $fill = function (array $current, string $l, $value): array {
                $value = trim((string) $value);
                if ($value !== '' && trim((string) ($current[$l] ?? '')) === '') {
                    $current[$l] = $value;
                }

                return $current;
            };
            foreach ($missing as $l) {
                $row = (array) ($translated[$l] ?? []);
                $bio = $fill($bio, $l, $row['bio'] ?? '');
                $names = $fill($names, $l, $row['name'] ?? '');
                $nationalities = $fill($nationalities, $l, $row['nationality'] ?? '');
            }
        }

        $author->bio = array_filter($bio);
        $author->names = array_filter($names);
        $author->nationality = array_filter($nationalities) ?: null;
        $author->save();
        // اكتمل اسمه الإنجليزي الآن: رابطه المأخوذ من حروف اسم آخر يصير من اسمه الإنجليزي
        $author->refreshSlugFromEnglish();
        Cache::forget("author-languages:queued:{$author->id}");

        Log::info("Author {$author->id} languages completed: " . $languages->filter(fn ($l) => $author->isCompleteIn($l))->implode(', ') . " ({$provider})");
    }

    private function ask(AiProcessorService $ai, string $prompt): array
    {
        $result = $ai->completeLight($prompt);
        if (! ($result['success'] ?? false)) {
            throw new RuntimeException('Author languages: ' . ($result['error'] ?? 'unknown error'));
        }
        $text = (string) $result['text'];
        $data = \App\Support\AiJson::decode($text);
        if (! is_array($data) && preg_match_all('/"([A-Z][a-z]+)"\s*:\s*(\{[^{}]*\})/u', $text, $m, PREG_SET_ORDER)) {
            // جواب الترجمة بأقواس معطوبة: كائن كل لغة مسطح، فيُلتقط وحده
            $data = [];
            foreach ($m as [, $language, $json]) {
                if (is_array($row = json_decode($json, true))) {
                    $data[$language] = $row;
                }
            }
            $data = $data ?: null;
        }
        if (! is_array($data)) {
            throw new RuntimeException('Author languages: unreadable AI reply: ' . mb_substr($text, 0, 300));
        }

        return $data;
    }

    private function bioPrompt(Author $author): string
    {
        $facts = array_filter([
            'Name: ' . $author->name('English') . (isset($author->names['Arabic']) ? " (Arabic: {$author->names['Arabic']})" : ''),
            $author->birth_year !== null ? "Born: {$author->birth_year}" . ($author->birth_year_hijri ? " ({$author->birth_year_hijri} AH)" : '') : null,
            $author->death_year !== null ? "Died: {$author->death_year}" . ($author->death_year_hijri ? " ({$author->death_year_hijri} AH)" : '') : null,
            ($n = $author->nationalityIn('English')) ? "Country: {$n}" : null,
            $author->language ? "Wrote in: {$author->language}" : null,
            $author->wikidata_qid ? "Wikidata: {$author->wikidata_qid}" : null,
        ]);
        $books = $author->books()->with('bookInfos')->get()
            ->map(fn (Book $b) => ($b->bookInfos->firstWhere('language', 'English') ?? $b->bookInfos->first())?->title)->filter()->unique()->take(10);
        $facts[] = 'Books on our site: ' . ($books->isNotEmpty() ? $books->implode('; ') : '(none yet)');
        $facts = implode("\n", $facts);

        return <<<PROMPT
        Write a short biography of this author for the author page of an online library of book summaries.

        Verified facts (from Wikidata):
        {$facts}

        Rules:
        - "bio": 80 to 120 words in English, neutral and factual: who the author was, the era and place, what they are known for, and what they wrote. Keep every date consistent with the facts above. If you are not sure about something, leave it out; never invent dates, places or titles.
        - "nationality": a short adjective of nationality or origin in English suited to the era (e.g. "Tunisian", "Andalusian", "Russian").

        Inside the texts, quote titles with « » and never with double quotes.

        Reply with JSON only, no code fences: {"bio": "...", "nationality": "..."}
        PROMPT;
    }

    private function translatePrompt(Author $author, array $languages, BookSiteService $site): string
    {
        $list = implode(', ', $languages);
        // بلا اسم إنجليزي: لا يُعرض الاسم العربي على أنه إنجليزي، فيُطلب الاسم الإنجليزي ضمن اللغات
        $name = trim((string) ($author->names['English'] ?? '')) ?: '(unknown: give it under "English")';
        $arabicName = $author->names['Arabic'] ?? '';
        $nationality = $author->nationalityIn('English') ?? '';
        $bio = (string) ($author->bio['English'] ?? '');
        $known = collect((array) $author->names)->map(fn ($n, $l) => "{$l}: {$n}")->implode('; ');
        $example = collect($languages)->mapWithKeys(fn ($l) => [$l => ['name' => '...', 'nationality' => '...', 'bio' => '...']])
            ->toJson(JSON_UNESCAPED_UNICODE);

        return <<<PROMPT
        Translate an author's page into these languages: {$list}.

        Name (English): {$name}
        Name (Arabic): {$arabicName}
        Known spellings: {$known}
        Nationality (English): {$nationality}
        Biography (English):
        {$bio}

        Rules:
        - "name": the name as commonly written in that language (use the known spelling for that language if given). Arabic: full classical form for heritage authors.
        - "nationality": the adjective of nationality or origin in that language.
        - "bio": a faithful, natural translation of the biography; keep all dates and names consistent.

        Inside the texts, quote titles with « » (or the usual quotation marks of the language other than ") and never with double quotes.

        Reply with JSON only, no code fences, one key per language: {$example}
        PROMPT;
    }
}
