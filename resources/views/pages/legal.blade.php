{{-- قالب الصفحات القانونية: عنوان، تاريخ التحديث، فهرس الأقسام، ثم المحتوى --}}
@php
    $rtl = app()->getLocale() === 'ar';
    $email = config('site.contact_email');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ \App\Support\Site::name() }}</title>
    <meta name="description" content="@yield('description')">
    <link rel="canonical" href="{{ url()->current() }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|ibm-plex-sans-arabic:400,500,600,700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="book-site bg-stone-50 text-stone-800 antialiased min-h-screen flex flex-col">

<x-site-header />

<main class="flex-1 w-full max-w-3xl mx-auto px-4 py-10">
    <header>
        <p class="text-sm text-stone-500"><i class="fas @yield('icon') me-1.5"></i>{{ \App\Support\Site::name() }}</p>
        <h1 class="mt-2 text-3xl sm:text-4xl font-bold text-stone-900">@yield('title')</h1>
        <p class="mt-3 text-sm text-stone-500">{{ __('Last updated: :date', ['date' => config('site.policies_updated')]) }}</p>
    </header>

    <article class="reader reader-body mt-8 bg-white rounded-2xl ring-1 ring-stone-200 p-6 sm:p-10 leading-loose
                    [&_h2]:text-xl [&_h2]:font-bold [&_h2]:text-stone-900 [&_h2]:mt-10 [&_h2]:mb-3 [&_h2:first-child]:mt-0
                    [&_ul]:list-disc [&_ul]:ps-6 [&_ul]:space-y-1.5 [&_p]:mb-3">
        @yield('content')

        <h2 id="contact">{{ __('Contact us') }}</h2>
        @if ($email)
            <p>{{ __('For any question about this page, or to exercise your rights, write to:') }}
                <a href="mailto:{{ $email }}" class="text-blue-700 underline" dir="ltr">{{ $email }}</a></p>
        @else
            <p>{{ __('For any question about this page, contact the site administration.') }}</p>
        @endif
    </article>

    <nav class="mt-6 flex flex-wrap gap-3 text-sm">
        <a href="{{ route('privacy') }}" class="text-blue-700 hover:underline"><i class="fas fa-user-shield me-1"></i>{{ __('Privacy policy') }}</a>
        <a href="{{ route('terms') }}" class="text-blue-700 hover:underline"><i class="fas fa-file-contract me-1"></i>{{ __('Terms of use') }}</a>
        <a href="{{ route('terms') }}#copyright" class="text-blue-700 hover:underline"><i class="fas fa-flag me-1"></i>{{ __('Report a copyright infringement') }}</a>
    </nav>
</main>

<x-site-footer />
</body>
</html>
