<?php

namespace App\Services\Covers;

use App\Models\BookCover;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * يرسم غلاف الكتاب (400×600) من "تصميم": ألوان ونمط زخرفي وتخطيط ونصوص.
 * النص يُلَفّ على أسطر ويُصغَّر خطه تلقائيًا ليبقى داخل الغلاف ومقروءًا،
 * ثم يُحوَّل SVG إلى PNG بـ rsvg-convert (يشكّل العربية ويرتب اتجاهها، والخطوط مثبتة في الحاوية).
 */
class CoverRenderer
{
    public const PATTERNS = ['geometric', 'lines', 'dots', 'waves', 'arches', 'none'];

    public const LAYOUTS = ['frame', 'band', 'panel'];

    /** أشكال الإطار التي يختارها المدير ('auto' = إطار التخطيط نفسه) */
    public const FRAMES = ['auto', 'none', 'single', 'double', 'rounded', 'corners'];

    /** ألوان خلفية جاهزة (لوحة بسيطة في صفحة الأغلفة) */
    public const BACKGROUNDS = [
        '#1e3a5f', '#10243f', '#2b2d5c', '#0f5c63', '#1f4d3a', '#4b5320', '#6b1d2a', '#a0482e',
        '#4a2545', '#34495e', '#1c1c1e', '#5c4033', '#e8dcc4', '#f4efe1', '#ffffff', '#dfe7ec',
    ];

    private const W = BookCover::WIDTH;

    private const H = BookCover::HEIGHT;

    private const DARK = '#1c1917';

    private const LIGHT = '#ffffff';

    /** ملفات الخطوط لقياس عرض النص (أسماء العائلات كما يعرفها fontconfig) */
    private const FONTS = [
        'arabic' => ['Amiri', '/usr/share/fonts/opentype/fonts-hosny-amiri/Amiri-Bold.ttf', 'Noto Naskh Arabic', '/usr/share/fonts/truetype/noto/NotoNaskhArabic-Regular.ttf'],
        'zh' => ['Noto Serif CJK SC', '/usr/share/fonts/opentype/noto/NotoSerifCJK-Bold.ttc', 'Noto Sans CJK SC', '/usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc'],
        'ja' => ['Noto Serif CJK JP', '/usr/share/fonts/opentype/noto/NotoSerifCJK-Bold.ttc', 'Noto Sans CJK JP', '/usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc'],
        'ko' => ['Noto Serif CJK KR', '/usr/share/fonts/opentype/noto/NotoSerifCJK-Bold.ttc', 'Noto Sans CJK KR', '/usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc'],
        'devanagari' => ['Noto Serif Devanagari', '/usr/share/fonts/truetype/noto/NotoSerifDevanagari-Bold.ttf', 'Noto Serif Devanagari', '/usr/share/fonts/truetype/noto/NotoSerifDevanagari-Regular.ttf'],
        'bengali' => ['Noto Serif Bengali', '/usr/share/fonts/truetype/noto/NotoSerifBengali-Bold.ttf', 'Noto Serif Bengali', '/usr/share/fonts/truetype/noto/NotoSerifBengali-Regular.ttf'],
        'latin' => ['Noto Serif', '/usr/share/fonts/truetype/noto/NotoSerif-Bold.ttf', 'Noto Sans', '/usr/share/fonts/truetype/noto/NotoSans-Regular.ttf'],
    ];

    /** خطوط احتياطية لكل حرف لا يوجد في الخط الأساسي (أسماء علم بلغة أخرى مثلًا) */
    private const FALLBACK = "'Noto Serif', 'Noto Naskh Arabic', 'Noto Serif CJK SC', 'Noto Serif Devanagari', serif";

