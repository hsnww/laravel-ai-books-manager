{{--
    رأس الموقع الموحّد (الرئيسية، المكتبة، لوحة التحكم، الصفحات القانونية):
    الشعار، ثم أيقونات: المكتبة، اللغة (قائمة)، المستخدم (قائمة).
    - زائر: أيقونة مستخدم ← تسجيل جديد / تسجيل الدخول.
    - مسجّل: الحرف الأول + الاسم ← الملف الشخصي / لوحة التحكم / تسجيل الخروج.
    $active: home | library | authors | dashboard
--}}
@props(['active' => null])
@php
    $locale = app()->getLocale();
    $languages = ['ar' => 'العربية', 'en' => 'English'];
    $iconBtn = 'w-9 h-9 sm:w-10 sm:h-10 grid place-items-center rounded-full text-stone-600 hover:bg-stone-100 hover:text-stone-900 transition';
    $menu = 'absolute end-0 mt-2 w-56 bg-white rounded-xl shadow-lg ring-1 ring-stone-200 py-2 text-sm z-40';
    $item = 'flex items-center gap-2 px-4 py-2 text-stone-700 hover:bg-stone-50';
@endphp
<header class="site-header sticky top-0 z-30 bg-white/95 backdrop-blur border-b border-stone-200" x-data="{ open: null }"
        @keydown.escape.window="open = null">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center gap-2 sm:gap-3">
        <a href="{{ route('home') }}" class="min-w-0 flex-1 flex" aria-label="{{ \App\Support\Site::name() }}">
            <x-site-logo :tagline="true" />
        </a>

        <div class="ms-auto shrink-0 flex items-center gap-0.5 sm:gap-1">
            {{-- البحث في محتوى الكتب (أو في المكتبة بالعنوان والمؤلف إن كان متوقفًا) --}}
            <a href="{{ config('site.content_search') ? route('search') : route('books.index') . '#q' }}" title="{{ __('Search the books') }}" aria-label="{{ __('Search the books') }}"
               @if ($active === 'search') aria-current="page" @endif
               class="{{ $iconBtn }} {{ $active === 'search' ? 'bg-blue-50 text-blue-700' : '' }}">
                <i class="fas fa-search text-lg"></i>
            </a>

            {{-- المكتبة --}}
            <a href="{{ route('books.index') }}" title="{{ __('Library') }}" aria-label="{{ __('Library') }}"
               @if ($active === 'library') aria-current="page" @endif
               class="{{ $iconBtn }} {{ $active === 'library' ? 'bg-blue-50 text-blue-700' : '' }}">
                <i class="fas fa-book text-lg"></i>
            </a>

            {{-- المؤلفون --}}
            <a href="{{ route('authors.index') }}" title="{{ __('Authors') }}" aria-label="{{ __('Authors') }}"
               @if ($active === 'authors') aria-current="page" @endif
               class="{{ $iconBtn }} {{ $active === 'authors' ? 'bg-blue-50 text-blue-700' : '' }}">
                <i class="fas fa-feather-alt text-lg"></i>
            </a>

            {{-- اللغة --}}
            <div class="relative" @click.outside="open === 'lang' && (open = null)">
                <button type="button" @click="open = open === 'lang' ? null : 'lang'" :aria-expanded="open === 'lang'"
                        title="{{ __('Interface language') }}" aria-label="{{ __('Interface language') }}" class="{{ $iconBtn }}">
                    <i class="fas fa-globe text-lg"></i>
                </button>
                <div x-show="open === 'lang'" x-cloak x-transition.origin.top class="{{ $menu }} w-40" id="language-switcher">
                    @foreach ($languages as $code => $name)
                        <a href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" lang="{{ $code }}" hreflang="{{ $code }}"
                           @if ($locale === $code) aria-current="true" @endif
                           class="{{ $item }} {{ $locale === $code ? 'font-semibold text-blue-700' : '' }}">
                            <i class="fas fa-check w-4 {{ $locale === $code ? '' : 'invisible' }}"></i>{{ $name }}
                        </a>
                    @endforeach
                </div>
            </div>

            {{-- المستخدم --}}
            <div class="relative" @click.outside="open === 'user' && (open = null)">
                @auth
                    <button type="button" @click="open = open === 'user' ? null : 'user'" :aria-expanded="open === 'user'"
                            class="inline-flex items-center gap-2 px-0.5 sm:ps-1 sm:pe-2 py-1 rounded-full hover:bg-stone-100">
                        <span class="w-8 h-8 grid place-items-center rounded-full bg-blue-600 text-white text-sm font-bold">
                            {{ mb_substr(auth()->user()->name, 0, 1) }}
                        </span>
                        <span class="hidden sm:inline text-sm text-stone-700 max-w-[10rem] truncate">{{ auth()->user()->name }}</span>
                        <i class="fas fa-chevron-down hidden sm:inline-block text-[10px] text-stone-400"></i>
                    </button>
                    <div x-show="open === 'user'" x-cloak x-transition.origin.top class="{{ $menu }}">
                        <a href="{{ route('profile.edit') }}" class="{{ $item }}"><i class="fas fa-user w-4 text-stone-400"></i>{{ __('Profile') }}</a>
                        <a href="{{ route('dashboard') }}" class="{{ $item }} {{ $active === 'dashboard' ? 'font-semibold text-blue-700' : '' }}"><i class="fas fa-th-large w-4 text-stone-400"></i>{{ __('Dashboard') }}</a>
                        @can('manage-books')
                            <a href="{{ route('processing-queue') }}" class="{{ $item }}"><i class="fas fa-list-ol w-4 text-stone-400"></i>{{ __('Processing queue') }}</a>
                        @endcan
                        <form method="POST" action="{{ route('logout') }}" class="border-t border-stone-100 mt-1 pt-1">
                            @csrf
                            <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 text-red-600 hover:bg-red-50"><i class="fas fa-sign-out-alt w-4"></i>{{ __('Log Out') }}</button>
                        </form>
                    </div>
                @else
                    <button type="button" @click="open = open === 'user' ? null : 'user'" :aria-expanded="open === 'user'"
                            title="{{ __('Account') }}" aria-label="{{ __('Account') }}" class="{{ $iconBtn }}">
                        <i class="fas fa-user-circle text-xl"></i>
                    </button>
                    <div x-show="open === 'user'" x-cloak x-transition.origin.top class="{{ $menu }}">
                        @if (Route::has('register'))
                            <a href="{{ route('register') }}" class="{{ $item }}"><i class="fas fa-user-plus w-4 text-stone-400"></i>{{ __('Register') }}</a>
                        @endif
                        <a href="{{ route('login') }}" class="{{ $item }}"><i class="fas fa-sign-in-alt w-4 text-stone-400"></i>{{ __('Log in') }}</a>
                    </div>
                @endauth
            </div>
        </div>
    </div>
</header>
