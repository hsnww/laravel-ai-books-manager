@extends('books.site.layout')

@section('title', $chapter->title)
@section('description', $site->excerpt($chapter->summary ?? $chapter->body, 160))

@php
    $uiRtl = app()->getLocale() === 'ar';
    $minutes = max(1, (int) ceil($chapter->words / 200));
    // لغة بملخصات فقط: لا نص كامل للفصل بهذه اللغة
    $hasText = $bodyHtml !== '';
@endphp

@push('top')
    <!-- شريط تقدّم القراءة -->
    <div class="fixed top-0 inset-x-0 h-0.5 z-40 pointer-events-none">
        <div id="reading-progress" class="h-full bg-blue-600 origin-left rtl:origin-right scale-x-0 transition-transform duration-150"></div>
    </div>
@endpush

@section('content')
<div class="max-w-6xl mx-auto px-4 py-8 lg:grid lg:grid-cols-[17rem_minmax(0,1fr)] lg:gap-10"
     x-data="{ toc: false }" @keydown.escape.window="toc = false">

    <!-- زر الفهرس على الجوال -->
    <button type="button" @click="toc = true"
            class="lg:hidden mb-6 w-full flex items-center justify-between px-4 py-3 rounded-xl bg-white ring-1 ring-stone-200 text-sm text-stone-700">
        <span><i class="fas fa-list-ul me-2 text-stone-400"></i>{{ __('Chapter :n of :total', ['n' => $position, 'total' => $chapters->count()]) }}</span>
        <i class="fas fa-chevron-down text-xs text-stone-400"></i>
    </button>

    <!-- الفهرس: عمود جانبي على الشاشات الكبيرة، درج على الجوال -->
    <div x-show="toc" x-cloak x-transition.opacity class="lg:hidden fixed inset-0 z-40 bg-stone-900/40" @click="toc = false"></div>
    {{-- على الجوال: مخفي خارج الشاشة حتى يُفتح؛ على lg: عمود ثابت --}}
    <aside :class="toc ? 'translate-x-0' : '{{ $uiRtl ? 'translate-x-full' : '-translate-x-full' }}'"
           class="toc-drawer fixed lg:static inset-y-0 start-0 z-50 w-80 max-w-[85vw] lg:w-auto bg-white lg:bg-transparent shadow-xl lg:shadow-none
                  transition-transform duration-200">
        <div class="h-full lg:h-auto lg:sticky lg:top-24 lg:max-h-[calc(100vh-7rem)] overflow-y-auto p-4 lg:p-0">
            <div class="flex items-center justify-between mb-3 lg:mb-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-stone-400">{{ __('Contents') }}</p>
                <button type="button" @click="toc = false" class="lg:hidden w-8 h-8 grid place-items-center rounded-full hover:bg-stone-100" aria-label="{{ __('Close') }}">
                    <i class="fas fa-times text-stone-500"></i>
                </button>
            </div>
            <ol class="space-y-0.5 text-sm" dir="{{ $contentDir }}">
                @foreach ($chapters as $c)
                    @php $current = $c->number === $chapter->number; @endphp
                    <li>
                        <a href="{{ route('books.site.chapter', [$book->book_identify, $lang, $c->number]) }}"
                           @if ($current) aria-current="page" @endif
                           class="flex gap-2.5 px-3 py-2 rounded-lg leading-snug
                                  {{ $current ? 'bg-blue-50 text-blue-800 font-semibold' : 'text-stone-600 hover:bg-stone-100 hover:text-stone-900' }}">
                            <span class="shrink-0 w-5 text-end tabular-nums {{ $current ? 'text-blue-600' : 'text-stone-400' }}">{{ $loop->iteration }}</span>
                            <span>{{ $c->title }}</span>
                        </a>
                    </li>
                @endforeach
            </ol>
        </div>
    </aside>

    <!-- الفصل -->
    <article class="min-w-0"
             x-data="{ tab: {{ $hasText ? 'false' : 'true' }} || (location.hash === '#summary' && {{ $summaryHtml ? 'true' : 'false' }}) ? 'summary' : 'text' }"
             x-init="$watch('tab', t => history.replaceState(null, '', t === 'summary' ? '#summary' : location.pathname))">

        <header class="max-w-3xl mx-auto" dir="{{ $contentDir }}">
            <p class="text-sm text-stone-500">
                {{ __('Chapter :n of :total', ['n' => $position, 'total' => $chapters->count()]) }}
                <span class="mx-1.5 text-stone-300">•</span>
                <i class="far fa-clock me-1"></i>{{ __(':m min', ['m' => $minutes]) }}
            </p>
            <h1 class="reader-heading mt-2 text-3xl sm:text-4xl font-bold text-stone-900 leading-tight">{{ $chapter->title }}</h1>
        </header>

        @unless ($hasText)
            <div class="max-w-3xl mx-auto mt-6 rounded-xl bg-blue-50 ring-1 ring-blue-200 px-4 py-3 text-sm text-blue-900" dir="{{ $contentDir }}">
                <i class="fas fa-info-circle me-1"></i>{{ __('Only the chapter summary is available in this language.') }}
                @if ($fullTextUrl)
                    <a href="{{ $fullTextUrl }}" class="font-medium underline underline-offset-2 hover:text-blue-700">{{ __('Read the full chapter in the original language') }}</a>
                @endif
            </div>
        @endunless

        @if ($summaryHtml && $hasText)
            <div class="max-w-3xl mx-auto mt-6 border-b border-stone-200" role="tablist">
                <div class="flex gap-6 text-sm">
                    <button type="button" role="tab" @click="tab = 'text'" :aria-selected="tab === 'text'"
                            :class="tab === 'text' ? 'border-blue-600 text-blue-700' : 'border-transparent text-stone-500 hover:text-stone-800'"
                            class="-mb-px py-3 border-b-2 font-medium">
                        <i class="fas fa-book-open me-1.5"></i>{{ __('Full text') }}
                    </button>
                    <button type="button" role="tab" @click="tab = 'summary'" :aria-selected="tab === 'summary'"
                            :class="tab === 'summary' ? 'border-blue-600 text-blue-700' : 'border-transparent text-stone-500 hover:text-stone-800'"
                            class="-mb-px py-3 border-b-2 font-medium">
                        <i class="fas fa-align-left me-1.5"></i>{{ __('Chapter summary') }}
                    </button>
                </div>
            </div>
        @endif

        <div class="max-w-3xl mx-auto mt-8">
            @if ($hasText)
                <div x-show="tab === 'text'" class="reader reader-body" dir="{{ $contentDir }}">
                    {!! $bodyHtml !!}
                </div>
            @endif

            @if ($summaryHtml)
                <div x-show="tab === 'summary'" x-cloak dir="{{ $contentDir }}"
                     class="reader reader-body bg-amber-50/60 ring-1 ring-amber-200/70 rounded-2xl p-6 sm:p-8">
                    {!! $summaryHtml !!}
                </div>
            @endif
        </div>

        <!-- التنقل بين الفصول -->
        <nav class="max-w-3xl mx-auto mt-14 grid sm:grid-cols-2 gap-3" aria-label="{{ __('Chapter navigation') }}">
            @if ($previous)
                <a href="{{ route('books.site.chapter', [$book->book_identify, $lang, $previous->number]) }}"
                   class="group block p-4 rounded-xl bg-white ring-1 ring-stone-200 hover:ring-blue-300">
                    <span class="text-xs text-stone-400"><i class="fas fa-arrow-{{ $uiRtl ? 'right' : 'left' }} me-1"></i>{{ __('Previous chapter') }}</span>
                    <span class="block mt-1 font-medium text-stone-800 group-hover:text-blue-700 line-clamp-2" dir="{{ $contentDir }}">{{ $previous->title }}</span>
                </a>
            @else
                <span class="hidden sm:block"></span>
            @endif
            @if ($next)
                <a href="{{ route('books.site.chapter', [$book->book_identify, $lang, $next->number]) }}"
                   class="group block p-4 rounded-xl bg-white ring-1 ring-stone-200 hover:ring-blue-300 text-end">
                    <span class="text-xs text-stone-400">{{ __('Next chapter') }}<i class="fas fa-arrow-{{ $uiRtl ? 'left' : 'right' }} ms-1"></i></span>
                    <span class="block mt-1 font-medium text-stone-800 group-hover:text-blue-700 line-clamp-2" dir="{{ $contentDir }}">{{ $next->title }}</span>
                </a>
            @else
                <a href="{{ route('books.site.home', [$book->book_identify, $lang]) }}"
                   class="block p-4 rounded-xl bg-blue-600 text-white hover:bg-blue-700 text-end">
                    <span class="text-xs text-blue-100">{{ __('You finished the book') }}</span>
                    <span class="block mt-1 font-medium">{{ __('Back to book home') }}</span>
                </a>
            @endif
        </nav>
    </article>
</div>
@endsection

@push('scripts')
<script>
    // تقدّم القراءة داخل الفصل
    (() => {
        const bar = document.getElementById('reading-progress');
        const update = () => {
            const max = document.documentElement.scrollHeight - innerHeight;
            bar.style.transform = `scaleX(${max > 0 ? Math.min(1, scrollY / max) : 1})`;
        };
        addEventListener('scroll', update, { passive: true });
        addEventListener('resize', update);
        update();
    })();
</script>
@endpush
