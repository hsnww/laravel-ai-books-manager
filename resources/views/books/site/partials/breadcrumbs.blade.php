{{-- مسار التنقل المرئي (نسخته المنظمة في JSON-LD من SeoService). $trail: [[الاسم، الرابط أو null]] بعد الكتاب --}}
<nav aria-label="{{ __('Breadcrumb') }}" class="text-sm text-stone-500">
    <ol class="flex flex-wrap items-center gap-1.5">
        <li><a href="{{ route('books.index') }}" class="hover:text-stone-800">{{ __('Library') }}</a></li>
        <li aria-hidden="true" class="text-stone-300">/</li>
        <li><a href="{{ $site->url($book, $language, 'book') }}" class="hover:text-stone-800" dir="{{ $contentDir }}">{{ $bookTitle }}</a></li>
        @foreach ($trail as [$name, $href])
            <li aria-hidden="true" class="text-stone-300">/</li>
            <li class="min-w-0" dir="{{ $contentDir }}">
                @if ($href)
                    <a href="{{ $href }}" class="hover:text-stone-800">{{ $name }}</a>
                @else
                    <span aria-current="page" class="text-stone-700 line-clamp-1">{{ $name }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
