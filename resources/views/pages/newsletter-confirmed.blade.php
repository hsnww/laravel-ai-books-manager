{{-- بعد الضغط على رابط التأكيد في البريد --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Subscription confirmed') }} · {{ \App\Support\Site::name() }}</title>
    @include('partials.fonts')
    @include('partials.analytics')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="book-site bg-stone-50 text-stone-800 antialiased min-h-screen flex flex-col">

<x-site-header />

<main class="flex-1 w-full max-w-xl mx-auto px-4 py-16 text-center">
    <div class="mx-auto w-16 h-16 grid place-items-center rounded-full bg-green-100 text-green-700 text-3xl">
        <i class="fas fa-check"></i>
    </div>
    <h1 class="mt-6 text-3xl font-bold text-stone-900">{{ __('Subscription confirmed') }}</h1>
    <p class="mt-3 text-stone-600">{{ __('You will receive the :site newsletter in :language. You can unsubscribe at any time from the link at the bottom of every email.', ['site' => \App\Support\Site::name(), 'language' => $languageName]) }}</p>
    <a href="{{ route('books.index') }}" class="mt-8 inline-flex items-center gap-2 rounded-lg bg-amber-600 px-5 py-2.5 font-semibold text-white hover:bg-amber-700">
        <i class="fas fa-book-open"></i>{{ __('Browse the library') }}
    </a>
</main>

<x-site-footer />
</body>
</html>
