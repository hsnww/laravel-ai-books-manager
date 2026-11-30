<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $info?->title ?: $book->book_identify }} · {{ \App\Support\Site::name() }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|ibm-plex-sans-arabic:400,500,600,700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="book-site bg-stone-50 text-stone-800 antialiased min-h-screen grid place-items-center px-4">
    <div class="max-w-md w-full text-center bg-white rounded-2xl ring-1 ring-stone-200 p-10">
        <div class="mx-auto w-14 h-14 grid place-items-center rounded-full bg-amber-50 text-amber-600">
            <i class="fas fa-hourglass-half text-xl"></i>
        </div>
        <h1 class="mt-5 text-xl font-bold text-stone-900" dir="auto">{{ $info?->title ?: $book->book_identify }}</h1>
        <p class="mt-3 text-stone-600">{{ __('This book is still being processed. Its chapters will appear here once they are ready.') }}</p>
        <div class="mt-6 flex flex-wrap justify-center gap-2">
            <a href="{{ route('books.index') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 text-white text-sm font-medium hover:bg-blue-700">
                <i class="fas fa-book-open"></i>{{ __('Back to library') }}
            </a>
            <a href="{{ route('home') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl ring-1 ring-stone-300 text-stone-700 text-sm font-medium hover:bg-stone-50">
                <i class="fas fa-home"></i>{{ __('Home') }}
            </a>
        </div>

        {{-- للمستخدم المسجّل: أدوات إكمال معالجة الكتاب --}}
        @can('manage-books')
            <div class="mt-6 pt-5 border-t border-stone-100 flex flex-wrap justify-center gap-2 text-sm">
                @if (\App\Models\Book::hasSourcePdf($book->book_identify))
                    <a href="{{ route('book-split.show', $book->book_identify) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-stone-100 text-stone-700 hover:bg-stone-200">
                        <i class="fas fa-file-pdf"></i>{{ __('Process PDF') }}
                    </a>
                @elseif (\App\Models\Book::hasSourceText($book->book_identify))
                    <a href="{{ route('book-import.show', $book->book_identify) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-stone-100 text-stone-700 hover:bg-stone-200">
                        <i class="fas fa-file-alt"></i>{{ __('Split text') }}
                    </a>
                @endif
                <a href="{{ route('file-manager.show', $book->book_identify) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-stone-100 text-stone-700 hover:bg-stone-200">
                    <i class="fas fa-folder-open"></i>{{ __('Files') }}
                </a>
                <a href="{{ route('ai-processor.show', $book->book_identify) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-stone-100 text-stone-700 hover:bg-stone-200">
                    <i class="fas fa-cogs"></i>{{ __('Process') }}
                </a>
            </div>
        @endcan
    </div>
</body>
</html>
