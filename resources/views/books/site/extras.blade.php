{{--
    دليل القراءة أو مصطلحات الكتاب: ما كُتب عن الكتاب كله أولًا، ثم ما كُتب لفصول محددة.
    $type: reading_guide | glossary
--}}
@extends('books.site.layout')

@php $icon = $type === 'reading_guide' ? 'fa-comments' : 'fa-spell-check'; @endphp

@section('content')
<div class="max-w-3xl mx-auto px-4 py-10">
    @include('books.site.partials.breadcrumbs', ['trail' => [[$heading, null]]])

    <header class="mt-6" dir="{{ $contentDir }}">
        <p class="text-sm text-stone-500">
            <i class="fas {{ $icon }} me-1.5"></i>{{ $type === 'reading_guide' ? __('For readers, book clubs and teachers') : __('Terms, names and concepts explained') }}
        </p>
        <h1 class="reader-heading mt-2 text-3xl sm:text-4xl font-bold text-stone-900 leading-tight">{{ $heading }}</h1>
    </header>

    <div class="mt-8 space-y-6">
        @foreach ($entries as $entry)
            <section class="bg-white rounded-2xl ring-1 ring-stone-200 p-6 sm:p-8" dir="{{ $contentDir }}">
                @if ($entry->scope)
                    <p class="text-xs font-medium text-blue-700 mb-1"><i class="fas fa-bookmark me-1"></i>{{ $entry->scope }}</p>
                @endif
                @if ($entry->title && $entries->count() > 1)
                    <h2 class="reader-heading text-xl font-bold text-stone-900 mb-3">{{ $entry->title }}</h2>
                @endif
                <div class="reader reader-body">{!! $entry->html !!}</div>
            </section>
        @endforeach
    </div>

    @include('books.site.partials.rights')
</div>
@endsection
