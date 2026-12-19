<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * استيراد كتاب نصي (txt أو docx أو epub) بدل PDF:
 * يقرأ الملف فقرات، ويقترح بدايات الفصول من العناوين، ثم يكتب ملفات الفصول
 * في extracted_texts/{book}/ حيث يعمل عليها المعالج الذكي كما يعمل على نصوص PDF.
 */
class TextImportService
{
    public const EXTENSIONS = ['txt', 'docx', 'epub'];

    /** عناصر HTML الكتلية: كل واحد منها فقرة مستقلة في EPUB */
    private const EPUB_BLOCKS = [
        'p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'li', 'blockquote', 'pre', 'section', 'article',
        'aside', 'header', 'footer', 'main', 'ul', 'ol', 'dl', 'dt', 'dd', 'table', 'tr', 'td', 'th',
        'figure', 'figcaption', 'hr', 'body', 'center',
    ];

    /** سطور تضيفها أدوات التحويل الآلي (أرشيف الإنترنت) وليست من الكتاب */
    private const EPUB_BOILERPLATE = [
        '/^The text on this page is estimated to be only [\d.]+% accurate$/i',
    ];

    /** صفحة تنبيه كاملة من أداة التحويل: يُحذف الملف الداخلي كله إن وُجدت فيه */
    private const EPUB_NOTICE = [
        '/This book was produced in EPUB format by the Internet Archive/i',
        '/^Created with hocr-to-epub/i',
    ];

    /** خوارزميات "تشويش الخطوط" في encryption.xml: لا تمنع قراءة النص (بخلاف DRM) */
    private const EPUB_FONT_OBFUSCATION = [
        'http://www.idpf.org/2008/embedding',
        'http://ns.adobe.com/pdf/enc#RC',
    ];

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
            'epub' => $this->readEpub($path),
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

    /**
     * اسم ملف الفصل: 0003_عنوان_الفصل.txt. يُحذف التشكيل العربي والتطويل، وتبقى علامات
     * الحروف في اللغات الأخرى (حركات الهندية مثلًا جزء من الكلمة). كانت العلامات تصير "_"
     * فيصير "فَصْلٌ" عنوانًا مقطّعًا "ف ص ل" (انظر legacyFileName).
     */
    public function fileName(int $number, string $title): string
    {
        $title = self::stripArabicMarks($title);
        $title = preg_replace('/[^\p{L}\p{M}\p{N}\-]+/u', '_', $title);
        $title = trim(preg_replace('/_+/', '_', $title), '_') ?: 'part';

        return sprintf('%04d_%s.txt', $number, mb_substr($title, 0, 80));
    }

    /** التسمية القديمة (قبل حذف التشكيل): لتعرّف الملفات التي قطّعتها وإصلاحها */
    public function legacyFileName(int $number, string $title): string
    {
        $title = preg_replace('/[^\p{L}\p{N}\-]+/u', '_', $title);
        $title = trim(preg_replace('/_+/', '_', $title), '_') ?: 'part';

        return sprintf('%04d_%s.txt', $number, mb_substr($title, 0, 80));
    }

