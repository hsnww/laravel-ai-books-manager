<!DOCTYPE html>
{{-- لغة الواجهة (العربية أو الإنجليزية) تحدد اتجاه الصفحة، ولغة المحتوى تحدد اتجاه الاسم والنبذة --}}
<html lang="{{ $seo->lang }}" dir="{{ \App\Helpers\LanguageHelper::getTextDirection() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $seo->title }}</title>
    <meta name="description" content="{{ $seo->description }}">
    <meta name="robots" content="{{ $seo->robots }}">
    <link rel="canonical" href="{{ $seo->canonical }}">
    @foreach ($seo->alternates as $code => $href)
        <link rel="alternate" hreflang="{{ $code }}" href="{{ $href }}">
    @endforeach
    @if ($seo->alternates && $seo->xDefault)
        <link rel="alternate" hreflang="x-default" href="{{ $seo->xDefault }}">
    @endif
    <meta property="og:site_name" content="{{ \App\Support\Site::name() }}">
    <meta property="og:type" content="profile">
    <meta property="og:title" content="{{ $seo->title }}">
    <meta property="og:description" content="{{ $seo->description }}">
    <meta property="og:url" content="{{ $seo->canonical }}">
    <meta name="twitter:card" content="summary">
    @foreach ($seo->schema as $schema)
        <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @endforeach

    @include('partials.fonts', ['readingDir' => $direction])
    @include('partials.analytics')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50 text-gray-900">
    <x-site-header active="authors" />

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <nav class="text-sm text-gray-500 mb-6" aria-label="{{ __('Breadcrumb') }}">
            <a href="{{ route('books.index') }}" class="hover:text-blue-700">{{ __('Library') }}</a>
            <span class="mx-1.5" aria-hidden="true">/</span>
            <a href="{{ route('authors.index') }}" class="hover:text-blue-700">{{ __('Authors') }}</a>
            <span class="mx-1.5" aria-hidden="true">/</span>
            <span dir="{{ $direction }}">{{ $name }}</span>
        </nav>

        <article class="bg-white rounded-2xl ring-1 ring-stone-200 p-6 sm:p-8 mb-8">
            <header dir="{{ $direction }}">
                <h1 class="text-3xl sm:text-4xl font-bold text-stone-900 leading-tight">{{ $name }}</h1>
                @if ($lifespan || $nationality)
                    <p class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-stone-600">
                        @if ($lifespan)
                            <span><i class="fas fa-calendar-alt me-1.5 text-stone-400"></i>{{ $lifespan }}@if ($hijri) <span class="text-stone-500">({{ $hijri }} {{ __('AH') }})</span>@endif</span>
                        @endif
                        @if ($nationality)
                            <span><i class="fas fa-globe me-1.5 text-stone-400"></i>{{ $nationality }}</span>
                        @endif
                        @if ($author->language)
                            <span><i class="fas fa-feather-alt me-1.5 text-stone-400"></i>{{ __('Wrote in :language', ['language' => $site->nativeName($author->language)]) }}</span>
                        @endif
                    </p>
                @endif
            </header>

            @if ($bio)
                <div class="mt-6 text-lg leading-relaxed text-stone-700 space-y-4 max-w-3xl" dir="{{ $direction }}">
                    @foreach (preg_split('/\n\s*\n/u', trim($bio)) as $paragraph)
                        <p>{{ $paragraph }}</p>
                    @endforeach
                </div>
            @endif

            @if ($languages->count() > 1)
                <nav class="mt-6 flex flex-wrap gap-2 text-sm" aria-label="{{ __('Languages') }}">
                    @foreach ($languages as $l)
                        <a href="{{ $l->url }}" @if ($l->current) aria-current="page" @endif
                           class="px-3 py-1 rounded-full ring-1 {{ $l->current ? 'bg-blue-600 ring-blue-600 text-white' : 'bg-white ring-gray-200 text-gray-700 hover:bg-gray-50' }}">{{ $l->name }}</a>
                    @endforeach
                </nav>
            @endif

            @can('manage-books')
                <p class="mt-6 text-sm">
                    <a href="{{ \App\Filament\Resources\AuthorResource::getUrl('edit', ['record' => $author]) }}" class="text-blue-700 hover:underline">
                        <i class="fas fa-pen me-1"></i>{{ __('Edit the author') }}</a>
                </p>
            @endcan
        </article>

        @forelse ($groups as $group)
            <section class="mb-10">
                <h2 class="text-2xl font-bold text-gray-900 mb-4">{{ $group->label }}</h2>
                @if ($otherLanguage)
                    <p class="text-sm text-gray-500 mb-4">{{ __('Not available in this language yet; these are the available languages of the books.') }}</p>
                @endif
                <x-books-grid default="grid" key="author-{{ $loop->index }}">
                    @foreach ($group->cards as $card)
                        <x-book-card :card="$card" :eager="$loop->parent->first && $loop->index < 2" />
                    @endforeach
                </x-books-grid>
            </section>
        @empty
            <p class="text-gray-500">{{ __('No books by this author are available yet.') }}</p>
        @endforelse
    </main>

    <x-site-footer />
</body>
</html>