    /** يكتب الغلاف PNG في المسار المطلوب */
    public function png(array $design, string $outPath): void
    {
        File::ensureDirectoryExists(dirname($outPath));
        $svgPath = $outPath . '.svg';
        file_put_contents($svgPath, $this->svg($design));

        try {
            $result = Process::timeout(60)->run([
                'rsvg-convert', '--width', (string) self::W, '--height', (string) self::H,
                '--format', 'png', '--output', $outPath, $svgPath,
            ]);
        } finally {
            @unlink($svgPath);
        }

        if (! $result->successful() || ! is_file($outPath)) {
            throw new RuntimeException(__('Converting the cover to PNG failed: :error', ['error' => trim($result->errorOutput()) ?: 'rsvg-convert']));
        }
    }

    public function svg(array $design): string
    {
        $d = self::normalize($design);
        $style = $d['style'];
        // لون خلفية اختاره المدير: يحل محل خلفية التصميم (والتدرج منه أغمق قليلًا)؛ ألوان النص تُعدَّل للتباين تلقائيًا
        if ($style['background']) {
            $d['palette']['background'] = $style['background'];
            $d['palette']['background2'] = $this->shade($style['background'], $this->luminance($style['background']) > 0.5 ? -0.08 : -0.22);
        }
        $p = $d['palette'];
        $script = $this->script($d['title'] . ' ' . $d['author']);
        [$titleFont, $titleFile, $bodyFont, $bodyFile] = self::FONTS[$script];
        // خطوط اختارها المدير (إن كانت تدعم كتابة الغلاف)
        if ($font = CoverFonts::for($style['title_font'], $script)) {
            [$titleFont, $titleFile] = [$font['family'], $font['bold']];
        }
        if ($font = CoverFonts::for($style['body_font'], $script)) {
            [$bodyFont, $bodyFile] = [$font['family'], $font['regular']];
        }
        // أحجام: العنوان أكبر حجم يُبدأ منه (ويصغر تلقائيًا ليتسع)، والوصف نسبة من أحجامه الافتراضية
        $titleMax = $style['title_size'] ?? 46;
        $k = ($style['body_size'] ?? 100) / 100;
        $sz = fn (float $base) => (int) round($base * $k);
        $rtl = $script === 'arabic';
        $cjk = in_array($script, ['zh', 'ja', 'ko'], true);

        // منطقة النص الرئيسية حسب التخطيط، ولون الخلفية التي يقع عليها النص
        [$region, $surface] = match ($d['layout']) {
            'band' => [[150, 450, 330], $p['panel']],
            'panel' => [[72, 468, 296], $p['panel']],
            default => [[64, 492, 296], $p['background']],
        };
        [$top, $bottom, $maxWidth] = $region;

        $ink = $this->readable($p['text'], $surface);
        $accentInk = $this->contrast($p['accent'], $surface) >= 3 ? $p['accent'] : $ink;
        $authorInk = $this->readable($p['text'], $d['layout'] === 'frame' ? $surface : $p['background']);

        // كتل النص المكدسة عموديًا في وسط المنطقة: [النوع، الارتفاع، المحتوى].
        // إن لم تتسع (خط كبير اختاره المدير) يصغر العنوان ثم الوصف حتى تتسع، فلا يتداخل النص مع اسم المؤلف.
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $sz = fn (float $base) => (int) round($base * $k);
            $blocks = [];
            if ($d['category'] !== '') {
                $blocks[] = ['category', 16 + $sz(14), $d['category']];
            }

            [$titleSize, $titleLines] = $this->fit($d['title'], $titleFile, $maxWidth, 4, $titleMax, min(24, $titleMax), $cjk);
            $blocks[] = ['title', count($titleLines) * $titleSize * 1.28, [$titleSize, $titleLines]];

            if ($d['subtitle'] !== '') {
                [$subSize, $subLines] = $this->fit($d['subtitle'], $bodyFile, $maxWidth, 2, $sz(18), $sz(14), $cjk);
                $blocks[] = ['subtitle', 8 + count($subLines) * $subSize * 1.4, [$subSize, $subLines]];
            }

            $blocks[] = ['divider', 34, null];

            if ($d['part'] !== '') {
                $blocks[] = ['part', 44, $d['part']];
            }

            if ($d['tagline'] !== '') {
                [$tagSize, $tagLines] = $this->fit($d['tagline'], $bodyFile, $maxWidth - 10, 3, $sz(15), $sz(12), $cjk);
                $blocks[] = ['tagline', 6 + count($tagLines) * $tagSize * 1.5, [$tagSize, $tagLines]];
            }

            $total = array_sum(array_column($blocks, 1));
            if ($total <= $bottom - $top - 10) {
                break;
            }
            if ($titleMax > 26) {
                $titleMax -= 4;
            } elseif ($k > 0.8) {
                $k = max(0.8, $k - 0.05);
            } else {
                break;
            }
        }
        $y = $top + max(10, ($bottom - $top - $total) / 2);

