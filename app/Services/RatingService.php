<?php

namespace App\Services;

use App\Models\Rating;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * التقييم للجميع بحد الجهاز:
 *  - معرّف دائم للجهاز في ملف تعريف (nb_device، سنتان)، ويُخزَّن مُجزَّأً (sha256) لا كما هو.
 *  - تقييم واحد لكل جهاز لكل عنصر: إعادة التقييم تعدّل النجوم.
 *  - حد إضافي لكل عنوان IP لكل عنصر في اليوم، لمن يمسح ملفات التعريف ويعيد التقييم.
 */
class RatingService
{
    public const COOKIE = 'nb_device';

    private const MAX_PER_IP_PER_DAY = 5;

    /**
     * نص الفصل وملخصه ونقاطه تُقيَّم بإعجاب أو عدم إعجاب فقط (الكتاب وحده بالنجوم).
     * يُحفظان في عمود النجوم نفسه: 5 إعجاب و1 عدم إعجاب، فالمتوسط يبقى ذا معنى.
     */
    public const THUMB_UP = 5;

    public const THUMB_DOWN = 1;

    /** معرّف الجهاز المجزَّأ (ويُنشئ ملف التعريف إن لم يوجد) */
    public function device(Request $request): string
    {
        $raw = (string) $request->cookie(self::COOKIE);
        if (! preg_match('/^[A-Za-z0-9]{32,64}$/', $raw)) {
            $raw = Str::random(40);
            Cookie::queue(Cookie::make(self::COOKIE, $raw, 60 * 24 * 730, null, null, null, true, false, 'lax'));
        }

        return hash('sha256', $raw);
    }

    /** معرّف الجهاز إن وُجد ملف التعريف (للعرض: لا يُنشئ شيئًا) */
    public function existingDevice(Request $request): ?string
    {
        $raw = (string) $request->cookie(self::COOKIE);

        return preg_match('/^[A-Za-z0-9]{32,64}$/', $raw) ? hash('sha256', $raw) : null;
    }

    /** @return array{0: int, 1: string, 2: int} مفتاح العنصر: [book_id, language, chapter] بحسب النوع */
    public static function target(int $bookId, string $kind, ?string $language, ?int $chapter): array
    {
        return $kind === 'book' ? [$bookId, '', 0] : [$bookId, (string) $language, (int) $chapter];
    }

    /**
     * يسجل التقييم أو يعدّله. يعيد null عند تجاوز حد العنوان.
     */
    public function rate(Request $request, int $bookId, string $kind, ?string $language, ?int $chapter, int $stars): ?Rating
    {
        [$bookId, $language, $chapter] = self::target($bookId, $kind, $language, $chapter);
        $device = $this->device($request);
        $ipHash = hash('sha256', (string) $request->ip() . '|' . config('app.key'));
        $where = ['book_id' => $bookId, 'kind' => $kind, 'language' => $language, 'chapter' => $chapter];

        $existing = Rating::where($where)->where('device', $device)->first();
        if (! $existing) {
            $fromIp = Rating::where($where)->where('ip_hash', $ipHash)->where('created_at', '>=', now()->subDay())->count();
            if ($fromIp >= self::MAX_PER_IP_PER_DAY) {
                return null;
            }
        }

        return Rating::updateOrCreate($where + ['device' => $device], [
            'stars' => $stars,
            'user_id' => $request->user()?->id,
            'ip_hash' => $ipHash,
        ]);
    }

    /** @return array{average: float, count: int, mine: ?int, up: int, down: int} */
    public function summary(int $bookId, string $kind, ?string $language, ?int $chapter, ?string $device = null): array
    {
        [$bookId, $language, $chapter] = self::target($bookId, $kind, $language, $chapter);
        $where = ['book_id' => $bookId, 'kind' => $kind, 'language' => $language, 'chapter' => $chapter];

        $row = Rating::where($where)->selectRaw('AVG(stars) AS average, COUNT(*) AS total, SUM(stars >= 4) AS up, SUM(stars <= 2) AS down')->first();

        return [
            'average' => round((float) $row?->average, 1),
            'count' => (int) $row?->total,
            'up' => (int) $row?->up,
            'down' => (int) $row?->down,
            'mine' => $device ? Rating::where($where)->where('device', $device)->value('stars') : null,
        ];
    }
}
