<?php

namespace App\Services\Ocr;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * القارئ المجاني: Tesseract بالنموذج الأدق (best) ولغة الكتاب فقط،
 * والصفحات موزّعة على أنوية المعالج (scripts/ocr_tesseract.py).
 */
class TesseractOcrEngine implements OcrEngine
{
    private const LANGUAGES = ['Arabic' => 'ara', 'English' => 'eng'];

    public function key(): string
    {
        return 'tesseract';
    }

    public function unavailableReason(): ?string
    {
        return null;
    }

    public function pagesPerBatch(): int
    {
        return max(1, (int) config('services.tesseract.pages_per_batch'));
    }

    public function transcribe(string $pdfPath, int $expectedPages, string $language): array
    {
        $lang = self::LANGUAGES[$language] ?? 'ara';
        $tessdata = config('services.tesseract.tessdata_dir');

        $result = Process::timeout(1200)->run(array_values(array_filter([
            config('services.python.binary'),
            base_path('scripts/ocr_tesseract.py'),
            $pdfPath,
            $lang,
            $tessdata ?: '',
        ], fn ($arg) => $arg !== '')));

        $data = json_decode($result->output(), true);
        if (! $result->successful() || ! is_array($data) || isset($data['error'])) {
            throw new RuntimeException('Tesseract: ' . ($data['error'] ?? trim($result->errorOutput()) ?: 'unknown error'));
        }
        if (count($data['pages']) !== $expectedPages) {
            throw new RuntimeException('Tesseract أعاد ' . count($data['pages']) . " صفحة بدل {$expectedPages}");
        }

        return [
            'pages' => $data['pages'],
            'model' => "tesseract-{$lang}" . ($tessdata ? '-best' : ''),
            'input_tokens' => 0,
            'output_tokens' => 0,
        ];
    }
}
