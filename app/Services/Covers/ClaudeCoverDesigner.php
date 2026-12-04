<?php

namespace App\Services\Covers;

use Anthropic\Client as AnthropicClient;
use Anthropic\ContractSpendLimitReachedException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\RateLimitException;
use Anthropic\EnforcedSpendLimitReachedException;
use RuntimeException;

/**
 * يطلب من Claude "تصميم" الغلاف لا رسمه: ألوانًا ونمطًا وتخطيطًا تناسب موضوع الكتاب،
 * ونصوص الغلاف باللغة المطلوبة. الرسم نفسه في CoverRenderer (مضبوط ومقروء دائمًا).
 * الناتج JSON مقيّد بمخطط (structured outputs)، فلا حاجة لتنظيف نص حر.
 */
class ClaudeCoverDesigner extends CoverDesigner
{
    /**
     * @param  array{title: string, author: ?string, summary: ?string, book_language: string}  $book
     * @return array{design: array, model: string, input_tokens: int, output_tokens: int}
     */
    public function design(array $book, string $language, ?string $part, ?string $note): array
    {
        $prompt = $this->prompt($book, $language, $part, $note);

        try {
            $message = (new AnthropicClient(apiKey: config('services.anthropic.api_key')))->messages->create(
                model: config('services.anthropic.cover_model'),
                maxTokens: 4000,
                messages: [['role' => 'user', 'content' => $prompt]],
                outputConfig: [
                    // مهمة قصيرة لا تحتاج تفكيرًا عميقًا: جهد منخفض = تكلفة أقل
                    'effort' => config('services.anthropic.cover_effort'),
                    'format' => ['type' => 'json_schema', 'schema' => $this->schema()],
                ],
            );
        } catch (EnforcedSpendLimitReachedException | ContractSpendLimitReachedException) {
            throw new RuntimeException(__('The Claude account reached its monthly spend limit.'));
        } catch (PaymentRequiredException) {
            throw new RuntimeException(__('The Claude account has no credit left.'));
        } catch (AuthenticationException) {
            throw new RuntimeException(__('The Claude API key is not valid.'));
        } catch (RateLimitException) {
            throw new RuntimeException(__('Too many requests to Claude. Try again shortly.'));
        }

        if ($message->stopReason === 'refusal') {
            throw new RuntimeException(__('Claude declined to design this cover.'));
        }

        $json = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $json .= $block->text;
            }
        }

        $design = json_decode($json, true);
        if (! is_array($design)) {
            throw new RuntimeException(__('Claude returned an unreadable design. Try again.'));
        }

        return [
            'design' => $design,
            'model' => $message->model,
            'input_tokens' => $message->usage->inputTokens,
            'output_tokens' => $message->usage->outputTokens,
        ];
    }
}
