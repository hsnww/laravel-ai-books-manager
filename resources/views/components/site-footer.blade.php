{{--
    تذييل الموقع الموحّد. حسابات التواصل من "إعدادات الموقع": يظهر المضبوط منها فقط.
--}}
@php
    $social = \App\Support\Site::social();
@endphp
<footer {{ $attributes->class('bg-stone-900 text-stone-300 mt-auto') }}>
    {{-- النشرة البريدية --}}
    <div class="border-b border-stone-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 grid grid-cols-1 gap-4 lg:grid-cols-2 lg:items-center">
            <div>
                <h2 class="text-lg font-semibold text-white"><i class="fas fa-envelope-open-text me-2 text-amber-400"></i>{{ __('The newsletter') }}</h2>
                <p class="mt-1 text-sm text-stone-400">{{ __('New books and summaries in your language, once or twice a month. No spam.') }}</p>
            </div>
            <x-newsletter-form />
        </div>
    </div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 grid gap-10 sm:grid-cols-2 lg:grid-cols-4">
        {{-- عن الموقع --}}
        <div>
            <a href="{{ route('home') }}">
                <x-site-logo :tagline="true" :dark="true" />
            </a>
            <p class="mt-3 text-sm leading-relaxed text-stone-400">
                {{ \App\Support\Site::description() }}
            </p>
        </div>

        {{-- روابط --}}
        <nav aria-label="{{ __('Site links') }}">
            <h2 class="text-sm font-semibold text-white">{{ __('Links') }}</h2>
            <ul class="mt-3 space-y-2 text-sm">
                <li><a href="{{ route('home') }}" class="hover:text-white"><i class="fas fa-home w-5 text-stone-500"></i>{{ __('Home') }}</a></li>
                <li><a href="{{ route('books.index') }}" class="hover:text-white"><i class="fas fa-book-open w-5 text-stone-500"></i>{{ __('Library') }}</a></li>
                <li><a href="{{ route('authors.index') }}" class="hover:text-white"><i class="fas fa-feather-alt w-5 text-stone-500"></i>{{ __('Authors') }}</a></li>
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
                <li><a href="{{ route('contact') }}" class="hover:text-white"><i class="fas fa-envelope w-5 text-stone-500"></i>{{ __('Contact us') }}</a></li>
                <li><a href="{{ route('sitemap') }}" class="hover:text-white"><i class="fas fa-sitemap w-5 text-stone-500"></i>{{ __('Sitemap') }}</a></li>
            </ul>
        </nav>

        {{-- التواصل الاجتماعي (المضبوط في إعدادات الموقع) --}}
        @if ($social)
            <div>
                <h2 class="text-sm font-semibold text-white">{{ __('Follow us') }}</h2>
                <ul class="mt-3 flex flex-wrap gap-2">
                    @foreach ($social as $network => $url)
                        @php([$name, $icon] = \App\Support\Site::SOCIAL[$network])
                        <li>
                            <a href="{{ $url }}" target="_blank" rel="noopener me" aria-label="{{ $name }}" title="{{ $name }}"
                               class="w-9 h-9 grid place-items-center rounded-full bg-stone-800 text-stone-300 hover:bg-amber-600 hover:text-white transition">
                                @if ($icon)
                                    <i class="fab {{ $icon }}"></i>
                                @else
                                    {{-- شعار X (غير موجود في Font Awesome 6.0) --}}
                                    <svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor" aria-hidden="true"><path d="M18.9 2H22l-6.8 7.8L23.2 22h-6.3l-4.9-6.4L6.3 22H3.2l7.3-8.3L2.8 2h6.4l4.4 5.9L18.9 2zm-1.1 18.1h1.7L8.3 3.8H6.5l11.3 16.3z"/></svg>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    <div class="border-t border-stone-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-stone-400">
            <p>&copy; {{ date('Y') }} {{ \App\Support\Site::name() }}. {{ __('All rights reserved.') }}</p>
            <p>{{ __('Built with Laravel · Texts processed with Claude and Gemini') }}</p>
        </div>
        {{-- مطلوبة من Google بدل شارة reCAPTCHA العائمة المخفية --}}
        @if (\App\Rules\Recaptcha::enabled())
            <p class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-5 -mt-2 text-[11px] text-stone-400">
                {{ __('This site is protected by reCAPTCHA, and the Google') }}
                <a href="https://policies.google.com/privacy" class="underline hover:text-stone-200" rel="noopener" target="_blank">{{ __('Privacy Policy') }}</a>
                {{ __('and') }}
                <a href="https://policies.google.com/terms" class="underline hover:text-stone-200" rel="noopener" target="_blank">{{ __('Terms of Service') }}</a>
                {{ __('apply.') }}
            </p>
        @endif
    </div>
</footer>
