<?php

namespace App\Services\Ocr;

use Anthropic\Client as AnthropicClient;
use Anthropic\ContractSpendLimitReachedException;
use Anthropic\EnforcedSpendLimitReachedException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\RateLimitException;
use RuntimeException;

/** قراءة الصفحات بنموذج Claude (رؤية) عبر SDK أنثروبيك الرسمي */
class ClaudeOcrEngine implements OcrEngine
{
    /** نماذج تدعم التحويل التلقائي عند الرفض */
    private const FALLBACK_MODELS = ['claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5', 'claude-fable-5-2', 'claude-fable-5-1'];

    public function key(): string
    {
        return 'claude';
    }

    public function unavailableReason(): ?string
    {
        return config('services.anthropic.api_key') ? null : __('ANTHROPIC_API_KEY is not set');
    }

    public function pagesPerBatch(): int
    {
        return max(1, (int) config('services.anthropic.ocr_pages_per_request'));
    }

    public function transcribe(string $pdfPath, int $expectedPages, string $language): array
    {
        $model = config('services.anthropic.ocr_model');
        $useFallback = in_array($model, self::FALLBACK_MODELS, true);

        try {
            $message = (new AnthropicClient(apiKey: config('services.anthropic.api_key')))->beta->messages->create(
                maxTokens: config('services.anthropic.max_tokens'),
                messages: [[
                    'role' => 'user',
                    'content' => [
                        ['type' => 'document', 'source' => [
                            'type' => 'base64',
                            'mediaType' => 'application/pdf',
                            'data' => base64_encode(file_get_contents($pdfPath)),
                        ]],
                        ['type' => 'text', 'text' => VisionPrompt::TEXT],
                    ],
                ]],
                model: $model,
                // النقل الحرفي لا يحتاج تفكيرًا عميقًا
                outputConfig: ['effort' => config('services.anthropic.ocr_effort')],
                fallbacks: $useFallback ? 'default' : null,
                betas: $useFallback ? ['server-side-fallback-2026-07-01'] : null,
            );
        } catch (EnforcedSpendLimitReachedException | ContractSpendLimitReachedException) {
            // يرث من RateLimitException: يجب التقاطه قبله، فإعادة المحاولة لا تفيد حتى يُرفع الحد
            throw new RuntimeException('بلغ حساب Claude حد الإنفاق الشهري — ارفعه من Claude Console ثم أعد المحاولة');
        } catch (PaymentRequiredException) {
            throw new RuntimeException('رصيد حساب Claude غير كافٍ');
        } catch (AuthenticationException) {
            throw new RuntimeException('مفتاح Claude غير صالح');
        } catch (RateLimitException) {
            throw new RuntimeException('تجاوزت حد الطلبات لدى Claude، أعد المحاولة بعد قليل');
        }

        if ($message->stopReason === 'refusal') {
            throw new RuntimeException('رفض النموذج قراءة هذه الصفحات');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new RuntimeException('النص أطول من الحد المسموح؛ قلّل OCR_PAGES_PER_REQUEST');
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        return [
            'pages' => VisionPrompt::pages($text, $expectedPages),
            'model' => $message->model,
            'input_tokens' => $message->usage->inputTokens,
            'output_tokens' => $message->usage->outputTokens,
        ];
    }
}
