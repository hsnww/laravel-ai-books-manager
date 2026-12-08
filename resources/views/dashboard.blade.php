@php $rtl = app()->getLocale() === 'ar'; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Dashboard') }} · {{ \App\Support\Site::name() }}</title>
    @include('partials.fonts')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="book-site bg-stone-50 text-stone-800 antialiased min-h-screen flex flex-col">

<x-site-header active="dashboard" />

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">

    {{-- ترحيب واختصارات --}}
    <section class="flex flex-col lg:flex-row lg:items-end gap-4 justify-between">
        <div>
            <p class="text-sm text-stone-500">{{ __('Dashboard') }}</p>
            <h1 class="mt-1 text-2xl sm:text-3xl font-bold text-stone-900">{{ __('Welcome, :name', ['name' => auth()->user()->name]) }}</h1>
            <p class="mt-1 text-stone-600">{{ __('Manage your books, process their texts, and follow the latest results.') }}</p>
        </div>
        @php $isAdmin = auth()->user()->canManageBooks(); @endphp
        <div class="flex flex-wrap gap-2 text-sm">
            {{-- رفع الكتب يتم من لوحة الإدارة: للمدير فقط --}}
            @if ($isAdmin)
                <a href="{{ route('filament.admin.resources.upload-managers.create') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-blue-600 text-white font-medium hover:bg-blue-700">
                    <i class="fas fa-upload"></i>{{ __('Upload a new book') }}
                </a>
            @endif
            <a href="{{ route('books.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white ring-1 ring-stone-300 text-stone-700 hover:bg-stone-50">
                <i class="fas fa-book-open"></i>{{ __('Library') }}
            </a>
            @if ($isAdmin)
                @php $queued = \App\Http\Controllers\ProcessingQueueController::activeCount(); @endphp
                <a href="{{ route('processing-queue') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white ring-1 ring-stone-300 text-stone-700 hover:bg-stone-50">
                    <i class="fas fa-list-ol"></i>{{ __('Processing queue') }}
                    @if ($queued)
                        <span class="px-2 rounded-full bg-blue-600 text-white text-xs tabular-nums">{{ $queued }}</span>
                    @endif
                </a>
            @endif
            @if ($isAdmin)
                <a href="{{ route('filament.admin.pages.dashboard') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-stone-800 text-white hover:bg-stone-900">
                    <i class="fas fa-user-shield"></i>{{ __('Site administration') }}
                </a>
            @endif
        </div>
    </section>

    {{-- إحصائيات --}}
    <section>
        <dl class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
            @foreach ([
                ['fa-book', __('Books'), $stats['books'], 'text-blue-600'],
                ['fa-check-circle', __('Ready to read'), $stats['ready'], 'text-green-600'],
                ['fa-layer-group', __('Chapters'), $stats['chapters'], 'text-indigo-600'],
                ['fa-align-left', __('Summaries'), $stats['summaries'], 'text-amber-600'],
                ['fa-cogs', __('Successful processing runs'), $stats['processed'], 'text-purple-600'],
                ['fa-file-pdf', __('PDF parts awaiting reading'), $stats['pdf_pending'], 'text-rose-600'],
            ] as [$icon, $label, $value, $color])
                <div class="bg-white rounded-2xl ring-1 ring-stone-200 p-4">
                    <dt class="text-xs text-stone-500 flex items-center gap-1.5"><i class="fas {{ $icon }} {{ $color }}"></i>{{ $label }}</dt>
                    <dd class="mt-2 text-2xl font-bold text-stone-900 tabular-nums">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <div class="grid lg:grid-cols-3 gap-8">
        {{-- الكتب وأدواتها --}}
        <section class="lg:col-span-2">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-lg font-bold text-stone-900">{{ __('Your books') }}
                    <span class="text-sm font-normal text-stone-500 tabular-nums">({{ $books->total() }})</span>
                </h2>
                <a href="{{ route('books.index') }}" class="text-sm text-blue-700 hover:text-blue-900">{{ __('View all') }}</a>
            </div>

            {{-- البحث بالعنوان أو المؤلف، وعدد الكتب في الصفحة --}}
            <form method="GET" action="{{ route('dashboard') }}" class="mb-3 flex flex-wrap items-center gap-2" role="search">
                <div class="relative flex-1 min-w-[14rem]">
                    <i class="fas fa-search absolute top-1/2 -translate-y-1/2 start-3 text-stone-400 text-sm"></i>
                    <input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="{{ __('Search by book title or author') }}"
                           class="w-full ps-9 rounded-xl border-stone-300 text-sm focus:border-blue-500 focus:ring-blue-500">
                </div>
                <label class="flex items-center gap-1.5 text-sm text-stone-600">{{ __('Per page') }}
                    <select name="per_page" onchange="this.form.submit()" class="rounded-xl border-stone-300 text-sm py-2">
                        @foreach (\App\Http\Controllers\DashboardController::PER_PAGE as $n)
                            <option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-sm hover:bg-blue-700">{{ __('Search') }}</button>
                @if ($search !== '')
                    <a href="{{ route('dashboard', ['per_page' => $perPage]) }}" class="text-sm text-stone-500 hover:text-stone-800">{{ __('Clear') }}</a>
                @endif
            </form>

            @if ($cards->isEmpty() && $search !== '')
                <div class="bg-white rounded-2xl ring-1 ring-stone-200 p-10 text-center text-stone-600">
                    <i class="fas fa-search text-3xl text-stone-300"></i>
                    <p class="mt-3">{{ __('No books match ":q".', ['q' => $search]) }}</p>
                </div>
            @elseif ($cards->isEmpty())
                <div class="bg-white rounded-2xl ring-1 ring-stone-200 p-10 text-center text-stone-600">
                    <i class="fas fa-book text-3xl text-stone-300"></i>
                    <p class="mt-3">{{ __('No books yet. Upload your first book to get started.') }}</p>
                </div>
            @else
                <ul class="bg-white rounded-2xl ring-1 ring-stone-200 divide-y divide-stone-100">
                    @foreach ($cards as $card)
                        @php $book = $card->book; $hasPdf = \App\Models\Book::hasSourcePdf($book->book_identify); @endphp
                        <li class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center gap-3">
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('books.show', $book->siteKey()) }}" class="font-semibold text-stone-900 hover:text-blue-700 line-clamp-1" dir="auto">
                                    {{ $card->info?->title ?: $book->book_identify }}
                                </a>
                                <p class="mt-1 text-xs text-stone-500 flex flex-wrap items-center gap-x-3 gap-y-1">
                                    @if ($card->ready)
                                        <span class="text-green-700"><i class="fas fa-check-circle me-1"></i>{{ __('Ready to read') }}</span>
                                    @else
                                        <span class="text-amber-700"><i class="fas fa-hourglass-half me-1"></i>{{ __('Awaiting processing') }}</span>
                                    @endif
                                    <span class="tabular-nums">{{ $card->chapters }} {{ __('Chapters') }}</span>
                                    <span class="tabular-nums">{{ $card->languages }} {{ __('Languages') }}</span>
                                    <span class="tabular-nums">{{ $card->summaries }} {{ __('Summaries') }}</span>
                                </p>
                            </div>
                            <div class="flex flex-wrap gap-1.5 text-xs">
                                <a href="{{ route('books.show', $book->siteKey()) }}" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-stone-100 text-stone-700 hover:bg-stone-200"><i class="fas fa-book-reader"></i>{{ __('Book page') }}</a>
                                @if ($isAdmin)
                                <a href="{{ route('file-manager.show', $book->book_identify) }}" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-stone-100 text-stone-700 hover:bg-stone-200"><i class="fas fa-folder-open"></i>{{ __('Files') }}</a>
                                @if ($hasPdf)
                                    <a href="{{ route('book-split.show', $book->book_identify) }}" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-stone-100 text-stone-700 hover:bg-stone-200"><i class="fas fa-file-pdf"></i>{{ __('Process PDF') }}</a>
                                @elseif (\App\Models\Book::hasSourceText($book->book_identify))
                                    <a href="{{ route('book-import.show', $book->book_identify) }}" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-stone-100 text-stone-700 hover:bg-stone-200"><i class="fas fa-file-alt"></i>{{ __('Split text') }}</a>
                                @endif
                                <a href="{{ route('book-covers.show', $book->book_identify) }}" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-stone-100 text-stone-700 hover:bg-stone-200"><i class="fas fa-image"></i>{{ __('Cover') }}</a>
                                <a href="{{ route('book-social.show', $book->book_identify) }}" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-stone-100 text-stone-700 hover:bg-stone-200"><i class="fab fa-twitter"></i>{{ __('X threads') }}</a>
                                <a href="{{ route('ai-processor.show', $book->book_identify) }}" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-blue-50 text-blue-700 hover:bg-blue-100"><i class="fas fa-cogs"></i>{{ __('Process') }}</a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($books->hasPages())
                    <div class="mt-4">{{ $books->onEachSide(1)->links() }}</div>
                @endif
            @endif
        </section>

        {{-- آخر المعالجات --}}
        <section>
            <h2 class="text-lg font-bold text-stone-900 mb-3">{{ __('Recent processing') }}</h2>
            @if ($recent->isEmpty())
                <div class="bg-white rounded-2xl ring-1 ring-stone-200 p-6 text-center text-sm text-stone-500">{{ __('No previous processing') }}</div>
            @else
                <ol class="bg-white rounded-2xl ring-1 ring-stone-200 divide-y divide-stone-100">
                    @foreach ($recent as $item)
                        <li class="p-3.5 flex gap-3">
                            <span class="mt-0.5 w-7 h-7 shrink-0 grid place-items-center rounded-full {{ $item->success ? 'bg-green-50 text-green-600' : 'bg-red-50 text-red-600' }}">
                                <i class="fas {{ $item->success ? 'fa-check' : 'fa-times' }} text-xs"></i>
                            </span>
                            <div class="min-w-0 text-sm">
                                <p class="font-medium text-stone-900">{{ __($item->type) }} <span class="text-xs font-normal text-stone-500">· {{ $item->language }}</span></p>
                                <p class="text-xs text-stone-500 truncate" dir="auto" title="{{ $item->file }}">{{ $item->file }}</p>
                                <p class="text-[11px] text-stone-400 mt-0.5">{{ $item->when?->diffForHumans() }}</p>
                                @if (! $item->success && $item->error)
                                    <p class="text-[11px] text-red-600 mt-0.5 line-clamp-2">{{ $item->error }}</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    </div>
</main>

<x-site-footer />
</body>
</html>
