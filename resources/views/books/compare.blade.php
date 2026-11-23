@php $rtl = app()->getLocale() === 'ar'; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('Compare readings') }} · {{ $part->title }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|ibm-plex-sans-arabic:400,500,600,700|noto-naskh-arabic:400,500,600,700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jsdiff/5.2.0/diff.min.js"></script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        .reading { font-family: 'Noto Naskh Arabic', 'IBM Plex Sans Arabic', serif; line-height: 2.1; }
        .reading p + p { margin-top: 1em; }
        .reading .del { background: #fef3c7; color: #92400e; border-radius: 3px; padding: 0 2px; }
        .reading .ins { background: #e0f2fe; color: #075985; border-radius: 3px; padding: 0 2px; }
    </style>
</head>
<body class="book-site bg-stone-100 text-stone-800 antialiased"
      x-data="compare(@js([
          'versions' => $versions,
          'active' => $active,
          'pages' => $pages,
          'previewBase' => url("book-split/{$book->book_identify}/preview"),
          'activateUrl' => route('book-split.activate', [$book->book_identify, $part]),
      ]))">

<!-- الرأس -->
<header class="sticky top-0 z-30 bg-white border-b border-stone-200">
    <!-- مسار الرجوع -->
    <nav class="px-4 h-9 flex items-center gap-1.5 text-xs text-stone-500 bg-stone-50 border-b border-stone-100 overflow-x-auto whitespace-nowrap" aria-label="{{ __('Breadcrumb') }}">
        <a href="{{ route('home') }}" class="hover:text-stone-900"><i class="fas fa-home me-1"></i>{{ __('Home') }}</a>
        <i class="fas fa-chevron-{{ $rtl ? 'left' : 'right' }} text-[9px] text-stone-300"></i>
        <a href="{{ route('books.index') }}" class="hover:text-stone-900">{{ __('Library') }}</a>
        <i class="fas fa-chevron-{{ $rtl ? 'left' : 'right' }} text-[9px] text-stone-300"></i>
        <a href="{{ route('books.show', $book->book_identify) }}" class="hover:text-stone-900 max-w-[14rem] truncate" dir="auto">{{ $bookTitle }}</a>
        <i class="fas fa-chevron-{{ $rtl ? 'left' : 'right' }} text-[9px] text-stone-300"></i>
        <a href="{{ route('book-split.show', $book->book_identify) }}" class="hover:text-stone-900">{{ __('Process PDF') }}</a>
        <i class="fas fa-chevron-{{ $rtl ? 'left' : 'right' }} text-[9px] text-stone-300"></i>
        <span class="text-stone-800 font-medium" dir="auto" aria-current="page">{{ $part->number }}. {{ $part->title }}</span>
        <span class="ms-auto flex items-center gap-3 ps-4">
            <a href="{{ route('file-manager.show', $book->book_identify) }}" class="hover:text-stone-900"><i class="fas fa-folder-open me-1"></i>{{ __('Files') }}</a>
            <a href="{{ route('ai-processor.show', $book->book_identify) }}" class="hover:text-stone-900"><i class="fas fa-cogs me-1"></i>{{ __('Process') }}</a>
        </span>
    </nav>
    <div class="px-4 h-14 flex items-center gap-3">
        <a href="{{ route('book-split.show', $book->book_identify) }}" class="w-9 h-9 grid place-items-center rounded-full text-stone-500 hover:bg-stone-100" title="{{ __('Back to PDF processing') }}">
            <i class="fas fa-arrow-{{ $rtl ? 'right' : 'left' }}"></i>
        </a>
        <div class="min-w-0 flex-1">
            <p class="text-xs text-stone-500 truncate" dir="auto">{{ $bookTitle }}</p>
            <h1 class="font-semibold text-stone-900 truncate" dir="auto">
                <span class="tabular-nums text-stone-400">{{ $part->number }}.</span> {{ $part->title }}
                <span class="text-xs font-normal text-stone-500 tabular-nums">· {{ __('Pages') }} {{ $part->start_page }}–{{ $part->end_page }}</span>
            </h1>
        </div>
        @foreach (['previous' => $previous, 'next' => $next] as $dirKey => $sibling)
            @if ($sibling && ! empty($sibling->versions))
                <a href="{{ route('book-split.compare', [$book->book_identify, $sibling->id]) }}" class="hidden sm:inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-sm text-stone-600 hover:bg-stone-100" dir="auto" title="{{ $sibling->title }}">
                    @if ($dirKey === 'previous')<i class="fas fa-chevron-{{ $rtl ? 'right' : 'left' }} text-xs"></i>@endif
                    {{ $dirKey === 'previous' ? __('Previous part') : __('Next part') }}
                    @if ($dirKey === 'next')<i class="fas fa-chevron-{{ $rtl ? 'left' : 'right' }} text-xs"></i>@endif
                </a>
            @endif
        @endforeach
    </div>

    <!-- أدوات العرض -->
    <div class="px-4 py-2 border-t border-stone-100 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
        <div class="flex items-center gap-1.5">
            <span class="text-stone-500">{{ __('Font size') }}</span>
            <button type="button" @click="font = Math.max(14, font - 2)" class="w-8 h-8 grid place-items-center rounded-lg ring-1 ring-stone-200 hover:bg-stone-50" aria-label="{{ __('Smaller') }}">A<sup>-</sup></button>
            <span class="w-8 text-center tabular-nums" x-text="font"></span>
            <button type="button" @click="font = Math.min(34, font + 2)" class="w-8 h-8 grid place-items-center rounded-lg ring-1 ring-stone-200 hover:bg-stone-50" aria-label="{{ __('Larger') }}">A<sup>+</sup></button>
        </div>
        <label class="flex items-center gap-1.5 cursor-pointer" :class="!canDiff() && 'opacity-40'">
            <input type="checkbox" x-model="highlight" :disabled="!canDiff()" class="rounded border-stone-300 text-blue-600 focus:ring-blue-500">
            {{ __('Highlight differences') }}
        </label>
        <label class="flex items-center gap-1.5 cursor-pointer" :class="!(canDiff() && highlight) && 'opacity-40'" title="{{ __('Treat ى/ي, أ/إ/آ/ا, ة/ه and diacritics as the same letter') }}">
            <input type="checkbox" x-model="loose" :disabled="!(canDiff() && highlight)" class="rounded border-stone-300 text-blue-600 focus:ring-blue-500">
            {{ __('Ignore spelling differences') }}
        </label>
        <label class="flex items-center gap-1.5 cursor-pointer">
            <input type="checkbox" x-model="sync" class="rounded border-stone-300 text-blue-600 focus:ring-blue-500">
            {{ __('Synchronized scrolling') }}
        </label>
        <span x-show="canDiff() && highlight" class="ms-auto text-xs text-stone-500">
            {{-- ألوان محايدة (لا أحمر/أخضر): الفرق لا يعني أن أحد النصين خاطئ. العمود الأول على اليمين في الواجهة العربية --}}
            <span class="inline-block w-2.5 h-2.5 rounded-sm bg-amber-200 align-middle"></span> {{ $rtl ? __('only on the right') : __('only on the left') }}
            <span class="inline-block w-2.5 h-2.5 rounded-sm bg-sky-200 align-middle ms-2"></span> {{ $rtl ? __('only on the left') : __('only on the right') }}
            · <span class="tabular-nums" x-text="stats.changed"></span> {{ __('words differ') }}
            (<span class="tabular-nums" x-text="stats.percent"></span>٪)
        </span>
    </div>