        $dir = $rtl ? ' direction="rtl"' : '';
        $cx = self::W / 2;
        $text = '';

        foreach ($blocks as [$type, $height, $content]) {
            switch ($type) {
                case 'category':
                    $text .= $this->line($cx, $y + 4 + $sz(14), $content, $bodyFont, $sz(14), $accentInk, $dir, '600', $rtl || $cjk ? 0 : 2);
                    break;

                case 'title':
                    [$size, $lines] = $content;
                    foreach ($lines as $i => $l) {
                        $text .= $this->line($cx, $y + $size * (0.95 + $i * 1.28), $l, $titleFont, $size, $ink, $dir, '700');
                    }
                    break;

                case 'subtitle':
                    [$size, $lines] = $content;
                    foreach ($lines as $i => $l) {
                        $text .= $this->line($cx, $y + 8 + $size * (1 + $i * 1.4), $l, $bodyFont, $size, $ink, $dir, '400', 0, 0.85);
                    }
                    break;

                case 'divider':
                    $my = $y + 17;
                    $text .= sprintf(
                        '<g stroke="%1$s" stroke-width="1.4" fill="%1$s"><line x1="%2$d" y1="%4$.1f" x2="%3$d" y2="%4$.1f"/><line x1="%5$d" y1="%4$.1f" x2="%6$d" y2="%4$.1f"/><path d="M %7$d %8$.1f l 6 6 l -6 6 l -6 -6 z"/></g>',
                        $accentInk, $cx - 60, $cx - 12, $my, $cx + 12, $cx + 60, $cx, $my - 6
                    );
                    break;

                case 'part':
                    $width = min($maxWidth, $this->measure($content, $bodyFile, 16) + 40);
                    $badgeInk = $this->readable(self::LIGHT, $p['accent']);
                    $text .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="32" rx="16" fill="%s"/>', $cx - $width / 2, $y + 4, $width, $p['accent']);
                    $text .= $this->line($cx, $y + 26, $content, $bodyFont, 16, $badgeInk, $dir, '700');
                    break;

                case 'tagline':
                    [$size, $lines] = $content;
                    foreach ($lines as $i => $l) {
                        $text .= $this->line($cx, $y + 6 + $size * (1 + $i * 1.5), $l, $bodyFont, $size, $ink, $dir, '400', 0, 0.8);
                    }
                    break;
            }
            $y += $height;
        }

        // المؤلف أسفل الغلاف
        if ($d['author'] !== '') {
            [$aSize, $aLines] = $this->fit($d['author'], $bodyFile, 320, 2, $sz(20), $sz(14), $cjk);
            $ay = $d['layout'] === 'frame' ? 540 : 538;
            $ay -= (count($aLines) - 1) * $aSize * 0.65;
            foreach ($aLines as $i => $l) {
                $text .= $this->line($cx, $ay + $i * $aSize * 1.3, $l, $bodyFont, $aSize, $authorInk, $dir, '700');
            }
        }

