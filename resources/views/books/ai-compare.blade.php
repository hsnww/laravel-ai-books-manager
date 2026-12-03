{{-- تقرير ai:compare-local: ملف مستقل يُفتح من القرص (بلا Vite) --}}
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>مقارنة {{ $model }} · {{ $book->book_identify }}</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, sans-serif; margin: 0; background: #f5f5f4; color: #1c1917; }
        header { background: #fff; border-bottom: 1px solid #e7e5e4; padding: 16px 24px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        .muted { color: #78716c; font-size: 13px; }
        main { padding: 16px 24px; max-width: 1500px; margin: 0 auto; }
        section { background: #fff; border: 1px solid #e7e5e4; border-radius: 12px; margin-bottom: 16px; overflow: hidden; }
        section > h2 { font-size: 15px; margin: 0; padding: 10px 14px; background: #fafaf9; border-bottom: 1px solid #e7e5e4; display: flex; gap: 12px; flex-wrap: wrap; align-items: baseline; }
        .cols { display: grid; grid-template-columns: 1fr 1fr; }
        .cols > div { padding: 12px 14px; min-width: 0; }
        .cols > div + div { border-inline-start: 1px solid #e7e5e4; }
        .label { font-size: 12px; font-weight: 600; color: #57534e; margin-bottom: 6px; }
        .text { white-space: pre-wrap; line-height: 1.9; font-size: 15px; overflow-wrap: anywhere; }
        .error { color: #b91c1c; }
        .none { color: #a8a29e; font-style: italic; }
        nav a { display: inline-block; margin: 0 6px 6px 0; font-size: 12px; color: #1d4ed8; }
        @media (max-width: 800px) { .cols { grid-template-columns: 1fr; } .cols > div + div { border-inline-start: 0; border-top: 1px solid #e7e5e4; } }
    </style>
</head>
<body>
<header>
    <h1>مقارنة النموذج المحلي ({{ $model }}) بالمخرجات المحفوظة</h1>
    <div class="muted">
        {{ $book->book_identify }} · {{ now()->format('Y-m-d H:i') }} · {{ count($rows) }} مهمة ·
        المحفوظ = آخر مخرج في قاعدة البيانات (غالبًا Gemini). لم يُحفظ شيء من مخرجات النموذج المحلي.
    </div>
</header>
<main>
    <nav>
        @foreach ($rows as $i => $row)
            <a href="#r{{ $i }}">{{ $row['file'] }} · {{ $row['type'] }} · {{ $row['language'] }}{{ $row['local'] === null ? ' ✗' : '' }}</a>
        @endforeach
    </nav>

    @foreach ($rows as $i => $row)
        @php $dir = $rtl($row['language']) ? 'rtl' : 'ltr'; @endphp
        <section id="r{{ $i }}">
            <h2>
                <span>{{ $row['file'] }}</span>
                <span>{{ $row['type'] }}</span>
                <span>{{ $row['language'] }}</span>
                <span class="muted">
                    {{ $row['seconds'] }} ث · {{ $row['input'] }} + {{ $row['output'] }} توكن
                    @if ($row['seconds'] > 0 && $row['output']) · {{ round($row['output'] / $row['seconds'], 1) }} توكن/ث @endif
                    @if ($row['chars']) · الفصل {{ number_format($row['chars']) }} حرف @endif
                </span>
            </h2>
            <div class="cols">
                <div>
                    <div class="label">المحلي ({{ $model }})</div>
                    @if ($row['local'] !== null)
                        <div class="text" dir="{{ $dir }}">{{ $row['local'] }}</div>
                    @else
                        <div class="error">فشل: {{ $row['error'] }}</div>
                    @endif
                </div>
                <div>
                    <div class="label">المحفوظ</div>
                    @if ($row['saved'] !== null)
                        <div class="text" dir="{{ $dir }}">{{ $row['saved'] }}</div>
                    @else
                        <div class="none">لا مخرج محفوظ بهذه اللغة</div>
                    @endif
                </div>
            </div>
        </section>
    @endforeach
</main>
</body>
</html>