    /** يحذف الحركات وعلامات القرآن والتطويل من النص العربي */
    public static function stripArabicMarks(string $text): string
    {
        return preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u', '', $text);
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

    /**
     * EPUB: ملف مضغوط فيه صفحات XHTML مرتبة في "العمود الفقري" (spine) لملف OPF.
     * تُعلَّم بدايات الفصول من فهرس الكتاب (c)، وبداية كل ملف داخلي (f) حين تكون
     * الملفات بحجم فصول. أما الكتب المصوّرة آليًا (ملف لكل صفحة) فتُوصل فقراتها
     * المقطوعة بين الصفحات ولا يُعد كل ملف فصلًا.
     *
     * @return array<int, array{t: string, h: ?int, c?: bool, f?: bool}>
     */
    private function readEpub(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException(__('The EPUB file could not be opened.'));
        }

        try {
            if ($this->epubEncrypted($zip)) {
                throw new RuntimeException(__('This EPUB file is DRM-protected, so its text cannot be read. Use a copy without DRM.'));
            }

            $container = $this->epubXml($zip->getFromName('META-INF/container.xml'));
            $opfPath = $container
                ? (new DOMXPath($container))->query('//*[local-name()="rootfile"]/@full-path')->item(0)?->nodeValue
                : null;
            $opf = $opfPath ? $this->epubXml($zip->getFromName($opfPath)) : null;
            if (! $opf) {
                throw new RuntimeException(__('The EPUB file could not be opened.'));
            }

            $xp = new DOMXPath($opf);
            $base = $this->epubDir($opfPath);

            $manifest = [];
            foreach ($xp->query('//*[local-name()="manifest"]/*[local-name()="item"]') as $item) {
                $manifest[$item->getAttribute('id')] = [
                    'href' => $this->epubResolve($base, $item->getAttribute('href')),
                    'type' => $item->getAttribute('media-type'),
                    'nav' => in_array('nav', preg_split('/\s+/', $item->getAttribute('properties')), true),
                ];
            }

            // الفهرس: nav في EPUB 3، وإلا toc.ncx في EPUB 2
            $toc = [];
            $nav = collect($manifest)->first(fn ($m) => $m['nav']);
            if ($nav) {
                $toc = $this->epubToc($zip, $nav['href'], false);
            }
            if ($toc === []) {
                $ncxId = $xp->query('//*[local-name()="spine"]/@toc')->item(0)?->nodeValue;
                $ncx = $manifest[$ncxId] ?? collect($manifest)->first(fn ($m) => $m['type'] === 'application/x-dtbncx+xml');
                if ($ncx) {
                    $toc = $this->epubToc($zip, $ncx['href'], true);
                }
            }

            $docs = [];
            foreach ($xp->query('//*[local-name()="spine"]/*[local-name()="itemref"]') as $ref) {
                $item = $manifest[$ref->getAttribute('idref')] ?? null;
                if (! $item || $item['nav'] || ! str_contains($item['type'], 'html')) {
                    continue;
                }
                $html = $zip->getFromName($item['href']);
                if ($html === false) {
                    continue;
                }

                $targets = $toc[$item['href']] ?? [];
                $paragraphs = $this->epubDocument($html, $targets);
                if ($paragraphs === []) {
                    continue;
                }
                // الفهرس يشير إلى الملف نفسه بلا موضع داخله
                if (isset($targets[''])) {
                    $paragraphs[0]['c'] = true;
                }
                $docs[] = ['href' => $item['href'], 'p' => $paragraphs];
            }
        } finally {
            $zip->close();
        }

        return $this->epubJoin($docs);
    }

    /**
     * يجمع فقرات الملفات الداخلية. ملفات بحجم صفحة (كتاب مصوّر حُوّل آليًا):
     * تُحذف أرقام الصفحات المنفردة، وتوصل الفقرة المقطوعة بين صفحتين.
     *
     * @param  array<int, array{href: string, p: array<int, array>}>  $docs
     */
    private function epubJoin(array $docs): array
    {
        if ($docs === []) {
            return [];
        }

        $length = fn (array $paragraphs) => array_sum(array_map(fn ($p) => mb_strlen($p['t']), $paragraphs));
        $lengths = array_map(fn ($d) => $length($d['p']), $docs);
        sort($lengths);
        $median = $lengths[intdiv(count($lengths), 2)];

        // ملف لكل صفحة: أسماء مثل page_12.html، أو ملفات كثيرة قصيرة
        $named = count(array_filter($docs, fn ($d) => preg_match('/(?:^|[\/_\-])(?:page|pg)[_\-]?\d+\.x?html?$/i', $d['href'])));
        $pages = count($docs) >= 5 && ($median < 3500 || $named >= count($docs) * 0.8);

        $out = [];
        $previous = 0;
        foreach ($docs as $doc) {
            $paragraphs = $doc['p'];
            if ($pages) {
                // رقم الصفحة في أعلاها أو أسفلها
                $isNumber = fn ($p) => $p && preg_match('/^[\d\x{0660}-\x{0669}\s\-–—()]+$/u', $p['t']);
                if ($isNumber($paragraphs[0] ?? null)) {
                    array_shift($paragraphs);
                }
                if ($isNumber(end($paragraphs) ?: null)) {
                    array_pop($paragraphs);
                }
                if ($paragraphs === []) {
                    continue;
                }
                // رقم الصفحة ملتصق بآخر سطر فيها ("... فلما 3")
                $end = array_key_last($paragraphs);
                $paragraphs[$end]['t'] = preg_replace('/(?<=\S)\s+[\d\x{0660}-\x{0669}]{1,4}$/u', '', $paragraphs[$end]['t']);

                // جملة قطعها آخر الصفحة السابقة: يُنقل باقيها إليها (إلى أول نهاية جملة).
                // الصفحة السابقة ممتلئة فقط: القصيرة (عنوان، حقوق، آخر فصل) انتهى كلامها
                $last = array_key_last($out);
                $first = $paragraphs[0];
                $full = $previous >= $median * 0.6;
                $previous = $length($paragraphs);
                if ($full && $last !== null && $out[$last]['h'] === null && $first['h'] === null && empty($first['c'])
                    && ! preg_match('/[.!?؟:…»"”\)\]]$/u', $out[$last]['t'])) {
                    if (preg_match('/^.{1,400}?[.!?؟…][»"”\)]?(?=\s)/us', $first['t'], $m)) {
                        $out[$last]['t'] .= ' ' . $m[0];
                        $paragraphs[0]['t'] = ltrim(mb_substr($first['t'], mb_strlen($m[0])));
                        if ($paragraphs[0]['t'] === '') {
                            array_shift($paragraphs);
                        }
                    } elseif (mb_strlen($first['t']) <= 400) {
                        $out[$last]['t'] .= ' ' . $first['t'];
                        array_shift($paragraphs);
                    }
                }
            } else {
                $paragraphs[0]['f'] = true;
            }

            array_push($out, ...$paragraphs);
        }

        return $out;
    }

