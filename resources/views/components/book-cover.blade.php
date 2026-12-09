{{--
    غلاف كتاب: WebP للمتصفحات (أخف بكثير)، و PNG احتياطي، ونص بديل وصفي لمحركات البحث.
    الاستخدام: <x-book-cover :cover="$cover" class="w-52 rounded-xl" loading="lazy" />
--}}
@props(['cover', 'loading' => 'lazy', 'decorative' => false])

@php $webp = $cover->webpUrl(); @endphp

<picture>
    @if ($webp)
        <source srcset="{{ $webp }}" type="image/webp">
    @endif
    <img src="{{ $cover->url() }}" alt="{{ $decorative ? '' : $cover->alt() }}" width="400" height="600" loading="{{ $loading }}" decoding="async"
         {{ $attributes->class('aspect-[2/3] object-cover bg-stone-100') }}>
</picture>
