{{--
    إشارة المصدر ورابط الشراء: في صفحات الملخصات والنقاط والمقالات.
    الملخص عمل مستقل من إعداد الموقع، لا بديل عن الكتاب، ويدل القارئ على شرائه.
--}}
@php
    $credit = collect([
        $info?->author,
        $book->publisher,
        $book->publication_year,
    ])->filter()->implode('، ');
@endphp

<aside class="mt-10 rounded-2xl bg-stone-100 ring-1 ring-stone-200 p-5 text-sm text-stone-600 flex flex-col sm:flex-row sm:items-center gap-4" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <div class="flex-1 leading-relaxed">
        <p>
            <i class="fas fa-info-circle me-1 text-stone-400"></i>
            {{ __('Prepared by the site from the book') }} «<span dir="{{ $contentDir }}">{{ $bookTitle }}</span>»@if ($credit) — <span dir="auto">{{ $credit }}</span>@endif.
            @unless ($book->fullTextPublic())
                {{ __('It does not replace reading the book, whose full text is protected by copyright.') }}
            @endunless
        </p>
        {{-- إفصاح هادئ: أُعد بمساعدة الذكاء الاصطناعي، والتفاصيل في الشروط --}}
        <p class="mt-1.5 text-xs text-stone-500">
            <i class="fas fa-robot me-1 text-stone-400"></i>{{ __('Prepared with the help of AI and may contain errors.') }}
            <a href="{{ route('terms') }}#ai-content" class="underline underline-offset-2 hover:text-blue-700">{{ __('Learn more') }}</a>
        </p>
    </div>
    @if ($purchaseUrl)
        <a href="{{ $purchaseUrl }}" target="_blank" rel="noopener sponsored"
           class="shrink-0 inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-blue-600 text-white font-medium hover:bg-blue-700">
            <i class="fas fa-shopping-cart"></i>{{ __('Buy the book') }}
        </a>
    @endif
</aside>
