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
 * معلومات الكتاب بالعربية لكتاب مستورد من Standard Ebooks: طلب صغير واحد يترجم
 * العنوان واسم المؤلف ووصف الموقع (CC0) إلى العربية، فيظهر الكتاب بالعربية من أول لحظة.
 * لا يمس سجلًا عربيًا موجودًا (قد يكون المدير أنشأه أو عدّله).
 */
class TranslateSourceBookInfoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public int $sourceBookId)
    {
        $this->onQueue('ai');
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

        $ai->useProvider($ai->defaultProvider());
        $result = $ai->completeLight($this->prompt($source));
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

        Log::info("Arabic book info created for {$book->book_identify} from Standard Ebooks metadata");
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

    /** @return array{title: string, subtitle?: string, author: string, summary?: string} */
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
        ];
    }
}
