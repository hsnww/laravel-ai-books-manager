{{--
    خطوط Google لكل صفحات الموقع (يُضمَّن في <head>):
      - IBM Plex Sans Arabic: الواجهة بالعربية، وInter: الواجهة باللاتينية والسيريلية.
      - Noto Naskh Arabic: نص القراءة بالعربية، وLiterata: نص القراءة باللغات الأخرى.
    ومعه حجم نص القراءة الذي اختاره القارئ (x-text-size) قبل رسم الصفحة، حتى لا يقفز النص.
--}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Inter:wght@400;500;600;700&family=Literata:opsz,wght@7..72,400;7..72,600;7..72,700&family=Noto+Naskh+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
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
