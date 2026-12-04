<?php

namespace App\Services\Covers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/** تصميم الغلاف بـ Gemini: التوجيه والمخطط نفسهما، والناتج JSON مقيّد (responseJsonSchema) */
class GeminiCoverDesigner extends CoverDesigner
{
    public function design(array $book, string $language, ?string $part, ?string $note): array
    {
        $model = config('services.gemini.model');

        try {
            $response = Http::withHeaders(['X-goog-api-key' => config('services.gemini.api_key')])->timeout(90)
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'contents' => [['parts' => [['text' => $this->prompt($book, $language, $part, $note)]]]],
                    'generationConfig' => [
                        'temperature' => 0.8, // أغلفة مختلفة للكتب المختلفة
                        'maxOutputTokens' => 4000,
                        // مهمة قصيرة: تفكير منخفض = أسرع وأرخص
                        'thinkingConfig' => ['thinkingLevel' => 'low'],
                        'responseMimeType' => 'application/json',
                        'responseJsonSchema' => $this->schema(),
                    ],
                ]);
        } catch (\Exception $e) {
            throw new RuntimeException(__('Could not reach Gemini. Try again.'));
        }

        if (! $response->successful()) {
            Log::error('Gemini cover error: ' . mb_substr($response->body(), 0, 1000));
            throw new RuntimeException(match ($response->status()) {
                429 => __('Too many requests to Gemini. Try again shortly.'),
                default => 'Gemini (' . $response->status() . '): ' . mb_substr((string) $response->json('error.message'), 0, 200),
            });
        }

        $json = collect($response->json('candidates.0.content.parts') ?? [])
            ->reject(fn ($p) => $p['thought'] ?? false)->pluck('text')->implode('');
        $design = json_decode($json, true);
        if (! is_array($design) || empty($design['title']) || ! is_array($design['palette'] ?? null)) {
            throw new RuntimeException(__('Gemini returned an unreadable design. Try again.'));
        }

        return [
            'design' => $design,
            'model' => $model,
            'input_tokens' => (int) $response->json('usageMetadata.promptTokenCount'),
            // توكنات التفكير تُحتسب مخرجات في الفوترة
            'output_tokens' => (int) $response->json('usageMetadata.candidatesTokenCount') + (int) $response->json('usageMetadata.thoughtsTokenCount'),
        ];
    }
}
