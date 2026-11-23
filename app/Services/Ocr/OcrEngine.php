<?php

namespace App\Services\Ocr;

/**
 * محرك قراءة نص صفحات PDF.
 * كل المحركات تستقبل ملف PDF صغيرًا (دفعة صفحات) وتعيد نص كل صفحة على حدة.
 */
interface OcrEngine
{
    /** المعرّف المخزّن في book_parts.engine: tesseract | gemini | claude */
    public function key(): string;

    /** null إن كان المحرك جاهزًا، وإلا سبب عدم توفره */
    public function unavailableReason(): ?string;

    /** عدد الصفحات في كل طلب */
    public function pagesPerBatch(): int;

    /**
     * @param  string  $language  لغة الكتاب (Arabic, English, ...)
     * @return array{pages: array<int, string>, model: string, input_tokens: int, output_tokens: int}
     */
    public function transcribe(string $pdfPath, int $expectedPages, string $language): array;
}
