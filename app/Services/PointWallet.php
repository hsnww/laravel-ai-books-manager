<?php

namespace App\Services;

use App\Models\BookChatMessage;
use App\Models\PointTransaction;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * محفظة نقاط المحادثة مع الكتاب.
 *
 * كل 1000 نقطة = دولار واحد (سعر البيع). يُخصم من كل جواب: تكلفته الفعلية × الهامش، مقرّبة للأعلى.
 * العضو الموثَّق البريد يأخذ منحة البداية مرة واحدة عند أول استخدام. المدير العام والأدوار المعفاة لا يُخصم منهم.
 * كل حركة تُسجل في دفتر point_transactions، والرصيد على المستخدم (points_balance) لا ينزل عن الصفر.
 */
class PointWallet
{
    public const POINTS_PER_DOLLAR = 1000;

    public const DEFAULT_SIGNUP = 1000;

    public const DEFAULT_MARKUP = 3.0;

    /**
     * @return array{enabled: bool, signup: int, markup: float, exempt_roles: array<int, string>}
     */
    public static function settings(): array
    {
        $markup = (float) (SiteSetting::value('book_chat_markup') ?? self::DEFAULT_MARKUP);

        return [
            'enabled' => SiteSetting::value('book_chat_wallet') === '1',
            'signup' => max(0, (int) (SiteSetting::value('book_chat_signup_points') ?? self::DEFAULT_SIGNUP)),
            'markup' => $markup > 0 ? $markup : self::DEFAULT_MARKUP,
            'exempt_roles' => array_values(array_filter(array_map('trim', explode(',', (string) SiteSetting::value('book_chat_wallet_exempt_roles'))))),
        ];
    }

    /** هل يُحاسب هذا المستخدم بالنقاط؟ (الزائر له تجربة محدودة لا محفظة) */
    public static function applies(?User $user): bool
    {
        $settings = self::settings();
        if (! $settings['enabled'] || ! $user || $user->hasRole('super_admin')) {
            return false;
        }

        return ! ($settings['exempt_roles'] && $user->hasAnyRole($settings['exempt_roles']));
    }

    public static function pointsFor(float $cost, ?float $markup = null): int
    {
        if ($cost <= 0) {
            return 0;
        }
        // التقريب قبل ceil يمنع أخطاء الفاصلة العائمة (0.01 × 3000 = 30.000000000000004)
        $points = (int) ceil(round($cost * self::POINTS_PER_DOLLAR * ($markup ?? self::settings()['markup']), 6));

        return max(1, $points);
    }

    public static function balance(User $user): int
    {
        return (int) User::whereKey($user->id)->value('points_balance');
    }

    /** منحة البداية: مرة واحدة، وللبريد الموثَّق فقط (فلا تُجمع النقاط بحسابات وهمية) */
    public static function ensureGranted(User $user): void
    {
        $signup = self::settings()['signup'];
        if ($signup <= 0 || ! $user->hasVerifiedEmail() || PointTransaction::where('user_id', $user->id)->where('type', 'signup')->exists()) {
            return;
        }

        DB::transaction(function () use ($user, $signup) {
            User::whereKey($user->id)->lockForUpdate()->first();
            if (! PointTransaction::where('user_id', $user->id)->where('type', 'signup')->exists()) {
                self::record($user, $signup, 'signup');
            }
        });
    }

    /** خصم جواب: يعيد النقاط المخصومة فعلًا (لا ينزل الرصيد عن الصفر) */
    public static function charge(User $user, float $cost, BookChatMessage $message): int
    {
        $points = self::pointsFor($cost);
        if ($points === 0) {
            return 0;
        }

        return DB::transaction(function () use ($user, $cost, $message, $points) {
            $balance = (int) User::whereKey($user->id)->lockForUpdate()->value('points_balance');
            $taken = min($points, max(0, $balance));
            self::record($user, -$taken, 'charge', ['book_chat_message_id' => $message->id, 'cost_usd' => $cost,
                'note' => $taken < $points ? "{$points} − " . ($points - $taken) . ' (balance)' : null]);
            $message->forceFill(['points' => $taken])->save();

            return $taken;
        });
    }

    /** شحن (المبلغ المدفوع للسجل) أو تعديل من المدير بإشارة؛ لا ينزل الرصيد عن الصفر */
    public static function credit(User $user, int $points, string $type, ?float $paid = null, ?string $note = null, ?User $admin = null): PointTransaction
    {
        return DB::transaction(function () use ($user, $points, $type, $paid, $note, $admin) {
            $balance = (int) User::whereKey($user->id)->lockForUpdate()->value('points_balance');
            $points = max($points, -$balance);

            return self::record($user, $points, $type, ['paid_usd' => $paid, 'note' => $note, 'created_by' => $admin?->id]);
        });
    }

    /** داخل معاملة مقفلة على صف المستخدم */
    private static function record(User $user, int $amount, string $type, array $extra = []): PointTransaction
    {
        $after = max(0, (int) User::whereKey($user->id)->value('points_balance') + $amount);
        User::whereKey($user->id)->update(['points_balance' => $after]);
        $user->points_balance = $after;

        return PointTransaction::create(['user_id' => $user->id, 'amount' => $amount, 'balance_after' => $after, 'type' => $type] + $extra);
    }
}
