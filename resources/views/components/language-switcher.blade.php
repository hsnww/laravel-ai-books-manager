{{--
    مبدّل لغة الواجهة: زرّان بدل قائمة منسدلة (سهم القائمة كان يتداخل مع "العربية" في اتجاه RTL).
    الرابط يضيف ?lang= إلى الصفحة الحالية، والـ middleware يحفظ الاختيار في الجلسة.
    id="language-switcher" محفوظ لأن سكربتات بعض الصفحات القديمة تبحث عنه.
--}}
@php $current = app()->getLocale(); @endphp
<div id="language-switcher" role="group" aria-label="{{ __('Interface language') }}"
     {{ $attributes->class('inline-flex items-center gap-0.5 rounded-lg bg-white dark:bg-gray-700 ring-1 ring-gray-300 dark:ring-gray-600 p-0.5 text-sm') }}>
    @foreach (['ar' => 'العربية', 'en' => 'English'] as $code => $name)
        <a href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" lang="{{ $code }}" hreflang="{{ $code }}"
           @if ($current === $code) aria-current="true" @endif
           class="px-3 py-1.5 rounded-md font-medium transition {{ $current === $code ? 'bg-blue-600 text-white' : 'text-gray-600 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-600' }}">
            {{ $name }}
        </a>
    @endforeach
</div>
