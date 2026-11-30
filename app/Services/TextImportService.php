<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * استيراد كتاب نصي (txt أو docx) بدل PDF:
 * يقرأ الملف فقرات، ويقترح بدايات الفصول من العناوين، ثم يكتب ملفات الفصول
 * في extracted_texts/{book}/ حيث يعمل عليها المعالج الذكي كما يعمل على نصوص PDF.
 */
class TextImportService
{
    public const EXTENSIONS = ['txt', 'docx'];

    /** كلمات تبدأ بها عناوين الفصول في الملفات النصية بلا تنسيق */
    private const HEADING_WORDS = [
        'الباب', 'باب', 'الفصل', 'فصل', 'المبحث', 'المطلب', 'الجزء', 'القسم', 'الكتاب',
        'المقدمة', 'مقدمة', 'التمهيد', 'تمهيد', 'الخاتمة', 'خاتمة', 'تقديم', 'تصدير', 'الملحق', 'ملحق',
        // الروسية
        'глава', 'часть', 'книга', 'пролог', 'эпилог', 'предисловие', 'послесловие', 'введение', 'заключение',
        'chapter', 'part', 'book', 'section', 'introduction', 'preface', 'prologue', 'foreword',
        'epilogue', 'conclusion', 'appendix', 'afterword',
    ];

    /** فاصل يدوي يكتبه المستخدم بين الفصول (نفس علامة التقسيم في صفحة الملفات) */
    private const MARKER = '/^\s*#{5,}\s*$/u';

    /**
     * فقرات الملف: [t => النص، h => مستوى العنوان أو null، s => بداية فصل مقترحة]
     *
     * @return array<int, array{t: string, h: ?int, s: bool}>
     */
    public function paragraphs(string $path): array
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        $paragraphs = match ($ext) {
            'docx' => $this->readDocx($path),
            'txt' => $this->readTxt($path),
            default => throw new RuntimeException(__('Unsupported file type: :ext', ['ext' => $ext])),
        };

        if ($paragraphs === []) {
            throw new RuntimeException(__('No text was found in the file.'));
        }

