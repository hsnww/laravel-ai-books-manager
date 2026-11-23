<?php

namespace App\Services\Ocr;

use InvalidArgumentException;

/** سجل محركات القراءة المتاحة، مرتبة من الأرخص إلى الأدق */
class OcrEngines
{
    /** @var array<string, OcrEngine> */
    private array $engines;

    public function __construct(TesseractOcrEngine $tesseract, GeminiOcrEngine $gemini, ClaudeOcrEngine $claude)
    {
        foreach ([$tesseract, $gemini, $claude] as $engine) {
            $this->engines[$engine->key()] = $engine;
        }
    }

    public function get(string $key): OcrEngine
    {
        return $this->engines[$key] ?? throw new InvalidArgumentException("Unknown OCR engine: {$key}");
    }

    /** @return array<int, string> */
    public function keys(): array
    {
        return array_keys($this->engines);
    }

    /** @return array<int, string> */
    public function availableKeys(): array
    {
        return array_keys(array_filter($this->engines, fn (OcrEngine $e) => $e->unavailableReason() === null));
    }

    /** وصف المحركات للواجهة */
    public function describe(): array
    {
        return array_map(fn (OcrEngine $e) => [
            'key' => $e->key(),
            'available' => $e->unavailableReason() === null,
            'reason' => $e->unavailableReason(),
            'model' => match ($e->key()) {
                'claude' => config('services.anthropic.ocr_model'),
                'gemini' => config('services.gemini.ocr_model'),
                default => 'tesseract',
            },
        ], array_values($this->engines));
    }
}
