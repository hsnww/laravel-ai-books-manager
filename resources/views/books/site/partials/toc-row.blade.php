{{-- سطر فصل في فهرس صفحة الكتاب: الرقم والعنوان والمدة (بلا مقتطف، فالفهرس الطويل يبقى قصيرًا) --}}
<li class="flex items-stretch">
    <a href="{{ $site->entryUrl($book, $language, $chapter) }}"
       class="group flex-1 min-w-0 flex items-center gap-3 px-4 py-3 hover:bg-stone-50">
        <span class="shrink-0 w-7 h-7 grid place-items-center rounded-full bg-stone-100 text-xs font-semibold text-stone-600 tabular-nums group-hover:bg-blue-600 group-hover:text-white">
            {{ $n }}
        </span>
        <span class="min-w-0 flex-1 font-medium text-stone-800 group-hover:text-blue-700 leading-snug" dir="{{ $contentDir }}">{{ $chapter->title }}</span>
        <span class="shrink-0 flex items-center gap-3 text-xs text-stone-400">
            @if ($chapter->summary)
                <i class="fas fa-align-left hidden sm:inline" title="{{ __('Has summary') }}"></i>
            @endif
            <span class="tabular-nums">{{ __(':m min', ['m' => max(1, (int) ceil($chapter->words / 200))]) }}</span>
        </span>
    </a>
    @can('manage-books')
        <a href="{{ route('book-outputs.show', ['bookIdentify' => $book->book_identify, 'file' => $chapter->file]) }}"
           class="shrink-0 w-12 grid place-items-center text-stone-300 hover:text-red-600 hover:bg-red-50" title="{{ __('Manage chapter') }}" aria-label="{{ __('Manage chapter') }}">
            <i class="fas fa-tools"></i>
        </a>
    @endcan
</li>
