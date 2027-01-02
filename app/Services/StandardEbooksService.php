<?php

namespace App\Services;

use App\Models\Book;
use App\Models\BookInfo;
use App\Models\FileManager;
use App\Models\SourceBook;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * ربط التطبيق بموقع Standard Ebooks عبر سكربتي scripts/standardebooks:
 *  - collect_info.py: يجمع معلومات الكتب إلى جدول source_books.
 *  - download_text.py: ينزّل نص الكتاب (صفحة واحدة) بعلامات #####،
 *    ثم يُنشأ الكتاب في النظام ويُقسَّم إلى فصول آليًا على تلك العلامات.
 */
class StandardEbooksService
{
    public const STATUS_KEY = 'standardebooks:harvest';

    public function __construct(private TextImportService $import)
    {
    }

    /** مجلد التخزين المؤقت للسكربت (يُكمل منه إن توقف الجمع) */
    public function cacheDir(): string
    {
        $dir = storage_path('app/private/standardebooks/cache');
        File::ensureDirectoryExists($dir);

        return $dir;
    }

    /**
     * يجمع معلومات حتى $limit كتابًا جديدًا (لم تُسجل في الجدول بعد) ويحفظها.
     *
     * @return array{collected: int, failed: array<int, string>, total: int, remaining: int}
     */
    public function harvest(int $limit, float $delay, bool $translate = true, bool $wikidata = true, bool $refreshList = false, int $timeout = 1700): array
    {
        $dir = dirname($this->cacheDir());
        $skip = "{$dir}/known_" . uniqid() . '.json';
        $out = "{$dir}/result_" . uniqid() . '.json';
        file_put_contents($skip, json_encode(SourceBook::where('source', 'standardebooks')->pluck('url')->all()));

        try {
            $result = Process::timeout($timeout)->run(array_values(array_filter([
                config('services.python.binary'),
                base_path('scripts/standardebooks/collect_info.py'),
                '--limit', (string) $limit,
                '--delay', (string) $delay,
                '--cache-dir', $this->cacheDir(),
                '--skip-file', $skip,
                '--out', $out,
                $translate ? null : '--no-translate',
                $wikidata ? null : '--no-wikidata',
                $refreshList ? '--refresh-list' : null,
            ])));

            $data = is_file($out) ? json_decode((string) file_get_contents($out), true) : null;
            if (! $result->successful() || ! is_array($data)) {
                throw new RuntimeException('collect_info.py: ' . (trim($result->errorOutput()) ?: trim($result->output()) ?: 'unknown error'));
            }
        } finally {
            @unlink($skip);
            @unlink($out);
        }

        foreach ($data['books'] as $book) {
            $this->store($book);
        }

        return [
            'collected' => count($data['books']),
            'failed' => $data['failed'] ?? [],
            'total' => (int) ($data['total'] ?? 0),
            'remaining' => (int) ($data['remaining'] ?? 0),
        ];
    }

    /** يحفظ كتابًا واحدًا من ناتج collect_info.py */
    public function store(array $b): SourceBook
    {
        $wd = $b['wd'] ?? [];
        $wdAuthors = $wd['authors'] ?? [];
        $namesAr = $b['names_ar'] ?? [];

        $authors = [];
        foreach (array_values($b['authors'] ?? []) as $i => $name) {
            $w = collect($wdAuthors)->firstWhere('name_en', $name) ?? ($wdAuthors[$i] ?? []);
            $authors[] = [
                'name' => $name,
                'name_ar' => $this->arabic($namesAr[$name] ?? '') ?: $this->arabic($w['name_ar'] ?? ''),
                'birth' => $w['birth'] ?? null,
                'death' => $w['death'] ?? null,
            ];
        }
        $deaths = array_column($authors, 'death');
        $deathYear = $authors && ! in_array(null, $deaths, true) ? max($deaths) : null;

        $translators = array_map(fn ($n) => ['name' => $n, 'name_ar' => $this->arabic($namesAr[$n] ?? '')], $b['translators'] ?? []);

        return SourceBook::updateOrCreate(['url' => $b['url']], [
            'source' => 'standardebooks',
            'single_page_url' => $b['single_page'] ?? rtrim($b['url'], '/') . '/text/single-page',
            'title' => mb_substr((string) $b['title'], 0, 500),
            'title_ar' => mb_substr($this->arabic($wd['title_ar'] ?? '') ?: $this->arabic($b['title_ar_mt'] ?? ''), 0, 500) ?: null,
            'authors' => $authors,
            'translators' => $translators,
            'subjects' => $b['subjects'] ?? [],
            'collections' => $b['collections'] ?? [],
            'publication_year' => $wd['pub_year'] ?? null,
            'author_death_year' => $deathYear,
            'words' => (int) str_replace(',', '', (string) ($b['words'] ?? '')) ?: null,
            'description' => $b['description'] ?? null,
            'short_description_ar' => ($b['short_desc_ar'] ?? '') ?: null,
            'summary_ar' => $b['summary_ar'] ?? null,
            'public_domain_note' => mb_substr((string) ($b['public_domain_note'] ?? ''), 0, 500) ?: null,
            'raw' => $b,
        ]);
    }

