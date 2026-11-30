<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * حماية النماذج العامة من البرامج الآلية دون أي إزعاج للقارئ:
 *  - حقل خفي (website) يملؤه البرنامج الآلي ولا يراه الإنسان.
 *  - وقت فتح النموذج مشفّرًا: الإرسال قبل 3 ثوانٍ (أو بعد يوم) لا يكون من إنسان.
 * في القالب: {!! \App\Support\SpamGuard::fields() !!}، وفي المتحكم: SpamGuard::isBot($request)
 */
class SpamGuard
{
    private const MIN_SECONDS = 3;

    public static function fields(): HtmlString
    {
        $token = encrypt(time());

        return new HtmlString(
            // إخفاء بلا إزاحة خارج الشاشة: left:-10000px يوسّع الصفحات العربية (RTL) أفقيًا فتظهر فارغة
            '<div aria-hidden="true" style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);clip-path:inset(50%);white-space:nowrap;border:0">'
            . '<label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>'
            . '<input type="hidden" name="_started" value="' . e($token) . '">'
        );
    }

    public static function isBot(Request $request): bool
    {
        if (filled($request->input('website'))) {
            return true;
        }

        try {
            $elapsed = time() - (int) decrypt((string) $request->input('_started'));
        } catch (Throwable) {
            return true;
        }

        return $elapsed < self::MIN_SECONDS || $elapsed > 86400;
    }
}
