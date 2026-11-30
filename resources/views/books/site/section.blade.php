{{--
    فهرس نوع عرض: قائمة عناوين تفتح كل عنصر في صفحته.
    $kind: summary | key_point | article ، $items: [label, title, excerpt, url]
--}}
@extends('books.site.layout')

@php
    $icon = ['summary' => 'fa-align-left', 'key_point' => 'fa-list-check', 'article' => 'fa-newspaper'][$kind];
    $uiRtl = app()->getLocale() === 'ar';
@endphp

@section('content')
<div class="max-w-4xl mx-auto px-4 py-10">
    @include('books.site.partials.breadcrumbs', ['trail' => [[$heading, null]]])

    <header class="mt-6" dir="{{ $contentDir }}">
        <p class="text-sm text-stone-500"><i class="fas {{ $icon }} me-1.5"></i>{{ __('Count: :count', ['count' => $items->count()]) }}</p>
        <h1 class="reader-heading mt-2 text-3xl sm:text-4xl font-bold text-stone-900 leading-tight">{{ $heading }}</h1>
        @if ($intro)
            <p class="mt-3 text-stone-600">{{ $intro }}</p>
        @endif
    </header>

    @if ($items->isNotEmpty())
        <ol class="mt-8 bg-white rounded-2xl ring-1 ring-stone-200 divide-y divide-stone-100 overflow-hidden">
            @foreach ($items as $item)
                <li>
                    <a href="{{ $item->url }}" class="group flex gap-4 p-4 sm:p-5 hover:bg-stone-50">
                        <span class="shrink-0 w-9 h-9 grid place-items-center rounded-full bg-stone-100 text-sm font-semibold text-stone-600 tabular-nums group-hover:bg-blue-600 group-hover:text-white">
                            {{ $loop->iteration }}
                        </span>
                        <span class="min-w-0 flex-1" dir="{{ $contentDir }}">
                            <h2 class="font-semibold text-stone-900 group-hover:text-blue-700">{{ $item->title }}</h2>
                            @if ($item->excerpt)
                                <span class="block mt-1 text-sm text-stone-500 leading-relaxed line-clamp-2">{{ $item->excerpt }}</span>
                            @endif
                        </span>
                        <i class="fas fa-chevron-{{ $uiRtl ? 'left' : 'right' }} self-center text-xs text-stone-300 group-hover:text-blue-600"></i>
                    </a>
                </li>
            @endforeach
        </ol>
    @endif

    @include('books.site.partials.rights')

    {{-- نظرة عامة على الكتاب كاملًا (ملف مدمج) --}}
    @if ($overviewHtml)
        <section class="mt-10 reader reader-body bg-amber-50/60 ring-1 ring-amber-200/70 rounded-2xl p-6 sm:p-8" dir="{{ $contentDir }}">
            <h2 class="!mt-0">{{ __('The whole book') }}</h2>
            {!! $overviewHtml !!}
        </section>
    @endif
</div>
@endsection
