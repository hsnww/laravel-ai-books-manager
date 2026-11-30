{{--
    أزرار المشاركة: <x-share-buttons :title="$seo->title" :url="$seo->canonical" :book="$book->slug" />
    - روابط مشاركة عادية (لا أكواد خارجية من المنصات: لا تتبع ولا إبطاء).
    - على الجوال: زر "مشاركة" يفتح قائمة المشاركة في الجهاز (واتساب وغيره)، وعلى الحاسوب أزرار مباشرة.
    - كل مشاركة حدث share في Google Analytics (المنصة ونوع الصفحة والكتاب) لقياس الطلب.
--}}
@props(['title', 'url' => null, 'book' => null, 'type' => null])
@php
    $url = $url ?: url()->current();
    $text = trim($title) . ' — ' . \App\Support\Site::name();
    $handle = ltrim((string) config('services.x.handle'), '@');
    $e = 'rawurlencode';
    $links = [
        'whatsapp' => ['WhatsApp', 'fab fa-whatsapp', 'https://wa.me/?text=' . $e($text . "\n" . $url), 'hover:bg-[#25D366]'],
        'x' => ['X', null, 'https://x.com/intent/post?text=' . $e($text) . '&url=' . $e($url) . ($handle ? '&via=' . $e($handle) : ''), 'hover:bg-black'],
        'facebook' => ['Facebook', 'fab fa-facebook-f', 'https://www.facebook.com/sharer/sharer.php?u=' . $e($url), 'hover:bg-[#1877F2]'],
        'telegram' => ['Telegram', 'fab fa-telegram-plane', 'https://t.me/share/url?url=' . $e($url) . '&text=' . $e($text), 'hover:bg-[#229ED9]'],
        'linkedin' => ['LinkedIn', 'fab fa-linkedin-in', 'https://www.linkedin.com/sharing/share-offsite/?url=' . $e($url), 'hover:bg-[#0A66C2]'],
    ];
    $button = 'w-9 h-9 grid place-items-center rounded-full bg-stone-100 text-stone-600 hover:text-white transition';
@endphp
<div {{ $attributes->class('flex flex-wrap items-center gap-2') }}
     x-data="{
        url: @js($url), text: @js($text), book: @js($book), type: @js($type),
        native: typeof navigator !== 'undefined' && !!navigator.share && matchMedia('(pointer: coarse)').matches,
        copied: false,
        track(method) {
            if (typeof gtag === 'function') gtag('event', 'share', { method: method, content_type: this.type || 'page', item_id: this.url, book: this.book || undefined });
        },
        async shareNative() {
            try { await navigator.share({ title: this.text, text: this.text, url: this.url }); this.track('native'); } catch (e) {}
        },
        async copy() {
            try { await navigator.clipboard.writeText(this.url); } catch (e) {
                const t = document.createElement('textarea'); t.value = this.url; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove();
            }
            this.copied = true; this.track('copy'); setTimeout(() => this.copied = false, 2000);
        },
     }">
    <span class="text-sm font-medium text-stone-700 me-1">{{ __('Share') }}</span>

    {{-- الجوال: قائمة المشاركة في الجهاز --}}
    <button type="button" x-show="native" x-cloak @click="shareNative()"
            class="inline-flex items-center gap-2 rounded-full bg-amber-600 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-700">
        <i class="fas fa-share-alt"></i>{{ __('Share') }}
    </button>

    {{-- الحاسوب: أزرار المنصات --}}
    @foreach ($links as $method => [$name, $icon, $href, $hover])
        <a href="{{ $href }}" target="_blank" rel="noopener nofollow" x-show="!native" @click="track('{{ $method }}')"
           class="{{ $button }} {{ $hover }}" title="{{ __('Share on :network', ['network' => $name]) }}" aria-label="{{ __('Share on :network', ['network' => $name]) }}">
            @if ($icon)
                <i class="{{ $icon }}"></i>
            @else
                {{-- شعار X (غير موجود في Font Awesome 6.0) --}}
                <svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M18.9 2H22l-6.8 7.8L23.2 22h-6.3l-4.9-6.4L6.3 22H3.2l7.3-8.3L2.8 2h6.4l4.4 5.9L18.9 2zm-1.1 18.1h1.7L8.3 3.8H6.5l11.3 16.3z"/></svg>
            @endif
        </a>
    @endforeach

    {{-- نسخ الرابط (للجميع) --}}
    <button type="button" @click="copy()" class="{{ $button }} hover:bg-stone-700"
            title="{{ __('Copy link') }}" aria-label="{{ __('Copy link') }}">
        <i class="fas" :class="copied ? 'fa-check' : 'fa-link'"></i>
    </button>
    <span x-show="copied" x-cloak class="text-xs text-green-700" role="status">{{ __('Link copied') }}</span>
</div>