        return $this->document($d, $text);
    }

    /** يملأ القيم الناقصة ويصحح الخاطئة حتى يُرسم أي تصميم بأمان */
    public static function normalize(array $d): array
    {
        $fallback = CoverPalettes::all()[0];
        $palette = [];
        foreach (['background', 'background2', 'accent', 'panel', 'text'] as $i => $key) {
            $value = strtolower(trim((string) ($d['palette'][$key] ?? '')));
            $palette[$key] = preg_match('/^#[0-9a-f]{6}$/', $value) ? $value : $fallback[$i];
        }

        $clean = fn ($v, int $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $v))), 0, $max);

        return [
            'title' => $clean($d['title'] ?? '', 160) ?: '—',
            'subtitle' => $clean($d['subtitle'] ?? '', 140),
            'author' => $clean($d['author'] ?? '', 120),
            'part' => $clean($d['part'] ?? '', 40),
            'tagline' => $clean($d['tagline'] ?? '', 140),
            'category' => $clean($d['category'] ?? '', 32),
            'palette' => $palette,
            'pattern' => in_array($d['pattern'] ?? null, self::PATTERNS, true) ? $d['pattern'] : 'geometric',
            'layout' => in_array($d['layout'] ?? null, self::LAYOUTS, true) ? $d['layout'] : 'frame',
            'style' => self::normalizeStyle((array) ($d['style'] ?? [])),
        ];
    }

    /**
     * مظهر اختاره المدير، يتقدم على تصميم النموذج: لون الخلفية، وخط العنوان وحجمه، وخط الوصف وحجمه، وشكل الإطار وسمكه وبعده عن الحافة.
     * القيمة الفارغة = تلقائي.
     *
     * @return array{background: ?string, title_font: ?string, title_size: ?int, body_font: ?string, body_size: ?int, frame: string, frame_width: int, frame_inset: int}
     */
    public static function normalizeStyle(array $s): array
    {
        $hex = strtolower(trim((string) ($s['background'] ?? '')));
        $int = fn ($v, int $min, int $max) => is_numeric($v) && (int) $v > 0 ? max($min, min($max, (int) $v)) : null;
        $font = fn ($v) => is_string($v) && array_key_exists($v, CoverFonts::all()) ? $v : null;

        return [
            'background' => preg_match('/^#[0-9a-f]{6}$/', $hex) ? $hex : null,
            'title_font' => $font($s['title_font'] ?? null),
            'title_size' => $int($s['title_size'] ?? null, 24, 72),
            'body_font' => $font($s['body_font'] ?? null),
            'body_size' => $int($s['body_size'] ?? null, 70, 150),
            'frame' => in_array($s['frame'] ?? null, self::FRAMES, true) ? $s['frame'] : 'auto',
            'frame_width' => $int($s['frame_width'] ?? null, 1, 10) ?? 2,
            'frame_inset' => $int($s['frame_inset'] ?? null, 6, 48) ?? 18,
        ];
    }

    // ---------------------------------------------------------------------
    // الوثيقة والزخارف
    // ---------------------------------------------------------------------

    private function document(array $d, string $text): string
    {
        $p = $d['palette'];
        $w = self::W;
        $h = self::H;

        $style = $d['style'];
        $layout = match ($style['frame'] === 'auto' ? $d['layout'] : $d['layout'] . ':custom') {
            // شريط عريض في الوسط يحمل العنوان، والزخرفة فوقه وتحته
            'band' => sprintf(
                '<rect width="%1$d" height="%2$d" fill="url(#pat)" opacity="0.22"/>'
                . '<rect x="0" y="150" width="%1$d" height="300" fill="%3$s"/>'
                . '<rect x="0" y="144" width="%1$d" height="3" fill="%4$s"/><rect x="0" y="453" width="%1$d" height="3" fill="%4$s"/>',
                $w, $h, $p['panel'], $p['accent']
            ),
            // بطاقة فاتحة فوق خلفية مزخرفة
            'panel' => sprintf(
                '<rect width="%1$d" height="%2$d" fill="url(#pat)" opacity="0.2"/>'
                . '<rect x="36" y="58" width="328" height="424" rx="6" fill="%3$s"/>'
                . '<rect x="44" y="66" width="312" height="408" rx="3" fill="none" stroke="%4$s" stroke-width="1.2"/>',
                $w, $h, $p['panel'], $p['accent']
            ),
            // إطار اختاره المدير بدل الإطار المزدوج الافتراضي
            'frame:custom' => sprintf('<rect width="%d" height="%d" fill="url(#pat)" opacity="0.12"/>', $w, $h),
            'band:custom' => sprintf(
                '<rect width="%1$d" height="%2$d" fill="url(#pat)" opacity="0.22"/><rect x="0" y="150" width="%1$d" height="300" fill="%3$s"/>',
                $w, $h, $p['panel']
            ),
            'panel:custom' => sprintf(
                '<rect width="%1$d" height="%2$d" fill="url(#pat)" opacity="0.2"/><rect x="36" y="58" width="328" height="424" rx="6" fill="%3$s"/>',
                $w, $h, $p['panel']
            ),
            // إطار مزدوج وزخرفة خفيفة على كامل الغلاف
            default => sprintf(
                '<rect width="%1$d" height="%2$d" fill="url(#pat)" opacity="0.12"/>'
                . '<rect x="18" y="18" width="364" height="564" fill="none" stroke="%3$s" stroke-width="2"/>'
                . '<rect x="26" y="26" width="348" height="548" fill="none" stroke="%3$s" stroke-width="0.8"/>'
                . '<path d="M 200 26 l 8 8 l -8 8 l -8 -8 z M 200 558 l 8 8 l -8 8 l -8 -8 z" fill="%3$s"/>',
                $w, $h, $p['accent']
            ),
        };

        return '<?xml version="1.0" encoding="UTF-8"?>'
            . sprintf('<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%2$d" viewBox="0 0 %1$d %2$d">', $w, $h)
            . '<defs>'
            . sprintf('<linearGradient id="bg" x1="0" y1="0" x2="0.35" y2="1"><stop offset="0" stop-color="%s"/><stop offset="1" stop-color="%s"/></linearGradient>', $p['background'], $p['background2'])
            . $this->pattern($d['pattern'], $p['accent'])
            . '</defs>'
            . sprintf('<rect width="%d" height="%d" fill="url(#bg)"/>', $w, $h)
            . $layout
            . $this->frame($style, $p['accent'])
            . $text
            . '</svg>';
    }

    /** إطار اختاره المدير حول الغلاف كله: الشكل والسمك والبعد عن الحافة */
    private function frame(array $style, string $color): string
    {
        $t = $style['frame_width'];
        $i = $style['frame_inset'] + $t / 2;
        [$w, $h] = [self::W - 2 * $i, self::H - 2 * $i];
        $rect = fn (float $x, float $y, float $rw, float $rh, float $sw, float $rx = 0) => sprintf(
            '<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="%.1f" fill="none" stroke="%s" stroke-width="%.1f"/>', $x, $y, $rw, $rh, $rx, $color, $sw);

        switch ($style['frame']) {
            case 'single':
                return $rect($i, $i, $w, $h, $t);
            case 'rounded':
                return $rect($i, $i, $w, $h, $t, 16 + $t);
            case 'double':
                $gap = 4 + $t * 1.5;
                $thin = max(0.8, $t * 0.4);

                return $rect($i, $i, $w, $h, $t) . $rect($i + $gap, $i + $gap, $w - 2 * $gap, $h - 2 * $gap, $thin);
            case 'corners':
                // زوايا مزخرفة: خطوط على شكل L في الأركان، ومعيّن صغير في منتصف الأعلى والأسفل
                $len = 46 + $t * 3;
                $paths = '';
                foreach ([[$i, $i, 1, 1], [self::W - $i, $i, -1, 1], [$i, self::H - $i, 1, -1], [self::W - $i, self::H - $i, -1, -1]] as [$x, $y, $dx, $dy]) {
                    $paths .= sprintf('M %.1f %.1f L %.1f %.1f L %.1f %.1f ', $x + $dx * $len, $y, $x, $y, $x, $y + $dy * $len);
                    $paths .= sprintf('M %.1f %.1f L %.1f %.1f L %.1f %.1f ', $x + $dx * ($len - 14), $y + $dy * 8, $x + $dx * 8, $y + $dy * 8, $x + $dx * 8, $y + $dy * ($len - 14));
                }
                $mid = self::W / 2;
                $r = 5 + $t;

                return sprintf('<path d="%s" fill="none" stroke="%s" stroke-width="%.1f" stroke-linecap="square"/>', trim($paths), $color, $t)
                    . sprintf('<path d="M %1$.1f %2$.1f l %3$.1f %3$.1f l -%3$.1f %3$.1f l -%3$.1f -%3$.1f z M %1$.1f %4$.1f l %3$.1f -%3$.1f l -%3$.1f -%3$.1f l -%3$.1f %3$.1f z" fill="%5$s"/>',
                        $mid, $i - $r, $r, self::H - $i + $r, $color);
            default: // auto أو none
                return '';
        }
    }

    /** لون أفتح (موجب) أو أغمق (سالب) بنسبة */
    private function shade(string $hex, float $amount): string
    {
        $rgb = sscanf($hex, '#%02x%02x%02x');
        $rgb = array_map(fn ($c) => (int) round($amount < 0 ? $c * (1 + $amount) : $c + (255 - $c) * $amount), $rgb);

        return vsprintf('#%02x%02x%02x', array_map(fn ($c) => max(0, min(255, $c)), $rgb));
    }

    private function pattern(string $type, string $color): string
    {
        $shape = match ($type) {
            // نجمة ثمانية: مربعان متداخلان، الثاني مائل 45°
            'geometric' => ['48', '<g fill="none" stroke="' . $color . '" stroke-width="1.3"><rect x="12" y="12" width="24" height="24"/><rect x="12" y="12" width="24" height="24" transform="rotate(45 24 24)"/><circle cx="24" cy="24" r="4"/></g>'],
            'lines' => ['16', '<path d="M -4 4 L 4 -4 M 0 16 L 16 0 M 12 20 L 20 12" stroke="' . $color . '" stroke-width="1.4"/>'],
            'dots' => ['20', '<circle cx="10" cy="10" r="2.2" fill="' . $color . '"/>'],
            'waves' => ['60', '<path d="M 0 30 Q 15 18 30 30 T 60 30 M 0 52 Q 15 40 30 52 T 60 52 M 0 8 Q 15 -4 30 8 T 60 8" fill="none" stroke="' . $color . '" stroke-width="1.5"/>'],
            'arches' => ['40', '<path d="M 4 40 L 4 22 A 16 16 0 0 1 36 22 L 36 40" fill="none" stroke="' . $color . '" stroke-width="1.4"/>'],
            default => ['10', ''],
        };

        return sprintf('<pattern id="pat" width="%1$s" height="%1$s" patternUnits="userSpaceOnUse">%2$s</pattern>', $shape[0], $shape[1]);
    }

    private function line(float $x, float $y, string $text, string $font, float $size, string $fill, string $dir, string $weight, float $spacing = 0, float $opacity = 1): string
    {
        return sprintf(
            '<text x="%.1f" y="%.1f" text-anchor="middle" font-family="&quot;%s&quot;, %s" font-size="%.1f" font-weight="%s" fill="%s"%s%s%s>%s</text>',
            $x, $y, $font, self::FALLBACK, $size, $weight, $fill, $dir,
            $spacing ? sprintf(' letter-spacing="%.1f"', $spacing) : '',
            $opacity < 1 ? sprintf(' fill-opacity="%.2f"', $opacity) : '',
            htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8')
        );
    }

    // ---------------------------------------------------------------------
    // قياس النص ولفّه
    // ---------------------------------------------------------------------

    /**
     * أكبر خط يجعل النص في عدد الأسطر المسموح؛ وإن لم يكفِ أصغر خط يُقص السطر الأخير بـ "…".
     *
     * @return array{0: int, 1: array<int, string>}
     */
    private function fit(string $text, string $font, float $maxWidth, int $maxLines, int $from, int $to, bool $cjk): array
    {
        for ($size = $from; $size >= $to; $size -= 2) {
            $lines = $this->wrap($text, $font, $size, $maxWidth, $cjk);
            if (count($lines) <= $maxLines) {
                return [$size, $lines];
            }
        }

        $lines = array_slice($this->wrap($text, $font, $to, $maxWidth, $cjk), 0, $maxLines);
        $last = $lines[$maxLines - 1];
        while ($last !== '' && $this->measure($last . '…', $font, $to) > $maxWidth) {
            $last = mb_substr($last, 0, -1);
        }
        $lines[$maxLines - 1] = rtrim($last) . '…';

        return [$to, $lines];
    }

    /** @return array<int, string> */
    private function wrap(string $text, string $font, float $size, float $maxWidth, bool $cjk): array
    {
        $tokens = $cjk ? mb_str_split($text) : explode(' ', $text);
        $glue = $cjk ? '' : ' ';
        $lines = [];
        $current = '';

        foreach ($tokens as $token) {
            $candidate = $current === '' ? $token : $current . $glue . $token;
            if ($current !== '' && $this->measure($candidate, $font, $size) > $maxWidth) {
                $lines[] = $current;
                $current = $token;
            } else {
                $current = $candidate;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }

    /**
     * عرض النص بالبكسل من ملف الخط نفسه (GD يقيس بالنقاط: البكسل × 0.75).
     * GD لا يشكّل العربية فيقيس الحروف منفصلة، وهي أعرض قليلًا من المتصلة: هامش أمان مقبول.
     */
    private function measure(string $text, string $font, float $size): float
    {
        if (function_exists('imagettfbbox') && is_file($font)) {
            $box = @imagettfbbox($size * 0.75, 0, $font, $text);
            if ($box) {
                return abs($box[2] - $box[0]);
            }
        }

        return mb_strlen($text) * $size * 0.55;
    }

    private function script(string $text): string
    {
        return match (true) {
            (bool) preg_match('/\p{Arabic}/u', $text) => 'arabic',
            (bool) preg_match('/[\p{Hiragana}\p{Katakana}]/u', $text) => 'ja',
            (bool) preg_match('/\p{Hangul}/u', $text) => 'ko',
            (bool) preg_match('/\p{Han}/u', $text) => 'zh',
            (bool) preg_match('/\p{Devanagari}/u', $text) => 'devanagari',
            (bool) preg_match('/\p{Bengali}/u', $text) => 'bengali',
            default => 'latin',
        };
    }

    // ---------------------------------------------------------------------
    // التباين اللوني (WCAG): النص يبقى مقروءًا مهما اقترح النموذج من ألوان
    // ---------------------------------------------------------------------

    /** اللون المفضل إن كان واضحًا على الخلفية، وإلا الأبيض أو الداكن أيهما أوضح */
    private function readable(string $preferred, string $background): string
    {
        if ($this->contrast($preferred, $background) >= 4.5) {
            return $preferred;
        }

        return $this->contrast(self::LIGHT, $background) >= $this->contrast(self::DARK, $background) ? self::LIGHT : self::DARK;
    }

    private function contrast(string $a, string $b): float
    {
        [$l1, $l2] = [$this->luminance($a), $this->luminance($b)];

        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }

    private function luminance(string $hex): float
    {
        $c = array_map(function ($v) {
            $v /= 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, sscanf($hex, '#%02x%02x%02x'));

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }
}
