<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Helpers\LanguageHelper::getTextDirection() }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ __('AI Books Manager') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

    <!-- Styles -->
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @else
        <script src="https://cdn.tailwindcss.com"></script>
    @endif

            <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .rtl { direction: rtl; }
        .ltr { direction: ltr; }
            </style>
    </head>
<body class="bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100">
    <!-- Header -->
    <header class="bg-white dark:bg-gray-800 shadow-sm border-b border-gray-200 dark:border-gray-700">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center py-4">
                <div class="flex items-center">
                    <i class="fas fa-brain text-blue-600 text-2xl me-3"></i>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">
                        {{ __('AI Books Manager') }}
                    </h1>
                </div>
                
                <div class="flex items-center space-x-4 rtl:space-x-reverse">
                    <!-- Language Switcher -->
                    <div class="relative">
                        <x-language-switcher />
                    </div>
                    
                    <!-- Navigation -->
            @if (Route::has('login'))
                        <nav class="flex items-center space-x-4 rtl:space-x-reverse">
                            <a href="{{ route('books.index') }}" 
                               class="inline-flex items-center px-4 py-2 bg-green-600 hover:bg-green-700 text-white rounded-lg transition duration-200">
                                <i class="fas fa-books me-2"></i>
                                {{ __('Books') }}
                            </a>
                    @auth
                                <a href="{{ route('dashboard') }}" 
                                   class="inline-flex items-center px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition duration-200">
                                    <i class="fas fa-tachometer-alt me-2"></i>
                                    {{ __('Dashboard') }}
                        </a>
                    @else
                                <a href="{{ route('login') }}" 
                                   class="inline-flex items-center px-4 py-2 bg-gray-600 hover:bg-gray-700 text-white rounded-lg transition duration-200">
                                    <i class="fas fa-sign-in-alt me-2"></i>
                                    {{ __('Login') }}
                                </a>
                    @endauth
                </nav>
            @endif
                </div>
            </div>
        </div>
        </header>

    <!-- Main Content -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Hero Section -->
        <div class="text-center mb-12">
            <h2 class="text-4xl font-bold text-gray-900 dark:text-white mb-4">
                {{ __('Welcome to AI Books Manager') }}
            </h2>
            <p class="text-xl text-gray-600 dark:text-gray-300 max-w-3xl mx-auto">
                {{ __('An intelligent system for managing, processing, and analyzing books using artificial intelligence. Extract text from PDFs, enhance content, translate, summarize, and more.') }}
            </p>
        </div>

        <!-- Features Section -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-8 mb-12">
            <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md">
                <div class="text-center">
                    <i class="fas fa-file-pdf text-red-500 text-3xl mb-4"></i>
                    <h3 class="text-xl font-semibold mb-2">{{ __('PDF Processing') }}</h3>
                    <p class="text-gray-600 dark:text-gray-300">
                        {{ __('Extract text from PDF files with high accuracy and maintain original formatting.') }}
                    </p>
                </div>
            </div>
            
            <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md">
                <div class="text-center">
                    <i class="fas fa-brain text-blue-500 text-3xl mb-4"></i>
                    <h3 class="text-xl font-semibold mb-2">{{ __('AI Processing') }}</h3>
                    <p class="text-gray-600 dark:text-gray-300">
                        {{ __('Enhance, translate, summarize, and improve text using advanced AI algorithms.') }}
                    </p>
                </div>
            </div>
            
            <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md">
                <div class="text-center">
                    <i class="fas fa-language text-green-500 text-3xl mb-4"></i>
                    <h3 class="text-xl font-semibold mb-2">{{ __('Multi-Language') }}</h3>
                    <p class="text-gray-600 dark:text-gray-300">
                        {{ __('Support for multiple languages including Arabic, English, and many others.') }}
                    </p>
                </div>
            </div>
        </div>

        <!-- AI Trial Section -->
        <div class="bg-gradient-to-r from-blue-500 to-purple-600 rounded-lg shadow-md p-8 mb-12 text-center text-white">
            <div class="max-w-2xl mx-auto">
                <i class="fas fa-robot text-4xl mb-4"></i>
                <h3 class="text-2xl font-bold mb-4">{{ __('Try AI Processing') }}</h3>
                <p class="text-blue-100 mb-6">
                    {{ __('Experience the power of artificial intelligence in text processing. Test our AI capabilities with your own text.') }}
                </p>
                @auth
                    <a href="{{ route('ai-trial.index') }}" 
                       class="inline-flex items-center px-6 py-3 bg-white text-blue-600 font-semibold rounded-lg hover:bg-gray-100 transition duration-200">
                        <i class="fas fa-magic me-2"></i>
                        {{ __('Start AI Trial') }}
                    </a>
                @else
                    <a href="{{ route('login') }}" 
                       class="inline-flex items-center px-6 py-3 bg-white text-blue-600 font-semibold rounded-lg hover:bg-gray-100 transition duration-200">
                        <i class="fas fa-sign-in-alt me-2"></i>
                        {{ __('Login to Try AI') }}
                    </a>
                @endauth
            </div>
        </div>

        <!-- Books Section -->
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-md p-6">
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4">
                <h3 class="text-2xl font-bold text-gray-900 dark:text-white">
                    <i class="fas fa-books me-2"></i>
                    {{ __('Latest Books') }}
                </h3>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('books.index') }}" 
                       class="inline-flex items-center px-4 py-2 bg-green-600 hover:bg-green-700 text-white rounded-lg transition duration-200">
                        <i class="fas fa-list me-2"></i>
                        {{ __('View All Books') }}
                    </a>
                    @if (auth()->user()?->isSiteAdmin())
                        <a href="{{ route('filament.admin.resources.upload-managers.create') }}" 
                           class="inline-flex items-center px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition duration-200">
                            <i class="fas fa-plus me-2"></i>
                            {{ __('Add New Book') }}
                        </a>
                    @endif
                </div>
            </div>

            @if($books->count() > 0)
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 auto-rows-fr">
                    @foreach($cards as $card)
                        <x-book-card :card="$card" />
                    @endforeach
                </div>
            @else
                <div class="text-center py-8">
                    <i class="fas fa-books text-gray-400 text-4xl mb-4"></i>
                    <p class="text-gray-600 dark:text-gray-300">{{ __('No books available yet.') }}</p>
                    @if (auth()->user()?->isSiteAdmin())
                        <a href="{{ route('filament.admin.resources.upload-managers.create') }}" 
                           class="inline-flex items-center mt-4 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition duration-200">
                            <i class="fas fa-plus me-2"></i>
                            {{ __('Upload Your First Book') }}
                        </a>
                    @endif
                </div>
            @endif
        </div>

        <!-- Statistics Section -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mt-8">
            <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md text-center">
                <i class="fas fa-books text-blue-500 text-2xl mb-2"></i>
                <h4 class="text-2xl font-bold text-gray-900 dark:text-white">{{ $books->count() }}</h4>
                <p class="text-gray-600 dark:text-gray-300">{{ __('Total Books') }}</p>
            </div>
            
            <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md text-center">
                <i class="fas fa-file-alt text-green-500 text-2xl mb-2"></i>
                <h4 class="text-2xl font-bold text-gray-900 dark:text-white">{{ $totalFiles }}</h4>
                <p class="text-gray-600 dark:text-gray-300">{{ __('Processed Files') }}</p>
            </div>
            
            <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md text-center">
                <i class="fas fa-language text-purple-500 text-2xl mb-2"></i>
                <h4 class="text-2xl font-bold text-gray-900 dark:text-white">{{ $supportedLanguages }}</h4>
                <p class="text-gray-600 dark:text-gray-300">{{ __('Supported Languages') }}</p>
            </div>
            
            <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md text-center">
                <i class="fas fa-cogs text-orange-500 text-2xl mb-2"></i>
                <h4 class="text-2xl font-bold text-gray-900 dark:text-white">{{ $processingTypes }}</h4>
                <p class="text-gray-600 dark:text-gray-300">{{ __('Processing Types') }}</p>
            </div>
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
