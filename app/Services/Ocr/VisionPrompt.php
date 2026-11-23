<?php

namespace App\Services\Ocr;

use RuntimeException;

/**
 * التعليمات المشتركة لنماذج الرؤية (Claude و Gemini) وتفكيك ردّها إلى صفحات.
 */
final class VisionPrompt
{
    public const TEXT = <<<'TXT'
هذه صفحات ممسوحة ضوئيًا من كتاب. انقل نصها حرفيًا كما هو مطبوع.

القواعد:
- انقل النص كما هو بالضبط: لا تصحح الأخطاء، ولا تعيد الصياغة، ولا تلخص، ولا تضف أي شرح أو تعليق.
- احذف حرف التطويل (ـ) المستخدم للمد البصري فقط، وأبقِ الكلمة نفسها.
- اجعل كل فقرة في سطر مستقل، وافصل بين الفقرات بسطر فارغ.
- لا تنقل رقم الصفحة ولا العنوان المتكرر أعلى الصفحات.
- إن كانت في الصفحة حاشية سفلية فضعها بعد المتن تحت سطر: --- حاشية ---
- ابدأ كل صفحة بسطر: === صفحة N === حيث N ترتيب الصفحة في هذا الملف (1، 2، 3...).
- إن كانت الصفحة فارغة أو بلا نص فاكتب تحت عنوانها: [صفحة فارغة]
TXT;

    /**
     * يقسم الرد على علامات "=== صفحة N ===" ويتحقق من عدد الصفحات.
     * عدد مختلف يعني أن النموذج لم ينقل النص (رفض، أو تلخيص، أو اختصار).
     *
     * @return array<int, string>
     */
    public static function pages(string $text, int $expectedPages): array
    {
        $chunks = preg_split('/^\s*===\s*صفحة\s*[\d٠-٩]+\s*===\s*$/mu', $text);
        array_shift($chunks);

        if (count($chunks) !== $expectedPages) {
            $preview = mb_substr(trim(preg_replace('/\s+/u', ' ', $text)), 0, 160);
            throw new RuntimeException('أعاد النموذج ' . count($chunks) . " صفحة بدل {$expectedPages}" . ($chunks ? '' : ": {$preview}"));
        }

        return array_map(function (string $page) {
            $page = trim($page);

            return $page === '[صفحة فارغة]' ? '' : $page;
        }, $chunks);
    }
}
