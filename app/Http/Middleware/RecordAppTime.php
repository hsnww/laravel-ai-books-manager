<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * يضع زمن تنفيذ الطلب داخل PHP (بالثواني) في ترويسة يسجلها Nginx الحاوية ثم يخفيها عن الزائر
 * (docker/nginx). يبدأ العد حين يستلم عامل PHP الطلب، فالفرق بينه وبين urt هو انتظار عامل متاح.
 */
class RecordAppTime
{
    public const HEADER = 'X-App-Time';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $start = (float) $request->server('REQUEST_TIME_FLOAT', microtime(true));
        $response->headers->set(self::HEADER, number_format(max(0, microtime(true) - $start), 3, '.', ''));

        return $response;
    }
}
