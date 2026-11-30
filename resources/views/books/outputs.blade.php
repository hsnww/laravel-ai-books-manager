@php $rtl = app()->getLocale() === 'ar'; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Outputs') }} · {{ $bookTitle }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|ibm-plex-sans-arabic:400,500,600,700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body class="bg-gray-100 text-stone-800 antialiased min-h-screen"
      x-data="bookOutputs(@js(['rows' => $rows, 'labels' => $labels, 'chapters' => $chapters, 'file' => $initialFile, 'chapterUrl' => route('book-outputs.chapter', $book->book_identify), 'chapterDeleteUrl' => route('book-outputs.chapter.destroy', $book->book_identify), 'titleUrl' => route('book-outputs.chapter.title', $book->book_identify), 'suggestUrl' => route('book-outputs.chapter.title.suggest', $book->book_identify), 'deleteUrl' => route('book-outputs.destroy', $book->book_identify), 'itemUrl' => url("book-outputs/{$book->book_identify}/item/__KEY__")]))">

<div class="max-w-6xl mx-auto px-4 py-6">
    @include('partials.book-tools-nav', ['bookId' => $book->book_identify, 'active' => 'outputs'])

    <header class="mb-4">
        <p class="text-sm text-stone-500"><i class="fas fa-layer-group me-1"></i>{{ __('Outputs') }}</p>
        <h1 class="text-2xl font-bold text-stone-900" dir="auto">{{ $bookTitle }}</h1>
        <p class="mt-1 text-sm text-stone-600">{{ __('Everything the AI processing produced for this book. Deleted outputs disappear from the book site and can be processed again.') }}</p>
    </header>

    {{-- تنبيه السجلات المشتركة --}}
    <template x-if="sharedCount > 0">
        <div class="mb-4 rounded-xl bg-amber-50 ring-1 ring-amber-200 p-4 text-sm text-amber-900 flex flex-wrap items-center gap-3">
            <i class="fas fa-exclamation-triangle text-amber-600"></i>
            <p class="flex-1 min-w-[16rem]">
                <strong x-text="sharedCount"></strong> {{ __('outputs were saved from a shared reply: several types processed in one request, so each one also contains the others. Delete them and process again.') }}
            </p>
            <button type="button" @click="selectShared()" class="px-3 py-1.5 rounded-lg bg-amber-600 text-white hover:bg-amber-700">
                <i class="fas fa-check-double me-1"></i>{{ __('Select them') }}
            </button>
        </div>
    </template>

    {{-- أدوات التصفية والتحديد --}}
    <div class="sticky top-0 z-20 -mx-4 px-4 py-3 bg-gray-100 flex flex-wrap items-center gap-2">
        <select x-model="kind" class="rounded-lg border-gray-300 text-sm py-1.5">
            <option value="">{{ __('All types') }}</option>
            <template x-for="(label, key) in labels" :key="key">
                <option :value="key" x-text="label + ' (' + countKind(key) + ')'" x-show="countKind(key) > 0"></option>
            </template>
        </select>
        <select x-model="file" class="rounded-lg border-gray-300 text-sm py-1.5 max-w-[16rem]" dir="auto">
            <option value="">{{ __('All chapters') }}</option>
            <template x-for="c in chapters" :key="c.file">
                <option :value="c.file" x-text="c.label" :selected="c.file === file"></option>
            </template>
        </select>
        <select x-model="language" class="rounded-lg border-gray-300 text-sm py-1.5">
            <option value="">{{ __('All languages') }}</option>
            <template x-for="lang in languages" :key="lang">
                <option :value="lang" x-text="lang"></option>
            </template>
        </select>
        <label class="inline-flex items-center gap-1.5 text-sm">
            <input type="checkbox" x-model="sharedOnly" class="rounded border-gray-300">{{ __('Shared replies only') }}
        </label>
        <div class="relative flex-1 min-w-[10rem]">
            <i class="fas fa-search absolute top-1/2 -translate-y-1/2 start-3 text-gray-400 text-sm"></i>
            <input type="search" x-model.debounce.250ms="query" placeholder="{{ __('Search') }}" dir="auto"
                   class="w-full rounded-lg border-gray-300 ps-9 text-sm py-1.5">
        </div>
        <span class="text-xs text-gray-500 tabular-nums" x-text="visible.length + ' / ' + rows.length"></span>
    </div>

    <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
        <button type="button" @click="toggleAll()" class="px-3 py-1.5 rounded-lg bg-white ring-1 ring-gray-200 hover:bg-gray-50">
            <i class="far" :class="allVisibleSelected ? 'fa-check-square' : 'fa-square'"></i>
            {{ __('Select all shown') }}
        </button>
        <button type="button" x-show="selected.length" @click="selected = []" class="px-3 py-1.5 rounded-lg text-gray-600 hover:bg-gray-200">{{ __('Clear selection') }}</button>
        <button type="button" @click="remove()" :disabled="!selected.length || busy"
                class="ms-auto px-4 py-1.5 rounded-lg bg-red-600 text-white hover:bg-red-700 disabled:opacity-40">
            <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-trash'"></i>
            {{ __('Delete selected') }} (<span x-text="selected.length"></span>)
        </button>
    </div>

    {{-- فصل غير صالح (ملف فيه العنوان فقط مثلًا): حذفه كاملًا بكل مخرجاته ولغاته --}}
    <template x-if="file">
        <div class="mb-4 rounded-xl bg-white ring-1 ring-red-200 p-4 text-sm">
            <div class="flex flex-wrap items-start gap-3">
                <i class="fas fa-file-excel text-red-500 mt-0.5"></i>
                <div class="flex-1 min-w-[16rem]">
                    <p class="font-semibold text-stone-900" dir="auto" x-text="chapterLabel"></p>
                    <p class="mt-1 text-stone-600">{{ __('Not suitable? Delete the whole chapter: its file and all its outputs in every language. It disappears from the book site; the other chapters keep their numbers and links.') }}</p>
                    <template x-if="chapterInfo">
                        <div class="mt-1 text-stone-500">
                            <span class="tabular-nums" x-text="chapterInfo.outputs"></span> {{ __('outputs') }}
                            <span x-show="chapterInfo.languages.length" x-text="'(' + chapterInfo.languages.join('، ') + ')'"></span>
                            · <span x-text="chapterInfo.file ? @js(__('chapter file exists')) : @js(__('no chapter file'))"></span>
                            <p x-show="chapterInfo.merged" class="mt-1 text-amber-700">
                                <i class="fas fa-exclamation-triangle me-1"></i><span class="tabular-nums" x-text="chapterInfo.merged"></span>
                                {{ __('book-level outputs (several chapters) include this chapter; they are kept. Delete them from the list if needed.') }}
                            </p>
                        </div>
                    </template>
                </div>
                {{-- عنوان الفصل بكل لغة: تعديل يدوي أو اقتراح من بداية نصه --}}
                <template x-if="chapterInfo && chapterInfo.titles.length">
                    <div class="basis-full order-last mt-2 border-t border-stone-100 pt-3 space-y-2">
                        <p class="font-medium text-stone-800"><i class="fas fa-heading me-1 text-stone-400"></i>{{ __('Chapter title') }}</p>
                        <template x-for="t in chapterInfo.titles" :key="t.language">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="w-24 shrink-0 text-xs text-stone-500">
                                    <span x-text="t.language"></span>
                                    <span x-show="t.original" class="block text-[10px] text-stone-400">{{ __('original · file name') }}</span>
                                </span>
                                <input type="text" x-model="t.draft" maxlength="200" dir="auto"
                                       class="flex-1 min-w-[12rem] rounded-lg border-gray-300 text-sm py-1.5"
                                       :class="t.draft !== t.title ? 'border-blue-400 bg-blue-50/40' : ''">
                                <button type="button" @click="suggestTitle(t)" :disabled="t.busy"
                                        class="px-3 py-1.5 rounded-lg bg-violet-600 text-white hover:bg-violet-700 disabled:opacity-50" title="{{ __('AI reads the start of the chapter and suggests a title in this language. One small request.') }}">
                                    <i class="fas" :class="t.busy === 'suggest' ? 'fa-spinner fa-spin' : 'fa-magic'"></i>
                                </button>
                                <button type="button" @click="saveTitle(t)" :disabled="t.busy || !t.draft.trim() || t.draft === t.title"
                                        class="px-3 py-1.5 rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-40">
                                    <i class="fas" :class="t.busy === 'save' ? 'fa-spinner fa-spin' : 'fa-check'"></i> {{ __('Save') }}
                                </button>
                            </div>
                        </template>
                    </div>
                </template>
                <button type="button" @click="removeChapter()" :disabled="busy || (chapterInfo && !chapterInfo.outputs && !chapterInfo.file)"
                        class="px-4 py-1.5 rounded-lg bg-red-600 text-white hover:bg-red-700 disabled:opacity-40">
                    <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-trash-alt'"></i> {{ __('Delete the whole chapter') }}
                </button>
            </div>
        </div>
    </template>

    <template x-if="message">
        <p class="mb-3 rounded-lg p-3 text-sm" :class="error ? 'bg-red-50 text-red-700' : 'bg-green-50 text-green-800'" x-text="message"></p>
    </template>

    <template x-if="rows.length === 0">
        <p class="rounded-xl bg-white ring-1 ring-gray-200 p-8 text-center text-gray-500">{{ __('No outputs yet for this book.') }}</p>
    </template>

    <ul class="space-y-2">
        <template x-for="row in visible" :key="row.key">
            <li class="rounded-xl bg-white ring-1 p-3" :class="selected.includes(row.key) ? 'ring-red-300 bg-red-50/40' : 'ring-gray-200'">
                <div class="flex items-start gap-3">
                    <input type="checkbox" :value="row.key" x-model="selected" class="mt-1 rounded border-gray-300">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5 text-xs">
                            <span class="px-2 py-0.5 rounded-full bg-blue-50 text-blue-800 font-medium" x-text="labels[row.kind]"></span>
                            <span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-700" x-text="row.language"></span>
                            <span class="text-gray-500" dir="auto" x-text="row.scope"></span>
                            <span class="text-gray-400 tabular-nums" x-text="row.words.toLocaleString() + ' ' + @js(__('words'))"></span>
                            <span class="text-gray-400 tabular-nums" dir="ltr" x-text="row.date"></span>
                            <template x-if="row.shared.length">
                                <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800" :title="@js(__('Saved from the same reply as:')) + ' ' + row.shared.map(k => labels[k]).join('، ')">
                                    <i class="fas fa-exclamation-triangle me-0.5"></i>{{ __('Shared reply') }}
                                </span>
                            </template>
                        </div>
                        <p class="mt-1 font-medium text-gray-900" dir="auto" x-show="row.title" x-text="row.title"></p>
                        <p class="mt-1 text-sm text-gray-600 leading-relaxed" dir="auto" x-show="open !== row.key" x-text="row.preview"></p>
                        <div x-show="open === row.key" x-cloak class="mt-2 max-h-[60vh] overflow-y-auto rounded-lg bg-gray-50 p-3 text-sm leading-relaxed whitespace-pre-wrap" dir="auto"
                             x-text="bodies[row.key] ?? @js(__('Loading...'))"></div>
                        <p class="mt-1 text-[11px] text-gray-400 truncate" dir="ltr" x-text="row.file"></p>
                    </div>
                    <button type="button" @click="toggleOpen(row.key)" class="shrink-0 px-2 py-1 rounded-lg text-sm text-blue-700 hover:bg-blue-50">
                        <i class="fas" :class="open === row.key ? 'fa-chevron-up' : 'fa-eye'"></i>
                    </button>
                </div>
            </li>
        </template>
    </ul>
