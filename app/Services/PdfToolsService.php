<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * غلاف PHP لـ scripts/pdf_tools.py (PyMuPDF).
 * الوسائط تُمرَّر كمصفوفة فلا يمر الأمر عبر shell.
 */
class PdfToolsService
{
    public function pageCount(string $pdf): int
    {
        return (int) $this->run(['info', $pdf])['pages'];
    }

    /** يولّد صورًا مصغرة p0001.png ... (يتخطى الموجود) */
    public function thumbnails(string $pdf, string $outDir, int $width = 160): array
    {
        return $this->run(['thumbs', $pdf, $outDir, (string) $width]);
    }

    public function renderPage(string $pdf, int $page, string $outPng, int $width = 900): void
    {
        $this->run(['page', $pdf, (string) $page, $outPng, (string) $width]);
    }

    /**
     * @param  array<int, array{start: int, end: int, out: string}>  $ranges
     */
    public function split(string $pdf, array $ranges): array
    {
        $spec = tempnam(sys_get_temp_dir(), 'split_') . '.json';
        file_put_contents($spec, json_encode(array_values($ranges), JSON_UNESCAPED_UNICODE));

        try {
            return $this->run(['split', $pdf, $spec])['parts'];
        } finally {
            @unlink($spec);
        }
    }

    private function run(array $args): array
    {
        $result = Process::timeout(600)->run([
            config('services.python.binary'),
            base_path('scripts/pdf_tools.py'),
            ...$args,
        ]);

        $data = json_decode($result->output(), true);

        if (! $result->successful() || ! is_array($data) || isset($data['error'])) {
            $message = $data['error'] ?? trim($result->errorOutput()) ?: 'unknown error';
            throw new RuntimeException("pdf_tools {$args[0]} failed: {$message}");
        }

        return $data;
    }
}
