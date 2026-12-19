<?php

namespace Tests\Feature;

use App\Services\ChapterFilesService;
use App\Services\TextImportService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * العناوين المشكولة: التسمية لا تقطّعها، والملفات التي قطّعتها التسمية القديمة تُستعاد عناوينها من نص الفصل.
 */
class ChapterTitleRestoreTest extends TestCase
{
    public function test_file_name_drops_arabic_marks_and_keeps_other_scripts(): void
    {
        $import = app(TextImportService::class);

        $this->assertSame('0003_فصل_جواز_الحبس.txt', $import->fileName(3, 'فَصْلٌ جَوَازُ الْحَبْسِ'));
        $this->assertSame('0003_ف_ص_ل_ج_و_از_ال_ح_ب_س.txt', $import->legacyFileName(3, 'فَصْلٌ جَوَازُ الْحَبْسِ'));
        $this->assertSame('0001_नमस्ते_दुनिया.txt', $import->fileName(1, 'नमस्ते दुनिया'));
        $this->assertSame('0002_Chapter_One.txt', $import->fileName(2, 'Chapter One'));
    }

    public function test_restores_titles_from_the_first_lines_of_the_chapter(): void
    {
        Storage::fake('books');
        $dir = 'extracted_texts/book_test';
        Storage::disk('books')->put("{$dir}/0001_ف_ص_ل_ج_و_از_ال_ح_ب_س.txt", "فَصْلٌ جَوَازُ الْحَبْسِ]\n\nوَلَيْسَ الْغَرَضُ");
        Storage::disk('books')->put("{$dir}/0002_ف_ص_ل_ال_ح_ك_م_ف_ي_الل_و_اط.txt", "[فَصْلٌ الْحُكْمُ فِي اللِّوَاطِ]\n\nفَصْلٌ\n\nنص");
        Storage::disk('books')->put("{$dir}/0003_فصل_سليم.txt", "فصل سليم\n\nنص");
        Storage::disk('books')->put("{$dir}/0004_ف_ص_ل_م_ف_ق_ود.txt", "نص لا عنوان فيه\n\nنص");
        // أقواس داخل العنوان تبقى، والاسم سليم فلا يُقترح تغييره
        Storage::disk('books')->put("{$dir}/0005_زاد_المعاد_ابن_القيم.txt", "زاد المعاد (ابن القيم)\n\nنص");

        $result = app(ChapterFilesService::class)->restoreTitles('book_test');

        $this->assertSame([
            '0001_ف_ص_ل_ج_و_از_ال_ح_ب_س.txt' => 'فصل جواز الحبس',
            '0002_ف_ص_ل_ال_ح_ك_م_ف_ي_الل_و_اط.txt' => 'فصل الحكم في اللواط',
        ], $result['titles']);
        $this->assertSame(1, $result['unresolved']);
    }
}
