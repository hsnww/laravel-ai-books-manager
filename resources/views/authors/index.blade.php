<!DOCTYPE html>
{{-- فهرس المؤلفين بلغة الواجهة: مجمّعون بالحرف الأول، مع تصفية فورية بالاسم --}}
<html lang="{{ $seo->lang }}" dir="{{ \App\Helpers\LanguageHelper::getTextDirection() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $seo->title }}</title>
    <meta name="description" content="{{ $seo->description }}">
    <link rel="canonical" href="{{ $seo->canonical }}">
    <meta property="og:site_name" content="{{ \App\Support\Site::name() }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $seo->title }}">
    <meta property="og:description" content="{{ $seo->description }}">
    <meta property="og:url" content="{{ $seo->canonical }}">
    @foreach ($seo->schema as $schema)
        <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @endforeach

    @include('partials.fonts')
    @include('partials.analytics')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50 text-gray-900">
    <x-site-header active="authors" />

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8" x-data="{ q: '' }">
        <nav class="text-sm text-gray-500 mb-6" aria-label="{{ __('Breadcrumb') }}">
            <a href="{{ route('books.index') }}" class="hover:text-blue-700">{{ __('Library') }}</a>
            <span class="mx-1.5" aria-hidden="true">/</span>
            <span>{{ __('Authors') }}</span>
        </nav>

        <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl sm:text-4xl font-bold text-stone-900">{{ __('Authors') }}</h1>
                <p class="mt-2 text-stone-600">{{ __(':count authors and translators', ['count' => number_format($authors->count())]) }}</p>
            </div>
            @if ($authors->count() > 12)
                <label class="w-full sm:w-72">
                    <span class="sr-only">{{ __('Search authors') }}</span>
                    <input type="search" x-model="q" placeholder="{{ __('Search authors') }}"
                           class="w-full rounded-full border-stone-300 focus:border-blue-500 focus:ring-blue-500 px-4">
                </label>
            @endif
        </header>

        @if ($groups->count() > 1)
            <nav class="mb-8 flex flex-wrap gap-1.5" aria-label="{{ __('Letters') }}" x-show="q === ''">
                @foreach ($groups->keys() as $letter)
                    <a href="#letter-{{ $loop->index }}" class="min-w-9 h-9 px-2 grid place-items-center rounded-lg bg-white ring-1 ring-stone-200 text-stone-700 hover:bg-blue-50 hover:text-blue-700">{{ $letter }}</a>
                @endforeach
            </nav>
        @endif

        @forelse ($groups as $letter => $items)
            <section id="letter-{{ $loop->index }}" class="mb-8 scroll-mt-20"
                     x-show="q === '' || {{ \Illuminate\Support\Js::from($items->pluck('name')->implode('|')) }}.toLowerCase().includes(q.toLowerCase())">
                <h2 class="text-xl font-bold text-stone-800 mb-3 pb-2 border-b border-stone-200" x-show="q === ''">{{ $letter }}</h2>
                <ul class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    @foreach ($items as $author)
                        <li x-show="q === '' || {{ \Illuminate\Support\Js::from(mb_strtolower($author->name)) }}.includes(q.toLowerCase())">
                            <a href="{{ $author->url }}" class="block h-full bg-white rounded-xl ring-1 ring-stone-200 p-4 hover:ring-blue-300 hover:shadow-sm transition">
                                <span class="block font-semibold text-stone-900">{{ $author->name }}</span>
                                @if ($author->lifespan || $author->nationality)
                                    <span class="block mt-1 text-sm text-stone-500">{{ collect([$author->lifespan, $author->nationality])->filter()->implode(' · ') }}</span>
                                @endif
                                <span class="block mt-2 text-sm text-blue-700">
                                    {{ collect([
                                        $author->books ? __('Books: :count', ['count' => $author->books]) : null,
                                        $author->translations ? __('Translations: :count', ['count' => $author->translations]) : null,
                                    ])->filter()->implode(' · ') }}
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <p class="text-gray-500">{{ __('No authors yet.') }}</p>
        @endforelse
    </main>

    <x-site-footer />
</body>
</html>