    /**
     * فقرات ملف XHTML واحد. $targets: معرّفات (id) يشير إليها الفهرس في هذا الملف،
     * فتُعلَّم الفقرة التي تبدأ عندها بداية فصل.
     *
     * @param  array<string, true>  $targets
     * @return array<int, array{t: string, h: ?int, c?: bool}>
     */
    private function epubDocument(string $html, array $targets): array
    {
        $dom = $this->epubXml($html);
        if (! $dom) {
            // HTML غير سليم: قارئ HTML المتسامح
            $dom = new DOMDocument();
            $previous = libxml_use_internal_errors(true);
            $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_PARSEHUGE);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $body = $dom->getElementsByTagName('body')->item(0);
        if (! $body) {
            return [];
        }

        $out = [];
        $buffer = '';
        $level = null;
        $pending = false;

        $flush = function () use (&$buffer, &$out, &$level, &$pending) {
            $text = str_replace("\x01", "\n", preg_replace('/[\s\x{00A0}]+/u', ' ', $buffer));
            $text = trim(preg_replace('/ *\n */', "\n", $text));
            $buffer = '';
            if ($text === '') {
                return;
            }
            foreach (self::EPUB_BOILERPLATE as $pattern) {
                if (preg_match($pattern, $text)) {
                    return;
                }
            }
            $out[] = ['t' => $text, 'h' => $level !== null && mb_strlen($text) <= 200 ? $level : null] + ($pending ? ['c' => true] : []);
            $pending = false;
        };

        $walk = function (\DOMNode $node) use (&$walk, &$flush, &$buffer, &$level, &$pending, $targets) {
            foreach ($node->childNodes as $child) {
                if ($child instanceof \DOMText) {
                    $buffer .= $child->data;

                    continue;
                }
                if (! $child instanceof \DOMElement) {
                    continue;
                }

                $name = strtolower($child->localName);
                if (in_array($name, ['script', 'style', 'head', 'svg', 'nav'], true)) {
                    continue;
                }
                if ($name === 'br') {
                    $buffer .= "\x01";

                    continue;
                }

                $block = in_array($name, self::EPUB_BLOCKS, true);
                if ($block) {
                    $flush();
                }
                foreach (['id', 'name'] as $attr) {
                    if ($child->hasAttribute($attr) && isset($targets[$child->getAttribute($attr)])) {
                        $pending = true;
                    }
                }

                if ($block) {
                    $saved = $level;
                    if (preg_match('/^h([1-6])$/', $name, $m)) {
                        $level = (int) $m[1];
                    }
                    $walk($child);
                    $flush();
                    $level = $saved;
                } else {
                    $walk($child);
                }
            }
        };

        $walk($body);
        $flush();

        foreach ($out as $p) {
            foreach (self::EPUB_NOTICE as $pattern) {
                if (preg_match($pattern, $p['t'])) {
                    return [];
                }
            }
        }

        return $out;
    }

