{{-- تطابق واحد: شارة النوع، وعنوان الصفحة، والمقتطف المظلل (HTML آمن من SearchText::snippet) --}}
@php $inGroup = $inGroup ?? false; @endphp
<article class="{{ $inGroup ? 'border-t border-stone-100 pt-3' : 'bg-white rounded-2xl ring-1 ring-stone-200 p-4' }}">
    <div class="flex flex-wrap items-center gap-2 text-xs">
        <span class="px-2 py-0.5 rounded-full font-medium {{ $kindColors[$match['kind']] ?? 'bg-stone-100 text-stone-700' }}">{{ $kindLabels[$match['kind']] ?? $match['kind'] }}</span>
        <span class="text-gray-400">{{ app(\App\Services\BookSiteService::class)->nativeName($match['language']) }}</span>
    </div>
    <h3 class="mt-1.5 font-semibold text-gray-900 leading-snug" dir="{{ $match['dir'] }}">
        <a href="{{ $match['url'] }}" class="hover:text-blue-700">{{ $match['title'] ?: __('Untitled') }}</a>
    </h3>
    <p class="mt-1 text-sm text-gray-600 leading-relaxed" dir="{{ $match['dir'] }}">{!! $match['snippet'] !!}</p>
</article>