</header>

@if ($versions->isEmpty())
    <div class="max-w-md mx-auto mt-16 text-center text-stone-600 bg-white rounded-2xl ring-1 ring-stone-200 p-8">
        <i class="fas fa-file-alt text-3xl text-stone-300"></i>
        <p class="mt-3">{{ __('This part has not been read yet.') }}</p>
    </div>
@else
<main class="grid grid-cols-1 md:grid-cols-2 gap-3 p-3">
    <template x-for="side in ['a', 'b']" :key="side">
        <section class="bg-white rounded-2xl ring-1 ring-stone-200 flex flex-col overflow-hidden md:h-[calc(100vh-10.75rem)] h-[75vh]">
            <!-- رأس العمود: اختيار المصدر والتثبيت والاعتماد -->
            <div class="flex flex-wrap items-center gap-1.5 p-2 border-b border-stone-100">
                <template x-for="src in sources" :key="src">
                    <button type="button" @click="choose(side, src)" :disabled="pinned === side || (src === other(side) && src !== 'scan')"
                            class="px-3 py-1.5 rounded-lg text-sm font-medium transition"
                            :class="sel[side] === src ? 'bg-stone-900 text-white' : 'text-stone-600 hover:bg-stone-100 disabled:opacity-30 disabled:hover:bg-transparent'">
                        <i class="fas me-1" :class="icon(src)"></i><span x-text="label(src)"></span>
                    </button>
                </template>
                <span class="ms-auto flex items-center gap-1">
                    <span x-show="sel[side] === active" class="px-2 py-1 rounded-lg text-xs bg-green-50 text-green-700"><i class="fas fa-check-circle me-1"></i>{{ __('Adopted') }}</span>
                    <button type="button" x-show="sel[side] !== 'scan' && sel[side] !== active" @click="adopt(sel[side])" :disabled="busy"
                            class="px-2.5 py-1 rounded-lg text-xs font-medium text-green-700 ring-1 ring-green-200 hover:bg-green-50">{{ __('Adopt') }}</button>
                    <a x-show="sel[side] !== 'scan'" :href="version(sel[side])?.url" target="_blank" class="w-8 h-8 grid place-items-center rounded-lg text-stone-400 hover:bg-stone-100 hover:text-stone-700" title="{{ __('Download text') }}"><i class="fas fa-download text-xs"></i></a>
                    <button type="button" @click="pinned = pinned === side ? null : side" class="w-8 h-8 grid place-items-center rounded-lg"
                            :class="pinned === side ? 'bg-amber-100 text-amber-700' : 'text-stone-400 hover:bg-stone-100 hover:text-stone-700'"
                            :title="pinned === side ? @js(__('Unpin')) : @js(__('Pin this column'))">
                        <i class="fas fa-thumbtack text-xs"></i>
                    </button>
                </span>
            </div>
            <p class="px-3 py-1 text-[11px] text-stone-400 border-b border-stone-100" dir="ltr" x-text="sel[side] === 'scan' ? '' : version(sel[side])?.model"></p>

            <!-- المحتوى -->
            <div class="flex-1 overflow-y-auto" :data-pane="side" @scroll="onScroll($event, side)">
                <div x-show="sel[side] !== 'scan'" class="reading px-5 sm:px-8 py-6 text-stone-800" dir="{{ $dir }}" :style="`font-size: ${font}px`" x-html="html[side]"></div>
                <div x-show="sel[side] === 'scan'" class="p-3 space-y-3 bg-stone-100">
                    <template x-for="p in pages" :key="p">
                        <figure class="bg-white shadow-sm rounded overflow-hidden">
                            <img :src="sel[side] === 'scan' ? `${previewBase}/${p}` : ''" loading="lazy" alt="" class="w-full">
                            <figcaption class="text-center text-xs text-stone-400 py-1 tabular-nums">{{ __('Page') }} <span x-text="p"></span></figcaption>
                        </figure>
                    </template>
                </div>
            </div>
        </section>
    </template>