    /**
     * ينزّل نص الكتاب، وينشئ له ملفًا وكتابًا في النظام، ويقسمه إلى فصول على علامات #####.
     */
    public function download(SourceBook $source, ?int $userId): Book
    {
        // نُزّل من قبل وفشل تقسيمه: يُعاد التقسيم من الملف نفسه دون إنشاء كتاب آخر
        if ($source->book_id && $source->book) {
            $text = Book::sourceTextPath($source->book->book_identify);
            if ($source->status === 'imported' || ! $text) {
                throw new RuntimeException(__('This book was already imported.'));
            }
            $files = $this->split($source->book, Storage::disk('books')->path($text));
            $source->update(['status' => 'imported', 'error' => null, 'sections' => count($files)]);

            return $source->book;
        }

        $identify = 'book' . sprintf('%04d', random_int(1, 9999)) . '_' . date('YmdHis');
        $relative = "uploads/{$identify}.txt";
        $path = Storage::disk('books')->path($relative);
        File::ensureDirectoryExists(dirname($path));

        $result = Process::timeout(600)->run([
            config('services.python.binary'),
            base_path('scripts/standardebooks/download_text.py'),
            '--url', $source->single_page_url,
            '--out', $path,
        ]);

        $lines = array_filter(explode("\n", trim($result->output())));
        $summary = json_decode((string) end($lines), true);
        if (! $result->successful() || ! is_file($path) || ! is_array($summary) || isset($summary['error'])) {
            @unlink($path);
            throw new RuntimeException('download_text.py: ' . ($summary['error'] ?? (trim($result->errorOutput()) ?: 'unknown error')));
        }

        $book = DB::transaction(function () use ($source, $identify, $relative, $path, $userId) {
            FileManager::create([
                'name' => $this->fileTitle($source->title) . '.txt',
                'path' => $relative,
                'size' => filesize($path),
                'type' => 'txt',
                'url' => route('book-files.show', $relative),
                'folder' => 'uploads',
                'modified_at' => now(),
            ]);

            $publicDomain = $source->isPublicDomain();
            $book = Book::create([
                'book_identify' => $identify,
                'user_id' => $userId,
                'book_language' => 'en',
                'rights_status' => $publicDomain ? 'public_domain' : 'protected',
                'rights_death_year' => $source->author_death_year,
                'publisher' => 'Standard Ebooks',
                'publication_year' => $source->publication_year,
                'rights_note' => $this->rightsNote($source),
                'rights_confirmed_by' => $userId,
                'rights_confirmed_at' => now(),
            ]);

            [$title, $subtitle] = BookInfo::splitTitle($source->title);
            BookInfo::create([
                'book_id' => $book->id,
                'title' => $title,
                'subtitle' => $subtitle ?: null,
                'author' => collect($source->authors ?? [])->pluck('name')->implode(', '),
                'book_summary' => $source->description,
                'language' => 'English',
            ]);

            return $book;
        });

        $source->update(['book_id' => $book->id, 'downloaded_at' => now()]);

        $files = $this->split($book, $path);

        $source->update(['status' => 'imported', 'error' => null, 'sections' => count($files)]);

        // معلومات الكتاب بالعربية في الخلفية (طابور ai)، فلا يتأخر الجلب ولا يفشل بسببها
        \App\Jobs\TranslateSourceBookInfoJob::dispatchFor($source);

        return $book;
    }

    /** التقسيم الآلي: كل علامة ##### بداية فصل، وعنوانه السطر الذي بعدها */
    public function split(Book $book, string $path): array
    {
        $files = $this->writeChapters($book->book_identify, $path);
        app(FileManagerService::class)->syncBook($book->book_identify);

        return $files;
    }

    /** ملفات الفصول وحدها على القرص، دون سجلاتها في قاعدة البيانات */
    public function writeChapters(string $identify, string $path): array
    {
        $paragraphs = $this->import->paragraphs($path);
        $parts = [];
        foreach ($paragraphs as $i => $p) {
            if ($p['s']) {
                $parts[] = ['start' => $i, 'title' => mb_substr(trim($p['t']), 0, 200) ?: __('Chapter') . ' ' . (count($parts) + 1)];
            }
        }

        return $this->import->write($identify, $path, $parts);
    }

    /** @return array{running: bool, target: int, collected: int, failed: int, total: ?int, remaining: ?int, message: ?string, updated_at: ?string} */
    public static function status(): array
    {
        return Cache::get(self::STATUS_KEY, []) + [
            'running' => false, 'target' => 0, 'collected' => 0, 'failed' => 0,
            'total' => null, 'remaining' => null, 'message' => null, 'updated_at' => null,
        ];
    }

    public static function putStatus(array $changes): void
    {
        Cache::put(self::STATUS_KEY, array_merge(self::status(), $changes, ['updated_at' => now()->toDateTimeString()]), now()->addDays(7));
    }

    private function rightsNote(SourceBook $source): string
    {
        $note = "Standard Ebooks edition: {$source->url} (CC0 / US public domain).";
        if ($source->isTranslated()) {
            $names = collect($source->translators ?? [])->pluck('name')->implode(', ');
            $note .= ' ' . __('Translated book: check the translator\'s death year before marking it public domain.') . ($names ? " ({$names})" : '');
        } elseif (! $source->author_death_year) {
            $note .= ' ' . __('The author\'s death year is unknown: check it manually.');
        }

        return $note;
    }

    /** النص العربي فقط (الترجمة الآلية قد تعيد الاسم بالحروف اللاتينية) */
    private function arabic(?string $text): string
    {
        $text = trim((string) $text);

        return preg_match('/\p{Arabic}/u', $text) ? $text : '';
    }

    private function fileTitle(string $title): string
    {
        $name = trim(preg_replace('/[^\p{L}\p{N}\-]+/u', '_', $title), '_');

        return mb_substr($name ?: 'book', 0, 120);
    }
}
