<?php

namespace App\Services\Covers;

/** لوحات ألوان جاهزة للتصميم المجاني: [الخلفية، الخلفية 2، اللون المميز، اللوحة، النص] */
class CoverPalettes
{
    /** @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: string}> */
    public static function all(): array
    {
        return [
            ['#1e3a5f', '#10243f', '#d4a24c', '#f5efe0', '#f8f4ea'], // كحلي وذهبي
            ['#6b1d2a', '#4a1019', '#e0b469', '#f6ecdc', '#fbf3e6'], // عنابي
            ['#1f4d3a', '#12342a', '#c9a85c', '#eef2e6', '#f3f6ee'], // أخضر غامق
            ['#0f5c63', '#083c41', '#f0c38e', '#e8f3f1', '#f2fbfa'], // فيروزي
            ['#1c1c1e', '#2c2c2e', '#c8a96a', '#f2ede3', '#f6f1e7'], // أسود حبري
            ['#e8dcc4', '#d8c6a3', '#8b4a2b', '#fffaf0', '#3b2a1a'], // رملي
            ['#4b5320', '#343a16', '#e2c275', '#f4f1e1', '#f7f4e6'], // زيتوني
            ['#4a2545', '#2f1530', '#e6b17e', '#f6ebf2', '#fbf2f7'], // بنفسجي داكن
            ['#34495e', '#22313f', '#e67e22', '#ecf0f1', '#f4f7f8'], // أزرق رمادي
            ['#a0482e', '#7a3421', '#f3d9a4', '#fbefe4', '#fff6ee'], // طيني
            ['#f4efe1', '#e6dcc3', '#2f5d50', '#ffffff', '#1f2d27'], // عاجي وأخضر
            ['#2b2d5c', '#1a1b3d', '#9ad1d4', '#eef0fb', '#f3f4fd'], // ليلي
        ];
    }

    /** تصميم ثابت لكل كتاب (نفس الكتاب = نفس الألوان)، مختلف بين الكتب */
    public static function forKey(string $key): array
    {
        $hash = crc32($key);
        $palettes = self::all();
        [$bg, $bg2, $accent, $panel, $text] = $palettes[$hash % count($palettes)];

        return [
            'palette' => ['background' => $bg, 'background2' => $bg2, 'accent' => $accent, 'panel' => $panel, 'text' => $text],
            'pattern' => CoverRenderer::PATTERNS[intdiv($hash, 16) % (count(CoverRenderer::PATTERNS) - 1)], // بلا "none"
            'layout' => CoverRenderer::LAYOUTS[intdiv($hash, 256) % count(CoverRenderer::LAYOUTS)],
        ];
    }
}
