@props(['card', 'eager' => false])
{{-- العرض الافتراضي للقسم (من books-grid): تُكتب أصنافه في HTML فلا تقفز البطاقة حين يعمل Alpine --}}
@aware(['default' => 'grid'])

{{-- eager: من أول البطاقات الظاهرة دون تمرير، فيُطلب غلافها فورًا (ليس lazy)، وأول بطاقتين بأولوية عالية --}}

@php
    $book = $card->book;
    $info = $card->info;
    $title = $info?->title ?: $book->book_identify;

    $list = $default === 'list';
    // [في الصفوف، في الشبكة]: لا صنف مشترك بينهما، وإلا أزاله Alpine مع العرض الآخر
    $layout = ['flex-row items-start gap-4', 'flex-col'];
    $stackSize = ['w-20 sm:w-24 me-2 mt-2', 'w-full max-w-[14rem] mx-auto sm:max-w-none mb-4 mt-3 pe-3'];
    $coverSize = ['w-20 sm:w-24', 'w-full max-w-[14rem] mx-auto sm:max-w-none mb-4'];
    $initial = fn (array $classes) => $classes[$list ? 0 : 1];
    $toggle = fn (array $classes) => "{ '{$classes[0]}': \$data.view === 'list', '{$classes[1]}': \$data.view !== 'list' }";
@endphp

