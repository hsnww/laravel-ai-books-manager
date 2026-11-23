{{--
    رأس الموقع الموحّد: الشعار، روابط التنقل، مبدّل اللغة، وقائمة المستخدم.
    $active: home | library | dashboard
--}}
@props(['active' => null])
@php
    $links = [
        'home' => [route('home'), 'fa-home', __('Home')],
        'library' => [route('books.index'), 'fa-book-open', __('Library')],
    ];
    if (auth()->check()) {
        $links['dashboard'] = [route('dashboard'), 'fa-th-large', __('Dashboard')];
    }
@endphp
<header class="sticky top-0 z-30 bg-white/95 backdrop-blur border-b border-stone-200" x-data="{ menu: false, user: false }">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center gap-4">
        <a href="{{ route('home') }}" class="flex items-center gap-2 text-lg font-bold text-stone-900 shrink-0">
            <i class="fas fa-brain text-blue-600 text-xl"></i>
            <span class="hidden sm:inline">{{ __('AI Books Manager') }}</span>
        </a>

        <nav class="hidden md:flex items-center gap-1 text-sm" aria-label="{{ __('Site navigation') }}">
            @foreach ($links as $key => [$url, $icon, $label])
                <a href="{{ $url }}" @if ($active === $key) aria-current="page" @endif
                   class="inline-flex items-center gap-2 px-3 py-2 rounded-lg {{ $active === $key ? 'bg-blue-50 text-blue-700 font-semibold' : 'text-stone-600 hover:bg-stone-100 hover:text-stone-900' }}">
                    <i class="fas {{ $icon }}"></i>{{ $label }}
                </a>
            @endforeach
        </nav>

        <div class="ms-auto flex items-center gap-2">
            <x-language-switcher class="hidden sm:inline-flex" />

            @auth
                {{-- قائمة المستخدم (رابط "إدارة الموقع" للمدير موجود داخل لوحة التحكم) --}}
                <div class="relative" @click.outside="user = false" @keydown.escape.window="user = false">
                    <button type="button" @click="user = !user" :aria-expanded="user"
                            class="inline-flex items-center gap-2 px-2 py-1.5 rounded-lg hover:bg-stone-100">
                        <span class="w-8 h-8 grid place-items-center rounded-full bg-blue-600 text-white text-sm font-bold">
                            {{ mb_substr(auth()->user()->name, 0, 1) }}
                        </span>
                        <span class="hidden sm:inline text-sm text-stone-700 max-w-[10rem] truncate">{{ auth()->user()->name }}</span>
                        <i class="fas fa-chevron-down text-[10px] text-stone-400"></i>
                    </button>
                    <div x-show="user" x-cloak x-transition.origin.top
                         class="absolute end-0 mt-2 w-56 bg-white rounded-xl shadow-lg ring-1 ring-stone-200 py-2 text-sm">
                        <a href="{{ route('dashboard') }}" class="flex items-center gap-2 px-4 py-2 hover:bg-stone-50"><i class="fas fa-th-large w-4 text-stone-400"></i>{{ __('Dashboard') }}</a>
                        <a href="{{ route('profile.edit') }}" class="flex items-center gap-2 px-4 py-2 hover:bg-stone-50"><i class="fas fa-user w-4 text-stone-400"></i>{{ __('Profile') }}</a>
                        <form method="POST" action="{{ route('logout') }}" class="border-t border-stone-100 mt-1 pt-1">
                            @csrf
                            <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 text-red-600 hover:bg-red-50"><i class="fas fa-sign-out-alt w-4"></i>{{ __('Log Out') }}</button>
                        </form>
                    </div>
                </div>
            @else
                <a href="{{ route('login') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700">
                    <i class="fas fa-sign-in-alt"></i>{{ __('Log in') }}
                </a>
            @endauth

            {{-- قائمة الجوال --}}
            <button type="button" @click="menu = !menu" class="md:hidden w-9 h-9 grid place-items-center rounded-lg hover:bg-stone-100" aria-label="{{ __('Menu') }}">
                <i class="fas" :class="menu ? 'fa-times' : 'fa-bars'"></i>
            </button>
        </div>
    </div>

    <nav x-show="menu" x-cloak class="md:hidden border-t border-stone-200 bg-white px-4 py-3 space-y-1 text-sm">
        @foreach ($links as $key => [$url, $icon, $label])
            <a href="{{ $url }}" class="flex items-center gap-2 px-3 py-2 rounded-lg {{ $active === $key ? 'bg-blue-50 text-blue-700 font-semibold' : 'text-stone-700 hover:bg-stone-100' }}">
                <i class="fas {{ $icon }} w-4"></i>{{ $label }}
            </a>
        @endforeach
        <div class="pt-2"><x-language-switcher /></div>
    </nav>
</header>
