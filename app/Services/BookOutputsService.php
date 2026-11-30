<?php

namespace App\Services;

use App\Models\Book;
use App\Models\BookExtra;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * كل مخرجات المعالجة لكتاب واحد في مكان واحد (ستة جداول): للمراجعة والحذف.
 * يميّز السجلات "المشتركة": أنواع مختلفة حُفظت من الرد نفسه (قبل فصل الأنواع في طلبات مستقلة)،
 * فيحوي كل منها ردود الأنواع الأخرى.
 */
class BookOutputsService
{
    /** النوع ← [الجدول، عمود النص، عمود اللغة، نوع book_extras إن وُجد] */
    public const KINDS = [
        'summary' => ['summarized_texts', 'summarized_text', 'target_language', null],
        'key_points' => ['formatting_improved_texts', 'improved_text', 'target_language', null],
        'translation' => ['translated_texts', 'translated_text', 'target_language', null],
        'enhanced' => ['enhanced_texts', 'enhanced_text', 'target_language', null],
        'article' => ['blog_articles', 'article_content', 'target_language', null],
        'x_thread' => ['book_extras', 'content', 'language', 'x_thread'],
        'reading_guide' => ['book_extras', 'content', 'language', 'reading_guide'],
        'audience' => ['book_extras', 'content', 'language', 'audience'],
        'glossary' => ['book_extras', 'content', 'language', 'glossary'],
    ];

    public static function labels(): array
    {
        return [
            'summary' => __('Summary'),
            'key_points' => __('Key points'),
            'translation' => __('Translation'),
            'enhanced' => __('Enhanced text'),
            'article' => __('Article'),
            'x_thread' => __('X thread'),
            'reading_guide' => __('Reading guide'),
            'audience' => __('Who is this book for?'),
            'glossary' => __('Glossary'),
        ];
    }

    /** @return Collection<int, object> الأحدث أولًا */
    public function all(Book $book): Collection
    {
        $rows = collect();
        foreach (self::KINDS as $kind => [$table, $text, $lang, $extraType]) {
            DB::table($table)->where('book_id', $book->id)
                ->when($extraType, fn ($q) => $q->where('type', $extraType))
                ->get(['id', 'original_file', 'title', "{$text} as body", "{$lang} as language", 'created_at'])
                ->each(fn ($r) => $rows->push((object) [
                    'key' => "{$kind}:{$r->id}",
                    'kind' => $kind,
                    'id' => $r->id,
                    'file' => (string) $r->original_file,
                    'scope' => $this->scope((string) $r->original_file),
                    'title' => trim((string) $r->title),
                    'language' => (string) $r->language,
                    'body' => (string) $r->body,
                    'words' => count(preg_split('/\s+/u', trim((string) $r->body), -1, PREG_SPLIT_NO_EMPTY)),
                    'created_at' => $r->created_at,
                    'shared_with' => [],
                ]));
        }

        // أنواع مختلفة بنفس الملف ونفس ثانية الإنشاء = رد واحد حُفظ تحت عدة أنواع
        $rows->groupBy(fn ($r) => $r->file . '|' . $r->created_at)
            ->filter(fn ($g) => $g->pluck('kind')->unique()->count() > 1)
            ->each(fn ($g) => $g->each(fn ($r) => $r->shared_with = $g->pluck('kind')->reject(fn ($k) => $k === $r->kind)->values()->all()));

        return $rows->sortByDesc(fn ($r) => [$r->created_at, $r->id])->values();
    }

    /** مُخرج واحد بمفتاحه ("summary:12")، من هذا الكتاب فقط */
    public function find(Book $book, string $key): ?object
    {
        [$kind, $id] = array_pad(explode(':', $key, 2), 2, null);
        if (! isset(self::KINDS[$kind]) || ! ctype_digit((string) $id)) {
            return null;
        }
        [$table, $text, , $extraType] = self::KINDS[$kind];

        return DB::table($table)->where('book_id', $book->id)->where('id', (int) $id)
            ->when($extraType, fn ($q) => $q->where('type', $extraType))
            ->first(["{$text} as body"]);
    }

