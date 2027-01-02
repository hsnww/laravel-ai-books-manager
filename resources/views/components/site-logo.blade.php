{{--
    شعار الموقع: علامة (شعلة نبراس فوق كتاب مفتوح) + الاسم + الشعار النصي تحته (اختياري).
    الأنماط مضمّنة حتى يظهر بالشكل نفسه في صفحات الموقع ولوحة التحكم (Filament) دون اعتماد على Tailwind.
    <x-site-logo />                       الاسم فقط
    <x-site-logo :tagline="true" />       الاسم والشعار النصي
    <x-site-logo size="sm" :dark="true" /> صغير على خلفية داكنة
    <x-site-logo :mark-only="true" />     العلامة وحدها
--}}
@props(['tagline' => false, 'size' => 'md', 'dark' => false, 'markOnly' => false])
@php
    $px = ['sm' => 26, 'md' => 38, 'lg' => 52][$size] ?? 38;
    $nameSize = ['sm' => '0.95rem', 'md' => '1.2rem', 'lg' => '1.6rem'][$size] ?? '1.2rem';
    $id = 'nibras' . substr(md5(uniqid('', true)), 0, 6);
    $name = \App\Support\Site::name();
    // "نبراس | Nibras": ما بعد الاسم القصير يُخفى في رأس الموقع على الجوال (app.css)
    $short = \App\Support\Site::shortName();
    $rest = str_starts_with($name, $short) ? substr($name, strlen($short)) : '';
    $line = $tagline ? \App\Support\Site::tagline() : '';
@endphp
<span {{ $attributes->merge(['style' => 'display:inline-flex;align-items:center;max-width:100%;min-width:0;gap:' . ($size === 'sm' ? '0.45rem' : '0.65rem') . ';line-height:1.15']) }}>
    <svg width="{{ $px }}" height="{{ $px }}" viewBox="0 0 48 48" aria-hidden="true" style="flex-shrink:0;display:block">
        <defs>
            <linearGradient id="{{ $id }}" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#f59e0b"/>
                <stop offset="1" stop-color="#b45309"/>
            </linearGradient>
        </defs>
        <rect width="48" height="48" rx="12" fill="url(#{{ $id }})"/>
        {{-- الشعلة --}}
        <path d="M25.2 5.5c.9 4 4.1 6.6 5.6 10.2 1.9 4.6-.7 10.1-6.8 10.1-5.2 0-8.1-4.2-6.9-8.9.6-2.4 2.1-4.1 3.7-5.6-.1 2.3.8 4.1 2.4 4.9-.4-3.9.6-7.4 2-10.7z" fill="#fff"/>
        <path d="M24.4 15.2c1.6 2.1 3.2 3.6 3.2 5.9 0 2-1.5 3.3-3.4 3.3-2.1 0-3.5-1.6-3.2-3.6.2-1.6 1.6-2.9 3.4-5.6z" fill="#f59e0b"/>
        {{-- الكتاب المفتوح --}}
        <path d="M8.5 30.5c4.6-2.2 9.6-2.2 14.3.4v9.6c-4.7-2.6-9.7-2.6-14.3-.4z" fill="#fff"/>
        <path d="M39.5 30.5c-4.6-2.2-9.6-2.2-14.3.4v9.6c4.7-2.6 9.7-2.6 14.3-.4z" fill="#fff" fill-opacity=".85"/>
    </svg>
    @unless ($markOnly)
        <span style="display:flex;flex-direction:column;min-width:0">
            <span class="site-logo-name" style="font-weight:700;font-size:{{ $nameSize }};letter-spacing:-0.01em;color:{{ $dark ? '#fff' : '#1c1917' }};white-space:nowrap">@if ($rest !== ''){{ $short }}<span class="site-logo-rest">{{ $rest }}</span>@else{{ $name }}@endif</span>
            @if ($line !== '')
                <span class="site-logo-tagline" style="font-weight:400;font-size:{{ $size === 'lg' ? '0.9rem' : '0.72rem' }};margin-top:0.15rem;color:{{ $dark ? '#a8a29e' : '#78716c' }};white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{{ $line }}</span>
            @endif
        </span>
    @endunless
</span>
