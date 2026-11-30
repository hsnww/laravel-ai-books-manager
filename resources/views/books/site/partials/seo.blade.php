{{-- وسوم محركات البحث والمشاركة لصفحات موقع الكتاب (تُبنى في SeoService) --}}
<title>{{ $seo->title }}</title>
@if ($seo->description)
    <meta name="description" content="{{ $seo->description }}">
@endif
@if ($seo->keywords)
    <meta name="keywords" content="{{ $seo->keywords }}">
@endif
<meta name="robots" content="{{ $seo->robots }}">
<link rel="canonical" href="{{ $seo->canonical }}">
@foreach ($seo->alternates as $code => $href)
    <link rel="alternate" hreflang="{{ $code }}" href="{{ $href }}">
@endforeach
@if ($seo->alternates && $seo->xDefault)
    <link rel="alternate" hreflang="x-default" href="{{ $seo->xDefault }}">
@endif

{{-- Open Graph / Twitter: عنوان ووصف الرابط عند مشاركته --}}
<meta property="og:site_name" content="{{ \App\Support\Site::name() }}">
<meta property="og:type" content="{{ $seo->type }}">
<meta property="og:title" content="{{ $seo->title }}">
@if ($seo->description)
    <meta property="og:description" content="{{ $seo->description }}">
@endif
<meta property="og:url" content="{{ $seo->canonical }}">
<meta property="og:locale" content="{{ $seo->locale }}">
@if ($seo->published)
    <meta property="article:published_time" content="{{ $seo->published->toIso8601String() }}">
@endif
@if ($seo->modified)
    <meta property="{{ $seo->type === 'article' ? 'article:modified_time' : 'og:updated_time' }}" content="{{ \Illuminate\Support\Carbon::parse($seo->modified)->toIso8601String() }}">
@endif
@if ($seo->image)
    <meta property="og:image" content="{{ $seo->image }}">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:width" content="400">
    <meta property="og:image:height" content="600">
    <meta property="og:image:alt" content="{{ $seo->title }}">
    <meta name="twitter:image" content="{{ $seo->image }}">
@endif
<meta name="twitter:card" content="summary">
<meta name="twitter:title" content="{{ $seo->title }}">
@if ($seo->description)
    <meta name="twitter:description" content="{{ $seo->description }}">
@endif

{{-- بيانات منظمة (schema.org): JSON_HEX_TAG يمنع إغلاق الوسم من داخل النص --}}
@foreach ($seo->schema as $schema)
    <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endforeach