    /**
     * @param  array<int, string>  $keys  "summary:12"، "reading_guide:15"...
     * @return int عدد المحذوف
     */
    public function delete(Book $book, array $keys): int
    {
        $deleted = 0;
        DB::transaction(function () use ($book, $keys, &$deleted) {
            foreach ($keys as $key) {
                [$kind, $id] = array_pad(explode(':', (string) $key, 2), 2, null);
                if (! isset(self::KINDS[$kind]) || ! ctype_digit((string) $id)) {
                    continue;
                }
                [$table, , , $extraType] = self::KINDS[$kind];
                $deleted += DB::table($table)
                    ->where('book_id', $book->id) // لا يُحذف إلا ما يخص هذا الكتاب
                    ->where('id', (int) $id)
                    ->when($extraType, fn ($q) => $q->where('type', $extraType))
                    ->delete();
            }
        });

        return $deleted;
    }

    /**
     * ما سيُحذف مع الفصل: مخرجاته بكل الأنواع واللغات، وملفه، ومخرجات «عدة فصول» التي يدخل فيها (تبقى).
     *
     * @return array{outputs: int, languages: array<int, string>, file: bool, merged: int}
     */
    public function chapterSummary(Book $book, string $file): array
    {
        $outputs = 0;
        $languages = [];
        foreach (self::KINDS as $kind => [$table, , $lang, $extraType]) {
            $rows = DB::table($table)->where('book_id', $book->id)->where('original_file', $file)
                ->when($extraType, fn ($q) => $q->where('type', $extraType))
                ->pluck($lang);
            $outputs += $rows->count();
            $languages = array_merge($languages, $rows->filter()->all());
        }

        $number = preg_match('/^(\d+)_/', $file, $m) ? (int) $m[1] : null;
        $merged = $number === null ? 0 : $this->all($book)
            ->filter(fn ($r) => str_starts_with($r->file, 'merged_files_')
                && in_array($number, (new BookExtra(['original_file' => $r->file]))->chapterNumbers(), true))
            ->count();

        return [
            'outputs' => $outputs,
            'languages' => array_values(array_unique($languages)),
            'file' => is_file($this->chapterPath($book, $file)),
            'merged' => $merged,
        ];
    }

    /**
     * يحذف فصلًا غير صالح كاملًا: كل مخرجاته (كل الأنواع وكل اللغات) ثم ملفه.
     * الملف لا يُمحى بل يُنقل إلى مجلد نسخة احتياطية داخل مجلد الكتاب (لا يظهر في الفصول)،
     * وأرقام بقية الفصول وروابطها لا تتغير.
     *
     * @return array{outputs: int, file: bool}
     */
    public function deleteChapter(Book $book, string $file): array
    {
        $file = basename($file);
        $outputs = 0;

        DB::transaction(function () use ($book, $file, &$outputs) {
            foreach (self::KINDS as [$table, , , $extraType]) {
                $outputs += DB::table($table)->where('book_id', $book->id)->where('original_file', $file)
                    ->when($extraType, fn ($q) => $q->where('type', $extraType))
                    ->delete();
            }
        });

        $moved = false;
        $path = $this->chapterPath($book, $file);
        if (is_file($path)) {
            $backup = dirname($path) . '/deleted_chapters';
            \Illuminate\Support\Facades\File::ensureDirectoryExists($backup);
            $moved = rename($path, $backup . '/' . date('Y-m-d_H-i-s_') . $file);
        }

        // رقم الفصل المحذوف لم يعد يُخفى؛ والحفظ يمسح ذاكرة خريطة الموقع
        $number = preg_match('/^(\d+)_/', $file, $m) ? (int) $m[1] : null;
        if ($number !== null && $book->hidden_chapters) {
            $book->hidden_chapters = array_values(array_filter((array) $book->hidden_chapters, fn ($h) => (int) $h !== $number));
        }
        $book->touch();

        try {
            app(FileManagerService::class)->syncBook($book->book_identify);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('File records sync failed: ' . $e->getMessage(), ['book' => $book->book_identify]);
        }

        return ['outputs' => $outputs, 'file' => $moved];
    }

    /** جداول مخرجات الفصل التي يُعرض عنوانها عنوانًا للفصل في موقع الكتاب */
    public const TITLE_TABLES = ['enhanced_texts', 'translated_texts', 'summarized_texts', 'formatting_improved_texts'];

