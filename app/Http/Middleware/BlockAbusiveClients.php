<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * يحظر عناوين زواحف تتنكر في هيئة متصفحات وتتجاهل robots.txt.
 * يعمل قبل الجلسة وكل شيء آخر فلا تكلّف طلباتها شيئًا تقريبًا.
 * القائمة في config/services.php (blocked_clients)، ويضاف إليها من BLOCKED_IPS في .env.
 */
class BlockAbusiveClients
{
    public function handle(Request $request, Closure $next): Response
    {
        $ranges = config('services.blocked_clients', []);

        if ($ranges && IpUtils::checkIp((string) $request->ip(), $ranges)) {
            return response('Forbidden', 403, ['Content-Type' => 'text/plain']);
        }

        return $next($request);
    }
}
