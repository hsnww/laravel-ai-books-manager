@extends('books.site.layout')

@section('title', $article->title)
@section('description', $site->excerpt($article->article_content, 160))

@section('content')
<article class="max-w-3xl mx-auto px-4 py-10">
    <a href="{{ route('books.site.home', [$book->book_identify, $lang]) }}#articles"
       class="text-sm text-stone-500 hover:text-stone-800">
        <i class="fas fa-arrow-{{ app()->getLocale() === 'ar' ? 'right' : 'left' }} me-1.5"></i>{{ __('Back to book home') }}
    </a>

    <header class="mt-6" dir="{{ $contentDir }}">
        <p class="text-sm text-blue-700 font-medium"><i class="fas fa-newspaper me-1.5"></i>{{ __('Article') }}</p>
        <h1 class="reader-heading mt-2 text-3xl sm:text-4xl font-bold text-stone-900 leading-tight">{{ $article->title }}</h1>
        <p class="mt-3 text-sm text-stone-500 tabular-nums">
            <i class="far fa-clock me-1"></i>{{ __(':m min', ['m' => max(1, (int) ceil($article->word_count / 200))]) }}
        </p>
    </header>

    <div class="reader reader-body mt-8" dir="{{ $contentDir }}">
        {!! $articleHtml !!}
    </div>
</article>
@endsection