    /**
     * عنوان الفصل كما يظهر في موقع الكتاب بكل لغة له فيها محتوى (ولغة الكتاب الأصلية دائمًا)
     *
     * @return array<int, array{language: string, title: string, original: bool}>
     */
    public function chapterTitles(Book $book, string $file): array
    {
        $site = app(BookSiteService::class);
        $own = $site->normalizeLanguage($book->book_language) ?? 'Arabic';

        $languages = collect(self::TITLE_TABLES)
            ->flatMap(fn ($t) => DB::table($t)->where('book_id', $book->id)->where('original_file', $file)->distinct()->pluck('target_language'))
            ->map(fn ($l) => $site->normalizeLanguage($l))->filter()
            ->push($own)->unique()
            ->sortBy(fn ($l) => $l === $own ? '0' : '1' . $l)->values();

        return $languages->map(fn ($l) => [
            'language' => $l,
            'title' => (string) ($site->outline($book, $l)->firstWhere('file', $file)?->title ?? ''),
            'original' => $l === $own,
        ])->all();
    }

    /**
     * يغيّر عنوان الفصل بلغة واحدة في كل مخرجاته بها. وبلغة الكتاب الأصلية يُعاد تسمية ملفه أيضًا
     * (اسم الملف هو عنوانه هناك)، وتُحدَّث روابط المخرجات بالاسم الجديد.
     *
     * @return array{file: string, updated: int}
     */
    public function setChapterTitle(Book $book, string $file, string $language, string $title): array
    {
        $site = app(BookSiteService::class);
        $language = $site->normalizeLanguage($language) ?? $language;
        $updated = 0;

        // أسماء اللغات مخزنة أحيانًا بصيغ مختلفة ("arabic"): نطابق ما يعود إلى اللغة نفسها
        foreach (self::TITLE_TABLES as $table) {
            $ids = DB::table($table)->where('book_id', $book->id)->where('original_file', $file)
                ->get(['id', 'target_language'])
                ->filter(fn ($r) => $site->normalizeLanguage($r->target_language) === $language)
                ->pluck('id');
            if ($ids->isNotEmpty()) {
                $updated += DB::table($table)->whereIn('id', $ids)->update(['title' => $title, 'updated_at' => now()]);
            }
        }

        if ($language === ($site->normalizeLanguage($book->book_language) ?? 'Arabic') && is_file($this->chapterPath($book, $file))) {
            $plan = app(ChapterFilesService::class)->rename($book, [$file => $title]);
            $file = $plan[$file] ?? $file;
            try {
                app(FileManagerService::class)->syncBook($book->book_identify);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('File records sync failed: ' . $e->getMessage(), ['book' => $book->book_identify]);
            }
        }

        $book->touch(); // خريطة الموقع

        return ['file' => $file, 'updated' => $updated];
    }

    /** نص يُبنى منه اقتراح العنوان: بداية ملف الفصل، وإلا ملخصه أو نصه بتلك اللغة */
    public function chapterExcerpt(Book $book, string $file, string $language, int $chars = 600): string
    {
        $path = $this->chapterPath($book, $file);
        $text = is_file($path) ? (string) file_get_contents($path) : '';

        if (mb_strlen(trim($text)) < 80) {
            foreach (['summarized_texts' => 'summarized_text', 'formatting_improved_texts' => 'improved_text', 'enhanced_texts' => 'enhanced_text', 'translated_texts' => 'translated_text'] as $table => $column) {
                $body = DB::table($table)->where('book_id', $book->id)->where('original_file', $file)
                    ->orderByDesc('id')->get(['target_language', $column])
                    ->sortByDesc(fn ($r) => app(BookSiteService::class)->normalizeLanguage($r->target_language) === $language)
                    ->first()?->{$column};
                if (mb_strlen(trim((string) $body)) >= 80) {
                    $text = (string) $body;
                    break;
                }
            }
        }

        $text = trim($text);

        return mb_strlen($text) > $chars ? mb_substr($text, 0, $chars) . '…' : $text;
    }

    private function chapterPath(Book $book, string $file): string
    {
        return \Illuminate\Support\Facades\Storage::disk('books')->path('extracted_texts/' . basename($book->book_identify) . '/' . basename($file));
    }

    /** وصف النطاق: "الفصل 5" أو "الكتاب كاملًا" أو "الفصول 2، 3" */
    private function scope(string $file): string
    {
        if (! str_starts_with($file, 'merged_files_')) {
            return preg_match('/^(\d+)_/', $file, $m) ? __('Chapter :n', ['n' => (int) $m[1]]) : $file;
        }

        $extra = new BookExtra(['original_file' => $file]);
        $numbers = $extra->chapterNumbers();

        return match (count($numbers)) {
            0 => __('Several chapters'),
            1 => __('Chapter :n', ['n' => $numbers[0]]),
            default => __('Chapters :list', ['list' => implode('، ', $numbers)]) . (count($numbers) >= 3 ? '…' : ''),
        };
    }
}