</div>

<script>
    function bookOutputs(cfg) {
        return {
            rows: cfg.rows,
            labels: cfg.labels,
            chapters: cfg.chapters,
            file: cfg.file || '',
            chapterInfo: null,
            kind: '',
            language: '',
            query: '',
            sharedOnly: false,
            selected: [],
            open: null,
            bodies: {},          // النصوص الكاملة المحمّلة عند الفتح
            busy: false,

            async toggleOpen(key) {
                this.open = this.open === key ? null : key;
                if (!this.open || key in this.bodies) return;
                try {
                    const res = await fetch(cfg.itemUrl.replace('__KEY__', key), { headers: { 'Accept': 'application/json' } });
                    const data = await res.json();
                    this.bodies = { ...this.bodies, [key]: data.body ?? '' };
                } catch (e) {
                    this.bodies = { ...this.bodies, [key]: @js(__('Could not load the text.')) };
                }
            },
            message: null,
            error: false,

            init() {
                this.$watch('file', () => this.loadChapter());
                this.loadChapter();
            },

            get chapterLabel() {
                return this.chapters.find(c => c.file === this.file)?.label ?? this.file;
            },

            async loadChapter() {
                this.chapterInfo = null;
                if (!this.file) return;
                const file = this.file;
                try {
                    const res = await fetch(cfg.chapterUrl + '?file=' + encodeURIComponent(file), { headers: { 'Accept': 'application/json' } });
                    if (res.ok && this.file === file) {
                        const info = await res.json();
                        info.titles = (info.titles || []).map(t => ({ ...t, draft: t.title, busy: null }));
                        this.chapterInfo = info;
                    }
                } catch (e) {}
            },

            async post(url, body) {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify(body),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || @js(__('Something went wrong.')));
                return data;
            },

            async suggestTitle(t) {
                t.busy = 'suggest';
                this.message = null;
                try {
                    const data = await this.post(cfg.suggestUrl, { file: this.file, language: t.language, current: t.title });
                    t.draft = data.title;
                } catch (e) {
                    this.error = true;
                    this.message = e.message;
                } finally {
                    t.busy = null;
                }
            },

            async saveTitle(t) {
                t.busy = 'save';
                this.message = null;
                try {
                    const old = this.file;
                    const data = await this.post(cfg.titleUrl, { file: old, language: t.language, title: t.draft });
                    // لغة الكتاب الأصلية: أُعيدت تسمية الملف، فنحدّث كل ما يشير إلى الاسم القديم
                    if (data.file && data.file !== old) {
                        this.rows.forEach(r => { if (r.file === old) r.file = data.file; });
                        const c = this.chapters.find(c => c.file === old);
                        if (c) { c.file = data.file; c.label = c.label.replace(/·.*$/, '· ' + t.draft); }
                        this.file = data.file; // يعيد تحميل اللوحة
                    } else {
                        t.title = t.draft;
                        this.rows.forEach(r => { if (r.file === old && r.language === t.language && ['summary', 'key_points', 'translation', 'enhanced'].includes(r.kind)) r.title = t.draft; });
                    }
                    this.error = false;
                    this.message = data.message;
                } catch (e) {
                    this.error = true;
                    this.message = e.message;
                } finally {
                    t.busy = null;
                }
            },

            async removeChapter() {
                const info = this.chapterInfo;
                const msg = @js(__('Delete this chapter permanently? Its file and all its outputs in every language will be removed.'))
                    + '\n\n' + this.chapterLabel + (info ? '\n' + info.outputs + ' ' + @js(__('outputs')) : '');
                if (!confirm(msg)) return;
                this.busy = true;
                this.message = null;
                try {
                    const res = await fetch(cfg.chapterDeleteUrl, {
                        method: 'DELETE',
                        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                        body: JSON.stringify({ file: this.file }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(data.message || @js(__('Deleting failed.')));
                    const gone = this.file;
                    this.rows = this.rows.filter(r => r.file !== gone);
                    this.chapters = this.chapters.filter(c => c.file !== gone);
                    this.selected = this.selected.filter(k => this.rows.some(r => r.key === k));
                    this.file = '';
                    this.error = false;
                    this.message = data.message;
                } catch (e) {
                    this.error = true;
                    this.message = e.message;
                } finally {
                    this.busy = false;
                }
            },

            get languages() { return [...new Set(this.rows.map(r => r.language))].filter(Boolean).sort(); },
            get sharedCount() { return this.rows.filter(r => r.shared.length).length; },
            countKind(k) { return this.rows.filter(r => r.kind === k).length; },

            get visible() {
                const q = this.query.trim().toLowerCase();
                return this.rows.filter(r =>
                    (!this.kind || r.kind === this.kind)
                    && (!this.file || r.file === this.file)
                    && (!this.language || r.language === this.language)
                    && (!this.sharedOnly || r.shared.length)
                    && (!q || (r.title + ' ' + r.preview + ' ' + r.file + ' ' + r.scope).toLowerCase().includes(q)));
            },

            get allVisibleSelected() {
                return this.visible.length > 0 && this.visible.every(r => this.selected.includes(r.key));
            },

            toggleAll() {
                const keys = this.visible.map(r => r.key);
                this.selected = this.allVisibleSelected
                    ? this.selected.filter(k => !keys.includes(k))
                    : [...new Set([...this.selected, ...keys])];
            },

            selectShared() {
                this.sharedOnly = true;
                this.selected = [...new Set([...this.selected, ...this.rows.filter(r => r.shared.length).map(r => r.key)])];
            },

            async remove() {
                if (!this.selected.length) return;
                if (!confirm(@js(__('Delete the selected outputs permanently?')) + ' (' + this.selected.length + ')')) return;
                this.busy = true;
                this.message = null;
                try {
                    const res = await fetch(cfg.deleteUrl, {
                        method: 'DELETE',
                        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                        body: JSON.stringify({ keys: this.selected }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(data.message || @js(__('Deleting failed.')));
                    const gone = new Set(this.selected);
                    this.rows = this.rows.filter(r => !gone.has(r.key));
                    // ما بقي من مجموعة مشتركة لم يعد مشتركًا مع المحذوف
                    this.rows.forEach(r => { r.shared = r.shared.filter(k => this.rows.some(o => o.kind === k && o.file === r.file && o.date === r.date)); });
                    this.selected = [];
                    this.error = false;
                    this.message = data.message;
                    if (!this.sharedCount) this.sharedOnly = false;
                } catch (e) {
                    this.error = true;
                    this.message = e.message;
                } finally {
                    this.busy = false;
                }
            },
        };
    }
</script>
</body>
</html>
