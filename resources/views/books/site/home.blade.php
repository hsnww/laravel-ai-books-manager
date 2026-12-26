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
                {{-- لغة الكتاب الأصلية، أيًا كانت (الروسية، الصينية...) --}}
                @if ($originalLanguage = $book->originalLanguageName())
                    <span class="px-2.5 py-1 rounded-full bg-stone-100 text-stone-700">
                        <i class="fas fa-feather-alt me-1 text-stone-400"></i>{{ __('Originally in :language', ['language' => $originalLanguage]) }}
                    </span>
                @endif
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

            @php
                $linkedPeople = $book->people;
                $bookListed = $book->isListed();
            @endphp
            @if ($linkedPeople->isNotEmpty())
                {{-- المؤلفون والمترجمون المربوطون: أسماؤهم بلغة الصفحة وروابط صفحاتهم --}}
                <p class="mt-4 text-lg text-stone-600">
                    <i class="fas fa-feather-alt me-2 text-stone-400"></i>
                    @foreach ($linkedPeople->where('pivot.role', 'author') as $a)
                        <a href="{{ $a->linkFrom($language, $bookListed) }}" class="hover:text-blue-700 hover:underline">{{ $a->name($language) }}</a>@if (! $loop->last)، @endif
                    @endforeach
                    @if (($translators = $linkedPeople->where('pivot.role', 'translator'))->isNotEmpty())
                        <span class="block mt-1 text-base text-stone-500">{{ __('Translated by') }}
                            @foreach ($translators as $t)
                                <a href="{{ $t->linkFrom($language, $bookListed) }}" class="hover:text-blue-700 hover:underline">{{ $t->name($language) }}</a>@if (! $loop->last)، @endif
                            @endforeach
                        </span>
                    @endif
                </p>
            @elseif ($info?->author)
                <p class="mt-4 text-lg text-stone-600">
                    <i class="fas fa-feather-alt me-2 text-stone-400"></i>{{ $info->author }}
                </p>
            @endif

            {{-- كتاب من عدة أجزاء: روابط الأجزاء كلها، والجزء الحالي مميز --}}
            @php $volumes = $book->volumes(); @endphp
            @if ($volumes->count() > 1)
                <nav class="mt-6" aria-label="{{ __('Volumes of this book') }}">
                    <p class="text-sm font-semibold text-stone-700 mb-2">
                        <i class="fas fa-layer-group me-1.5 text-stone-400"></i>{{ __('This book has :n volumes', ['n' => $volumes->count()]) }}
                    </p>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($volumes as $volume)
                            @if ($volume->is($book))
                                <span class="min-w-9 px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm font-medium text-center" aria-current="page">{{ $volume->volume_number ?: $loop->iteration }}</span>
                            @else
                                <a href="{{ route('books.show', $volume->siteKey()) }}" title="{{ __('Volume :n', ['n' => $volume->volume_number ?: $loop->iteration]) }}"
                                   class="min-w-9 px-3 py-1.5 rounded-lg bg-white ring-1 ring-stone-200 text-stone-700 text-sm text-center hover:bg-blue-50 hover:text-blue-700">{{ $volume->volume_number ?: $loop->iteration }}</a>
                            @endif
                        @endforeach
                    </div>
                </nav>
            @endif

            @if ($info?->book_summary)
                <div class="reader mt-8 text-stone-700">
                    {!! $site->render($info->book_summary) !!}
                </div>
            @endif

            @if ($first)
                <div class="mt-8 flex flex-wrap gap-3">
                    {{-- آخر فصل فتحه القارئ (من متصفحه) --}}
                    <x-reading-mark :book="$book" :language="$language" />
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
        <section id="audience" class="max-w-4xl mx-auto px-4 pb-10 scroll-mt-32 md:scroll-mt-20">
            <div class="rounded-2xl bg-blue-50/60 ring-1 ring-blue-100 p-6 sm:p-8" dir="{{ $contentDir }}">
                <h2 class="text-xl font-bold text-stone-900 mb-3"><i class="fas fa-user-check me-2 text-blue-500"></i>{{ $audience->title ?: __('Who is this book for?') }}</h2>
                <div class="reader reader-body">{!! $site->render($audience->content) !!}</div>
            </div>
        </section>
    @endif

    <!-- ملخص الكتاب كاملًا (معالجة "ملف واحد مدمج") -->
    @if ($bookSummary)
        <section id="book-summary" class="max-w-4xl mx-auto px-4 pb-10 scroll-mt-32 md:scroll-mt-20">
            <h2 class="text-xl font-bold text-stone-900 mb-4">{{ __('Book summary') }}</h2>
            <div class="reader reader-body bg-amber-50/60 ring-1 ring-amber-200/70 rounded-2xl p-6 sm:p-8" dir="{{ $contentDir }}">
                {!! $site->render($bookSummary->summarized_text) !!}
            </div>
        </section>
    @endif

    <!-- الفهرس: عناوين فقط، وما بعد أول ستة فصول مطوي (يبقى في الصفحة لمحركات البحث، ويعمل بلا JavaScript).
         التنقل الكامل بين الفصول في درج الفهرس بصفحة القراءة. -->
    @php
        $tocOpen = 10; // ما دونه يُعرض كله
        $tocFirst = $chapters->count() > $tocOpen ? 6 : $chapters->count();
    @endphp
    <section id="contents" class="max-w-4xl mx-auto px-4 pb-12 scroll-mt-32 md:scroll-mt-20">
        <h2 class="text-xl font-bold text-stone-900 mb-4">
            {{ __('Contents') }} <span class="text-sm font-normal text-stone-500 tabular-nums">({{ $chapters->count() }})</span>
        </h2>

        <div class="bg-white rounded-2xl ring-1 ring-stone-200 overflow-hidden">
            <ol class="divide-y divide-stone-100">
                @foreach ($chapters->take($tocFirst) as $chapter)
                    @include('books.site.partials.toc-row', ['n' => $loop->iteration])
                @endforeach
            </ol>
            @if ($chapters->count() > $tocFirst)
                <details class="group border-t border-stone-100">
                    <summary class="list-none [&::-webkit-details-marker]:hidden cursor-pointer select-none flex items-center justify-center gap-2 px-4 py-3 text-sm font-medium text-blue-700 hover:bg-blue-50">
                        <span class="group-open:hidden">{{ __('Show the full contents (:n)', ['n' => $chapters->count()]) }}</span>
                        <span class="hidden group-open:inline">{{ __('Show less') }}</span>
                        <i class="fas fa-chevron-down text-xs transition-transform group-open:rotate-180"></i>
                    </summary>
                    <ol class="divide-y divide-stone-100 border-t border-stone-100" start="{{ $tocFirst + 1 }}">
                        @foreach ($chapters->slice($tocFirst) as $chapter)
                            @include('books.site.partials.toc-row', ['n' => $tocFirst + $loop->iteration])
                        @endforeach
                    </ol>
                </details>
            @endif
        </div>
    </section>

    <!-- المقالات -->
    @if ($articles->isNotEmpty())
        <section id="articles" class="max-w-4xl mx-auto px-4 pb-16 scroll-mt-32 md:scroll-mt-20">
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
