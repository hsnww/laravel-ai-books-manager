{!! '<' . '?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
@foreach ($entries as $entry)
    <url>
        <loc>{{ $entry['page']['loc'] }}</loc>
@if ($entry['page']['lastmod'])
        <lastmod>{{ $entry['page']['lastmod'] }}</lastmod>
@endif
@foreach ($entry['alternates'] as $altCode => $alt)
        <xhtml:link rel="alternate" hreflang="{{ $altCode }}" href="{{ $alt['loc'] }}"/>
@endforeach
@if ($entry['default'])
        <xhtml:link rel="alternate" hreflang="x-default" href="{{ $entry['default'] }}"/>
@endif
@foreach ($entry['page']['images'] ?? [] as $image)
        <image:image><image:loc>{{ $image }}</image:loc></image:image>
@endforeach
    </url>
@endforeach
</urlset>
