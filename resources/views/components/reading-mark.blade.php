{{--
    "تابع القراءة": آخر فصل فتحه القارئ من هذا الكتاب بهذه اللغة، محفوظ في متصفحه فقط (لا حساب ولا خادم).
    <x-reading-mark :book="$book" :language="$language" :save="[...]" />  في صفحة القراءة: يحفظ الفصل الحالي
    <x-reading-mark :book="$book" :language="$language" />                 في صفحة الكتاب: زر يظهر إن وُجد فصل محفوظ
--}}
@props(['book', 'language', 'save' => null])
@php $key = 'nibras-last:' . $book->siteKey() . ':' . $language; @endphp
@if ($save)
    <script>
        try { localStorage.setItem(@js($key), JSON.stringify(@js($save))); } catch (e) {}
    </script>
@else
    <span x-data="{ mark: (() => { try { return JSON.parse(localStorage.getItem(@js($key))) } catch (e) { return null } })() }"
          x-show="mark && mark.url" x-cloak class="contents">
        <a :href="mark && mark.url"
           {{ $attributes->class('inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-emerald-600 text-white font-medium shadow-sm hover:bg-emerald-700 max-w-full') }}>
            <i class="fas fa-bookmark"></i>
            <span class="truncate">{{ __('Continue reading') }}<span x-show="mark && mark.n">: <span x-text="mark && mark.n"></span></span></span>
        </a>
    </span>
@endif
