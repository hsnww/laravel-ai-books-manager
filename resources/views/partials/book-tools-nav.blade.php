{{--
    شريط تنقّل لصفحات أدوات الكتاب (الملفات، التقسيم، المعالجة).
    الاستخدام: @include('partials.book-tools-nav', ['bookId' => $bookId, 'active' => 'files'])
--}}
@php
    $public = [
        ['route' => route('home'), 'icon' => 'fa-home', 'label' => __('Home')],
        ['route' => route('books.index'), 'icon' => 'fa-book-open', 'label' => __('Library')],
        ['route' => route('books.show', $bookId), 'icon' => 'fa-book-reader', 'label' => __('Book page')],
    ];
    $tools = array_filter([
        'files' => ['route' => route('file-manager.show', $bookId), 'icon' => 'fa-folder-open', 'label' => __('Files')],
        // يظهر فقط إن كان للكتاب ملف PDF أصلي
        'split' => \App\Models\Book::hasSourcePdf($bookId)
            ? ['route' => route('book-split.show', $bookId), 'icon' => 'fa-file-pdf', 'label' => __('Process PDF')]
            : null,
        'process' => ['route' => route('ai-processor.show', $bookId), 'icon' => 'fa-cogs', 'label' => __('Process')],
    ]);
@endphp

<nav class="mb-6 flex flex-wrap items-center gap-2 text-sm" aria-label="{{ __('Book navigation') }}">
    {{-- الواجهة العامة --}}
    @foreach ($public as $link)
        <a href="{{ $link['route'] }}"
           class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-white border border-gray-200 text-gray-700 hover:bg-gray-100">
            <i class="fas {{ $link['icon'] }} text-gray-500"></i>{{ $link['label'] }}
        </a>
    @endforeach

    <span class="mx-1 h-6 w-px bg-gray-300 hidden sm:block"></span>

    {{-- أدوات الكتاب --}}
    @foreach ($tools as $key => $link)
        <a href="{{ $link['route'] }}"
           @if ($active === $key) aria-current="page" @endif
           class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border {{ $active === $key ? 'bg-blue-600 border-blue-600 text-white' : 'bg-white border-gray-200 text-gray-700 hover:bg-gray-100' }}">
            <i class="fas {{ $link['icon'] }} {{ $active === $key ? '' : 'text-gray-500' }}"></i>{{ $link['label'] }}
        </a>
    @endforeach

    <a href="{{ route('dashboard') }}"
       class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-gray-700 text-white hover:bg-gray-800 ms-auto">
        <i class="fas fa-th-large"></i>{{ __('Dashboard') }}
    </a>
</nav>
