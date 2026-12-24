{{--
    Google Analytics 4 للصفحات العامة (يُضمَّن في <head>). لا يعمل إلا في الإنتاج وبمعرّف مضبوط
    (Site::gaId)، ولا يُحمَّل لمديري الكتب حتى لا تُحسب زياراتهم.

    الموافقة (Consent Mode v2): لا إعلانات أبدًا. التحليلات موقوفة افتراضيًا في أوروبا وبريطانيا وسويسرا
    حتى يوافق الزائر، ومسموحة في غيرها ما لم يرفض. اختياره يُحفظ في متصفحه (nibras-consent).

    مع كل زيارة: نوع الصفحة (content_group)، وفي صفحات الكتب: الكتاب ولغة المحتوى.
    القالب يمرر ذلك اختياريًا في $gaPage = ['book' => ..., 'book_language' => ..., 'page_type' => ...].
--}}
@php
    $gaId = \App\Support\Site::gaId();
    $gaSkip = ! $gaId || (bool) auth()->user()?->canManageBooks();
    $gaRoute = (string) request()->route()?->getName();
    $gaParams = array_filter(($gaPage ?? []) + [
        'page_type' => $gaRoute === 'books.index' ? 'library' : (str_replace(['books.site.', 'books.', '.'], ['', '', '_'], $gaRoute) ?: 'other'),
    ], fn ($v) => $v !== null && $v !== '');
    $gaParams['content_group'] = $gaParams['page_type'];
    $gaParams['ui_language'] = app()->getLocale();
    $gaText = [
        'message' => __('We use Google Analytics to learn which books and languages readers want most. No ads, and no personal data is sold.'),
        'accept' => __('Accept'),
        'decline' => __('Decline'),
        'more' => __('Privacy policy'),
        'url' => route('privacy'),
    ];
@endphp
@unless ($gaSkip)
<script>
    window.dataLayer = window.dataLayer || [];
    function gtag() { dataLayer.push(arguments); }

    // مكتبة gtag (~180KB) تُحمَّل بعد اكتمال الصفحة حتى لا تؤخر عرضها؛ الأوامر أدناه تنتظرها في dataLayer
    // فلا تضيع زيارة. وإن غادر الزائر قبل اكتمال الصفحة تُحمَّل عند إخفائها، فتُرسل الزيارة.
    (function () {
        var loaded = false;
        function load() {
            if (loaded) return;
            loaded = true;
            var s = document.createElement('script');
            s.async = true;
            s.src = 'https://www.googletagmanager.com/gtag/js?id=' + @json($gaId);
            document.head.appendChild(s);
        }
        if (document.readyState === 'complete') setTimeout(load, 0);
        else window.addEventListener('load', function () { setTimeout(load, 0); });
        document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') load(); });
    })();

    // الإعلانات ممنوعة دائمًا؛ التحليلات موقوفة افتراضيًا في المنطقة الأوروبية حتى الموافقة
    gtag('consent', 'default', {
        ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'denied',
        region: ['AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IE','IT','LV','LT','LU','MT','NL','PL','PT','RO','SK','SI','ES','SE','IS','LI','NO','GB','CH'],
        wait_for_update: 500
    });
    gtag('consent', 'default', {
        ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'granted'
    });

    var nibrasConsent = null;
    try { nibrasConsent = localStorage.getItem('nibras-consent'); } catch (e) {}
    if (nibrasConsent) {
        gtag('consent', 'update', { analytics_storage: nibrasConsent === 'yes' ? 'granted' : 'denied' });
    }

    gtag('js', new Date());
    gtag('config', @json($gaId), @json($gaParams));

    // شريط الموافقة: مرة واحدة حتى يختار الزائر
    if (!nibrasConsent) {
        document.addEventListener('DOMContentLoaded', function () {
            var t = @json($gaText);
            var rtl = document.documentElement.dir === 'rtl';
            var bar = document.createElement('div');
            bar.setAttribute('role', 'dialog');
            bar.setAttribute('aria-live', 'polite');
            bar.setAttribute('aria-labelledby', 'nibras-consent-text');
            bar.style.cssText = 'position:fixed;z-index:60;inset-inline:12px;bottom:12px;max-width:640px;margin-inline:auto;'
                + 'background:#1c1917;color:#e7e5e4;border-radius:14px;padding:14px 16px;box-shadow:0 10px 30px rgba(0,0,0,.25);'
                + 'display:flex;flex-wrap:wrap;align-items:center;gap:10px 14px;font-size:14px;line-height:1.6;direction:' + (rtl ? 'rtl' : 'ltr');
            var p = document.createElement('p');
            p.id = 'nibras-consent-text';
            p.style.cssText = 'margin:0;flex:1 1 280px';
            p.textContent = t.message + ' ';
            var a = document.createElement('a');
            a.href = t.url; a.textContent = t.more;
            a.style.cssText = 'color:#fbbf24;text-decoration:underline';
            p.appendChild(a);
            function button(label, primary, choice) {
                var b = document.createElement('button');
                b.type = 'button'; b.textContent = label;
                b.style.cssText = 'border:0;border-radius:9px;padding:7px 16px;font:inherit;font-weight:600;cursor:pointer;'
                    + (primary ? 'background:#f59e0b;color:#1c1917' : 'background:transparent;color:#e7e5e4;box-shadow:inset 0 0 0 1px #57534e');
                b.addEventListener('click', function () {
                    try { localStorage.setItem('nibras-consent', choice); } catch (e) {}
                    gtag('consent', 'update', { analytics_storage: choice === 'yes' ? 'granted' : 'denied' });
                    bar.remove();
                });
                return b;
            }
            var actions = document.createElement('div');
            actions.style.cssText = 'display:flex;gap:8px';
            actions.appendChild(button(t.decline, false, 'no'));
            actions.appendChild(button(t.accept, true, 'yes'));
            bar.appendChild(p);
            bar.appendChild(actions);
            document.body.appendChild(bar);
        });
    }
</script>
@endunless