    /**
     * فهرس الكتاب: الملف ← معرّفات المواضع التي تبدأ عندها الفصول ('' = أول الملف).
     * يُؤخذ المستوى الأعلى من الفهرس (الأبواب)، إلا إن كان فيه أقل من مدخلين.
     *
     * @return array<string, array<string, true>>
     */
    private function epubToc(ZipArchive $zip, string $href, bool $ncx): array
    {
        $dom = $this->epubXml($zip->getFromName($href));
        if (! $dom) {
            return [];
        }
        $xp = new DOMXPath($dom);

        if ($ncx) {
            $top = '//*[local-name()="navMap"]/*[local-name()="navPoint"]/*[local-name()="content"]/@src';
            $all = '//*[local-name()="navPoint"]/*[local-name()="content"]/@src';
        } else {
            $navEl = '//*[local-name()="nav"][contains(concat(" ", @*[local-name()="type"], " "), " toc ")]';
            if (! $xp->query($navEl)->length) {
                $navEl = '(//*[local-name()="nav"])[1]';
            }
            $top = $navEl . '/*[local-name()="ol"]/*[local-name()="li"]/*[local-name()="a"]/@href';
            $all = $navEl . '//*[local-name()="a"]/@href';
        }

        $links = $xp->query($top);
        if ($links->length < 2) {
            $links = $xp->query($all);
        }

        $dir = $this->epubDir($href);
        $toc = [];
        foreach ($links as $link) {
            [$file, $fragment] = array_pad(explode('#', $link->nodeValue, 2), 2, '');
            if ($file === '' && $fragment === '') {
                continue;
            }
            $file = $file === '' ? $href : $this->epubResolve($dir, $file);
            $toc[$file][rawurldecode($fragment)] = true;
        }

        return $toc;
    }

    /** محتوى مشفّر غير الخطوط = DRM */
    private function epubEncrypted(ZipArchive $zip): bool
    {
        $dom = $this->epubXml($zip->getFromName('META-INF/encryption.xml'));
        if (! $dom) {
            return false;
        }

        foreach ((new DOMXPath($dom))->query('//*[local-name()="EncryptionMethod"]/@Algorithm') as $algorithm) {
            if (! in_array($algorithm->nodeValue, self::EPUB_FONT_OBFUSCATION, true)) {
                return true;
            }
        }

        return false;
    }

    private function epubXml(string|false $xml): ?DOMDocument
    {
        if ($xml === false || trim($xml) === '') {
            return null;
        }

        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $ok ? $dom : null;
    }

    private function epubDir(string $path): string
    {
        $dir = dirname($path);

        return $dir === '.' || $dir === '' ? '' : $dir . '/';
    }

    /** مسار داخل الملف المضغوط نسبةً إلى مجلد: يعالج ../ و ./ وترميز URL */
    private function epubResolve(string $dir, string $href): string
    {
        $parts = [];
        foreach (explode('/', $dir . rawurldecode($href)) as $segment) {
            if ($segment === '..') {
                array_pop($parts);
            } elseif ($segment !== '.' && $segment !== '') {
                $parts[] = $segment;
            }
        }

        return implode('/', $parts);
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
        // EPUB: مداخل فهرس الكتاب، ثم بدايات ملفاته الداخلية (حين تكون بحجم فصول)
        $toc = array_keys(array_filter($paragraphs, fn ($p) => $p['c'] ?? false));
        $files = array_keys(array_filter($paragraphs, fn ($p) => $p['f'] ?? false));

        if ($markers) {
            $suggested = $markers;
        } elseif (count($toc) >= 2) {
            $suggested = $toc;
        } else {
            // أعلى مستوى عناوين يتكرر (عنوان الكتاب "Title" لا يُعد فصلًا)
            $counts = array_count_values(array_filter(array_column($paragraphs, 'h'), fn ($h) => $h !== null && $h >= 1));
            ksort($counts);
            $level = array_key_first(array_filter($counts, fn ($n) => $n >= 2));

            if ($level !== null) {
                $suggested = array_keys(array_filter($paragraphs, fn ($p) => $p['h'] === $level));
            } elseif (count($files) >= 2) {
                $suggested = $files;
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
