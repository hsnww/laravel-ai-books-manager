{{-- الملف الشخصي بقالب الموقع (الرأس والتذييل الموحّدان) بدل قالب Breeze الافتراضي؛ النماذج الثلاثة كما هي --}}
@php $rtl = app()->getLocale() === 'ar'; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Profile') }} · {{ \App\Support\Site::name() }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|ibm-plex-sans-arabic:400,500,600,700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="book-site bg-stone-50 text-stone-800 antialiased min-h-screen flex flex-col">

<x-site-header />

<main class="flex-1 w-full max-w-3xl mx-auto px-4 sm:px-6 py-8 space-y-6">
    <header class="flex items-center gap-4">
        <span class="w-14 h-14 grid place-items-center rounded-full bg-blue-600 text-white text-2xl font-bold shrink-0">
            {{ mb_substr(auth()->user()->name, 0, 1) }}
        </span>
        <div class="min-w-0">
            <p class="text-sm text-stone-500"><i class="fas fa-user me-1"></i>{{ __('Profile') }}</p>
            <h1 class="text-2xl font-bold text-stone-900 truncate">{{ auth()->user()->name }}</h1>
            <p class="text-sm text-stone-500 truncate" dir="ltr">{{ auth()->user()->email }}</p>
        </div>
    </header>

    <section class="bg-white rounded-2xl ring-1 ring-stone-200 p-6 sm:p-8">
        @include('profile.partials.update-profile-information-form')
    </section>

    <section class="bg-white rounded-2xl ring-1 ring-stone-200 p-6 sm:p-8">
        @include('profile.partials.update-password-form')
    </section>

    {{-- حذف الحساب: منطقة خطر مميزة --}}
    <section class="bg-white rounded-2xl ring-1 ring-red-200 p-6 sm:p-8">
        @include('profile.partials.delete-user-form')
    </section>
</main>

<x-site-footer />
</body>
</html>
