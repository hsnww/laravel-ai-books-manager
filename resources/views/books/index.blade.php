<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Helpers\LanguageHelper::getTextDirection() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @php
        // لكل تصنيف ولكل صفحة عنوان ووصف خاصان (كانت كلها تحمل وصف الرئيسية نفسه، وBing يعدّه تكرارًا)
        $pageSuffix = $books->currentPage() > 1 ? ' — ' . __('Page :number', ['number' => $books->currentPage()]) : '';
        $metaTitle = ($category ? __(':category books', ['category' => $category->name()]) . ' — ' . __('Library')
                : __('Library') . (\App\Support\Site::tagline() !== '' ? ' — ' . \App\Support\Site::tagline() : ''))
            . $pageSuffix . ' | ' . \App\Support\Site::shortName();
        $metaDescription = ($category
            ? __('Summaries, key ideas and articles of :category books on :site, in many languages.', ['category' => $category->name(), 'site' => \App\Support\Site::shortName()])
            : __('Browse :count books on :site: summaries, key ideas, reading guides and articles, in many languages.', ['count' => number_format($books->total()), 'site' => \App\Support\Site::shortName()]))
            . ($books->currentPage() > 1 ? ' ' . __('Page :number', ['number' => $books->currentPage()]) . '.' : '');
    @endphp
    <title>{{ $metaTitle }}</title>
    <meta name="description" content="{{ $metaDescription }}">
    {{-- الرابط القانوني: التصنيف ورقم الصفحة فقط (البحث و/books/ ومعاملات اللغة نسخ من الصفحة نفسها) --}}
    <link rel="canonical" href="{{ route('books.index', array_filter(['category' => is_string($c = request()->query('category')) && $c !== '' ? $c : null, 'page' => (int) request()->query('page') > 1 ? (int) request()->query('page') : null])) }}">
    <meta property="og:site_name" content="{{ \App\Support\Site::name() }}">
    <meta property="og:description" content="{{ $metaDescription }}">

    <!-- Fonts -->
    @include('partials.fonts')
    @include('partials.analytics')

    <!-- Styles -->
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <script src="https://cdn.tailwindcss.com"></script>
    @endif

    <style>
        .rtl { direction: rtl; }
        .ltr { direction: ltr; }
        .book-card { transition: all 0.3s ease; }
        .book-card:hover { transform: translateY(-4px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
        .pagination { display: flex; justify-content: center; align-items: center; gap: 0.5rem; margin: 0; padding: 0; }
        .pagination .page-item { list-style: none; }
        .pagination .page-link { 
            padding: 0.5rem 1rem; 
            border: 1px solid #e5e7eb; 
            border-radius: 0.375rem; 
            text-decoration: none; 
            color: #374151; 
            transition: all 0.2s; 
        }
        .pagination .page-link:hover { background-color: #f3f4f6; }
        .pagination .page-item.active .page-link { 
            background-color: #3b82f6; 
            color: white; 
            border-color: #3b82f6; 
        }
        .pagination .page-item.disabled .page-link { 
            color: #9ca3af; 
            pointer-events: none; 
        }
    </style>
</head>
<body class="bg-gray-50 text-gray-900">
    <!-- Header: الرأس الموحّد (المكتبة، اللغة، قائمة المستخدم) -->
    <x-site-header active="library" />

    <!-- Main Content -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Page Header -->
        <div class="mb-8">
            <h2 class="text-3xl font-bold text-gray-900 mb-2">{{ __('Library') }}</h2>
            <p class="text-gray-600">{{ __('Browse all available books in the system') }}</p>

            {{-- البحث بالعنوان أو المؤلف (يحتفظ بالتصنيف المختار) --}}
            <form method="GET" action="{{ route('books.index') }}" class="mt-4 flex gap-2 max-w-xl" role="search">
                @if ($category)
                    <input type="hidden" name="category" value="{{ $category->slug }}">
                @endif
                <div class="relative flex-1">
                    <i class="fas fa-search absolute top-1/2 -translate-y-1/2 start-3 text-gray-400"></i>
                    <input type="search" id="q" name="q" value="{{ $search }}" maxlength="100" dir="auto"
                           placeholder="{{ __('Search by book title or author') }}" aria-label="{{ __('Search by book title or author') }}"
                           class="w-full rounded-lg border-gray-300 ps-10 focus:border-blue-500 focus:ring-blue-500">
                </div>
                <button type="submit" class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-700">{{ __('Search') }}</button>
            </form>
            {{-- البحث في المحتوى (نصوص الكتب وملخصاتها...)، بالكلمات نفسها والتصنيف نفسه؛ لا يظهر إن كان متوقفًا --}}
            @if (config('site.content_search'))
            <a href="{{ route('search', array_filter(['q' => $search, 'scope' => $category ? 'category' : null, 'category' => $category?->slug])) }}"
               class="mt-2 inline-flex items-center gap-1.5 text-sm text-blue-700 hover:underline">
                <i class="fas fa-search-plus"></i>{{ $category ? __('Search inside the books of this category') : __('Search inside the books\' content') }}
            </a>
            @endif

            {{-- التصنيفات --}}
            @if ($categories->isNotEmpty())
                <nav class="mt-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('Categories') }}">
                    <a href="{{ route('books.index', array_filter(['q' => $search])) }}"
                       class="px-3 py-1.5 rounded-full ring-1 {{ ! $category ? 'bg-blue-600 ring-blue-600 text-white' : 'bg-white ring-gray-200 text-gray-700 hover:bg-gray-50' }}">{{ __('All') }}</a>
                    @foreach ($categories as $cat)
                        <a href="{{ route('books.index', array_filter(['category' => $cat->slug, 'q' => $search])) }}"
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full ring-1 {{ $category?->is($cat) ? 'bg-blue-600 ring-blue-600 text-white' : 'bg-white ring-gray-200 text-gray-700 hover:bg-gray-50' }}">
                            @if ($cat->icon)<i class="fas {{ $cat->icon }} text-xs opacity-70"></i>@endif
                            {{ $cat->name() }}
                            <span class="text-xs tabular-nums opacity-80">{{ $cat->books_count }}</span>
                        </a>
                    @endforeach
                </nav>
            @endif

            @if ($books->total() > 0)
                {{-- "عرض 1–20 من 40 كتابًا" --}}
                <p class="mt-3 text-sm text-gray-500 tabular-nums">
                    {{ __('Showing :from–:to of :total books, newest first', ['from' => $books->firstItem(), 'to' => $books->lastItem(), 'total' => $books->total()]) }}
                    @if ($search !== '' || $category)
                        · <a href="{{ route('books.index') }}" class="text-blue-700 underline">{{ __('Clear search and filter') }}</a>
                    @endif
                </p>
            @endif
        </div>

        {{-- كتب مختارة ثبّتها المدير لكل الزوار: أعلى الصفحة الأولى، شبكة دائمًا --}}
        @if ($featured->isNotEmpty())
            <section class="mb-8">
                <h3 class="text-lg font-semibold text-gray-900 mb-3"><i class="fas fa-star text-amber-500 me-1.5"></i>{{ __('Featured books') }}</h3>
                <x-books-grid default="grid" key="featured" :toggle="false">
                    @foreach ($featured as $card)
                        {{-- أول ما يراه الزائر: أغلفة الصف الأول تُطلب فورًا (LCP) --}}
                        <x-book-card :card="$card" :eager="$loop->index < 2 ? 'high' : $loop->index < 4" />
                    @endforeach
                </x-books-grid>
            </section>
        @endif

        {{-- الكتب المثبتة للمستخدم: وصول سريع أعلى الصفحة الأولى --}}
        @if ($pinned->isNotEmpty())
            <section class="mb-8">
                <h3 class="text-lg font-semibold text-gray-900 mb-1"><i class="fas fa-thumbtack text-blue-600 me-1.5"></i>{{ __('Pinned books') }}</h3>
                <x-books-grid default="list" key="pinned">
                    @foreach ($pinned as $card)
                        <x-book-card :card="$card" />
                    @endforeach
                </x-books-grid>
            </section>
        @endif

        <!-- Books Grid -->
        @if($books->count() > 0)
            <x-books-grid class="mb-8" default="grid" key="library">
                @foreach($cards as $card)
                    {{-- دون كتب مختارة فوقها، هذه الشبكة أول ما يراه الزائر --}}
                    <x-book-card :card="$card" :eager="$featured->isEmpty() && $loop->index < 4 ? ($loop->index < 2 ? 'high' : true) : false" />
                @endforeach
            </x-books-grid>

            <!-- Pagination -->
            @if($books->hasPages())
                <div class="flex justify-center">
                    <nav aria-label="{{ __('Pages') }}">
                    <ul class="pagination">
                        {{-- Previous Page Link --}}
                        @if ($books->onFirstPage())
                            <li class="page-item disabled">
                                <span class="page-link" aria-hidden="true">
                                    <i class="fas fa-chevron-left rtl:rotate-180"></i>
                                </span>
                            </li>
                        @else
                            <li class="page-item">
                                <a href="{{ $books->previousPageUrl() }}" class="page-link" rel="prev" aria-label="{{ __('Previous page') }}">
                                    <i class="fas fa-chevron-left rtl:rotate-180"></i>
                                </a>
                            </li>
                        @endif

                        {{-- Pagination Elements --}}
                        @foreach ($books->getUrlRange(1, $books->lastPage()) as $page => $url)
                            @if ($page == $books->currentPage())
                                <li class="page-item active">
                                    <span class="page-link" aria-current="page">{{ $page }}</span>
                                </li>
                            @else
                                <li class="page-item">
                                    <a href="{{ $url }}" class="page-link">{{ $page }}</a>
                                </li>
                            @endif
                        @endforeach

                        {{-- Next Page Link --}}
                        @if ($books->hasMorePages())
                            <li class="page-item">
                                <a href="{{ $books->nextPageUrl() }}" class="page-link" rel="next" aria-label="{{ __('Next page') }}">
                                    <i class="fas fa-chevron-right rtl:rotate-180"></i>
                                </a>
                            </li>
                        @else
                            <li class="page-item disabled">
                                <span class="page-link" aria-hidden="true">
                                    <i class="fas fa-chevron-right rtl:rotate-180"></i>
                                </span>
                            </li>
                        @endif
                    </ul>
                    </nav>
                </div>
            @endif
        @else
            <div class="text-center py-12">
                <i class="fas fa-books text-6xl text-gray-300 mb-4"></i>
                <h3 class="text-xl font-bold text-gray-600 mb-2">{{ __('No Books Found') }}</h3>
                @if ($search !== '' || $category)
                    <p class="text-gray-500">{{ __('No books match your search or filter.') }}
                        <a href="{{ route('books.index') }}" class="text-blue-700 underline">{{ __('Clear search and filter') }}</a></p>
                @else
                    <p class="text-gray-500">{{ __('No books have been uploaded yet.') }}</p>
                @endif
            </div>
        @endif
    </main>

    <!-- Footer -->
    <x-site-footer />

    <script>
        // Language switcher
        document.getElementById('language-switcher').addEventListener('change', function() {
            const language = this.value;
            const currentUrl = window.location.href;
            const url = new URL(currentUrl);
            url.searchParams.set('lang', language);
            window.location.href = url.toString();
        });
    </script>
</body>
</html>
