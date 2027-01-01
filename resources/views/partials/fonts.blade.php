{{--
    خطوط الموقع (يُضمَّن في <head>، وملفاتها في app.css من resources/css/fonts.css على نطاق الموقع نفسه):
      - IBM Plex Sans Arabic: الواجهة بالعربية، وInter: الواجهة باللاتينية والسيريلية.
      - Noto Naskh Arabic: نص القراءة بالعربية، وLiterata: نص القراءة باللغات الأخرى.
    خطوط الواجهة (العادي والعريض) وأيقونات solid تُطلب مع الصفحة (preload) بدل انتظار app.css، فتصل قبل
    الرسم الأول ولا يقفز النص عند وصولها. القائمة في resources/fonts/web/preload.json (يولّدها tools/build-web-fonts.py).
    ومعه حجم نص القراءة الذي اختاره القارئ (x-text-size) قبل رسم الصفحة، حتى لا يقفز النص.
--}}
@include('partials.icons')
@php
    $fontList = json_decode((string) @file_get_contents(resource_path('fonts/web/preload.json')), true) ?: [];
    $fontPreload = (array) ($fontList[in_array(app()->getLocale(), ['ar', 'ur', 'fa'], true) ? 'rtl' : 'ltr'] ?? []);
    // صفحات الكتب تمرر اتجاه لغة المحتوى (readingDir): خط القراءة يُطلب مبكرًا أيضًا
    if (($readingDir ?? null) && ($fontList['read'][$readingDir] ?? null)) {
        $fontPreload[] = $fontList['read'][$readingDir];
    }
@endphp
@foreach ($fontPreload as $fontFile)
    @php try { $fontPreloadUrl = \Illuminate\Support\Facades\Vite::asset($fontFile); } catch (\Throwable $e) { $fontPreloadUrl = null; } @endphp
    @if ($fontPreloadUrl)
        <link rel="preload" href="{{ $fontPreloadUrl }}" as="font" type="font/woff2" crossorigin>
    @endif
@endforeach
<style>
    :root {
        --font-ui: 'Inter', 'IBM Plex Sans Arabic', ui-sans-serif, system-ui, sans-serif;
        --font-ui-ar: 'IBM Plex Sans Arabic', 'Inter', ui-sans-serif, system-ui, sans-serif;
        --font-read: 'Literata', Georgia, 'Noto Naskh Arabic', serif;
        --font-read-ar: 'Noto Naskh Arabic', 'IBM Plex Sans Arabic', serif;
    }
    body { font-family: var(--font-ui); }
    html[dir="rtl"] body, body[dir="rtl"] { font-family: var(--font-ui-ar); }
</style>
<script>
    try {
        var s = parseFloat(localStorage.getItem('reader-scale'));
        if (s >= 0.8 && s <= 1.8) document.documentElement.style.setProperty('--reader-scale', s);
    } catch (e) {}
</script>
