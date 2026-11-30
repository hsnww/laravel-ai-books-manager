<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * ينقل ملفات الكتب من المجلد العام (storage/app/public، يُخدم على /storage) إلى المجلد الخاص
 * (storage/app/private/books). كانت ملفات PDF والنصوص الكاملة تُفتح لمن يعرف رابطها.
 * الأغلفة (covers) تبقى عامة. آمن عند إعادة التشغيل: ينقل ما لم يُنقل بعد فقط.
 */
return new class extends Migration
{
    private const FOLDERS = ['uploads', 'extracted_texts', 'processed_texts', 'book_parts', 'temp'];

    public function up(): void
    {
        $this->move(storage_path('app/public'), storage_path('app/private/books'));

        // روابط الملفات المحفوظة في الجدول: /storage/... ← المسار المحمي /book-files/...
        DB::table('file_managers')
            ->where('url', 'like', '%/storage/%')
            ->update(['url' => DB::raw("REPLACE(url, '/storage/', '/book-files/')")]);
    }

    public function down(): void
    {
        $this->move(storage_path('app/private/books'), storage_path('app/public'));

        DB::table('file_managers')
            ->where('url', 'like', '%/book-files/%')
            ->update(['url' => DB::raw("REPLACE(url, '/book-files/', '/storage/')")]);
    }

    private function move(string $from, string $to): void
    {
        File::ensureDirectoryExists($to);

        foreach (self::FOLDERS as $folder) {
            $source = "{$from}/{$folder}";
            if (! is_dir($source)) {
                continue;
            }

            $target = "{$to}/{$folder}";
            if (! is_dir($target)) {
                File::moveDirectory($source, $target);
                continue;
            }

            // الوجهة موجودة (نقل سابق جزئي): ننقل الملفات الناقصة فقط ولا نستبدل شيئًا
            foreach (File::allFiles($source) as $file) {
                $destination = $target . '/' . $file->getRelativePathname();
                if (! file_exists($destination)) {
                    File::ensureDirectoryExists(dirname($destination));
                    File::move($file->getPathname(), $destination);
                }
            }
            File::deleteDirectory($source);
        }
    }
};
