<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * حماية النماذج العامة من البرامج الآلية دون أي إزعاج للقارئ:
 *  - حقل خفي يملؤه البرنامج الآلي ولا يراه الإنسان. اسمه لا يشبه أي حقل يعرفه الملء التلقائي في
 *    المتصفحات (كان "website" فملأه Edge من بيانات القارئ المحفوظة فرُفضت رسالة حقيقية).
 *  - وقت فتح النموذج مشفّرًا: الإرسال قبل 3 ثوانٍ (أو بعد يوم) لا يكون من إنسان.
 * كل رفض يُسجَّل بسببه (storage/logs أو docker logs)، فلا رفض صامت مجهول السبب.
 *
 * في القالب: {!! \App\Support\SpamGuard::fields() !!}، وفي المتحكم: SpamGuard::isBot($request, 'contact')
 */
class SpamGuard
{
    private const MIN_SECONDS = 3;

    /** اسم الحقل الخفي: بلا معنى للمتصفح (لا url/website/name/email/phone/address) */
    private const TRAP = 'nb_extra_note';

    public static function fields(): HtmlString
    {
        $token = encrypt(time());

        return new HtmlString(
            // إخفاء بلا إزاحة خارج الشاشة: left:-10000px يوسّع الصفحات العربية (RTL) أفقيًا فتظهر فارغة
            '<div aria-hidden="true" style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);clip-path:inset(50%);white-space:nowrap;border:0">'
            . '<label>Leave this empty <input type="text" name="' . self::TRAP . '" value="" tabindex="-1" autocomplete="off" data-lpignore="true" data-1p-ignore data-form-type="other"></label></div>'
            . '<input type="hidden" name="_started" value="' . e($token) . '">'
        );
    }

    public static function isBot(Request $request, string $form = 'form'): bool
    {
        $reason = self::reason($request);
        if ($reason !== null) {
            Log::info("SpamGuard rejected {$form}: {$reason}", ['ip' => $request->ip(), 'ua' => mb_substr((string) $request->userAgent(), 0, 120)]);
        }

        return $reason !== null;
    }

    private static function reason(Request $request): ?string
    {
        if (filled($request->input(self::TRAP))) {
            return 'hidden field filled';
        }

        try {
            $elapsed = time() - (int) decrypt((string) $request->input('_started'));
        } catch (Throwable) {
            return 'missing or invalid start token';
        }

        if ($elapsed < self::MIN_SECONDS) {
            return "submitted after {$elapsed}s";
        }

        return $elapsed > 86400 ? 'form older than a day' : null;
    }
}
