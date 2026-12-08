@php $rtl = app()->getLocale() === 'ar'; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Run') }} #{{ $run->id }} · {{ $bookTitle }}</title>
    @include('partials.fonts')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-100 text-stone-800 antialiased min-h-screen"
      x-data="batchRun(@js([
          'statusUrl' => route('book-batch.status', [$book->book_identify, $run->id]),
          'retryUrl' => route('book-batch.retry', [$book->book_identify, $run->id]),
          'cancelUrl' => route('book-batch.cancel', [$book->book_identify, $run->id]),
          'pauseUrl' => route('book-batch.pause', [$book->book_identify, $run->id]),
          'resumeUrl' => route('book-batch.resume', [$book->book_identify, $run->id]),
          'labels' => $labels,
          'languages' => $languages,
          'order' => $run->allLanguages(),
      ]))" x-init="poll()">

<div class="max-w-6xl mx-auto px-4 py-6">
    @include('partials.book-tools-nav', ['bookId' => $book->book_identify, 'active' => 'batch'])

    <header class="mb-4 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-0">
            <p class="text-sm text-stone-500">
                <a href="{{ route('book-batch.show', $book->book_identify) }}" class="hover:underline"><i class="fas fa-stream me-1"></i>{{ __('Batch processing') }}</a>
                · {{ __('Run') }} #{{ $run->id }} · {{ $run->created_at->format('Y-m-d H:i') }} · {{ $run->provider }}
            </p>
            <h1 class="text-2xl font-bold text-stone-900" dir="auto">{{ $bookTitle }}</h1>
        </div>
        <div class="flex gap-2">
            <button type="button" x-show="s.failed > 0" @click="retry()" class="px-3 py-2 rounded-lg bg-amber-500 text-white text-sm hover:bg-amber-600">
                <i class="fas fa-redo me-1"></i>{{ __('Retry failed') }}
            </button>
            <button type="button" x-show="s.status === 'running' || s.status === 'queued'" @click="pause()" :disabled="busy"
                    class="px-3 py-2 rounded-lg bg-white ring-1 ring-amber-300 text-amber-800 text-sm hover:bg-amber-50 disabled:opacity-50">
                <i class="fas fa-pause me-1"></i>{{ __('Pause') }}
            </button>
            <button type="button" x-show="s.status === 'paused'" x-cloak @click="resume()" :disabled="busy"
                    class="px-3 py-2 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700 disabled:opacity-50">
                <i class="fas fa-play me-1"></i>{{ __('Resume') }}
            </button>
            <button type="button" x-show="s.status === 'running' || s.status === 'queued' || s.status === 'paused'" @click="cancel()" class="px-3 py-2 rounded-lg bg-white ring-1 ring-red-300 text-red-700 text-sm hover:bg-red-50">
                <i class="fas fa-stop me-1"></i>{{ __('Cancel') }}
            </button>
            <a href="{{ route('book-outputs.show', $book->book_identify) }}" class="px-3 py-2 rounded-lg bg-white ring-1 ring-gray-200 text-sm hover:bg-gray-50">
                <i class="fas fa-layer-group me-1"></i>{{ __('Outputs') }}
            </a>
        </div>
    </header>

    {{-- الملخص --}}
    <section class="bg-white rounded-xl ring-1 ring-gray-200 p-5 mb-4">
        <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
            <span class="px-2.5 py-1 rounded-full font-medium"
                  :class="{ 'bg-blue-50 text-blue-700': s.status === 'running' || s.status === 'queued', 'bg-green-50 text-green-700': s.status === 'done', 'bg-gray-100 text-gray-700': s.status === 'cancelled', 'bg-amber-50 text-amber-800': s.status === 'paused' }">
                <i class="fas" :class="s.status === 'done' ? 'fa-check-circle' : (s.status === 'cancelled' ? 'fa-stop-circle' : (s.status === 'paused' ? 'fa-pause-circle' : 'fa-spinner fa-spin'))"></i>
                <span x-text="statusLabel()"></span>
            </span>
            <span x-show="s.status === 'paused' && s.processing" x-cloak class="text-xs text-amber-800">{{ __('Tasks already running will finish, then it waits.') }}</span>
            <span><span class="text-gray-500">{{ __('Done') }}:</span> <strong class="tabular-nums" x-text="s.done + ' / ' + (s.total - s.skipped)"></strong></span>
            <span x-show="s.processing"><span class="text-gray-500">{{ __('Processing now') }}:</span> <strong class="tabular-nums" x-text="s.processing"></strong></span>
            <span x-show="s.failed" class="text-red-700"><span>{{ __('Failed') }}:</span> <strong class="tabular-nums" x-text="s.failed"></strong></span>
            <span x-show="s.skipped" class="text-gray-500">{{ __('Skipped') }}: <span class="tabular-nums" x-text="s.skipped"></span></span>
            <span class="ms-auto"><span class="text-gray-500">{{ __('Cost') }}:</span>
                <strong class="tabular-nums" x-text="'$' + Number(s.actual_cost).toFixed(3)"></strong>
                <span class="text-gray-400 tabular-nums" x-text="'/ ~$' + Number(s.estimated_cost).toFixed(3)"></span></span>
        </div>
        <div class="mt-3 h-2 rounded-full bg-gray-100 overflow-hidden">
            <div class="h-full bg-blue-600 transition-all" :style="'width:' + progress() + '%'"></div>
        </div>
    </section>

    {{-- الشبكة: النوع × اللغة --}}
    <section class="bg-white rounded-xl ring-1 ring-gray-200 p-5 mb-4 overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead>
                <tr class="text-gray-500">
                    <th class="text-start font-medium pb-2 pe-3">{{ __('Output') }}</th>
                    <template x-for="lang in langs()" :key="lang">
                        <th class="font-medium pb-2 px-2 text-center" x-text="cfg.languages[lang] ?? lang"></th>
                    </template>
                </tr>
            </thead>
            <tbody>
                <template x-for="(row, type) in s.grid" :key="type">
                    <tr class="border-t border-gray-100">
                        <td class="py-2 pe-3 font-medium" x-text="cfg.labels[type] ?? type"></td>
                        <template x-for="lang in langs()" :key="lang">
                            <td class="py-2 px-2 text-center tabular-nums">
                                <template x-if="row[lang]">
                                    <span class="inline-block min-w-[4rem] px-2 py-0.5 rounded-full text-xs" :class="cellClass(row[lang])"
                                          x-text="row[lang].done + '/' + (row[lang].total - row[lang].skipped) + (row[lang].failed ? ' ⚠' + row[lang].failed : '')"></span>
                                </template>
                                <template x-if="!row[lang]"><span class="text-gray-300">—</span></template>
                            </td>
                        </template>
                    </tr>
                </template>
            </tbody>
        </table>
    </section>

    {{-- الإخفاقات --}}
    <template x-if="s.failures && s.failures.length">
        <section class="bg-white rounded-xl ring-1 ring-red-200 p-5">
            <h2 class="font-semibold text-red-800 mb-3"><i class="fas fa-exclamation-triangle me-1.5"></i>{{ __('Failed tasks') }}</h2>
            <ul class="space-y-2 text-sm">
                <template x-for="f in s.failures" :key="f.id">
                    <li class="flex items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <p><strong x-text="cfg.labels[f.type] ?? f.type"></strong> · <span x-text="cfg.languages[f.language] ?? f.language"></span>
                                · <span class="text-xs text-gray-500" dir="ltr" x-text="f.file"></span></p>
                            <p class="text-red-700 text-xs mt-0.5" dir="auto" x-text="f.error"></p>
                        </div>
                        <button type="button" @click="retry(f.id)" class="shrink-0 text-xs px-2 py-1 rounded-lg bg-amber-50 text-amber-800 hover:bg-amber-100">{{ __('Retry') }}</button>
                    </li>
                </template>
            </ul>
        </section>
    </template>

    <p class="mt-4 text-xs text-gray-500"><i class="fas fa-info-circle me-1"></i>{{ __('The run continues in the background even if you close this page.') }}</p>
