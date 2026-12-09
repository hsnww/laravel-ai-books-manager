<?php

namespace App\Services\Covers;

/**
 * الخطوط التي يختار منها المدير لعنوان الغلاف ووصفه.
 * بعضها من حزم النظام (Amiri ونوتو)، والباقي من Google Fonts في resources/fonts/cover (منسوخة إلى الصورة).
 * لكل خط: الاسم الظاهر، واسم العائلة لدى fontconfig، وملفا العريض والعادي (لقياس عرض النص)، والكتابات التي يدعمها.
 * خط لا يدعم كتابة الغلاف (لاتيني لعنوان عربي مثلًا) يُتجاهل ويُرسم بالخط الافتراضي.
 */
class CoverFonts
{
    private const SYS = '/usr/share/fonts/truetype/noto/';

    private const AMIRI = '/usr/share/fonts/opentype/fonts-hosny-amiri/';

    private const OWN = '/usr/share/fonts/truetype/nibras-cover/';

    /** @return array<string, array{label: string, family: string, bold: string, regular: string, scripts: array<int, string>, google: ?string}> */
    public static function all(): array
    {
        $font = fn (string $label, string $family, string $bold, string $regular, array $scripts, ?string $google = null) => compact('label', 'family', 'bold', 'regular', 'scripts', 'google');
        $arabicLatin = ['arabic', 'latin'];

        return [
            // عربية (وأغلبها يكتب اللاتينية أيضًا)
            'amiri' => $font('Amiri · أميري', 'Amiri', self::AMIRI . 'Amiri-Bold.ttf', self::AMIRI . 'Amiri-Regular.ttf', $arabicLatin, 'Amiri:wght@400;700'),
            'naskh' => $font('Noto Naskh · نسخ', 'Noto Naskh Arabic', self::SYS . 'NotoNaskhArabic-Bold.ttf', self::SYS . 'NotoNaskhArabic-Regular.ttf', ['arabic'], 'Noto+Naskh+Arabic:wght@400;700'),
            'kufi' => $font('Noto Kufi · كوفي', 'Noto Kufi Arabic', self::SYS . 'NotoKufiArabic-Bold.ttf', self::SYS . 'NotoKufiArabic-Regular.ttf', ['arabic'], 'Noto+Kufi+Arabic:wght@400;700'),
            'cairo' => $font('Cairo · القاهرة', 'Cairo', self::OWN . 'Cairo.ttf', self::OWN . 'Cairo.ttf', $arabicLatin, 'Cairo:wght@400;700'),
            'tajawal' => $font('Tajawal · تجوال', 'Tajawal', self::OWN . 'Tajawal-Bold.ttf', self::OWN . 'Tajawal-Regular.ttf', $arabicLatin, 'Tajawal:wght@400;700'),
            'elmessiri' => $font('El Messiri · المسيري', 'El Messiri', self::OWN . 'ElMessiri.ttf', self::OWN . 'ElMessiri.ttf', $arabicLatin, 'El+Messiri:wght@400;700'),
            'reemkufi' => $font('Reem Kufi · ريم كوفي', 'Reem Kufi', self::OWN . 'ReemKufi.ttf', self::OWN . 'ReemKufi.ttf', $arabicLatin, 'Reem+Kufi:wght@400;700'),
            'scheherazade' => $font('Scheherazade · شهرزاد', 'Scheherazade New', self::OWN . 'ScheherazadeNew-Bold.ttf', self::OWN . 'ScheherazadeNew-Regular.ttf', $arabicLatin, 'Scheherazade+New:wght@400;700'),
            'lateef' => $font('Lateef · لطيف', 'Lateef', self::OWN . 'Lateef-Bold.ttf', self::OWN . 'Lateef-Regular.ttf', $arabicLatin, 'Lateef:wght@400;700'),
            'arefruqaa' => $font('Aref Ruqaa · رقعة', 'Aref Ruqaa', self::OWN . 'ArefRuqaa-Bold.ttf', self::OWN . 'ArefRuqaa-Regular.ttf', $arabicLatin, 'Aref+Ruqaa:wght@400;700'),
            'lalezar' => $font('Lalezar · لاله‌زار', 'Lalezar', self::OWN . 'Lalezar-Regular.ttf', self::OWN . 'Lalezar-Regular.ttf', $arabicLatin, 'Lalezar'),
            // لاتينية
            'notoserif' => $font('Noto Serif', 'Noto Serif', self::SYS . 'NotoSerif-Bold.ttf', self::SYS . 'NotoSerif-Regular.ttf', ['latin'], 'Noto+Serif:wght@400;700'),
            'notosans' => $font('Noto Sans', 'Noto Sans', self::SYS . 'NotoSans-Bold.ttf', self::SYS . 'NotoSans-Regular.ttf', ['latin'], 'Noto+Sans:wght@400;700'),
            'playfair' => $font('Playfair Display', 'Playfair Display', self::OWN . 'PlayfairDisplay.ttf', self::OWN . 'PlayfairDisplay.ttf', ['latin'], 'Playfair+Display:wght@400;700'),
            'baskerville' => $font('Libre Baskerville', 'Libre Baskerville', self::OWN . 'LibreBaskerville.ttf', self::OWN . 'LibreBaskerville.ttf', ['latin'], 'Libre+Baskerville:wght@400;700'),
            'cormorant' => $font('Cormorant Garamond', 'Cormorant Garamond', self::OWN . 'CormorantGaramond.ttf', self::OWN . 'CormorantGaramond.ttf', ['latin'], 'Cormorant+Garamond:wght@400;700'),
            'abril' => $font('Abril Fatface', 'Abril Fatface', self::OWN . 'AbrilFatface-Regular.ttf', self::OWN . 'AbrilFatface-Regular.ttf', ['latin'], 'Abril+Fatface'),
        ];
    }

    /** @return ?array{family: string, bold: string, regular: string} الخط إن كان يدعم كتابة الغلاف */
    public static function for(?string $key, string $script): ?array
    {
        $font = $key ? (self::all()[$key] ?? null) : null;

        return $font && in_array($script, $font['scripts'], true) ? $font : null;
    }

    /** رابط Google Fonts لمعاينة الخطوط في صفحة الأغلفة */
    public static function previewCss(): string
    {
        $families = collect(self::all())->pluck('google')->filter()->map(fn ($g) => 'family=' . $g)->implode('&');

        return 'https://fonts.googleapis.com/css2?' . $families . '&display=swap';
    }
}
