<?php

namespace App\Services\Ocr;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** قراءة الصفحات بنموذج Gemini (رؤية) عبر REST API */
class GeminiOcrEngine implements OcrEngine
{
    public function key(): string
    {
        return 'gemini';
    }

    public function unavailableReason(): ?string
    {
        return config('services.gemini.api_key') ? null : __('GEMINI_API_KEY is not set');
    }

    public function pagesPerBatch(): int
    {
        return max(1, (int) config('services.gemini.ocr_pages_per_request'));
    }

    public function transcribe(string $pdfPath, int $expectedPages, string $language): array
    {
        $model = config('services.gemini.ocr_model');

        $response = Http::withHeaders(['x-goog-api-key' => config('services.gemini.api_key')])
            ->timeout(300)
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                'contents' => [[
                    'parts' => [
                        ['inline_data' => ['mime_type' => 'application/pdf', 'data' => base64_encode(file_get_contents($pdfPath))]],
                        ['text' => VisionPrompt::TEXT],
                    ],
                ]],
                'generationConfig' => ['temperature' => 0, 'maxOutputTokens' => 16000],
            ]);

        if (! $response->successful()) {
            $message = $response->json('error.message') ?? $response->body();
            throw new RuntimeException(match ($response->status()) {
                402 => 'رصيد Gemini نفد — اشحنه من AI Studio',
                400, 401, 403 => 'Gemini رفض الطلب: ' . mb_substr($message, 0, 200),
                404 => "النموذج {$model} غير متاح؛ غيّر GEMINI_OCR_MODEL",
                429 => 'تجاوزت حد الطلبات لدى Gemini، أعد المحاولة بعد قليل',
                default => "خطأ من Gemini ({$response->status()}): " . mb_substr($message, 0, 200),
            });
        }

        // حجب الطلب كله قبل التوليد (لا توجد ردود): مرشّح المحتوى لدى Google رفض هذه الصفحات
        if ($block = $response->json('promptFeedback.blockReason')) {
            throw new RuntimeException("حجب Gemini هذه الصفحات (السبب: {$block}) — اقرأ هذا الجزء بـ Claude أو بالقارئ المجاني");
        }

        $candidate = $response->json('candidates.0');
        if (! $candidate) {
            throw new RuntimeException('لم يُرجع Gemini أي رد لهذه الصفحات — اقرأ هذا الجزء بمحرك آخر');
        }
        $finish = $candidate['finishReason'] ?? null;
        if ($finish === 'MAX_TOKENS') {
            throw new RuntimeException('النص أطول من الحد المسموح؛ قلّل GEMINI_OCR_PAGES_PER_REQUEST');
        }
        if ($finish && ! in_array($finish, ['STOP', 'FINISH_REASON_UNSPECIFIED'], true)) {
            throw new RuntimeException("Gemini أوقف الرد ({$finish})");
        }

        $text = collect($candidate['content']['parts'] ?? [])
            ->reject(fn ($p) => $p['thought'] ?? false)
            ->pluck('text')
            ->implode('');

        $usage = $response->json('usageMetadata', []);

        return [
            'pages' => VisionPrompt::pages($text, $expectedPages),
            'model' => $response->json('modelVersion') ?? $model,
            'input_tokens' => (int) ($usage['promptTokenCount'] ?? 0),
            // التفكير يُحتسب ضمن الناتج في الفوترة
            'output_tokens' => (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0),
        ];
    }
}
