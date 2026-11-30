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
class ClaudeCoverDesigner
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

    private function prompt(array $book, string $language, ?string $part, ?string $note): string
    {
        $summary = trim((string) ($book['summary'] ?? ''));
        $summary = $summary !== '' ? mb_substr($summary, 0, 1500) : '(none)';
        $book['author'] = trim((string) ($book['author'] ?? '')) ?: '(unknown)';
        $subtitle = trim((string) ($book['subtitle'] ?? '')) ?: '(none)';
        $part = trim((string) $part) ?: '(none)';
        $note = trim((string) $note) ?: '(none)';
        $patterns = implode(', ', CoverRenderer::PATTERNS);
        $layouts = implode(', ', CoverRenderer::LAYOUTS);

        return <<<PROMPT
        You are a book cover designer. Design the cover of the book below. You choose colours, a decorative pattern, a layout, and the cover texts; a renderer draws a 400x600 px cover from your choices, so do not describe images.

        BOOK
        Title: {$book['title']}
        Subtitle (set by the editor): {$subtitle}
        Author: {$book['author']}
        Original language: {$book['book_language']}
        Volume/part: {$part}
        About the book: {$summary}
        Editor's note for this cover: {$note}

        COVER LANGUAGE: {$language}
        Every text you return (title, subtitle, author, part, tagline, category) must be in {$language}.
        - If the book has a well-known published title in {$language}, use it; otherwise translate the title faithfully. Keep it short: move any long explanatory part of the original title into "subtitle".
        - If the editor set a subtitle, "subtitle" is that text (translated faithfully into {$language} if needed), not a new one; keep "title" as the main title without it.
        - Write the author's name in its conventional spelling in {$language}. Leave it empty if the author is unknown.
        - "part": the volume/part label in {$language} (for example "الجزء الأول" or "Volume 2"), or empty if no part was given.
        - "tagline": one short, factual line (max 90 characters) about what the book offers, based only on the description above. Empty if there is no description. No marketing superlatives.
        - "category": the genre in one to three words (for example "تاريخ" or "Biography").

        DESIGN
        - Choose colours that suit the subject and era (for example deep greens and gold for classical Arabic heritage, ink and paper tones for memoirs, calm blues for philosophy), and make different books look different.
        - "background" and "background2" form a vertical gradient; "accent" is for the pattern, frame and ornaments; "panel" is the colour of the band or card that holds the title in the "band" and "panel" layouts (usually light when the background is dark); "text" is the main text colour.
        - Keep strong contrast between text and the surface it sits on. Colours are 6-digit hex like #1e3a5f.
        - pattern: one of {$patterns}. "geometric" suits Islamic or classical works; "lines" and "dots" suit modern or academic works; "waves" suits literature and travel; "arches" suits history and architecture.
        - layout: one of {$layouts}. "frame" is a classic double frame; "band" puts the title on a wide horizontal band; "panel" puts it on a card.
        PROMPT;
    }

    private function schema(): array
    {
        $color = ['type' => 'string', 'description' => 'Hex colour like #1e3a5f'];

        return [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string'],
                'subtitle' => ['type' => 'string'],
                'author' => ['type' => 'string'],
                'part' => ['type' => 'string'],
                'tagline' => ['type' => 'string'],
                'category' => ['type' => 'string'],
                'palette' => [
                    'type' => 'object',
                    'properties' => [
                        'background' => $color, 'background2' => $color, 'accent' => $color, 'panel' => $color, 'text' => $color,
                    ],
                    'required' => ['background', 'background2', 'accent', 'panel', 'text'],
                    'additionalProperties' => false,
                ],
                'pattern' => ['type' => 'string', 'enum' => CoverRenderer::PATTERNS],
                'layout' => ['type' => 'string', 'enum' => CoverRenderer::LAYOUTS],
            ],
            'required' => ['title', 'subtitle', 'author', 'part', 'tagline', 'category', 'palette', 'pattern', 'layout'],
            'additionalProperties' => false,
        ];
    }
}
