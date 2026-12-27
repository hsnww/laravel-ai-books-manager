<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // الإنتاج: Nginx على الخادم (Forge) يستقبل HTTPS ويمرر إلى الحاوية؛ نثق بترويساته
        // (X-Forwarded-Proto/For) فتُولَّد الروابط https ويُعرف عنوان الزائر الحقيقي.
        // آمن هنا لأن منفذ الحاوية مربوط بـ 127.0.0.1 فلا يصلها أحد إلا عبر Nginx نفسه.
        $middleware->trustProxies(at: '*');

        // أول الجميع: زمن التنفيذ في سجل الوصول يشمل كل ما بعده
        $middleware->prepend(\App\Http\Middleware\RecordAppTime::class);

        // زواحف مسيئة تُرفض بـ 403 قبل الجلسة والمسارات. append لا prepend: يجب أن يعمل بعد
        // TrustProxies وإلا كان العنوان عنوان بوابة Docker لا الزائر
        $middleware->append(\App\Http\Middleware\BlockAbusiveClients::class);

        $middleware->web(append: [
            \App\Http\Middleware\SetLocale::class,
            // بعد اللغة والجلسة: يقدّم الصفحات العامة المخزنة للزوار والزواحف
            \App\Http\Middleware\CachePublicPage::class,
        ]);
        
        $middleware->alias([
            'auth.required' => \App\Http\Middleware\RedirectIfNotAuthenticated::class,
            'auth' => \Illuminate\Auth\Middleware\Authenticate::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
