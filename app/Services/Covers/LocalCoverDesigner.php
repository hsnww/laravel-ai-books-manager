<?php

namespace App\Services\Covers;

use App\Services\AiProcessorService;
use RuntimeException;

/**
 * تصميم الغلاف بالنموذج المحلي (جهاز المعالجة، مباشرة أو عبر المرحّل): التوجيه والمخطط نفسهما، بلا تكلفة.
 * النموذج الصغير يخطئ أكثر: ما ينقص أو يخالف يصلحه CoverRenderer::normalize، والنصوص الأساسية
 * (العنوان والمؤلف) تُكمَل من بيانات الكتاب إن تركها فارغة.
 */
class LocalCoverDesigner extends CoverDesigner
{
    public function __construct(private AiProcessorService $ai)
    {
    }

    public function design(array $book, string $language, ?string $part, ?string $note): array
    {
        // المتصفح ينتظر الجواب: انتظار قصير للمرحّل (التصميم طلب صغير، ثوانٍ على جهاز المعالجة)
        $result = $this->ai->localJson($this->prompt($book, $language, $part, $note), $this->schema(), 0.8, 2000, 90);
        if (! $result['success']) {
            throw new RuntimeException($result['error']);
        }

        $design = $result['data'];
        if (! is_array($design['palette'] ?? null)) {
            throw new RuntimeException(__('The local model returned an unreadable design. Try again.'));
        }
        // العنوان والمؤلف لا يُتركان فارغين (يُرسم '—' بدلهما)
        foreach (['title', 'author'] as $field) {
            if (trim((string) ($design[$field] ?? '')) === '') {
                $design[$field] = (string) ($book[$field] ?? '');
            }
        }

        return [
            'design' => $design,
            'model' => config('services.local_ai.model'),
            'input_tokens' => $result['input_tokens'],
            'output_tokens' => $result['output_tokens'],
        ];
    }
}
