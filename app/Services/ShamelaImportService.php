<?php

namespace App\Services;

use App\Models\Book;
use App\Models\BookInfo;
use App\Models\BookSeries;
use App\Models\FileManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * استيراد كتاب مُصدَّر من المكتبة الشاملة بصيغة HTML، على خطوتين:
 *  1) convert: scripts/shamela/html_to_txt.py يحوّل الملفات إلى نص بعلامات ##### في مجلد مؤقت، ويقرأ بيانات الغلاف.
 *  2) import: بعد مراجعة المدير يُنشأ الكتاب (أو سلسلة: كتاب لكل جزء) مقسمًا على تلك العلامات، جاهزًا للمعالجة.
 */
class ShamelaImportService
{
    /** أكثر من هذا لا تحفظه صفحة مراجعة التقسيم (BookImportController::store) */
    public const MAX_REVIEW_CHAPTERS = 1000;

    public function __construct(private StandardEbooksService $standard)
    {
    }

    /**
     * @param  array<int, array{path: string, name: string}>  $files
     * @param  array{split_parts?: bool, merge_empty?: bool, join_pages?: bool, page_marks?: bool}  $options
     * @return string معرّف التحويل المؤقت (يُمرَّر إلى result وimport)
     */
    public function convert(array $files, array $options = []): string
    {
        $this->cleanOld();
        $token = Str::random(32);
        $dir = $this->dir($token);
        File::ensureDirectoryExists($dir);

        try {
            File::put("{$dir}/files.json", json_encode(array_values($files), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            // أقل من مهلة Cloudflare (100 ث)؛ أكبر كتاب مفرد في الشاملة يحتاج ثواني
            $result = Process::timeout(85)->run(array_values(array_filter([
                config('services.python.binary'),
                base_path('scripts/shamela/html_to_txt.py'),
                '--manifest', "{$dir}/files.json",
                '--out-dir', $dir,
                ($options['split_parts'] ?? false) ? '--split-parts' : null,
                ($options['merge_empty'] ?? true) ? null : '--keep-empty-sections',
                ($options['join_pages'] ?? true) ? null : '--no-join',
                ($options['page_marks'] ?? false) ? '--keep-page-marks' : null,
            ])));

            $data = is_file("{$dir}/result.json") ? json_decode((string) file_get_contents("{$dir}/result.json"), true) : null;
            if (isset($data['error'])) {
                throw new RuntimeException($this->errorMessage($data['error'], (string) ($data['detail'] ?? '')));
            }
            if (! $result->successful() || empty($data['outputs'])) {
                // خطأ غير متوقع: سطره الأخير للمدير، وكامله في السجل
                $error = trim($result->errorOutput()) ?: 'unknown error';
                Log::error('Shamela conversion failed', ['files' => array_column($files, 'name'), 'error' => $error]);
                throw new RuntimeException('html_to_txt.py: ' . Str::afterLast($error, "\n"));
            }
        } catch (Throwable $e) {
            File::deleteDirectory($dir);
            throw $e;
        }

        return $token;
    }

    /**
     * ملخص التحويل: بيانات الغلاف والملفات والنصوص الناتجة
     *
     * @return array{meta: array<string, mixed>, files: array<int, string>, outputs: array<int, array{file: string, label: string, pages: int, words: int, sections: int, titles: array<int, string>}>}|null
     */
    public function result(?string $token): ?array
    {
        $path = $token ? $this->dir($token) . '/result.json' : null;

        return $path && is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
    }

    /**
     * ينشئ الكتاب (أو كتاب السلسلة لكل جزء) من ناتج convert ويقسمه إلى فصوله.
     * كله أو لا شيء: أي خطأ يتراجع عن السجلات ويحذف الملفات التي كُتبت.
     *
     * @param  array<string, mixed>  $data  بيانات النموذج: title, subtitle, author, language وحقول الحقوق
     * @return array<int, Book>
     */
    public function import(string $token, array $data, ?int $userId): array
    {
        $result = $this->result($token);
        if (! $result) {
            throw new RuntimeException(__('The converted text is no longer available. Upload the files again.'));
        }

        $outputs = $result['outputs'];
        $created = [];

        try {
            // الملفات أولًا وخارج المعاملة: تقسيم كتاب ضخم يستغرق ثواني، ومعاملة مفتوحة طوالها
            // تقفل صفوف جدول cache (يكتب فيه حفظ الكتاب) فتتعارض مع زوار الموقع
            foreach ($outputs as $output) {
                $created[] = $identify = $this->newIdentify($created);
                $path = Storage::disk('books')->path("uploads/{$identify}.txt");
                File::ensureDirectoryExists(dirname($path));
                File::copy($this->dir($token) . '/' . basename($output['file']), $path);
                $this->standard->writeChapters($identify, $path);
            }

            $books = DB::transaction(function () use ($outputs, $created, $data, $userId) {
                $series = count($outputs) > 1 ? BookSeries::create(['title' => mb_substr(trim($data['title']), 0, 255)]) : null;

                return array_map(
                    fn (string $identify, array $output, int $i) => $this->createBook($identify, $data, $userId, $series, $i + 1, $output['label']),
                    $created, $outputs, array_keys($outputs)
                );
            }, 3);
        } catch (Throwable $e) {
            foreach ($created as $identify) {
                Storage::disk('books')->delete("uploads/{$identify}.txt");
                Storage::disk('books')->deleteDirectory("extracted_texts/{$identify}");
            }
            throw $e;
        }

        foreach ($created as $identify) {
            try {
                // في معاملة: مئات السجلات بالتزام واحد (ثوانٍ بدل عشرات الثواني)
                DB::transaction(fn () => app(FileManagerService::class)->syncBook($identify));
            } catch (Throwable $e) {
                report($e); // الكتاب محفوظ؛ وسجلات ملفاته تُستكمل عند أول عملية عليها
            }
        }

        $this->discard($token);

        return $books;
    }

    public function discard(?string $token): void
    {
        if ($token) {
            File::deleteDirectory($this->dir($token));
        }
    }

    private function createBook(string $identify, array $data, ?int $userId, ?BookSeries $series, int $number, string $label): Book
    {
        $title = trim($data['title']);
        if ($series) {
            $title .= ' (' . (ctype_digit($label) ? "الجزء {$label}" : ($label ?: "الجزء {$number}")) . ')';
        }

        $relative = "uploads/{$identify}.txt";
        $path = Storage::disk('books')->path($relative);

        FileManager::create([
            'name' => mb_substr(trim(preg_replace('/[^\p{L}\p{M}\p{N}\-]+/u', '_', $title), '_') ?: 'book', 0, 120) . '.txt',
            'path' => $relative,
            'size' => filesize($path),
            'type' => 'txt',
            'url' => route('book-files.show', $relative),
            'folder' => 'uploads',
            'modified_at' => now(),
        ]);

        $language = $data['language'] ?? 'ar';
        $book = Book::create([
            'book_identify' => $identify,
            'user_id' => $userId,
            'book_language' => $language,
            'rights_status' => $data['rights_status'] ?? 'protected',
            'rights_death_year' => $data['rights_death_year'] ?? null,
            'publisher' => $data['publisher'] ?? null,
            'publication_year' => $data['publication_year'] ?? null,
            'purchase_url' => $data['purchase_url'] ?? null,
            'rights_note' => $data['rights_note'] ?? null,
            'rights_confirmed_by' => $userId,
            'rights_confirmed_at' => now(),
            'series_id' => $series?->id,
            'volume_number' => $series ? $number : null,
        ]);

        BookInfo::create([
            'book_id' => $book->id,
            'title' => $title,
            'subtitle' => trim((string) ($data['subtitle'] ?? '')) ?: null,
            'author' => trim((string) ($data['author'] ?? '')),
            'language' => app(BookSiteService::class)->normalizeLanguage($language) ?? 'Arabic',
        ]);

        return $book;
    }

    /** @param  array<int, string>  $taken  معرّفات هذه الدفعة التي لم تُحفظ بعد */
    private function newIdentify(array $taken): string
    {
        do {
            $identify = 'book' . sprintf('%04d', random_int(1, 9999)) . '_' . date('YmdHis');
        } while (in_array($identify, $taken, true) || Book::where('book_identify', $identify)->exists());

        return $identify;
    }

    private function dir(string $token): string
    {
        return storage_path('app/private/shamela/' . preg_replace('/[^A-Za-z0-9]/', '', $token));
    }

    /** تحويلات لم يُكملها أصحابها */
    private function cleanOld(): void
    {
        foreach (glob(storage_path('app/private/shamela/*'), GLOB_ONLYDIR) ?: [] as $dir) {
            if (filemtime($dir) < time() - 86400) {
                File::deleteDirectory($dir);
            }
        }
    }

    private function errorMessage(string $code, string $detail): string
    {
        return match ($code) {
            'not_shamela' => __('":file" is not a book exported from Shamela as HTML.', ['file' => $detail]),
            'bad_zip' => __('The archive ":file" could not be read.', ['file' => $detail]),
            'no_html' => __('No HTML files were found.'),
            'too_large' => __('The files are too large. Upload fewer volumes at a time.'),
            default => $code,
        };
    }
}
