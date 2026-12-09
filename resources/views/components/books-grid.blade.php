{{--
    قائمة كتب بعرضين: شبكة (أربعة في الصف على الشاشات الكبيرة) أو صفوف، مع زر تبديل.
    لكل قسم عرضه الافتراضي (default) ومفتاح حفظ (key)، فيُحفظ اختيار الزائر لكل قسم وحده في متصفحه.
    الاستخدام: <x-books-grid default="list" key="pinned"> @foreach (...) <x-book-card :card="$card" /> @endforeach </x-books-grid>
--}}
@props(['default' => 'grid', 'key' => 'books', 'toggle' => true])

@php $storageKey = 'booksView.' . $key; @endphp

@if (! $toggle)
    {{-- عرض ثابت بلا زر تبديل (مثل الكتب المثبتة: شبكة دائمًا) --}}
    <div x-data="{ view: @js($default) }" {{ $attributes }}>
        <div class="grid gap-4" :class="view === 'list' ? 'grid-cols-1' : 'grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 sm:auto-rows-fr'">
            {{ $slot }}
        </div>
    </div>
@else
<div x-data="{ view: (() => { try { return localStorage.getItem(@js($storageKey)) || @js($default) } catch (e) { return @js($default) } })() }"
     x-init="$watch('view', v => { try { localStorage.setItem(@js($storageKey), v) } catch (e) {} })"
     {{ $attributes }}>
    <div class="flex justify-end mb-3">
        <div class="inline-flex rounded-lg bg-white dark:bg-gray-800 ring-1 ring-stone-200 dark:ring-gray-700 p-0.5 text-sm" role="group" aria-label="{{ __('Display') }}">
            <button type="button" @click="view = 'grid'" :aria-pressed="view === 'grid'" title="{{ __('Grid view') }}"
                    :class="view === 'grid' ? 'bg-blue-600 text-white' : 'text-stone-500 hover:bg-stone-100 dark:hover:bg-gray-700'"
                    class="px-2.5 py-1.5 rounded-md">
                <i class="fas fa-th-large"></i><span class="sr-only">{{ __('Grid view') }}</span>
            </button>
            <button type="button" @click="view = 'list'" :aria-pressed="view === 'list'" title="{{ __('List view') }}"
                    :class="view === 'list' ? 'bg-blue-600 text-white' : 'text-stone-500 hover:bg-stone-100 dark:hover:bg-gray-700'"
                    class="px-2.5 py-1.5 rounded-md">
                <i class="fas fa-list"></i><span class="sr-only">{{ __('List view') }}</span>
            </button>
        </div>
    </div>

    <div class="grid gap-4"
         :class="view === 'list' ? 'grid-cols-1' : 'grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 sm:auto-rows-fr'">
        {{ $slot }}
    </div>
</div>
@endif
