{!! '<' . '?xml version="1.0" encoding="UTF-8"?>' !!}
{{-- فهرس الخرائط: الرابط الوحيد المسجّل في Google؛ خريطة للصفحات العامة وخريطة لكل لغة فيها محتوى --}}
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach ($files as $name => $lastmod)
    <sitemap>
        <loc>{{ route('sitemap.part', $name) }}</loc>
@if ($lastmod)
        <lastmod>{{ $lastmod }}</lastmod>
@endif
    </sitemap>
@endforeach
</sitemapindex>
