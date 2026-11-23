@php
    $uiDir = app()->getLocale() === 'ar' ? 'rtl' : 'ltr';
    // تبديل اللغة: الصفحة نفسها إن أمكن (يمررها القالب الفرعي)، وإلا واجهة الكتاب
    $languageUrl ??= fn (string $l) => route('books.site.home', [$book->book_identify, $site->slug($l)]);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $uiDir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ $bookTitle }}</title>
    @hasSection('description')
        <meta name="description" content="@yield('description')">
    @endif

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|ibm-plex-sans-arabic:400,500,600,700|noto-naskh-arabic:400,500,600,700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="book-site bg-stone-50 text-stone-800 antialiased min-h-screen flex flex-col">
    @stack('top')

    <!-- شريط الموقع العام: العودة إلى الرئيسية والمكتبة -->
    <div class="bg-stone-900 text-stone-300 text-xs">
        <div class="max-w-6xl mx-auto px-4 h-9 flex items-center gap-4">
            <a href="{{ route('home') }}" class="font-semibold text-white hover:text-blue-200">
                <i class="fas fa-brain me-1.5 text-blue-300"></i>{{ __('AI Books Manager') }}
            </a>
            <nav class="flex items-center gap-4" aria-label="{{ __('Site navigation') }}">
                <a href="{{ route('home') }}" class="hover:text-white"><i class="fas fa-home me-1"></i>{{ __('Home') }}</a>
                <a href="{{ route('books.index') }}" class="hover:text-white"><i class="fas fa-book-open me-1"></i>{{ __('Library') }}</a>
            </nav>
            @auth
                <nav class="ms-auto hidden sm:flex items-center gap-4" aria-label="{{ __('Book tools') }}">
                    <a href="{{ route('file-manager.show', $book->book_identify) }}" class="hover:text-white"><i class="fas fa-folder-open me-1"></i>{{ __('Files') }}</a>
                    @if (\App\Models\Book::hasSourcePdf($book->book_identify))
                        <a href="{{ route('book-split.show', $book->book_identify) }}" class="hover:text-white"><i class="fas fa-file-pdf me-1"></i>{{ __('Process PDF') }}</a>
                    @endif
                    <a href="{{ route('ai-processor.show', $book->book_identify) }}" class="hover:text-white"><i class="fas fa-cogs me-1"></i>{{ __('Process') }}</a>
                </nav>
            @endauth
        </div>
    </div>

    <!-- شريط الكتاب -->
    <header class="sticky top-0 z-30 bg-white/90 backdrop-blur border-b border-stone-200">
        <div class="max-w-6xl mx-auto px-4 h-16 flex items-center gap-3">
            <a href="{{ route('books.index') }}"
               class="shrink-0 w-9 h-9 grid place-items-center rounded-full text-stone-500 hover:bg-stone-100 hover:text-stone-800"
               title="{{ __('Library') }}" aria-label="{{ __('Library') }}">
                <i class="fas fa-book-open"></i>
            </a>

            <a href="{{ route('books.site.home', [$book->book_identify, $lang]) }}"
               dir="{{ $contentDir }}"
               class="min-w-0 flex-1 font-semibold text-stone-900 truncate hover:text-blue-700">
                {{ $bookTitle }}
            </a>

            <nav class="flex items-center gap-1 text-sm">
                <a href="{{ route('books.site.home', [$book->book_identify, $lang]) }}#contents"
                   class="px-3 py-2 rounded-lg text-stone-600 hover:bg-stone-100 hover:text-stone-900">
                    <i class="fas fa-list-ul sm:me-1.5"></i><span class="hidden sm:inline">{{ __('Contents') }}</span>
                </a>
                @if ($hasSummaries)
                    <a href="{{ route('books.site.summary', [$book->book_identify, $lang]) }}"
                       class="px-3 py-2 rounded-lg hover:bg-stone-100 hover:text-stone-900 {{ request()->routeIs('books.site.summary') ? 'text-blue-700 font-medium' : 'text-stone-600' }}">
                        <i class="fas fa-align-left sm:me-1.5"></i><span class="hidden sm:inline">{{ __('Summary') }}</span>
                    </a>
                @endif

                <!-- لغة المحتوى = لغة الموقع -->
                @if ($languages->count() > 1)
                    <div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false">
                        <button type="button" @click="open = !open" :aria-expanded="open"
                                class="px-3 py-2 rounded-lg text-stone-600 hover:bg-stone-100 hover:text-stone-900 flex items-center gap-1.5">
                            <i class="fas fa-globe"></i>
                            <span class="hidden sm:inline">{{ $site->nativeName($language) }}</span>
                            <i class="fas fa-chevron-down text-[10px] opacity-60"></i>
                        </button>
                        <div x-show="open" x-cloak @click.outside="open = false" x-transition.origin.top
                             class="absolute end-0 mt-2 w-56 max-h-[70vh] overflow-y-auto bg-white rounded-xl shadow-lg ring-1 ring-stone-200 py-2">
                            <p class="px-4 pb-2 text-xs text-stone-400">{{ __('Read this book in') }}</p>
                            @foreach ($languages as $l)
                                <a href="{{ $languageUrl($l->name) }}" dir="auto"
                                   class="flex items-center justify-between px-4 py-2 text-sm hover:bg-stone-50 {{ $l->name === $language ? 'text-blue-700 font-semibold' : 'text-stone-700' }}">
                                    <span>{{ $l->native }}</span>
                                    @if ($l->name === $language)
                                        <i class="fas fa-check text-xs"></i>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </nav>
        </div>
    </header>

    <main class="flex-1">
        @yield('content')
    </main>

    <x-site-footer />

    @stack('scripts')
</body>
</html>
