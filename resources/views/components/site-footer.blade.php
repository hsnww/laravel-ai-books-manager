{{--
    تذييل الموقع الموحّد. روابط الصفحات القانونية والتواصل وحسابات التواصل الاجتماعي مؤقتة (#)
    إلى أن تُنشأ صفحاتها وتُحدد حساباتها.
--}}
@php
    $social = [
        ['fa-twitter', 'X'],
        ['fa-facebook-f', 'Facebook'],
        ['fa-instagram', 'Instagram'],
        ['fa-youtube', 'YouTube'],
        ['fa-telegram', 'Telegram'],
    ];
@endphp
<footer {{ $attributes->class('bg-stone-900 text-stone-300 mt-auto') }}>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 grid gap-10 sm:grid-cols-2 lg:grid-cols-4">
        {{-- عن الموقع --}}
        <div>
            <a href="{{ route('home') }}" class="inline-flex items-center gap-2 text-white text-lg font-bold">
                <i class="fas fa-lightbulb text-amber-400"></i>{{ \App\Support\Site::name() }}
            </a>
            <p class="mt-3 text-sm leading-relaxed text-stone-400">
                {{ __('A platform for extracting book texts, processing them with AI, and reading them in several languages.') }}
            </p>
        </div>

        {{-- روابط --}}
        <nav aria-label="{{ __('Site links') }}">
            <h2 class="text-sm font-semibold text-white">{{ __('Links') }}</h2>
            <ul class="mt-3 space-y-2 text-sm">
                <li><a href="{{ route('home') }}" class="hover:text-white"><i class="fas fa-home w-5 text-stone-500"></i>{{ __('Home') }}</a></li>
                <li><a href="{{ route('books.index') }}" class="hover:text-white"><i class="fas fa-book-open w-5 text-stone-500"></i>{{ __('Library') }}</a></li>
                @auth
                    <li><a href="{{ route('dashboard') }}" class="hover:text-white"><i class="fas fa-th-large w-5 text-stone-500"></i>{{ __('Dashboard') }}</a></li>
                @else
                    <li><a href="{{ route('login') }}" class="hover:text-white"><i class="fas fa-sign-in-alt w-5 text-stone-500"></i>{{ __('Log in') }}</a></li>
                @endauth
            </ul>
        </nav>

        {{-- معلومات (روابط مؤقتة) --}}
        <nav aria-label="{{ __('Information') }}">
            <h2 class="text-sm font-semibold text-white">{{ __('Information') }}</h2>
            <ul class="mt-3 space-y-2 text-sm">
                <li><a href="{{ route('privacy') }}" class="hover:text-white"><i class="fas fa-user-shield w-5 text-stone-500"></i>{{ __('Privacy policy') }}</a></li>
                <li><a href="{{ route('terms') }}" class="hover:text-white"><i class="fas fa-file-contract w-5 text-stone-500"></i>{{ __('Terms of use') }}</a></li>
                <li><a href="#" class="hover:text-white"><i class="fas fa-envelope w-5 text-stone-500"></i>{{ __('Contact us') }}</a></li>
                <li><a href="{{ route('sitemap') }}" class="hover:text-white"><i class="fas fa-sitemap w-5 text-stone-500"></i>{{ __('Sitemap') }}</a></li>
            </ul>
        </nav>

        {{-- التواصل الاجتماعي (روابط مؤقتة) --}}
        <div>
            <h2 class="text-sm font-semibold text-white">{{ __('Follow us') }}</h2>
            <ul class="mt-3 flex flex-wrap gap-2">
                @foreach ($social as [$icon, $name])
                    <li>
                        <a href="#" aria-label="{{ $name }}" title="{{ $name }}"
                           class="w-9 h-9 grid place-items-center rounded-full bg-stone-800 text-stone-300 hover:bg-blue-600 hover:text-white transition">
                            <i class="fab {{ $icon }}"></i>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    <div class="border-t border-stone-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-stone-500">
            <p>&copy; {{ date('Y') }} {{ \App\Support\Site::name() }}. {{ __('All rights reserved.') }}</p>
            <p>{{ __('Built with Laravel · Texts processed with Claude and Gemini') }}</p>
        </div>
    </div>
</footer>
