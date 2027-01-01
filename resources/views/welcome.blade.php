<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Helpers\LanguageHelper::getTextDirection() }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $seo->title }}</title>
    <meta name="description" content="{{ $seo->description }}">
    {{-- الرابط القانوني حسب اللغة المعروضة: "/" للعربية و"/?lang=en" للإنجليزية (Site::homeUrl) --}}
    <link rel="canonical" href="{{ $seo->canonical }}">
    @foreach ($seo->alternates as $code => $href)
        <link rel="alternate" hreflang="{{ $code }}" href="{{ $href }}">
    @endforeach
    <link rel="alternate" hreflang="x-default" href="{{ $seo->xDefault }}">
    <meta property="og:site_name" content="{{ \App\Support\Site::name() }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $seo->title }}">
    <meta property="og:description" content="{{ $seo->description }}">
    <meta property="og:url" content="{{ $seo->canonical }}">
    <meta property="og:locale" content="{{ $seo->locale }}">
    <meta property="og:image" content="{{ $seo->image }}">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ $seo->title }}">
    <meta name="twitter:card" content="summary_large_image">
    @if ($xHandle = \App\Support\Site::xHandle())
        <meta name="twitter:site" content="{{ $xHandle }}">
    @endif
    <meta name="twitter:title" content="{{ $seo->title }}">
    <meta name="twitter:description" content="{{ $seo->description }}">
    <meta name="twitter:image" content="{{ $seo->image }}">
    <script type="application/ld+json">{!! json_encode($seo->schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>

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
            </style>
    </head>
<body class="bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100">
    <!-- Header: الرأس الموحّد (المكتبة، اللغة، قائمة المستخدم) -->
    <x-site-header active="home" />

    <!-- Main Content -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Hero Section -->
        <div class="text-center mb-12">
            <h1 class="text-4xl font-bold text-gray-900 dark:text-white mb-4">
                {{ __('Welcome to :site', ['site' => \App\Support\Site::name()]) }}
            </h1>
            <p class="text-xl text-gray-600 dark:text-gray-300 max-w-3xl mx-auto">
                {{ \App\Support\Site::description() }}
            </p>
        </div>

        <!-- Features Section -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-8 mb-12">
            <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md">
                <div class="text-center">
                    <i class="fas fa-lightbulb text-amber-500 text-3xl mb-4"></i>
                    <h2 class="text-xl font-semibold mb-2">{{ __('Summaries and key ideas') }}</h2>
                    <p class="text-gray-600 dark:text-gray-300">
                        {{ __('The essence of each book and its chapters, in minutes.') }}
                    </p>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md">
                <div class="text-center">
                    <i class="fas fa-language text-blue-500 text-3xl mb-4"></i>
                    <h2 class="text-xl font-semibold mb-2">{{ __('In many languages') }}</h2>
                    <p class="text-gray-600 dark:text-gray-300">
                        {{ __('The same book in Arabic, English and other languages.') }}
                    </p>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md">
                <div class="text-center">
                    <i class="fas fa-book-open text-green-600 text-3xl mb-4"></i>
                    <h2 class="text-xl font-semibold mb-2">{{ __('Full text of available books') }}</h2>
                    <p class="text-gray-600 dark:text-gray-300">
                        {{ __('Public-domain books can be read in full on the site.') }}
                    </p>
                </div>
            </div>
        </div>

        {{-- كتب مختارة ثبّتها المدير لكل الزوار: شبكة دائمًا --}}
        @if ($featured->isNotEmpty())
            <div class="bg-white dark:bg-gray-800 rounded-lg shadow-md p-6 mb-8">
                <h2 class="text-2xl font-bold text-gray-900 dark:text-white mb-4">
                    <i class="fas fa-star text-amber-500 me-2"></i>{{ __('Featured books') }}
                </h2>
                <x-books-grid default="grid" key="featured" :toggle="false">
                    @foreach ($featured as $card)
                        <x-book-card :card="$card" />
                    @endforeach
                </x-books-grid>
            </div>
        @endif

        {{-- كتبي المثبتة: وصول سريع للكتب التي يعمل عليها المستخدم كثيرًا --}}
        @if ($pinned->isNotEmpty())
            <div class="bg-white dark:bg-gray-800 rounded-lg shadow-md p-6 mb-8">
                <h2 class="text-2xl font-bold text-gray-900 dark:text-white mb-1">
                    <i class="fas fa-thumbtack text-blue-600 me-2"></i>{{ __('Pinned books') }}
                </h2>
                <x-books-grid default="list" key="pinned">
                    @foreach ($pinned as $card)
                        <x-book-card :card="$card" />
                    @endforeach
                </x-books-grid>
            </div>
        @endif

        <!-- Books Section -->
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-md p-6">
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4">
                <h2 class="text-2xl font-bold text-gray-900 dark:text-white">
                    <i class="fas fa-books me-2"></i>
                    {{ __('Latest Books') }}
                </h2>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('books.index') }}" 
                       class="inline-flex items-center px-4 py-2 bg-green-700 hover:bg-green-800 text-white rounded-lg transition duration-200">
                        <i class="fas fa-list me-2"></i>
                        {{ __('Browse the library') }}
                    </a>
                    @if (auth()->user()?->canManageBooks())
                        <a href="{{ route('filament.admin.resources.upload-managers.create') }}" 
                           class="inline-flex items-center px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition duration-200">
                            <i class="fas fa-plus me-2"></i>
                            {{ __('Add New Book') }}
                        </a>
                    @endif
                </div>
            </div>

            @if($books->count() > 0)
                <x-books-grid default="grid" key="home">
                    @foreach($cards as $card)
                        <x-book-card :card="$card" />
                    @endforeach
                </x-books-grid>
            @else
                <div class="text-center py-8">
                    <i class="fas fa-books text-gray-400 text-4xl mb-4"></i>
                    <p class="text-gray-600 dark:text-gray-300">{{ __('No books available yet.') }}</p>
                    @if (auth()->user()?->canManageBooks())
                        <a href="{{ route('filament.admin.resources.upload-managers.create') }}" 
                           class="inline-flex items-center mt-4 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition duration-200">
                            <i class="fas fa-plus me-2"></i>
                            {{ __('Upload Your First Book') }}
                        </a>
                    @endif
                </div>
            @endif
        </div>

        <!-- أرقام الموقع: ما يجده القارئ (من الكتب المنشورة كلها) -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 sm:gap-6 mt-8">
            @foreach ([
                ['fa-book', 'text-blue-500', $totals['books'], __('Published books')],
                ['fa-book-reader', 'text-green-500', $totals['chapters'], __('Chapters ready to read')],
                ['fa-language', 'text-purple-500', $totals['languages'], __('Languages')],
                ['fa-align-left', 'text-orange-500', $totals['summaries'], __('Summaries')],
            ] as [$icon, $color, $value, $label])
                <div class="bg-white dark:bg-gray-800 p-4 sm:p-6 rounded-lg shadow-md text-center">
                    <i class="fas {{ $icon }} {{ $color }} text-2xl mb-2"></i>
                    <p class="text-2xl font-bold text-gray-900 dark:text-white tabular-nums">{{ number_format($value) }}</p>
                    <p class="text-gray-600 dark:text-gray-300">{{ $label }}</p>
                </div>
            @endforeach
        </div>
    </main>

    <!-- Footer -->
    <x-site-footer />

    <script>
        // Language switcher
        document.getElementById('language-switcher').addEventListener('change', function() {
            const language = this.value;
            
            // تحديث معلومات الكتاب حسب اللغة الجديدة
            updateBookInfoForLanguage(language);
            
            // تحديث URL وإعادة تحميل الصفحة
            const currentUrl = window.location.href;
            const url = new URL(currentUrl);
            url.searchParams.set('lang', language);
            window.location.href = url.toString();
        });

        // Update book information when language changes
        function updateBookInfoForLanguage(language) {
            const bookCards = document.querySelectorAll('[data-book-id]');
            
            bookCards.forEach(card => {
                const bookId = card.getAttribute('data-book-id');
                const titleElement = card.querySelector('.book-title');
                const authorElement = card.querySelector('.book-author');
                const languageElement = card.querySelector('.book-language');
                
                if (titleElement && authorElement && languageElement) {
                    // إضافة loading state
                    titleElement.innerHTML = '<i class="fas fa-spinner fa-spin"></i> {{ __("Loading...") }}';
                    authorElement.innerHTML = '<i class="fas fa-spinner fa-spin"></i> {{ __("Loading...") }}';
                    
                    // تحديث معلومات الكتاب حسب اللغة الجديدة
                    fetch(`/books/${bookId}/info/${language}`)
                        .then(response => response.json())
                        .then(data => {
                            if (data.success && data.bookInfo) {
                                titleElement.textContent = data.bookInfo.title;
                                authorElement.textContent = data.bookInfo.author;
                                languageElement.textContent = data.bookInfo.language;
                            } else {
                                titleElement.textContent = '{{ __("No title available") }}';
                                authorElement.textContent = '{{ __("No author available") }}';
                                languageElement.textContent = language;
                            }
                        })
                        .catch(error => {
                            console.error('Error updating book info:', error);
                            titleElement.textContent = '{{ __("Error loading") }}';
                            authorElement.textContent = '{{ __("Error loading") }}';
                        });
                }
            });
        }
    </script>
    </body>
</html>
