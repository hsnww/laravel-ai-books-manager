@extends('books.site.layout')

@section('title', __('Book home'))
@section('description', $site->excerpt($info?->book_summary, 160))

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
        <div class="max-w-4xl mx-auto px-4 py-12 sm:py-16" dir="{{ $contentDir }}">
            <div class="flex flex-wrap items-center gap-2 mb-5 text-xs">
                <span class="px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 font-medium">
                    <i class="fas fa-globe me-1"></i>{{ $site->nativeName($language) }}
                </span>
                @if ($stats['languages'] > 1)
                    <span class="px-2.5 py-1 rounded-full bg-stone-100 text-stone-600">
                        {{ __('Available in :count languages', ['count' => $stats['languages']]) }}
                    </span>
                @endif
            </div>

            <h1 class="reader-heading text-3xl sm:text-5xl font-bold text-stone-900 leading-tight">{{ $bookTitle }}</h1>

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
                    <a href="{{ route('books.site.chapter', [$book->book_identify, $lang, $first->number]) }}"
                       class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-blue-600 text-white font-medium shadow-sm hover:bg-blue-700">
                        <i class="fas fa-book-reader"></i>{{ __('Start reading') }}
                    </a>
                    @if ($hasSummaries)
                        <a href="{{ route('books.site.summary', [$book->book_identify, $lang]) }}"
                           class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-white text-stone-700 font-medium ring-1 ring-stone-300 hover:bg-stone-50">
                            <i class="fas fa-align-left"></i>{{ __('Read the summary') }}
                        </a>
                    @endif
                </div>
            @endif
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
    </section>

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
                <li>
                    <a href="{{ route('books.site.chapter', [$book->book_identify, $lang, $chapter->number]) }}"
                       class="group flex gap-4 p-4 sm:p-5 hover:bg-stone-50">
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
                    <a href="{{ route('books.site.article', [$book->book_identify, $lang, $article->id]) }}"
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
@endsection
