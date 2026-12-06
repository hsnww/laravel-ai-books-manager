{{-- روابط أقسام الكتاب (الفهرس، الملخص، النقاط...) في شريط الكتاب: صف الشاشات الكبيرة وصف الجوال --}}
@foreach ($sections as [$routeName, $href, $icon, $label])
    <a href="{{ $href }}" title="{{ $label }}" aria-label="{{ $label }}"
       @if (request()->routeIs($routeName)) aria-current="page" @endif
       class="shrink-0 px-3 py-2 rounded-lg hover:bg-stone-100 hover:text-stone-900 {{ request()->routeIs($routeName) ? 'text-blue-700 font-medium' : 'text-stone-600' }}">
        <i class="fas {{ $icon }} lg:me-1.5"></i><span class="hidden lg:inline">{{ $label }}</span>
    </a>
@endforeach
