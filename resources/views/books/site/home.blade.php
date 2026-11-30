@extends('books.site.layout')

@php
    $first = $chapters->first();
    $hours = intdiv($stats['minutes'], 60);
    $readingTime = $hours > 0
        ? __(':h h :m min', ['h' => $hours, 'm' => $stats['minutes'] % 60])
        : __(':m min', ['m' => $stats['minutes']]);
@endphp

@section('content')
    <!-- رأس الكتاب -->
    <section class="bg-gradient-to-b from-white to-stone-50 border-b border-stone-200">
        <div class="max-w-4xl mx-auto px-4 py-12 sm:py-16 {{ $cover ? 'md:flex md:items-start md:gap-10' : '' }}" dir="{{ $contentDir }}">
            @if ($cover)
                {{-- الغلاف أول ما يُرى في الصفحة: يُحمَّل فورًا لا متأخرًا --}}
                <x-book-cover :cover="$cover" loading="eager" fetchpriority="high"
                              class="w-52 md:w-64 shrink-0 rounded-xl shadow-lg ring-1 ring-black/5 mx-auto md:mx-0 mb-8 md:mb-0" />
            @endif
            <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2 mb-5 text-xs">
                <span class="px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 font-medium">
                    <i class="fas fa-globe me-1"></i>{{ $site->nativeName($language) }}
                </span>
                @if ($book->fullTextPublic())
                    <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700">
                        <i class="fas fa-unlock me-1"></i>{{ $rights === 'licensed' ? __('Published with permission') : __('Public domain') }}
                    </span>
                @else
                    <span class="px-2.5 py-1 rounded-full bg-amber-50 text-amber-800" title="{{ __('Summaries and reviews only; the full text is protected by copyright.') }}">
                        <i class="fas fa-copyright me-1"></i>{{ __('Summaries and reviews') }}
                    </span>
                @endif
                @if ($privateView)
                    <span class="px-2.5 py-1 rounded-full bg-stone-800 text-white"><i class="fas fa-eye-slash me-1"></i>{{ __('Full text visible to you only') }}</span>
                @endif
                @if ($stats['languages'] > 1)
                    <span class="px-2.5 py-1 rounded-full bg-stone-100 text-stone-600">
                        {{ __('Available in :count languages', ['count' => $stats['languages']]) }}
                    </span>
                @endif
            </div>

            <h1 class="reader-heading text-3xl sm:text-5xl font-bold text-stone-900 leading-tight">
                {{ $bookTitle }}
                {{-- العنوان الفرعي جزء من العنوان (لمحركات البحث وقارئات الشاشة) بخط أصغر --}}
                @if ($info?->subtitle)
                    <span class="block mt-3 text-lg sm:text-2xl font-medium text-stone-500 leading-snug">{{ $info->subtitle }}</span>
                @endif
            </h1>

            @if ($info?->author)
                <p class="mt-4 text-lg text-stone-600">
                    <i class="fas fa-feather-alt me-2 text-stone-400"></i>{{ $info->author }}
                </p>
            @endif

            @if ($info?->book_summary)
                <div class="reader mt-8 text-stone-700">
                    {!! $site->render($info->book_summary) !!}
                </div>
            @endif

            @if ($first)
                <div class="mt-8 flex flex-wrap gap-3">
                    @if ($first->has_text)
                    <a href="{{ $site->url($book, $language, 'chapter', $first) }}"
                       class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-blue-600 text-white font-medium shadow-sm hover:bg-blue-700">
                        <i class="fas fa-book-reader"></i>{{ __('Start reading') }}
                    </a>
                    @endif
                    @if ($hasSummaries)
                        <a href="{{ $site->url($book, $language, 'summaries') }}"
                           class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-white text-stone-700 font-medium ring-1 ring-stone-300 hover:bg-stone-50">
                            <i class="fas fa-align-left"></i>{{ __('Read the summary') }}
                        </a>
                    @endif
                    @if ($hasKeyPoints)
                        <a href="{{ $site->url($book, $language, 'key_points') }}"
                           class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-white text-stone-700 font-medium ring-1 ring-stone-300 hover:bg-stone-50">
                            <i class="fas fa-list-check"></i>{{ __('Key points') }}
                        </a>
                    @endif
                    @if ($purchaseUrl)
                        <a href="{{ $purchaseUrl }}" target="_blank" rel="noopener sponsored"
                           class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-white text-stone-700 font-medium ring-1 ring-stone-300 hover:bg-stone-50">
                            <i class="fas fa-shopping-cart"></i>{{ __('Buy the book') }}
                        </a>
                    @endif
                </div>
            @endif

            <x-share-buttons :title="$seo->title" :url="$seo->canonical" :book="$book->slug ?: $book->book_identify" type="book" class="mt-6" />
            </div>
        </div>
    </section>

    <!-- إحصائيات -->
    <section class="max-w-4xl mx-auto px-4 -mt-px">
        <dl class="grid grid-cols-2 sm:grid-cols-4 gap-3 py-8">
            @foreach ([
                ['fa-layer-group', __('Chapters'), $stats['chapters']],
                ['fa-clock', __('Reading time'), $readingTime],
                ['fa-language', __('Languages'), $stats['languages']],
                ['fa-file-alt', __('Summaries'), $stats['summaries']],
            ] as [$icon, $label, $value])
                <div class="bg-white rounded-xl ring-1 ring-stone-200 p-4">
                    <dt class="text-xs text-stone-500"><i class="fas {{ $icon }} me-1.5 text-stone-400"></i>{{ $label }}</dt>
                    <dd class="mt-1 text-2xl font-semibold text-stone-900 tabular-nums">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
        {{-- تقييم الكتاب (للجميع، تقييم لكل جهاز) --}}
        <div class="-mt-2 mb-8 bg-white rounded-xl ring-1 ring-stone-200 px-4 py-3">
            <x-star-rating :book="$book" kind="book" :label="__('Rate this book')" />
        </div>
    </section>

    <!-- لمن هذا الكتاب؟ -->
    @if ($audience)
        <section id="audience" class="max-w-4xl mx-auto px-4 pb-10 scroll-mt-20">
            <div class="rounded-2xl bg-blue-50/60 ring-1 ring-blue-100 p-6 sm:p-8" dir="{{ $contentDir }}">
                <h2 class="text-xl font-bold text-stone-900 mb-3"><i class="fas fa-user-check me-2 text-blue-500"></i>{{ $audience->title ?: __('Who is this book for?') }}</h2>
                <div class="reader reader-body">{!! $site->render($audience->content) !!}</div>
            </div>
        </section>
    @endif

    <!-- ملخص الكتاب كاملًا (معالجة "ملف واحد مدمج") -->
    @if ($bookSummary)
        <section id="book-summary" class="max-w-4xl mx-auto px-4 pb-10 scroll-mt-20">
            <h2 class="text-xl font-bold text-stone-900 mb-4">{{ __('Book summary') }}</h2>
            <div class="reader reader-body bg-amber-50/60 ring-1 ring-amber-200/70 rounded-2xl p-6 sm:p-8" dir="{{ $contentDir }}">
                {!! $site->render($bookSummary->summarized_text) !!}
            </div>
        </section>
    @endif

    <!-- الفهرس -->
    <section id="contents" class="max-w-4xl mx-auto px-4 pb-12 scroll-mt-20">
        <h2 class="text-xl font-bold text-stone-900 mb-4">{{ __('Contents') }}</h2>

        <ol class="bg-white rounded-2xl ring-1 ring-stone-200 divide-y divide-stone-100 overflow-hidden">
            @foreach ($chapters as $chapter)
                <li class="flex items-stretch">
                    <a href="{{ $site->entryUrl($book, $language, $chapter) }}"
                       class="group flex-1 min-w-0 flex gap-4 p-4 sm:p-5 hover:bg-stone-50">
                        <span class="shrink-0 w-9 h-9 grid place-items-center rounded-full bg-stone-100 text-sm font-semibold text-stone-600 tabular-nums group-hover:bg-blue-600 group-hover:text-white">
                            {{ $loop->iteration }}
                        </span>
                        <span class="min-w-0 flex-1" dir="{{ $contentDir }}">
                            <span class="block font-semibold text-stone-900 group-hover:text-blue-700">{{ $chapter->title }}</span>
                            <span class="block mt-1 text-sm text-stone-500 leading-relaxed line-clamp-2">
                                {{ $site->excerpt($chapter->summary ?? $chapter->body, 220) }}
                            </span>
                        </span>
                        <span class="hidden sm:flex shrink-0 items-center gap-3 text-xs text-stone-400">
                            @if ($chapter->summary)
                                <i class="fas fa-align-left" title="{{ __('Has summary') }}"></i>
                            @endif
                            <span class="tabular-nums">{{ __(':m min', ['m' => max(1, (int) ceil($chapter->words / 200))]) }}</span>
                        </span>
                    </a>
                    @can('manage-books')
                        <a href="{{ route('book-outputs.show', ['bookIdentify' => $book->book_identify, 'file' => $chapter->file]) }}"
                           class="shrink-0 w-12 grid place-items-center text-stone-300 hover:text-red-600 hover:bg-red-50" title="{{ __('Manage chapter') }}" aria-label="{{ __('Manage chapter') }}">
                            <i class="fas fa-tools"></i>
                        </a>
                    @endcan
                </li>
            @endforeach
        </ol>
    </section>

    <!-- المقالات -->
    @if ($articles->isNotEmpty())
        <section id="articles" class="max-w-4xl mx-auto px-4 pb-16 scroll-mt-20">
            <h2 class="text-xl font-bold text-stone-900 mb-4">{{ __('Articles about this book') }}</h2>
            <div class="grid sm:grid-cols-2 gap-4">
                @foreach ($articles as $article)
                    <a href="{{ $site->url($book, $language, 'article', $article) }}"
                       dir="{{ $contentDir }}"
                       class="group block bg-white rounded-2xl ring-1 ring-stone-200 p-5 hover:ring-blue-300 hover:shadow-sm">
                        <span class="text-xs text-blue-700 font-medium"><i class="fas fa-newspaper me-1"></i>{{ __('Article') }}</span>
                        <h3 class="mt-2 font-semibold text-stone-900 group-hover:text-blue-700">{{ $article->title }}</h3>
                        <p class="mt-2 text-sm text-stone-500 leading-relaxed line-clamp-3">{{ $site->excerpt($article->article_content, 200) }}</p>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <!-- تعليقات القراء -->
    <x-book-comments :book="$book" :language="$language" class="max-w-4xl mx-auto px-4 pb-16" />
@endsection
