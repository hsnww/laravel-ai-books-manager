{{--
    البحث في محتوى الكتب: كل الكتب، أو تصنيف، أو كتاب واحد.
    $results: null (لا بحث) أو paginator — لكتاب واحد عناصره تطابقات، وإلا كتب ولكل كتاب أفضل 3 تطابقات.
--}}
@php
    $rtl = app()->getLocale() === 'ar';
    $kindLabels = [
        'original' => __('Book text'), 'enhanced' => __('Book text'), 'translated' => __('Translation'),
        'summary' => __('Summary'), 'key_points' => __('Key points'), 'article' => __('Article'),
        'reading_guide' => __('Reading guide'), 'glossary' => __('Glossary'), 'info' => __('About the book'),
    ];
    $kindColors = [
        'original' => 'bg-stone-100 text-stone-700', 'enhanced' => 'bg-stone-100 text-stone-700', 'translated' => 'bg-violet-50 text-violet-700',
        'summary' => 'bg-amber-50 text-amber-800', 'key_points' => 'bg-amber-50 text-amber-800', 'article' => 'bg-blue-50 text-blue-700',
        'reading_guide' => 'bg-emerald-50 text-emerald-700', 'glossary' => 'bg-emerald-50 text-emerald-700', 'info' => 'bg-sky-50 text-sky-700',
    ];
    $kinds = ['text' => __('Book texts'), 'summaries' => __('Summaries and key points'), 'articles' => __('Articles and guides')];
    $field = 'rounded-lg border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- صفحات نتائج البحث لا تُفهرس --}}
    <meta name="robots" content="noindex, follow">
    <title>{{ $query !== '' ? $query . ' - ' : '' }}{{ __('Search') }} - {{ \App\Support\Site::name() }}</title>

    @include('partials.fonts')
    @include('partials.analytics')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        [x-cloak] { display: none !important; }
        mark { background: #fde68a; color: inherit; padding: 0 .1em; border-radius: .2em; }
    </style>
</head>
<body class="bg-gray-50 text-gray-900 min-h-screen flex flex-col">
<x-site-header active="search" />

<main class="flex-1 w-full max-w-4xl mx-auto px-4 sm:px-6 py-8">
    <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">
        <i class="fas fa-search text-blue-600 me-2"></i>{{ __('Search the books') }}
    </h1>
    <p class="mt-1 text-sm text-gray-600">{{ __('Search the texts of books, their summaries, key points, translations and articles.') }}</p>

    {{-- النموذج --}}
    <form method="GET" action="{{ route('search') }}" role="search" class="mt-5 bg-white rounded-2xl ring-1 ring-stone-200 p-4 space-y-3"
          x-data="{ scope: @js($scope) }">
        <div class="flex gap-2">
            <div class="relative flex-1">
                <i class="fas fa-search absolute top-1/2 -translate-y-1/2 start-3 text-gray-400"></i>
                <input type="search" name="q" value="{{ $query }}" maxlength="100" required minlength="3" dir="auto" autofocus
                       placeholder="{{ __('Words to search for (3 letters or more each)') }}" aria-label="{{ __('Search') }}"
                       class="w-full {{ $field }} ps-10 py-2.5">
            </div>
            <button type="submit" class="shrink-0 px-5 rounded-lg bg-blue-600 text-white font-medium hover:bg-blue-700">{{ __('Search') }}</button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
            <label class="text-xs text-gray-500">{{ __('Search in') }}
                <select name="scope" x-model="scope" class="mt-1 w-full {{ $field }}">
                    <option value="all">{{ __('All books') }}</option>
                    <option value="category">{{ __('A category') }}</option>
                    @if ($book)
                        <option value="book">{{ __('This book') }}: {{ \Illuminate\Support\Str::limit($bookTitle, 40) }}</option>
                    @endif
                </select>
            </label>
            <label class="text-xs text-gray-500" x-show="scope === 'category'" x-cloak>{{ __('Category') }}
                <select name="category" class="mt-1 w-full {{ $field }}" :disabled="scope !== 'category'">
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->slug }}" @selected($category?->is($cat))>{{ $cat->name() }}</option>
                    @endforeach
                </select>
            </label>
            @if ($book)
                <input type="hidden" name="book" value="{{ $book->siteKey() }}" :disabled="scope !== 'book'">
            @endif
            <label class="text-xs text-gray-500">{{ __('Content') }}
                <select name="kind" class="mt-1 w-full {{ $field }}">
                    <option value="">{{ __('Everything') }}</option>
                    @foreach ($kinds as $value => $label)
                        <option value="{{ $value }}" @selected($kind === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-xs text-gray-500">{{ __('Language') }}
                <select name="language" class="mt-1 w-full {{ $field }}">
                    <option value="">{{ __('All languages') }}</option>
                    @foreach ($languages as $name => $native)
                        <option value="{{ $name }}" @selected($language === $name)>{{ $native }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <p class="text-xs text-gray-400">{{ __('Tip: put an exact phrase between quotation marks, e.g. "Hayy ibn Yaqzan".') }}</p>

        @if ($needsCaptcha)
            <x-recaptcha action="search" />
        @endif
    </form>

    @if ($error)
        <p class="mt-5 rounded-xl bg-red-50 ring-1 ring-red-200 p-4 text-sm text-red-700" role="alert">
            <i class="fas fa-exclamation-circle me-1"></i>{{ $error }}
        </p>
    @elseif ($notice)
        <p class="mt-5 rounded-xl bg-blue-50 ring-1 ring-blue-200 p-4 text-sm text-blue-800" role="status">
            <i class="fas fa-info-circle me-1"></i>{{ $notice }}
        </p>
    @endif

    {{-- النتائج --}}
    @if ($results)
        <p class="mt-6 text-sm text-gray-600" role="status">
            @if ($total)
                {{ trans_choice(':count result|:count results', $total, ['count' => $total]) }}
                @if ($scope === 'book') {{ __('in') }} «{{ $bookTitle }}» @endif
            @else
                {{ __('No results. Try other words, or widen the search to all books.') }}
            @endif
        </p>

        <div class="mt-4 space-y-4">
            @if ($scope === 'book')
                @foreach ($results as $match)
                    @include('search.match', ['match' => $match])
                @endforeach
            @else
                @foreach ($results as $group)
                    <section class="bg-white rounded-2xl ring-1 ring-stone-200 p-4 sm:p-5">
                        <header class="flex items-start gap-3">
                            @if ($group['cover'])
                                <a href="{{ $group['url'] }}" class="shrink-0">
                                    <x-book-cover :cover="$group['cover']" class="w-12 rounded-md shadow-sm" />
                                </a>
                            @endif
                            <div class="min-w-0 flex-1">
                                <h2 class="font-bold text-gray-900 leading-snug" dir="{{ $group['dir'] }}">
                                    <a href="{{ $group['url'] }}" class="hover:text-blue-700">{{ $group['title'] }}</a>
                                </h2>
                                @if ($group['more'])
                                    <a href="{{ route('search', array_filter(['q' => $query, 'scope' => 'book', 'book' => $group['book']->siteKey(), 'language' => $language, 'kind' => $kind])) }}"
                                       class="mt-1 inline-block text-xs text-blue-700 hover:underline">
                                        {{ __(':n more results in this book', ['n' => $group['more']]) }}<i class="fas fa-arrow-{{ $rtl ? 'left' : 'right' }} ms-1"></i>
                                    </a>
                                @endif
                            </div>
                        </header>
                        <div class="mt-3 space-y-3">
                            @foreach ($group['matches'] as $match)
                                @include('search.match', ['match' => $match, 'inGroup' => true])
                            @endforeach
                        </div>
                    </section>
                @endforeach
            @endif
        </div>

        <div class="mt-6">{{ $results->onEachSide(1)->links() }}</div>
    @endif
</main>

<x-site-footer />
</body>
</html>
