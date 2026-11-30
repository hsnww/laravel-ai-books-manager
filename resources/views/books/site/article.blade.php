@extends('books.site.layout')

@section('content')
<article class="max-w-3xl mx-auto px-4 py-10">
    @include('books.site.partials.breadcrumbs', ['trail' => [[__('Articles'), $site->url($book, $language, 'articles')], [$article->title, null]]])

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

    <x-share-buttons :title="$seo->title" :url="$seo->canonical" :book="$book->slug ?: $book->book_identify" type="article" class="mt-8" />

    @include('books.site.partials.rights')
</article>
@endsection