        return $this->suggest($paragraphs);
    }

    /**
     * يكتب ملفات الفصول. النصوص المستخرجة السابقة (إن وُجدت) تُنقل إلى مجلد نسخة احتياطية.
     *
     * @param  array<int, array{start: int, title: string}>  $parts  مرتبة تصاعديًا، وأولها يبدأ من 0
     * @return array<int, string> أسماء الملفات المكتوبة
     */
    public function write(string $bookIdentify, string $path, array $parts): array
    {
        $paragraphs = $this->paragraphs($path);
        $dir = Storage::disk('books')->path("extracted_texts/{$bookIdentify}");
        File::ensureDirectoryExists($dir);

        $existing = glob("{$dir}/*.txt") ?: [];
        if ($existing) {
            $backup = "{$dir}/backup_import_" . date('Y-m-d_H-i-s');
            File::ensureDirectoryExists($backup);
            foreach ($existing as $file) {
                File::move($file, $backup . '/' . basename($file));
            }
        }

        $written = [];
        foreach (array_values($parts) as $i => $part) {
            $end = $parts[$i + 1]['start'] ?? count($paragraphs);
            $body = collect(array_slice($paragraphs, $part['start'], $end - $part['start']))->pluck('t')->implode("\n\n");

            $name = $this->fileName($i + 1, $part['title']);
            file_put_contents("{$dir}/{$name}", $body . "\n");
            $written[] = $name;
        }

        return $written;
    }

    /** نفس تسمية ملفات أجزاء PDF (BookPart::baseName): 0003_عنوان_الفصل.txt */
    public function fileName(int $number, string $title): string
    {
        $title = preg_replace('/[^\p{L}\p{N}\-]+/u', '_', $title);
        $title = trim(preg_replace('/_+/', '_', $title), '_') ?: 'part';

        return sprintf('%04d_%s.txt', $number, mb_substr($title, 0, 80));
    }

    // ---------------------------------------------------------------------
    // القراءة
    // ---------------------------------------------------------------------

    /** @return array<int, array{t: string, h: ?int, m?: bool}> */
    private function readTxt(string $path): array
    {
        $text = $this->toUtf8((string) file_get_contents($path));
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = explode("\n", $text);

        // نصوص بأسطر مكسورة داخل الفقرة تفصل فقراتها بسطر فارغ؛ وإلا فكل سطر فقرة
        $blank = count(array_filter($lines, fn ($l) => trim($l) === ''));
        $filled = count($lines) - $blank;
        $blankSeparated = $filled > 0 && $blank >= $filled * 0.3 && $this->hasWrappedLines($lines);

        $paragraphs = [];
        $buffer = [];
        $marker = false;

        $flush = function () use (&$buffer, &$paragraphs, &$marker) {
            if ($buffer) {
                $paragraphs[] = ['t' => implode(' ', $buffer), 'h' => null, 'm' => $marker];
                $buffer = [];
                $marker = false;
            }
        };

        foreach ($lines as $line) {
            $line = trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $line));

            if (preg_match(self::MARKER, $line)) {
                $flush();
                $marker = true;
                continue;
            }

            // عنوان Markdown: "# عنوان" و"## عنوان"
            if (preg_match('/^(#{1,4})\s+(.+)$/u', $line, $m)) {
                $flush();
                $paragraphs[] = ['t' => trim($m[2]), 'h' => strlen($m[1]), 'm' => $marker];
                $marker = false;
                continue;
            }

            // عنوان بأسلوب ويكي (تصدير ويكي مصدر وغيره): "== عنوان ==" إلى "====== عنوان ======"
            // ("===== Часть I/Глава I =====" في الجريمة والعقاب). المستوى = عدد العلامات − 1
            if (preg_match('/^(={2,6})\s*(.+?)\s*\1$/u', $line, $m)) {
                $flush();
                $paragraphs[] = ['t' => trim($m[2]), 'h' => strlen($m[1]) - 1, 'm' => $marker];
                $marker = false;
                continue;
            }

            if ($line === '') {
                $flush();
                continue;
            }

            $buffer[] = $line;
            if (! $blankSeparated) {
                $flush();
            }
        }
        $flush();

        return $paragraphs;
    }

    /** هل في النص أسطر طويلة متتالية (فقرات مكسورة على عدة أسطر)؟ */
    private function hasWrappedLines(array $lines): bool
    {
        $consecutive = 0;
        foreach ($lines as $i => $line) {
            if (trim($line) !== '' && isset($lines[$i + 1]) && trim($lines[$i + 1]) !== '') {
                $consecutive++;
            }
        }

        return $consecutive > count($lines) * 0.2;
    }

    /**
     * UTF-8 كما هو؛ UTF-16 بعلامة BOM؛ وإلا أحد ترميزات ويندوز القديمة: العربي (1256) أو الروسي (1251) أو الغربي (1252).
     * العربي والروسي يتقاطعان في البايتات (كلاهما يعطي حروفًا "صحيحة" الشكل)، فنميّز بالكلمات الشائعة في كل لغة.
     */
    private function toUtf8(string $bytes): string
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            return substr($bytes, 3);
        }
        if (str_starts_with($bytes, "\xFF\xFE")) {
            return mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16LE');
        }
        if (str_starts_with($bytes, "\xFE\xFF")) {
            return mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE');
        }
        if (mb_check_encoding($bytes, 'UTF-8')) {
            return $bytes;
        }

        $candidates = [
            'CP1256' => fn (array $words) => count(array_filter($words, fn ($w) => str_starts_with($w, 'ال') || in_array($w, ['في', 'من', 'على', 'أن', 'إلى', 'عن'], true))),
            'CP1251' => fn (array $words) => count(array_filter($words, fn ($w) => in_array(mb_strtolower($w), ['и', 'в', 'не', 'на', 'что', 'с', 'он', 'как', 'я', 'а', 'по', 'это', 'она', 'к', 'но', 'из'], true))),
        ];

        $best = null;
        $bestScore = 0.0;
        foreach ($candidates as $encoding => $score) {
            $decoded = (string) iconv($encoding, 'UTF-8//IGNORE', $bytes);
            $words = preg_split('/[^\p{L}]+/u', $decoded, -1, PREG_SPLIT_NO_EMPTY);
            $ratio = $words ? $score($words) / count($words) : 0;
            if ($ratio > $bestScore) {
                [$best, $bestScore] = [$decoded, $ratio];
            }
        }

        // نص عربي: ~30% من كلماته بـ"ال" أو حروف جر؛ روسي: ~20% كلمات شائعة. غير ذلك: ترميز غربي
        return $bestScore >= 0.08 ? $best : (string) iconv('CP1252', 'UTF-8//IGNORE', $bytes);
    }

    /** @return array<int, array{t: string, h: ?int}> */
    private function readDocx(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException(__('The Word file could not be opened. Make sure it is a .docx file.'));
        }

        $document = $zip->getFromName('word/document.xml');
        $styles = $zip->getFromName('word/styles.xml') ?: '';
        $zip->close();

        if ($document === false) {
            throw new RuntimeException(__('The Word file could not be opened. Make sure it is a .docx file.'));
        }

        $levels = $this->docxHeadingStyles($styles);

        $dom = new DOMDocument();
        $dom->loadXML($document, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $paragraphs = [];
        foreach ($xp->query('//w:body//w:p') as $p) {
            $text = '';
            foreach ($xp->query('.//w:t|.//w:tab|.//w:br', $p) as $node) {
                $text .= match ($node->localName) {
                    't' => $node->textContent,
                    'tab' => ' ',
                    'br' => "\n",
                };
            }

            $text = trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $text));
            if ($text === '') {
                continue;
            }

            // مستوى العنوان: من نمط الفقرة (Heading 1...) أو من مستوى المخطط المباشر
            $style = $xp->query('./w:pPr/w:pStyle/@w:val', $p)->item(0)?->nodeValue;
            $outline = $xp->query('./w:pPr/w:outlineLvl/@w:val', $p)->item(0)?->nodeValue;
            $level = $outline !== null && (int) $outline < 9 ? (int) $outline + 1 : ($levels[$style] ?? null);

            // فقرة طويلة ليست عنوانًا حتى لو نُسّقت كذلك
            if ($level !== null && mb_strlen($text) > 200) {
                $level = null;
            }

            $paragraphs[] = ['t' => $text, 'h' => $level];
        }

        return $paragraphs;
    }

    /**
     * styleId ← مستوى العنوان. الاسم الداخلي "heading 1" ثابت حتى في Word العربي
     * (معرّف النمط نفسه قد يكون "1" أو "Heading1")، و"Title" مستوى 0.
     *
     * @return array<string, int>
     */
    private function docxHeadingStyles(string $xml): array
    {
        if ($xml === '') {
            return [];
        }

        $dom = new DOMDocument();
        $dom->loadXML($xml, LIBXML_NONET);
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $levels = [];
        foreach ($xp->query('//w:style[@w:type="paragraph"]') as $style) {
            $id = $style->getAttribute('w:styleId');
            $name = strtolower((string) $xp->query('./w:name/@w:val', $style)->item(0)?->nodeValue);
            $outline = $xp->query('./w:pPr/w:outlineLvl/@w:val', $style)->item(0)?->nodeValue;

            if (preg_match('/^heading\s*(\d)$/', $name, $m)) {
                $levels[$id] = (int) $m[1];
            } elseif ($name === 'title') {
                $levels[$id] = 0;
            } elseif ($outline !== null && (int) $outline < 9) {
                $levels[$id] = (int) $outline + 1;
            }
        }

        return $levels;
    }

    // ---------------------------------------------------------------------
    // اقتراح بدايات الفصول
    // ---------------------------------------------------------------------

    /**
     * أولوية الاقتراح: الفاصل اليدوي (#####)، ثم أعلى مستوى عناوين متكرر في الملف،
     * ثم سطور قصيرة تبدأ بكلمة مثل "الباب" أو "Chapter". الفقرة الأولى بداية دائمًا.
     */
    private function suggest(array $paragraphs): array
    {
        $suggested = [];

        $markers = array_keys(array_filter($paragraphs, fn ($p) => $p['m'] ?? false));

        if ($markers) {
            $suggested = $markers;
        } else {
            // أعلى مستوى عناوين يتكرر (عنوان الكتاب "Title" لا يُعد فصلًا)
            $counts = array_count_values(array_filter(array_column($paragraphs, 'h'), fn ($h) => $h !== null && $h >= 1));
            ksort($counts);
            $level = array_key_first(array_filter($counts, fn ($n) => $n >= 2));

            if ($level !== null) {
                $suggested = array_keys(array_filter($paragraphs, fn ($p) => $p['h'] === $level));
            } else {
                $words = implode('|', array_map(fn ($w) => preg_quote($w, '/'), self::HEADING_WORDS));
                $suggested = array_keys(array_filter($paragraphs, fn ($p) => mb_strlen($p['t']) <= 80
                    && count(preg_split('/\s+/u', $p['t'])) <= 12
                    && (preg_match('/^(?:' . $words . ')(?=$|[\s:：.\-–—،,0-9])/iu', $p['t'])
                        // رقم وحده في سطر (I، II، 1، 2.) كما في كثير من الروايات
                        || preg_match('/^(?:[IVXLC]{1,7}|\d{1,3})\.?$/u', $p['t']))));
            }
        }

        $suggested = array_flip($suggested);

        return array_map(
            fn ($p, $i) => ['t' => $p['t'], 'h' => $p['h'], 's' => $i === 0 || isset($suggested[$i])],
            $paragraphs,
            array_keys($paragraphs)
        );
    }
}