</div>

<script>
    function batchRun(cfg) {
        return {
            cfg,
            s: { status: 'queued', total: 0, done: 0, failed: 0, skipped: 0, processing: 0, actual_cost: 0, estimated_cost: 0, grid: {}, failures: [] },

            async poll() {
                try {
                    const res = await fetch(cfg.statusUrl, { headers: { 'Accept': 'application/json' } });
                    if (res.ok) this.s = await res.json();
                } catch (e) {}
                if (this.s.status === 'running' || this.s.status === 'queued' || this.s.processing) setTimeout(() => this.poll(), 5000);
            },

            langs() { return cfg.order; },
            progress() { const t = this.s.total - this.s.skipped; return t ? Math.round((this.s.done + this.s.failed) / t * 100) : 100; },
            statusLabel() {
                return ({ queued: @js(__('Queued')), running: @js(__('Running')), paused: @js(__('Paused')), done: @js(__('Finished')), cancelled: @js(__('Cancelled')) })[this.s.status] ?? this.s.status;
            },
            cellClass(c) {
                if (c.failed) return 'bg-red-50 text-red-700';
                if (c.done + c.skipped >= c.total) return 'bg-green-50 text-green-700';
                return c.active ? 'bg-blue-50 text-blue-700' : 'bg-gray-50 text-gray-600';
            },

            async send(url, body = {}) {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify(body),
                });
                return res.json().catch(() => ({}));
            },
            async retry(task = null) { await this.send(cfg.retryUrl, task ? { task } : {}); this.s.status = 'running'; this.poll(); },
            busy: false,
            async pause() {
                this.busy = true;
                try { await this.send(cfg.pauseUrl); } finally { this.busy = false; }
                this.poll();
            },
            async resume() {
                this.busy = true;
                try { await this.send(cfg.resumeUrl); } finally { this.busy = false; }
                this.s.status = 'running'; this.poll();
            },
            async cancel() {
                if (!confirm(@js(__('Cancel the run? Tasks already running will finish.')))) return;
                await this.send(cfg.cancelUrl); this.poll();
            },
        };
    }
</script>
</body>
</html>
