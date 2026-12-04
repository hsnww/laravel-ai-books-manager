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
        // كتاب مستورد من ملف نصي (txt / docx)
        'import' => \App\Models\Book::hasSourceText($bookId)
            ? ['route' => route('book-import.show', $bookId), 'icon' => 'fa-file-alt', 'label' => __('Split text')]
            : null,
        'process' => ['route' => route('ai-processor.show', $bookId), 'icon' => 'fa-cogs', 'label' => __('Process')],
        'batch' => ['route' => route('book-batch.show', $bookId), 'icon' => 'fa-stream', 'label' => __('Batch processing')],
        'outputs' => ['route' => route('book-outputs.show', $bookId), 'icon' => 'fa-layer-group', 'label' => __('Outputs')],
        'cover' => ['route' => route('book-covers.show', $bookId), 'icon' => 'fa-image', 'label' => __('Cover')],
        'social' => ['route' => route('book-social.show', $bookId), 'icon' => 'fa-hashtag', 'label' => __('X threads')],
        // العنوان والمؤلف والملخص بكل لغة، والحقوق (صفحة الكتاب في لوحة الإدارة)
        'details' => ($bookModel = \App\Models\Book::where('book_identify', $bookId)->first())
            ? ['route' => \App\Filament\Resources\BookResource::getUrl('edit', ['record' => $bookModel]), 'icon' => 'fa-pen', 'label' => __('Book details')]
            : null,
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

    @php $queued = \App\Http\Controllers\ProcessingQueueController::activeCount(); @endphp
    <a href="{{ route('processing-queue') }}"
       class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-white border border-gray-200 text-gray-700 hover:bg-gray-100 ms-auto">
        <i class="fas fa-list-ol text-gray-500"></i>{{ __('Processing queue') }}
        @if ($queued)
            <span class="min-w-5 px-1.5 rounded-full bg-blue-600 text-white text-xs tabular-nums text-center">{{ $queued }}</span>
        @endif
    </a>

    <a href="{{ route('dashboard') }}"
       class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-gray-700 text-white hover:bg-gray-800">
        <i class="fas fa-th-large"></i>{{ __('Dashboard') }}
    </a>
</nav>
