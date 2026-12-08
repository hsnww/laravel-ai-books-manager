@php $rtl = app()->getLocale() === 'ar'; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Batch processing') }} · {{ $bookTitle }}</title>
    @include('partials.fonts')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body class="bg-gray-100 text-stone-800 antialiased min-h-screen"
      x-data="batchForm(@js([
          'estimateUrl' => route('book-batch.estimate', $book->book_identify),
          'storeUrl' => route('book-batch.store', $book->book_identify),
          'chapters' => $chapters,
          'primary' => $defaultLanguage,
          'provider' => $defaultProvider,
          'labels' => $labels,
          'languages' => $languages,
          'allTypes' => array_merge($groups['chapter'], $groups['book']),
          'threadTweets' => \App\Support\XThreadRules::DEFAULT_TWEETS,
      ]))">

<div class="max-w-5xl mx-auto px-4 py-6">
    @include('partials.book-tools-nav', ['bookId' => $book->book_identify, 'active' => 'batch'])

    <header class="mb-5">
        <p class="text-sm text-stone-500"><i class="fas fa-stream me-1"></i>{{ __('Batch processing') }}</p>
        <h1 class="text-2xl font-bold text-stone-900" dir="auto">{{ $bookTitle }}</h1>
        <p class="mt-1 text-sm text-stone-600 leading-relaxed">{{ __('Choose the outputs and languages; they are processed in the background, so you can close this page. Outputs are produced once from the book text in the primary language, then translated into the other languages.') }}</p>
    </header>

    @php $activeRuns = $runs->filter->isActive(); @endphp
    @if ($activeRuns->isNotEmpty())
        <section class="mb-5 rounded-xl bg-blue-50 ring-1 ring-blue-200 p-4 text-sm text-blue-900">
            <p class="font-semibold"><i class="fas fa-spinner fa-spin me-1.5"></i>{{ __('This book has runs in progress') }}</p>
            <ul class="mt-2 space-y-1">
                @foreach ($activeRuns as $r)
                    <li>
                        <a href="{{ route('book-batch.run', [$book->book_identify, $r->id]) }}" class="underline hover:no-underline">
                            {{ __('Run') }} #{{ $r->id }} · {{ $providers[$r->provider]['label'] ?? $r->provider }} · {{ $r->created_at->format('m-d H:i') }}
                            @if ($r->isPaused()) <span class="ms-1 px-1.5 rounded bg-amber-100 text-amber-800 text-xs"><i class="fas fa-pause me-0.5"></i>{{ __('Paused') }}</span> @endif
                        </a>
                        <span class="tabular-nums text-blue-800/80">— {{ __('Done') }} {{ $r->tasks_done }}/{{ $r->tasks_total - $r->tasks_skipped }}</span>
                    </li>
                @endforeach
            </ul>
            <a href="{{ route('processing-queue') }}" class="mt-2 inline-block text-xs underline hover:no-underline">{{ __('Open the processing queue for all books') }}</a>
        </section>
    @endif

    <div class="grid gap-5 lg:grid-cols-[1fr_20rem]">
        <div class="space-y-5">
            {{-- الأنواع --}}
            <section class="bg-white rounded-xl ring-1 ring-gray-200 p-5">
                <h2 class="font-semibold text-gray-900 mb-3"><i class="fas fa-tasks me-1.5 text-blue-500"></i>{{ __('Outputs') }}
                    <button type="button" @click="types = [...cfg.allTypes]; dirty()" class="ms-2 text-xs font-normal text-blue-700 hover:underline">{{ __('Select all') }}</button>
                    <button type="button" @click="types = []; dirty()" class="ms-1 text-xs font-normal text-gray-500 hover:underline">{{ __('Clear all') }}</button>
                </h2>
                <div class="grid sm:grid-cols-2 gap-5">
                    <div>
                        <p class="text-xs font-semibold text-gray-500 mb-2">{{ __('For each chapter') }}</p>
                        @foreach ($groups['chapter'] as $type)
                            <label class="flex items-start gap-2 py-1 text-sm">
                                <input type="checkbox" value="{{ $type }}" x-model="types" @change="dirty()" class="mt-0.5 rounded border-gray-300">
                                <span>{{ $labels[$type] }}
                                    @if (in_array($type, ['translate', 'enhance']))
                                        <span class="block text-xs text-amber-700">{{ __('Full text: processed from the chapter for every language (costly).') }}</span>
                                    @endif
                                </span>
                            </label>
                        @endforeach

                        {{-- سلسلة X: نمطها وعدد تغريداتها --}}
                        <div x-show="types.includes('x_thread')" x-cloak class="mt-2 ms-6 rounded-lg bg-sky-50 ring-1 ring-sky-200 p-3 space-y-2 text-sm">
                            <p class="text-xs text-sky-900">{{ __('Every thread starts with a post introducing the book and its author, with the book link; later posts do not repeat them.') }}</p>
                            <label class="flex items-start gap-2">
                                <input type="radio" value="chapter" x-model="threadMode" @change="dirty()" class="mt-1 border-gray-300">
                                <span>{{ __('A thread for each chapter') }}
                                    <span class="flex items-center gap-1.5 mt-1 text-xs text-gray-600">
                                        <input type="number" x-model.number="threadTweets" @change="dirty()" min="{{ \App\Support\XThreadRules::MIN_TWEETS }}" max="{{ \App\Support\XThreadRules::MAX_TWEETS }}"
                                               :disabled="threadMode !== 'chapter'" class="w-16 rounded-md border-gray-300 text-sm py-0.5 disabled:opacity-50">
                                        {{ __('posts about the chapter, after the introduction') }}
                                    </span>
                                </span>
                            </label>
                            <label class="flex items-start gap-2">
                                <input type="radio" value="per_chapter" x-model="threadMode" @change="dirty()" class="mt-1 border-gray-300">
                                <span>{{ __('One thread for the book: one post per chapter') }}
                                    <span class="block text-xs text-gray-500">{{ __('From the chapter summaries (missing ones are added). Only the first post carries the book link.') }}</span>
                                </span>
                            </label>
                        </div>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-gray-500 mb-2">{{ __('About the whole book') }}</p>
                        @foreach ($groups['book'] as $type)
                            <label class="flex items-start gap-2 py-1 text-sm">
                                <input type="checkbox" value="{{ $type }}" x-model="types" @change="dirty()" class="mt-0.5 rounded border-gray-300">
                                <span>{{ $labels[$type] }}
                                    <span class="block text-xs text-gray-500">
                                        @if (in_array($type, ['extract_info', 'audience'])) {{ __('From the beginning of the book') }}
                                        @else {{ __('From the chapter summaries (missing ones are added)') }} @endif
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </section>

            {{-- اللغات --}}
            <section class="bg-white rounded-xl ring-1 ring-gray-200 p-5">
                <h2 class="font-semibold text-gray-900 mb-3"><i class="fas fa-language me-1.5 text-blue-500"></i>{{ __('Languages') }}</h2>
                <label class="block text-sm mb-3">{{ __('Primary language (processed from the book text)') }}
                    <select x-model="primary" @change="dirty()" class="mt-1 block w-full sm:w-64 rounded-lg border-gray-300 text-sm">
                        <template x-for="(native, name) in cfg.languages" :key="name">
                            <option :value="name" x-text="native" :selected="name === primary"></option>
                        </template>
                    </select>
                </label>
                <p class="text-sm mb-2">{{ __('Other languages (translated from the primary outputs)') }}
                    <button type="button" @click="languages = Object.keys(cfg.languages).filter(l => l !== primary); dirty()" class="ms-2 text-xs text-blue-700 hover:underline">{{ __('Select all') }}</button>
                    <button type="button" @click="languages = []; dirty()" class="ms-1 text-xs text-gray-500 hover:underline">{{ __('Clear all') }}</button>
                </p>
                <div class="flex flex-wrap gap-2">
                    <template x-for="(native, name) in cfg.languages" :key="name">
                        <label x-show="name !== primary" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full ring-1 text-sm cursor-pointer"
                               :class="languages.includes(name) ? 'bg-blue-50 ring-blue-300 text-blue-800' : 'bg-white ring-gray-200'">
                            <input type="checkbox" :value="name" x-model="languages" @change="dirty()" class="rounded border-gray-300">
                            <span x-text="native"></span>
                        </label>
                    </template>
                </div>
            </section>

            {{-- الفصول --}}
            <section class="bg-white rounded-xl ring-1 ring-gray-200 p-5">
                <h2 class="font-semibold text-gray-900 mb-3"><i class="fas fa-list-ol me-1.5 text-blue-500"></i>{{ __('Chapters') }}
                    <span class="text-sm font-normal text-gray-500" x-text="'(' + (allChapters ? cfg.chapters.length : files.length) + ' / ' + cfg.chapters.length + ')'"></span>
                </h2>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 mb-2 text-sm">
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" x-model="allChapters" @change="dirty()" class="rounded border-gray-300">{{ __('All chapters') }}
                    </label>
                    <template x-if="!allChapters">
                        <span>
                            <button type="button" @click="files = cfg.chapters.map(c => c.file); dirty()" class="text-xs text-blue-700 hover:underline">{{ __('Select all') }}</button>
                            <button type="button" @click="files = []; dirty()" class="ms-1 text-xs text-gray-500 hover:underline">{{ __('Clear all') }}</button>
                        </span>
                    </template>
                </div>
                <p x-show="!allChapters && !files.length" x-cloak class="text-xs text-amber-700 mb-2">{{ __('Choose at least one chapter.') }}</p>
                <div x-show="!allChapters" x-cloak class="max-h-64 overflow-y-auto grid sm:grid-cols-2 gap-1 text-sm">
                    <template x-for="c in cfg.chapters" :key="c.file">
                        <label class="flex items-center gap-2 py-0.5">
                            <input type="checkbox" :value="c.file" x-model="files" @change="dirty()" class="rounded border-gray-300">
                            <span class="text-gray-400 tabular-nums w-8" x-text="c.number ?? '—'"></span>
                            <span class="truncate" dir="auto" x-text="c.title"></span>
                        </label>
                    </template>
                </div>
            </section>
        </div>

        {{-- التقدير والبدء --}}
        <aside class="space-y-4">
            <section class="bg-white rounded-xl ring-1 ring-gray-200 p-5 space-y-3 lg:sticky lg:top-4">
                @if (count($providers) > 1)
                    <label class="block text-sm">{{ __('AI provider') }}
                        <select x-model="provider" @change="dirty()" class="mt-1 block w-full rounded-lg border-gray-300 text-sm">
                            @foreach ($providers as $key => $p)
                                <option value="{{ $key }}">{{ $p['label'] }} ({{ $p['model'] }})</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                @if (($providers['local']['online'] ?? null) !== null)
                    {{-- عبر المرحّل: جهاز المعالجة يسحب الطلبات --}}
                    <p x-show="provider === 'local'" class="text-xs {{ $providers['local']['online'] ? 'text-emerald-700' : 'text-amber-700' }}">
                        <i class="fas fa-circle text-[8px] align-middle"></i>
                        {{ $providers['local']['online'] ? __('Processing machine is connected') : __('Processing machine is offline: tasks will wait until it connects') }}
                    </p>
                @endif
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" x-model="skip" @change="dirty()" class="mt-0.5 rounded border-gray-300">
                    <span>{{ __('Skip outputs that already exist') }}</span>
                </label>

                <button type="button" @click="estimate()" :disabled="busy || !types.length || (!allChapters && !files.length)"
                        class="w-full px-4 py-2 rounded-lg bg-white ring-1 ring-blue-300 text-blue-700 hover:bg-blue-50 disabled:opacity-50">
                    <i class="fas" :class="busy && !starting ? 'fa-spinner fa-spin' : 'fa-calculator'"></i> {{ __('Estimate cost') }}
                </button>

                <template x-if="est">
                    <div class="rounded-lg bg-gray-50 p-3 text-sm space-y-1">
                        <p><span class="text-gray-500">{{ __('Requests') }}:</span> <strong class="tabular-nums" x-text="est.calls"></strong>
                            <span class="text-xs text-gray-500" x-show="est.skipped" x-text="'(' + est.skipped + ' ' + @js(__('skipped, already exist')) + ')'"></span></p>
                        <p x-show="est.too_short" class="text-xs text-gray-500" x-text="est.too_short + ' ' + @js(__('tasks skipped: chapters with almost no text (cover, dedication)'))"></p>
                        <p x-show="est.auto_summaries" class="text-xs text-amber-700" x-text="est.auto_summaries + ' ' + @js(__('chapter summaries will be added for the summary-based outputs'))"></p>
                        <p><span class="text-gray-500">{{ __('Tokens') }}:</span> <span class="tabular-nums" x-text="fmt(est.input_tokens) + ' + ' + fmt(est.output_tokens)"></span></p>
                        <p class="text-lg"><span class="text-gray-500 text-sm">{{ __('Estimated cost') }}:</span> <strong class="tabular-nums" x-text="'$' + est.cost.toFixed(3)"></strong></p>
                        <p x-show="est.seconds" class="text-sm"><span class="text-gray-500">{{ __('Estimated time on the local machine') }}:</span>
                            <strong class="tabular-nums" x-text="est.seconds >= 3600 ? (est.seconds / 3600).toFixed(1) + ' ' + @js(__('hours')) : Math.ceil(est.seconds / 60) + ' ' + @js(__('minutes'))"></strong></p>
                        <p class="text-xs text-gray-500">{{ __('An approximate estimate; the actual cost is shown while the run progresses.') }}</p>
                    </div>
                </template>

                <button type="button" @click="start()" :disabled="busy || !est || !est.calls"
                        class="w-full px-4 py-2.5 rounded-lg bg-blue-600 text-white font-medium hover:bg-blue-700 disabled:opacity-50">
                    <i class="fas" :class="starting ? 'fa-spinner fa-spin' : 'fa-play'"></i> {{ __('Start in the background') }}
                </button>
                <p x-show="!est" class="text-xs text-gray-500">{{ __('Estimate the cost first, then start.') }}</p>

                <template x-if="error">
                    <p class="text-sm text-red-700 bg-red-50 rounded-lg p-2.5" x-text="error"></p>
                </template>
            </section>

            {{-- التشغيلات السابقة --}}
            @if ($runs->isNotEmpty())
                <section class="bg-white rounded-xl ring-1 ring-gray-200 p-5">
                    <h2 class="font-semibold text-gray-900 mb-2 text-sm">{{ __('Previous runs') }}</h2>
                    <ul class="space-y-1.5 text-sm">
                        @foreach ($runs as $r)
                            <li>
                                <a href="{{ route('book-batch.run', [$book->book_identify, $r->id]) }}" class="flex items-center justify-between gap-2 hover:text-blue-700">
                                    <span>#{{ $r->id }} · {{ $r->created_at->format('m-d H:i') }}</span>
                                    <span class="text-xs px-2 py-0.5 rounded-full {{ $r->isActive() ? 'bg-blue-50 text-blue-700' : ($r->tasks_failed ? 'bg-amber-50 text-amber-800' : 'bg-green-50 text-green-700') }}">
                                        {{ $r->tasks_done }}/{{ $r->tasks_total - $r->tasks_skipped }} · ${{ number_format($r->actual_cost, 3) }}
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>
</div>