{{--
    بطاقة كتاب بعرضين يحددهما متغير Alpine "view" في الصفحة (شبكة أو صفوف):
    - شبكة: الغلاف أعلى البطاقة، أربع بطاقات في الصف على الشاشات الكبيرة.
    - صفوف: صف أفقي، الغلاف صغير بجانب البيانات.
    البطاقة كلها قابلة للنقر عبر رابط العنوان الممتد (after:inset-0)، وأزرار الإدارة فوقه (relative z-10).
--}}
<div {{ $attributes->class($initial($layout) . ' p-4 group relative flex bg-white dark:bg-gray-800 rounded-2xl ring-1 ring-stone-200 dark:ring-gray-700 hover:ring-blue-300 hover:shadow-md transition') }}
     :class="{!! $toggle($layout) !!}">

    @php
        $volumes = (int) ($card->volumes ?? 1);
        $stack = $card->stack ?? collect();
    @endphp
    @if ($card->cover && $volumes > 1)
        {{-- كتاب من عدة أجزاء: غلاف الجزء الأول في الأمام، وأغلفة الأجزاء التالية خلفه متراكبة --}}
        <div class="relative shrink-0 {{ $initial($stackSize) }}" :class="{!! $toggle($stackSize) !!}">
            @foreach ([1, 0] as $layer)
                @php $behind = $stack[$layer] ?? $card->cover; @endphp
                @if ($layer === 1 && $volumes < 3)
                    @continue
                @endif
                <div class="absolute inset-0 rounded-lg overflow-hidden ring-1 ring-black/10 shadow-sm {{ $layer === 1 ? 'translate-x-3 -translate-y-3 rtl:-translate-x-3 opacity-60' : 'translate-x-1.5 -translate-y-1.5 rtl:-translate-x-1.5 opacity-80' }}"
                     aria-hidden="true">
                    <x-book-cover :cover="$behind" :decorative="true" class="w-full h-full" />
                </div>
            @endforeach
            <x-book-cover :cover="$card->cover" class="relative rounded-lg shadow-md group-hover:shadow-lg transition w-full"
                          :loading="$eager ? 'eager' : 'lazy'" :fetchpriority="$eager === 'high' ? 'high' : null" />
        </div>
    @elseif ($card->cover)
        <x-book-cover :cover="$card->cover" :class="$initial($coverSize) . ' rounded-lg shadow-sm group-hover:shadow-md transition'"
                      :loading="$eager ? 'eager' : 'lazy'" :fetchpriority="$eager === 'high' ? 'high' : null"
                      :x-bind:class="$toggle($coverSize)" />
    @endif

    <div class="flex-1 min-w-0 flex flex-col">
        <div class="flex items-center justify-between gap-2 text-[11px]">
            @if ($card->ready)
                <span class="px-2 py-0.5 rounded-full bg-blue-50 dark:bg-blue-900/40 text-blue-700 dark:text-blue-200 font-medium">
                    <i class="fas fa-book-open me-1"></i>{{ __('Ready to read') }}
                </span>
            @else
                <span class="px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-900/30 text-amber-700 dark:text-amber-200 font-medium">
                    <i class="fas fa-hourglass-half me-1"></i>{{ __('Awaiting processing') }}
                </span>
            @endif
            <span class="flex items-center gap-2">
                @if ($card->featured ?? false)
                    <span class="px-2 py-0.5 rounded-full bg-amber-100 dark:bg-amber-900/40 text-amber-800 dark:text-amber-200 font-medium" title="{{ __('Pinned by the library') }}">
                        <i class="fas fa-star me-1"></i>{{ __('Featured') }}
                    </span>
                @endif
                @if ($volumes > 1)
                    <span class="px-2 py-0.5 rounded-full bg-stone-100 dark:bg-gray-700 text-stone-700 dark:text-gray-200 font-medium">
                        <i class="fas fa-layer-group me-1"></i>{{ __(':n volumes', ['n' => $volumes]) }}
                    </span>
                @endif
                @if ($card->original_language)
                    <span class="text-stone-500 dark:text-gray-400">{{ app(\App\Services\BookSiteService::class)->nativeName($card->original_language) }}</span>
                @endif
                {{-- تثبيت الكتاب (للمسجلين): يظهر أعلى المكتبة والرئيسية للوصول السريع --}}
                @auth
                    <button type="button" class="relative z-10 w-7 h-7 grid place-items-center rounded-full hover:bg-stone-100 dark:hover:bg-gray-700"
                            x-data="{ pinned: @js((bool) ($card->pinned ?? false)), busy: false }"
                            @click.prevent="if (busy) return; busy = true;
                                fetch(@js(route('book-pins.toggle', $book->book_identify)), { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content } })
                                    .then(r => r.json()).then(d => pinned = d.pinned).finally(() => busy = false)"
                            :title="pinned ? @js(__('Unpin')) : @js(__('Pin for quick access'))"
                            :aria-pressed="pinned">
                        <i class="fas fa-thumbtack text-sm transition" :class="pinned ? 'text-blue-600 rotate-0' : 'text-stone-300 dark:text-gray-500 rotate-45'"></i>
                    </button>
                @endauth
            </span>
        </div>

        <div class="mt-3 flex-1" dir="{{ $card->direction }}">
            <h3 class="text-base font-bold text-stone-900 dark:text-white leading-snug group-hover:text-blue-700 dark:group-hover:text-blue-300 line-clamp-2">
                <a href="{{ $card->url }}" class="after:absolute after:inset-0 after:rounded-2xl focus:outline-none">{{ $title }}</a>
            </h3>
            @if ($info?->subtitle)
                <p class="mt-1 text-xs text-stone-500 dark:text-gray-400 leading-snug line-clamp-2">{{ $info->subtitle }}</p>
            @endif
            @php
                // المؤلفون المربوطون: أسماؤهم بلغة البطاقة مع روابط صفحاتهم (فوق رابط البطاقة الممتد)
                $cardAuthors = $book->relationLoaded('people') ? $book->people->where('pivot.role', 'author') : collect();
                $cardLanguage = $info?->language ?: 'English';
            @endphp
            @if ($cardAuthors->isNotEmpty())
                <p class="relative z-10 mt-1.5 text-xs text-stone-500 dark:text-gray-400"><i class="fas fa-feather-alt me-1.5 opacity-60"></i>@foreach ($cardAuthors as $a)<a href="{{ $a->linkFrom($cardLanguage, false) }}" class="hover:text-blue-700 hover:underline">{{ $a->name($cardLanguage) }}</a>@if (! $loop->last)<span>، </span>@endif @endforeach</p>
            @elseif ($info?->author)
                <p class="mt-1.5 text-xs text-stone-500 dark:text-gray-400"><i class="fas fa-feather-alt me-1.5 opacity-60"></i>{{ $info->author }}</p>
            @endif
            @if (($card->categories ?? collect())->isNotEmpty())
                <p class="relative z-10 mt-2 flex flex-wrap gap-1">
                    @foreach ($card->categories as $cat)
                        <a href="{{ route('books.index', ['category' => $cat->slug]) }}"
                           class="px-2 py-0.5 rounded-full bg-stone-100 dark:bg-gray-700 text-[11px] text-stone-600 dark:text-gray-300 hover:bg-blue-50 hover:text-blue-700">{{ $cat->name() }}</a>
                    @endforeach
                </p>
            @endif
            {{-- النبذة: في عرض الصفوف دائمًا (المساحة الأفقية تسمح)، وفي الشبكة لمن لا غلاف له --}}
            @if ($info?->book_summary)
                <p class="mt-2 text-sm text-stone-600 dark:text-gray-300 leading-relaxed line-clamp-2"
                   @if ($card->cover) x-show="$data.view === 'list'" @unless ($list) x-cloak @endunless @endif>{{ \Illuminate\Support\Str::limit(strip_tags($info->book_summary), 220) }}</p>
            @endif
        </div>

        @if ($card->ready)
            <dl class="mt-3 pt-3 border-t border-stone-100 dark:border-gray-700 grid grid-cols-3 gap-2 text-center {{ $list ? 'sm:max-w-xs' : '' }}"
                :class="{ 'sm:max-w-xs': $data.view === 'list' }">
                @foreach ([
                    [__('Chapters'), $card->chapters],
                    [__('Languages'), $card->languages],
                    [__('Summaries'), $card->summaries],
                ] as [$label, $value])
                    <div>
                        <dd class="text-base font-semibold text-stone-900 dark:text-white tabular-nums">{{ $value }}</dd>
                        <dt class="text-[10px] text-stone-500 dark:text-gray-400">{{ $label }}</dt>
                    </div>
                @endforeach
            </dl>
        @endif

        {{-- أدوات الإدارة: لمن يدير الكتب فقط --}}
        @can('manage-books')
            <div class="relative z-10 mt-3 pt-3 border-t border-stone-100 dark:border-gray-700 flex flex-wrap gap-1.5 text-[11px]">
                <a href="{{ route('file-manager.show', $book->book_identify) }}"
                   class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-stone-100 dark:bg-gray-700 text-stone-700 dark:text-gray-200 hover:bg-stone-200 dark:hover:bg-gray-600"
                   title="{{ __('Split, merge and reorder chapter files') }}">
                    <i class="fas fa-folder-open"></i>{{ __('Files') }}
                </a>
                @if (\App\Models\Book::hasSourcePdf($book->book_identify))
                    <a href="{{ route('book-split.show', $book->book_identify) }}"
                       class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-stone-100 dark:bg-gray-700 text-stone-700 dark:text-gray-200 hover:bg-stone-200 dark:hover:bg-gray-600"
                       title="{{ __('Split the PDF into parts and read its text') }}">
                        <i class="fas fa-file-pdf"></i>{{ __('Process PDF') }}
                    </a>
                @elseif (\App\Models\Book::hasSourceText($book->book_identify))
                    <a href="{{ route('book-import.show', $book->book_identify) }}"
                       class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-stone-100 dark:bg-gray-700 text-stone-700 dark:text-gray-200 hover:bg-stone-200 dark:hover:bg-gray-600"
                       title="{{ __('Split the imported text into chapters') }}">
                        <i class="fas fa-file-alt"></i>{{ __('Split text') }}
                    </a>
                @endif
                <a href="{{ route('book-covers.show', $book->book_identify) }}"
                   class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-stone-100 dark:bg-gray-700 text-stone-700 dark:text-gray-200 hover:bg-stone-200 dark:hover:bg-gray-600">
                    <i class="fas fa-image"></i>{{ __('Cover') }}
                </a>
                <a href="{{ route('ai-processor.show', $book->book_identify) }}"
                   class="inline-flex items-center gap-1 px-2 py-1 rounded-md {{ $card->ready ? 'bg-stone-100 dark:bg-gray-700 text-stone-700 dark:text-gray-200 hover:bg-stone-200 dark:hover:bg-gray-600' : 'bg-green-600 text-white hover:bg-green-700' }}">
                    <i class="fas fa-cogs"></i>{{ __('Process') }}
                </a>
            </div>
        @endcan
    </div>
</div>
