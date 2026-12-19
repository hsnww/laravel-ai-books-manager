<?php

namespace App\Jobs;

use App\Models\BookInfo;
use App\Models\SourceBook;
use App\Services\AiProcessorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * معلومات الكتاب بالعربية لكتاب مستورد من Standard Ebooks أو LoveRead: طلب صغير واحد يترجم
 * العنوان واسم المؤلف ووصف الموقع (CC0) إلى العربية، فيظهر الكتاب بالعربية من أول لحظة.
 * لا يمس سجلًا عربيًا موجودًا (قد يكون المدير أنشأه أو عدّله).
 */
class TranslateSourceBookInfoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    /** $provider: claude أو gemini أو local؛ null = المزوّد الافتراضي في الإعدادات */
    public function __construct(public int $sourceBookId, public ?string $provider = null)
    {
        if ($provider === 'local') {
            // المرحّل ينتظر جهاز المعالجة حتى 13 دقيقة: طابور النموذج المحلي بمهلته الأطول
            $this->onQueue(\App\Services\Batch\BatchRunner::queueFor('local'));
            $this->timeout = 900;
        } else {
            $this->onQueue('ai');
        }
    }

    /** بالمزوّد المختار عند الجلب (raw.ai_provider) إن لم يُحدَّد غيره */
    public static function dispatchFor(SourceBook $source, ?string $provider = null): void
    {
        self::dispatch($source->id, $provider ?: ($source->raw['ai_provider'] ?? null));
    }

    /** المزوّدون المتاحون لهذه المهمة (في الخلفية، فالمحلي عبر المرحّل متاح أيضًا) */
    public static function providerOptions(): array
    {
        return collect(app(AiProcessorService::class)->providers())
            ->filter(fn ($p) => $p['available'])
            ->map(fn ($p, $key) => $p['label'] . (($p['online'] ?? null) === false ? ' — ' . __('device offline') : ''))
            ->all();
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(AiProcessorService $ai): void
    {
        $source = SourceBook::with('book.bookInfos')->find($this->sourceBookId);
        $book = $source?->book;
        if (! $book || $book->bookInfos->firstWhere('language', 'Arabic')) {
            return;
        }

        $ai->useProvider($this->provider ?: $ai->defaultProvider());
        $result = $ai->completeLight($source->isLoveRead() ? $this->loveReadPrompt($source) : $this->prompt($source));
        if (! ($result['success'] ?? false)) {
            throw new RuntimeException('Arabic book info: ' . ($result['error'] ?? 'unknown error'));
        }

        $data = $this->parse((string) $result['text']);

        // سباق نادر: أنشأ المدير السجل العربي أثناء الطلب
        if (BookInfo::where('book_id', $book->id)->where('language', 'Arabic')->exists()) {
            return;
        }

        BookInfo::create([
            'book_id' => $book->id,
            'language' => 'Arabic',
            'title' => mb_substr($data['title'], 0, 500),
            'subtitle' => ($data['subtitle'] ?? '') !== '' ? mb_substr($data['subtitle'], 0, 500) : null,
            'author' => mb_substr($data['author'], 0, 500),
            'book_summary' => $data['summary'] ?? null,
        ]);

        if ($source->isLoveRead()) {
            $this->applyLoveReadExtras($source, $data);
        }

        Log::info("Arabic book info created for {$book->book_identify} from {$source->source} metadata");
    }

    /**
     * LoveRead: الناشر والتصنيفات والسلسلة بالعربية، وتصنيف الكتاب في الموقع (إن لم يُصنَّف بعد).
     */
    private function applyLoveReadExtras(SourceBook $source, array $data): void
    {
        $book = $source->book;
        $raw = $source->raw ?? [];

        $publisher = trim((string) ($data['publisher'] ?? ''));
        if ($publisher !== '' && preg_match('/\p{Arabic}/u', $publisher)) {
            $book->update(['publisher' => mb_substr($publisher, 0, 255)]);
            $raw['publisher_ar'] = $publisher;
        }

        $genres = array_values(array_filter(array_map(fn ($g) => trim((string) $g), (array) ($data['genres'] ?? []))));
        if ($genres) {
            $raw['subjects_ar'] = $genres;
        }
        if (trim((string) ($data['series'] ?? '')) !== '') {
            $raw['series_ar'] = trim($data['series']);
        }

        $authors = $source->authors ?? [];
        if (count($authors) === 1 && ($authors[0]['name_ar'] ?? '') === '') {
            $authors[0]['name_ar'] = $data['author'];
        }

        $source->update([
            'title_ar' => mb_substr(trim($data['title'] . (($data['subtitle'] ?? '') !== '' ? ': ' . $data['subtitle'] : '')), 0, 500),
            'short_description_ar' => ($data['summary'] ?? '') ?: null,
            'authors' => $authors,
            'raw' => $raw,
        ]);

        $slugs = array_map('strval', (array) ($data['categories'] ?? []));
        if ($slugs && $book->categories()->doesntExist()) {
            $ids = \App\Models\Category::whereIn('slug', $slugs)->pluck('id')->all();
            if ($ids) {
                $book->categories()->sync(array_slice($ids, 0, 2));
            }
        }
    }

    private function loveReadPrompt(SourceBook $s): string
    {
        $raw = $s->raw ?? [];
        $authors = collect($s->authors ?? [])->map(fn ($a) => $a['name'] . (($a['name_ar'] ?? '') !== '' ? " (Arabic form on Wikidata: {$a['name_ar']})" : ''))->implode('; ');
        $categories = \App\Models\Category::orderBy('sort')->get()
            ->map(fn ($c) => $c->slug . ' = ' . ($c->names['ar'] ?? $c->names['en'] ?? $c->slug))->implode(', ');
        $hints = array_filter([
            ($raw['publisher'] ?? null) ? "Publisher: {$raw['publisher']}" : null,
            ($raw['year'] ?? null) ? "Edition year: {$raw['year']}" : null,
            ($raw['series'] ?? null) ? "Series: {$raw['series']}" : null,
            $s->subjects ? 'Genres: ' . json_encode(array_values($s->subjects), JSON_UNESCAPED_UNICODE) : null,
        ]);
        $hints = $hints ? "\n" . implode("\n", $hints) : '';
        $description = $s->description ?: '(none)';

        return <<<PROMPT
        Write the Arabic catalogue entry for this Russian-language book (from the online library LoveRead).

        Title: {$s->title}
        Author: {$authors}{$hints}

        Description (Russian):
        {$description}

        Rules:
        - "title": the Arabic title. If the book is known in Arabic under an established title, use it; otherwise translate the meaning naturally. Transliterate only proper names.
        - "subtitle": only if the original title has a subtitle, otherwise "".
        - "author": the author's name as commonly written in Arabic (e.g. "ميخائيل بولغاكوف").
        - "summary": an Arabic introduction to the book of about 80–120 words, faithful to the description above; do not invent plot details that are not in it.
        - "publisher": the publisher's name in Arabic letters, without the legal form (ООО, АО…); "" if there is no publisher.
        - "series": the series name in Arabic, or "".
        - "genres": each genre above translated into Arabic, same order and count.
        - "categories": up to 2 slugs from this list that fit the book best (an empty list if none fits): {$categories}

        Reply with JSON only, no code fences: {"title": "...", "subtitle": "...", "author": "...", "summary": "...", "publisher": "...", "series": "...", "genres": ["..."], "categories": ["..."]}
        PROMPT;
    }

    private function prompt(SourceBook $s): string
    {
        $info = $s->book->bookInfos->firstWhere('language', 'English');
        $authors = collect($s->authors ?? [])->map(fn ($a) => $a['name'] . (($a['name_ar'] ?? '') !== '' ? " (Arabic form on Wikidata: {$a['name_ar']})" : ''))->implode('; ');
        $translators = collect($s->translators ?? [])->pluck('name')->implode(', ');
        $hints = array_filter([
            $s->title_ar ? "Known Arabic title (Wikidata or machine translation, may be imperfect): {$s->title_ar}" : null,
            $translators ? "English translation by: {$translators}" : null,
            $s->publication_year ? "First published: {$s->publication_year}" : null,
            $s->subjects ? 'Subjects: ' . implode(', ', $s->subjects) : null,
        ]);
        $hints = $hints ? "\n" . implode("\n", $hints) : '';
        $title = $info?->fullTitle() ?: $s->title;

        return <<<PROMPT
        Write the Arabic catalogue entry for this public-domain book.

        Title: {$title}
        Author: {$authors}{$hints}

        Description (English, CC0 from Standard Ebooks):
        {$s->description}

        Rules:
        - "title": the Arabic title. If the book is known in Arabic under an established title, use it; otherwise translate the meaning naturally. Do not transliterate an English title word by word unless it is a proper name.
        - "subtitle": only if the original title has a subtitle, otherwise "".
        - "author": the author's name as commonly written in Arabic (e.g. "أ. إ. و. ميسون").
        - "summary": an Arabic introduction to the book of about 80–120 words, faithful to the description above; do not invent plot details that are not in it.

        Reply with JSON only, no code fences: {"title": "...", "subtitle": "...", "author": "...", "summary": "..."}
        PROMPT;
    }

    /** @return array{title: string, subtitle: string, author: string, summary: string, publisher: string, series: string, genres: array, categories: array} */
    private function parse(string $text): array
    {
        $text = trim(preg_replace('/^```(?:json)?\s*|\s*```$/u', '', trim($text)));
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        $data = ($start !== false && $end !== false) ? json_decode(substr($text, $start, $end - $start + 1), true) : null;

        $title = trim((string) ($data['title'] ?? ''));
        $author = trim((string) ($data['author'] ?? ''));
        if (! is_array($data) || $title === '' || $author === '' || ! preg_match('/\p{Arabic}/u', $title)) {
            throw new RuntimeException('Arabic book info: unreadable AI reply: ' . mb_substr($text, 0, 300));
        }

        return [
            'title' => $title,
            'subtitle' => trim((string) ($data['subtitle'] ?? '')),
            'author' => $author,
            'summary' => trim((string) ($data['summary'] ?? '')),
            'publisher' => trim((string) ($data['publisher'] ?? '')),
            'series' => trim((string) ($data['series'] ?? '')),
            'genres' => is_array($data['genres'] ?? null) ? $data['genres'] : [],
            'categories' => is_array($data['categories'] ?? null) ? $data['categories'] : [],
        ];
    }
}
