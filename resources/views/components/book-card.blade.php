@props(['card'])

@php
    $book = $card->book;
    $info = $card->info;
    $title = $info?->title ?: $book->book_identify;
@endphp

{{-- البطاقة كلها قابلة للنقر عبر رابط العنوان الممتد (after:inset-0)، وأزرار الإدارة فوقه (relative z-10) --}}
<div {{ $attributes->class('group relative flex flex-col bg-white dark:bg-gray-800 rounded-2xl ring-1 ring-stone-200 dark:ring-gray-700 p-6 hover:ring-blue-300 hover:shadow-md transition') }}>

    <div class="flex items-center justify-between gap-2 text-xs">
        @if ($card->ready)
            <span class="px-2.5 py-1 rounded-full bg-blue-50 dark:bg-blue-900/40 text-blue-700 dark:text-blue-200 font-medium">
                <i class="fas fa-book-open me-1"></i>{{ __('Ready to read') }}
            </span>
        @else
            <span class="px-2.5 py-1 rounded-full bg-amber-50 dark:bg-amber-900/30 text-amber-700 dark:text-amber-200 font-medium">
                <i class="fas fa-hourglass-half me-1"></i>{{ __('Awaiting processing') }}
            </span>
        @endif
        @if ($card->original_language)
            <span class="text-stone-400 dark:text-gray-400">{{ app(\App\Services\BookSiteService::class)->nativeName($card->original_language) }}</span>
        @endif
    </div>

    <div class="mt-4 flex-1" dir="{{ $card->direction }}">
        <h3 class="text-lg font-bold text-stone-900 dark:text-white leading-snug group-hover:text-blue-700 dark:group-hover:text-blue-300 line-clamp-2">
            <a href="{{ route('books.show', $book->book_identify) }}" class="after:absolute after:inset-0 after:rounded-2xl focus:outline-none">{{ $title }}</a>
        </h3>
        @if ($info?->author)
            <p class="mt-1.5 text-sm text-stone-500 dark:text-gray-400"><i class="fas fa-feather-alt me-1.5 opacity-60"></i>{{ $info->author }}</p>
        @endif
        @if ($info?->book_summary)
            <p class="mt-3 text-sm text-stone-600 dark:text-gray-300 leading-relaxed line-clamp-3">{{ \Illuminate\Support\Str::limit(strip_tags($info->book_summary), 220) }}</p>
        @endif
    </div>

    @if ($card->ready)
        <dl class="mt-5 pt-4 border-t border-stone-100 dark:border-gray-700 grid grid-cols-3 gap-2 text-center">
            @foreach ([
                [__('Chapters'), $card->chapters],
                [__('Languages'), $card->languages],
                [__('Summaries'), $card->summaries],
            ] as [$label, $value])
                <div>
                    <dd class="text-lg font-semibold text-stone-900 dark:text-white tabular-nums">{{ $value }}</dd>
                    <dt class="text-[11px] text-stone-500 dark:text-gray-400">{{ $label }}</dt>
                </div>
            @endforeach
        </dl>
    @endif

    {{-- أدوات الإدارة: للمستخدمين المسجلين فقط --}}
    @auth
        <div class="relative z-10 mt-5 pt-4 border-t border-stone-100 dark:border-gray-700 flex flex-wrap gap-2 text-xs">
            <a href="{{ route('file-manager.show', $book->book_identify) }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-stone-100 dark:bg-gray-700 text-stone-700 dark:text-gray-200 hover:bg-stone-200 dark:hover:bg-gray-600"
               title="{{ __('Split, merge and reorder chapter files') }}">
                <i class="fas fa-folder-open"></i>{{ __('Files') }}
            </a>
            @if (\App\Models\Book::hasSourcePdf($book->book_identify))
                <a href="{{ route('book-split.show', $book->book_identify) }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-stone-100 dark:bg-gray-700 text-stone-700 dark:text-gray-200 hover:bg-stone-200 dark:hover:bg-gray-600"
                   title="{{ __('Split the PDF into parts and read its text') }}">
                    <i class="fas fa-file-pdf"></i>{{ __('Process PDF') }}
                </a>
            @endif
            <a href="{{ route('ai-processor.show', $book->book_identify) }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg {{ $card->ready ? 'bg-stone-100 dark:bg-gray-700 text-stone-700 dark:text-gray-200 hover:bg-stone-200 dark:hover:bg-gray-600' : 'bg-green-600 text-white hover:bg-green-700' }}">
                <i class="fas fa-cogs"></i>{{ __('Process') }}
            </a>
        </div>
    @endauth
</div>
