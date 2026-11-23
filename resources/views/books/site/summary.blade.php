@extends('books.site.layout')

@section('title', __('Book summary'))

@section('content')
<div class="max-w-3xl mx-auto px-4 py-10">
    <header dir="{{ $contentDir }}">
        <p class="text-sm text-stone-500"><i class="fas fa-align-left me-1.5"></i>{{ __('Book summary') }}</p>
        <h1 class="reader-heading mt-2 text-3xl sm:text-4xl font-bold text-stone-900 leading-tight">{{ $bookTitle }}</h1>
        @if ($chapters->isNotEmpty())
            <p class="mt-3 text-stone-600">{{ __('A chapter-by-chapter summary. Open any chapter to read the full text.') }}</p>
        @endif
    </header>

    {{-- ملخص الكتاب كاملًا (معالجة "ملف واحد مدمج") --}}
    @if ($bookSummaryHtml)
        <section class="mt-8 reader reader-body bg-amber-50/60 ring-1 ring-amber-200/70 rounded-2xl p-6 sm:p-8" dir="{{ $contentDir }}">
            {!! $bookSummaryHtml !!}
        </section>
    @endif

    <!-- قفز سريع -->
    <nav class="mt-8 flex flex-wrap gap-2" aria-label="{{ __('Chapters') }}" @if ($chapters->isEmpty()) hidden @endif>
        @foreach ($chapters as $c)
            <a href="#ch-{{ $c->number }}" class="w-9 h-9 grid place-items-center rounded-lg bg-white ring-1 ring-stone-200 text-sm tabular-nums text-stone-600 hover:ring-blue-300 hover:text-blue-700">{{ $loop->iteration }}</a>
        @endforeach
    </nav>

    <div class="mt-10 space-y-6">
        @foreach ($chapters as $c)
            <section id="ch-{{ $c->number }}" class="scroll-mt-24 bg-white rounded-2xl ring-1 ring-stone-200 p-6 sm:p-8" dir="{{ $contentDir }}">
                <div class="flex items-start gap-3">
                    <span class="shrink-0 w-8 h-8 grid place-items-center rounded-full bg-stone-100 text-sm font-semibold text-stone-600 tabular-nums">{{ $loop->iteration }}</span>
                    <h2 class="reader-heading text-xl font-bold text-stone-900 leading-snug pt-0.5">{{ $c->title }}</h2>
                </div>
                <div class="reader reader-body mt-4">
                    {!! $site->render($c->summary) !!}
                </div>
                <a href="{{ route('books.site.chapter', [$book->book_identify, $lang, $c->number]) }}"
                   class="mt-4 inline-flex items-center gap-1.5 text-sm font-medium text-blue-700 hover:text-blue-900">
                    {{ __('Read the full chapter') }}
                    <i class="fas fa-arrow-{{ app()->getLocale() === 'ar' ? 'left' : 'right' }} text-xs"></i>
                </a>
            </section>
        @endforeach
    </div>
</div>
@endsection