<script>
    function batchForm(cfg) {
        return {
            cfg,
            types: ['summarize', 'extract_info', 'reading_guide', 'audience'],
            primary: cfg.primary,
            // اللغات الثماني المقترحة محددة افتراضيًا (عدا اللغة الأساسية)
            languages: ['Arabic', 'English', 'French', 'Spanish', 'Turkish', 'Urdu', 'Indonesian', 'Russian']
                .filter(l => l !== cfg.primary && l in cfg.languages),
            allChapters: true,
            files: cfg.chapters.map(c => c.file),
            threadMode: 'chapter',
            threadTweets: cfg.threadTweets,
            skip: true,
            provider: cfg.provider,
            est: null,
            busy: false,
            starting: false,
            error: null,

            dirty() { this.est = null; this.error = null; this.languages = this.languages.filter(l => l !== this.primary); },
            fmt(n) { return Number(n).toLocaleString(); },

            payload() {
                return {
                    types: this.types,
                    primary_language: this.primary,
                    languages: this.languages,
                    files: this.allChapters ? [] : this.files,
                    skip_existing: this.skip,
                    provider: this.provider,
                    x_thread_mode: this.threadMode,
                    x_thread_tweets: this.threadTweets,
                };
            },

            async post(url) {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify(this.payload()),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || @js(__('Something went wrong.')));
                return data;
            },

            async estimate() {
                this.busy = true; this.error = null;
                try { this.est = await this.post(cfg.estimateUrl); }
                catch (e) { this.error = e.message; }
                finally { this.busy = false; }
            },

            async start() {
                if (!confirm(@js(__('Start the run? Estimated cost:')) + ' $' + this.est.cost.toFixed(3))) return;
                this.busy = true; this.starting = true; this.error = null;
                try { window.location = (await this.post(cfg.storeUrl)).url; }
                catch (e) { this.error = e.message; this.busy = false; this.starting = false; }
            },
        };
    }
</script>
</body>
</html>
