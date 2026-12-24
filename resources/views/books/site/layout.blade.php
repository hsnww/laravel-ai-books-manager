@php
    $uiDir = app()->getLocale() === 'ar' ? 'rtl' : 'ltr';
    // تبديل اللغة: الصفحة نفسها إن أمكن (يمررها القالب الفرعي)، وإلا واجهة الكتاب
    $languageUrl ??= fn (string $l) => $site->url($book, $l, 'book');
    $sections = array_filter([
        // [المسار، الرابط، الأيقونة، التسمية]
        ['contents', $site->url($book, $language, 'book') . '#contents', 'fa-list-ul', __('Contents')],
        $hasSummaries ? ['books.site.summary*', $site->url($book, $language, 'summaries'), 'fa-align-left', __('Summary')] : null,
        $hasKeyPoints ? ['books.site.key-points*', $site->url($book, $language, 'key_points'), 'fa-list-check', __('Key points')] : null,
        $hasArticles ? ['books.site.article*', $site->url($book, $language, 'articles'), 'fa-newspaper', __('Articles')] : null,
        $hasReadingGuide ? ['books.site.reading-guide', $site->url($book, $language, 'reading_guide'), 'fa-comments', __('Reading guide')] : null,
        $hasGlossary ? ['books.site.glossary', $site->url($book, $language, 'glossary'), 'fa-spell-check', __('Glossary')] : null,
    ]);
@endphp
<!DOCTYPE html>
<html lang="{{ $seo->lang }}" dir="{{ $uiDir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('books.site.partials.seo')

    @include('partials.fonts', ['readingDir' => isset($language) ? $site->direction($language) : null])
    {{-- Analytics: الكتاب ولغة المحتوى مع كل زيارة (لقرار أي كتاب بأي لغة يُكمَل أولًا) --}}
    @include('partials.analytics', ['gaPage' => ['book' => $book->slug ?: $book->book_identify, 'book_language' => $language ?? null]])

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="book-site bg-stone-50 text-stone-800 antialiased min-h-screen flex flex-col">
    @stack('top')

    <!-- شريط الموقع العام: العودة إلى الرئيسية والمكتبة -->
    <div class="bg-stone-900 text-stone-300 text-xs">
        <div class="max-w-6xl mx-auto px-4 h-9 flex items-center gap-4">
            <a href="{{ route('home') }}" class="shrink-0 hover:opacity-80" aria-label="{{ \App\Support\Site::name() }}">
                <x-site-logo size="sm" :dark="true" />
            </a>
            <nav class="min-w-0 flex items-center gap-4 overflow-x-auto no-scrollbar whitespace-nowrap" aria-label="{{ __('Site navigation') }}">
                <a href="{{ route('home') }}" class="hover:text-white"><i class="fas fa-home me-1"></i>{{ __('Home') }}</a>
                <a href="{{ route('books.index') }}" class="hover:text-white"><i class="fas fa-book-open me-1"></i>{{ __('Library') }}</a>
                <a href="{{ config('site.content_search') ? route('search') : route('books.index') . '#q' }}" class="hover:text-white"><i class="fas fa-search me-1"></i>{{ __('Search') }}</a>
            </nav>
            @can('manage-books')
                <nav class="ms-auto hidden sm:flex items-center gap-4" aria-label="{{ __('Book tools') }}">
                    <a href="{{ route('file-manager.show', $book->book_identify) }}" class="hover:text-white"><i class="fas fa-folder-open me-1"></i>{{ __('Files') }}</a>
                    @if (\App\Models\Book::hasSourcePdf($book->book_identify))
                        <a href="{{ route('book-split.show', $book->book_identify) }}" class="hover:text-white"><i class="fas fa-file-pdf me-1"></i>{{ __('Process PDF') }}</a>
                    @elseif (\App\Models\Book::hasSourceText($book->book_identify))
                        <a href="{{ route('book-import.show', $book->book_identify) }}" class="hover:text-white"><i class="fas fa-file-alt me-1"></i>{{ __('Split text') }}</a>
                    @endif
                    <a href="{{ route('ai-processor.show', $book->book_identify) }}" class="hover:text-white"><i class="fas fa-cogs me-1"></i>{{ __('Process') }}</a>
                    <a href="{{ route('book-covers.show', $book->book_identify) }}" class="hover:text-white"><i class="fas fa-image me-1"></i>{{ __('Cover') }}</a>
                    <a href="{{ route('book-social.show', $book->book_identify) }}" class="hover:text-white"><i class="fab fa-twitter me-1"></i>{{ __('X threads') }}</a>
                </nav>
            @endcan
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

            <a href="{{ $site->url($book, $language, 'book') }}"
               dir="{{ $contentDir }}"
               class="min-w-0 flex-1 font-semibold text-stone-900 truncate hover:text-blue-700">
                {{ $bookTitle }}
            </a>

            {{-- البحث في هذا الكتاب (لا يظهر إن كان البحث في المحتوى متوقفًا) --}}
            @if (config('site.content_search'))
            <a href="{{ route('search', ['scope' => 'book', 'book' => $book->siteKey()]) }}"
               class="shrink-0 w-9 h-9 grid place-items-center rounded-full text-stone-500 hover:bg-stone-100 hover:text-stone-800"
               title="{{ __('Search in this book') }}" aria-label="{{ __('Search in this book') }}">
                <i class="fas fa-search"></i>
            </a>
            @endif

            <nav class="shrink-0 flex items-center gap-1 text-sm">
                {{-- الأقسام وحجم النص هنا من md فأعلى؛ على الجوال في صف ثانٍ تحت (لا تتسع لها الشاشة مع العنوان) --}}
                <div class="hidden md:flex items-center gap-1" aria-label="{{ __('Book sections') }}">
                    @include('books.site.partials.section-links')
                    <x-text-size class="ms-1 shrink-0" />
                </div>

                <!-- لغة المحتوى = لغة الموقع -->
                @if ($languages->count() > 1)
                    <div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false">
                        <button type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="true"
                                aria-label="{{ __('Read this book in') }}: {{ $site->nativeName($language) }}"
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
        {{-- الجوال: الأقسام وحجم النص في صف ثانٍ يمرّر أفقيًا إن ضاق (لا يوسّع الصفحة) --}}
        <div class="md:hidden border-t border-stone-100">
            <div class="max-w-6xl mx-auto px-2 h-11 flex items-center gap-1 text-sm overflow-x-auto no-scrollbar">
                @include('books.site.partials.section-links')
                <x-text-size class="ms-auto shrink-0" />
            </div>
        </div>
    </header>

    <main class="flex-1">
        {{-- كتاب مخفي: يراه المدير فقط، والتنبيه يذكّره بذلك --}}
        @if (isset($book) && ! $book->is_published)
            <div class="bg-red-50 border-b border-red-200 text-red-800 text-sm">
                <div class="max-w-6xl mx-auto px-4 py-2.5">
                    <i class="fas fa-eye-slash me-1.5"></i>{{ __('This book is hidden from visitors. Only book managers can see this page.') }}
                </div>
            </div>
        @endif
        @yield('content')
    </main>

    <x-site-footer />

    @if (\App\Services\BookChatService::canUse(auth()->user()))
        @include('books.site.partials.chat')
    @endif

    @stack('scripts')
</body>
</html>