</main>
@endif

<script>
    function compare(cfg) {
        const LABELS = { tesseract: @js(__('Free reader')), gemini: 'Gemini', claude: 'Claude', scan: @js(__('Original pages')) };
        const ICONS = { tesseract: 'fa-laptop', gemini: 'fa-gem', claude: 'fa-star', scan: 'fa-image' };
        const PARA = ' ';
        const escape = s => s.replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
        const tokenize = text => text.trim().split(/\n\s*\n/).flatMap((p, i) => [...(i ? [PARA] : []), ...p.split(/\s+/).filter(Boolean)]);
        // توحيد الإملاء للمقارنة فقط (العرض يبقى بالنص الأصلي)
        const loose = w => w.replace(/[ً-ْٰـ]/g, '').replace(/[أإآٱ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه')
                             .replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[.,،؛:!?؟()«»"'\-–—…•·]/g, '');
        const store = (k, v) => { try { v === undefined ? null : localStorage.setItem(k, v); return localStorage.getItem(k); } catch (e) { return null; } };

        // يحوّل الرموز إلى فقرات HTML، ويلوّن المختلف منها
        const render = (tokens, marks, cls) => {
            let html = '<p>', first = true;
            tokens.forEach((t, i) => {
                if (t === PARA) { html += '</p><p>'; first = true; return; }
                html += (first ? '' : ' ') + (marks && marks[i] ? `<span class="${cls}">${escape(t)}</span>` : escape(t));
                first = false;
            });
            return html + '</p>';
        };

        const engines = cfg.versions.map(v => v.engine);
        // ?show=claude يفتح الصفحة على تلك النسخة في العمود الأول، وإلا النسخة المعتمدة
        const requested = new URLSearchParams(location.search).get('show');
        const initialA = engines.includes(requested) ? requested : (engines.includes(cfg.active) ? cfg.active : engines[0]);
        const initialB = engines.find(e => e !== initialA) ?? 'scan';

        return {
            ...cfg,
            sources: [...engines, 'scan'],
            sel: { a: initialA, b: initialB },
            pinned: null,
            font: Number(store('compare-font')) || 22,
            highlight: true,
            loose: true,
            sync: true,
            busy: false,
            html: { a: '', b: '' },
            stats: { changed: 0, percent: 0 },
            scrolling: null,

            init() {
                ['sel.a', 'sel.b', 'highlight', 'loose'].forEach(k => this.$watch(k, () => this.refresh()));
                this.$watch('font', v => store('compare-font', v));
                this.refresh();
            },

            label(src) { return LABELS[src] ?? src; },
            icon(src) { return ICONS[src] ?? 'fa-file-alt'; },
            version(src) { return this.versions.find(v => v.engine === src); },
            other(side) { return this.sel[side === 'a' ? 'b' : 'a']; },
            canDiff() { return this.sel.a !== 'scan' && this.sel.b !== 'scan' && this.sel.a !== this.sel.b && !!window.Diff; },

            choose(side, src) {
                if (this.pinned === side) return;
                this.sel[side] = src;
            },

            refresh() {
                const ta = this.sel.a === 'scan' ? [] : tokenize(this.version(this.sel.a)?.text ?? '');
                const tb = this.sel.b === 'scan' ? [] : tokenize(this.version(this.sel.b)?.text ?? '');

                if (!(this.canDiff() && this.highlight)) {
                    this.html = { a: render(ta), b: render(tb) };
                    return;
                }

                const same = this.loose ? (l, r) => loose(l) === loose(r) : (l, r) => l === r;
                const parts = Diff.diffArrays(ta, tb, { comparator: same });
                const ma = new Array(ta.length).fill(false), mb = new Array(tb.length).fill(false);
                let i = 0, j = 0, changed = 0;
                for (const part of parts) {
                    const n = part.count ?? part.value.length;
                    if (part.removed) { for (let k = 0; k < n; k++) { if (ta[i + k] !== PARA) { ma[i + k] = true; changed++; } } i += n; }
                    else if (part.added) { for (let k = 0; k < n; k++) { if (tb[j + k] !== PARA) { mb[j + k] = true; changed++; } } j += n; }
                    else { i += n; j += n; }
                }
                const words = Math.max(ta.filter(t => t !== PARA).length, tb.filter(t => t !== PARA).length) || 1;
                this.stats = { changed, percent: (100 * changed / (2 * words)).toFixed(1) };
                // العمود الأيمن في RTL هو الأول (a)
                this.html = { a: render(ta, ma, 'del'), b: render(tb, mb, 'ins') };
            },

            // تمرير متزامن بالنسبة المئوية (النصان مختلفا الطول قليلًا)
            onScroll(e, side) {
                if (!this.sync || (this.scrolling && this.scrolling !== side)) return;
                this.scrolling = side;
                const src = e.target, dst = document.querySelector(`[data-pane="${side === 'a' ? 'b' : 'a'}"]`);
                const ratio = src.scrollTop / Math.max(1, src.scrollHeight - src.clientHeight);
                dst.scrollTop = ratio * (dst.scrollHeight - dst.clientHeight);
                clearTimeout(this._t); this._t = setTimeout(() => this.scrolling = null, 80);
            },

            async adopt(engine) {
                this.busy = true;
                try {
                    const res = await fetch(this.activateUrl, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                        body: JSON.stringify({ engine }),
                    });
                    if (!res.ok) throw new Error((await res.json().catch(() => ({}))).message || `HTTP ${res.status}`);
                    this.active = engine;
                } catch (e) { alert(e.message); }
                this.busy = false;
            },
        };
    }
</script>
</body>
</html>
