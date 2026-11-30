{{-- تواصل معنا: نموذج يُحفظ في لوحة التحكم ويصل الإدارة إشعار به --}}
@php
    $rtl = app()->getLocale() === 'ar';
    $input = 'mt-1 block w-full rounded-lg border-stone-300 bg-white px-3 py-2.5 text-stone-900 shadow-sm focus:border-amber-500 focus:ring-amber-500';
    $user = auth()->user();
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Contact us') }} · {{ \App\Support\Site::name() }}</title>
    <meta name="description" content="{{ __('Send a question, a suggestion or a book request to :site.', ['site' => \App\Support\Site::name()]) }}">
    <link rel="canonical" href="{{ route('contact') }}">
    @include('partials.fonts')
    @include('partials.analytics')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="book-site bg-stone-50 text-stone-800 antialiased min-h-screen flex flex-col">

<x-site-header />

<main class="flex-1 w-full max-w-2xl mx-auto px-4 py-10">
    <h1 class="text-3xl sm:text-4xl font-bold text-stone-900">{{ __('Contact us') }}</h1>
    <p class="mt-3 text-stone-600">{{ __('A question, a suggestion, an error in a summary, or a book you want in your language? Write to us.') }}</p>

    @if (session('contact_sent'))
        <div class="mt-8 rounded-2xl bg-green-50 ring-1 ring-green-200 p-6 text-green-900" role="status">
            <p class="font-semibold"><i class="fas fa-check-circle me-1.5"></i>{{ __('Your message was sent.') }}</p>
            <p class="mt-1 text-sm">{{ __('Thank you. We read every message and reply by email when needed.') }}</p>
            <a href="{{ route('books.index') }}" class="mt-4 inline-block text-sm text-green-800 underline">{{ __('Back to the library') }}</a>
        </div>
    @else
        <form method="POST" action="{{ route('contact.store') }}" class="mt-8 space-y-5 bg-white rounded-2xl ring-1 ring-stone-200 p-6 sm:p-8">
            @csrf
            {!! \App\Support\SpamGuard::fields() !!}
            <x-recaptcha action="contact" />

            @if ($errors->any())
                <div class="rounded-lg bg-red-50 ring-1 ring-red-200 p-4 text-sm text-red-800" role="alert">
                    <ul class="list-disc ps-5 space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="grid gap-5 sm:grid-cols-2">
                <label class="block">
                    <span class="text-sm font-medium text-stone-700">{{ __('Name') }}</span>
                    <input type="text" name="name" required maxlength="120" autocomplete="name"
                           value="{{ old('name', $user?->name) }}" class="{{ $input }}">
                </label>
                <label class="block">
                    <span class="text-sm font-medium text-stone-700">{{ __('Email') }}</span>
                    <input type="email" name="email" required maxlength="190" autocomplete="email" dir="ltr"
                           value="{{ old('email', $user?->email) }}" class="{{ $input }}">
                </label>
            </div>

            <label class="block">
                <span class="text-sm font-medium text-stone-700">{{ __('Subject') }} <span class="text-stone-400 font-normal">({{ __('optional') }})</span></span>
                <input type="text" name="subject" maxlength="190" value="{{ old('subject') }}" class="{{ $input }}">
            </label>

            <label class="block">
                <span class="text-sm font-medium text-stone-700">{{ __('Message') }}</span>
                <textarea name="message" required minlength="10" maxlength="5000" rows="7" class="{{ $input }}">{{ old('message') }}</textarea>
            </label>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-xs text-stone-500">
                    {{ __('We use your email only to reply to you.') }}
                    <a href="{{ route('privacy') }}" class="underline">{{ __('Privacy policy') }}</a>
                </p>
                <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-amber-600 px-5 py-2.5 font-semibold text-white hover:bg-amber-700">
                    <i class="fas fa-paper-plane"></i>{{ __('Send') }}
                </button>
            </div>
        </form>
    @endif
</main>

<x-site-footer />
</body>
</html>
