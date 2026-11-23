@php $rtl = app()->getLocale() === 'ar'; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('Process PDF') }} · {{ $bookTitle }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|ibm-plex-sans-arabic:400,500,600,700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="book-site bg-stone-100 text-stone-800 antialiased"
      x-data="splitter(@js([
          'pageCount' => $pageCount,
          'thumbBase' => $thumbBase,
          'previewUrl' => url("book-split/{$book->book_identify}/preview"),
          'storeUrl' => route('book-split.store', $book->book_identify),
          'statusUrl' => route('book-split.status', $book->book_identify),
          'extractUrl' => url("book-split/{$book->book_identify}/parts"),
          'extractAllUrl' => route('book-split.extract-all', $book->book_identify),
          'engines' => $engines,
          'server' => $parts,
          'defaultTitle' => __('Part'),
      ]))"
      @keydown.window="onKey($event)">

<!-- الشريط العلوي -->
<header class="sticky top-0 z-30 bg-white border-b border-stone-200">
    <div class="px-4 h-16 flex items-center gap-3">
        <a href="{{ route('books.index') }}" class="w-9 h-9 grid place-items-center rounded-full text-stone-500 hover:bg-stone-100" title="{{ __('Library') }}">
            <i class="fas fa-arrow-{{ $rtl ? 'right' : 'left' }}"></i>
        </a>
        <div class="min-w-0 flex-1">
            <p class="text-xs text-stone-500">{{ __('Process PDF') }} · <span class="tabular-nums" x-text="pageCount"></span> {{ __('pages') }}</p>
            <h1 class="font-semibold text-stone-900 truncate" dir="auto">{{ $bookTitle }}</h1>
        </div>
        <nav class="flex items-center gap-1 text-sm">
            <a href="{{ route('books.show', $book->book_identify) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-stone-600 hover:bg-stone-100" title="{{ __('Book page') }}">
                <i class="fas fa-book-reader"></i><span class="hidden md:inline">{{ __('Book page') }}</span>
            </a>
            <a href="{{ route('file-manager.show', $book->book_identify) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-stone-600 hover:bg-stone-100" title="{{ __('Files') }}">
                <i class="fas fa-folder-open"></i><span class="hidden md:inline">{{ __('Files') }}</span>
            </a>
            <a href="{{ route('ai-processor.show', $book->book_identify) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-stone-600 hover:bg-stone-100" title="{{ __('Process') }}">
                <i class="fas fa-cogs"></i><span class="hidden md:inline">{{ __('Process') }}</span>
            </a>
        </nav>
    </div>
</header>

<div class="lg:grid lg:grid-cols-[22rem_minmax(0,1fr)]">

    <!-- اللوحة الجانبية -->
    <aside class="lg:sticky lg:top-16 lg:h-[calc(100vh-4rem)] lg:overflow-y-auto bg-white border-b lg:border-b-0 lg:border-e border-stone-200 p-4">

        <!-- محرك القراءة -->
        <fieldset class="mb-4">
            <legend class="text-xs font-semibold text-stone-500 mb-2">{{ __('Reading engine') }}</legend>
            <div class="space-y-1.5">
                <template x-for="e in engines" :key="e.key">
                    <label class="flex items-start gap-2.5 rounded-xl ring-1 p-2.5 cursor-pointer"
                           :class="[engine === e.key ? 'ring-blue-500 bg-blue-50/60' : 'ring-stone-200 hover:bg-stone-50', !e.available && 'opacity-50 cursor-not-allowed']">
                        <input type="radio" name="engine" :value="e.key" x-model="engine" :disabled="!e.available"
                               class="mt-1 border-stone-300 text-blue-600 focus:ring-blue-500">
                        <span class="min-w-0">
                            <span class="flex items-center gap-1.5 text-sm font-medium text-stone-900">
                                <i class="fas" :class="info(e.key).icon"></i>
                                <span x-text="info(e.key).label"></span>
                                <span class="text-[11px] font-normal text-stone-400" x-show="e.key !== 'tesseract'" x-text="e.model" dir="ltr"></span>
                            </span>
                            <span class="block text-xs text-stone-500 mt-0.5" x-text="e.available ? info(e.key).note : e.reason"></span>
                        </span>
                    </label>
                </template>
            </div>
        </fieldset>

        <!-- وضع التحرير: تحديد الأجزاء -->
        <template x-if="mode === 'edit'">
            <div>
                <div class="rounded-xl bg-blue-50 text-blue-900 text-sm p-3 leading-relaxed">
                    <i class="fas fa-mouse-pointer me-1"></i>
                    {{ __('Click a page to start a new part there. Click it again to remove the split. Use the magnifier to preview.') }}
                </div>

                <ol class="mt-4 space-y-2">
                    <template x-for="(part, i) in parts" :key="part.start">
                        <li class="rounded-xl ring-1 p-3" :class="part.skip ? 'ring-stone-200 bg-stone-50' : 'ring-stone-200'">
                            <div class="flex items-center gap-2 text-xs text-stone-500">
                                <span class="w-6 h-6 grid place-items-center rounded-full text-white font-semibold" :class="color(i).dot" x-text="i + 1"></span>
                                <button type="button" class="hover:text-blue-700 tabular-nums" @click="openPreview(part.start)">
                                    {{ __('Pages') }} <span x-text="part.start"></span>–<span x-text="end(i)"></span>
                                    (<span x-text="end(i) - part.start + 1"></span>)
                                </button>
                                <label class="ms-auto flex items-center gap-1 cursor-pointer" title="{{ __('Do not extract text from this part (cover, index, ...)') }}">
                                    <input type="checkbox" x-model="part.skip" class="rounded border-stone-300 text-stone-600 focus:ring-0">
                                    {{ __('Skip') }}
                                </label>
                                <button type="button" x-show="i > 0" @click="removeStart(part.start)" class="w-6 h-6 grid place-items-center rounded hover:bg-red-50 hover:text-red-600" title="{{ __('Merge with previous part') }}">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                            <input type="text" x-model="part.title" dir="auto" maxlength="200"
                                   class="mt-2 w-full rounded-lg border-stone-300 text-sm focus:border-blue-500 focus:ring-blue-500"
                                   :class="part.skip && 'text-stone-400'" placeholder="{{ __('Part title') }}">
                        </li>
                    </template>
                </ol>

                <div class="mt-4 pt-4 border-t border-stone-200 space-y-3">
                    <label class="flex items-start gap-2 text-sm cursor-pointer">
                        <input type="checkbox" x-model="extract" class="mt-0.5 rounded border-stone-300 text-blue-600 focus:ring-blue-500">
                        <span>
                            {{ __('Read the text after splitting') }}
                            <span class="block text-xs text-stone-500 mt-0.5">
                                <span x-text="info(engine).label"></span> ·
                                <span class="tabular-nums" x-text="activePages()"></span> {{ __('pages') }} ·
                                <span class="tabular-nums" x-text="costLabel(activePages())"></span>
                            </span>
                        </span>
                    </label>

                    <p x-show="error" x-text="error" class="text-sm text-red-600"></p>

                    <button type="button" @click="submit()" :disabled="busy || !valid()"
                            class="w-full inline-flex justify-center items-center gap-2 px-4 py-3 rounded-xl bg-blue-600 text-white font-medium hover:bg-blue-700 disabled:opacity-50">
                        <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-cut'"></i>
                        <span x-text="extract ? @js(__('Split and read text')) : @js(__('Split only'))"></span>
                    </button>
                    <button type="button" x-show="server.length" @click="mode = 'status'" class="w-full text-sm text-stone-500 hover:text-stone-800">
                        {{ __('Cancel') }}
                    </button>
                </div>
            </div>
        </template>

        <!-- وضع المتابعة: حالة القراءة -->
        <template x-if="mode === 'status'">
            <div>
                <div class="grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-xl bg-stone-50 p-2"><p class="text-lg font-semibold tabular-nums" x-text="count('done')"></p><p class="text-[11px] text-stone-500">{{ __('Done') }}</p></div>
                    <div class="rounded-xl bg-stone-50 p-2"><p class="text-lg font-semibold tabular-nums" x-text="count('queued') + count('processing')"></p><p class="text-[11px] text-stone-500">{{ __('In progress') }}</p></div>
                    <div class="rounded-xl bg-stone-50 p-2"><p class="text-lg font-semibold tabular-nums" x-text="'$' + spent()"></p><p class="text-[11px] text-stone-500">{{ __('Cost (approx.)') }}</p></div>
                </div>

                <ol class="mt-4 space-y-2">
                    <template x-for="(part, i) in server" :key="part.id">
                        <li class="rounded-xl ring-1 ring-stone-200 p-3">
                            <div class="flex items-center gap-2 text-xs text-stone-500">
                                <span class="w-6 h-6 grid place-items-center rounded-full text-white font-semibold" :class="color(i).dot" x-text="part.number"></span>
                                <span class="tabular-nums">{{ __('Pages') }} <span x-text="part.start"></span>–<span x-text="part.end"></span></span>
                                <span class="ms-auto px-2 py-0.5 rounded-full font-medium" :class="badge(part.status).cls" x-text="badge(part.status).label"></span>
                            </div>
                            <!-- العنوان: قابل للتعديل (يعيد تسمية ملفات الجزء) -->
                            <div x-show="editing !== part.id" class="mt-2 flex items-start gap-1.5 group/title">
                                <p class="text-sm font-medium text-stone-900 flex-1" dir="auto" x-text="part.title"></p>
                                <button type="button" x-show="!busyPart(part)" @click="startEdit(part)"
                                        class="w-7 h-7 shrink-0 grid place-items-center rounded-lg text-stone-400 hover:bg-stone-100 hover:text-stone-700"
                                        title="{{ __('Edit title') }}" aria-label="{{ __('Edit title') }}">
                                    <i class="fas fa-pen text-[11px]"></i>
                                </button>
                            </div>
                            <form x-show="editing === part.id" @submit.prevent="saveTitle(part)" class="mt-2 flex items-center gap-1.5">
                                <input type="text" x-model="draft" dir="auto" maxlength="200" required
                                       @keydown.escape.prevent="editing = null" :id="`title-${part.id}`"
                                       class="flex-1 min-w-0 rounded-lg border-stone-300 text-sm py-1.5 focus:border-blue-500 focus:ring-blue-500">
                                <button type="submit" :disabled="busy || !draft.trim()" class="w-8 h-8 grid place-items-center rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50" title="{{ __('Save') }}">
                                    <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-check'"></i>
                                </button>
                                <button type="button" @click="editing = null" class="w-8 h-8 grid place-items-center rounded-lg text-stone-500 hover:bg-stone-100" title="{{ __('Cancel') }}">
                                    <i class="fas fa-times"></i>
                                </button>
                            </form>

                            <div x-show="part.status === 'processing' || part.status === 'queued'" class="mt-2 h-1.5 rounded-full bg-stone-100 overflow-hidden">
                                <div class="h-full bg-blue-600 transition-all" :style="`width: ${Math.max(3, 100 * part.pages_done / part.pages)}%`"></div>
                            </div>
                            <p x-show="part.error" class="mt-2 text-xs text-red-600 break-words" x-text="part.error"></p>

                            <!-- نسخة لكل محرك قرأ الجزء: المعتمدة هي التي تذهب إلى مدير الملفات -->
                            <div x-show="part.versions.length" class="mt-2 flex flex-wrap gap-1.5">
                                <template x-for="v in part.versions" :key="v.engine">
                                    <span class="inline-flex items-center rounded-lg text-[11px] ring-1 overflow-hidden"
                                          :class="v.active ? 'ring-green-300 bg-green-50 text-green-800' : 'ring-stone-200 text-stone-600'">
                                        <a :href="`${extractUrl}/${part.id}/compare?show=${v.engine}`" target="_blank" class="px-2 py-1 hover:underline" :title="v.model">
                                            <i class="fas me-1" :class="v.active ? 'fa-check-circle' : info(v.engine).icon"></i><span x-text="info(v.engine).label"></span>
                                        </a>
                                        <button type="button" x-show="!v.active && !busyPart(part)" @click="activate(part, v.engine)"
                                                class="px-2 py-1 border-s border-stone-200 hover:bg-stone-100 font-medium">{{ __('Adopt') }}</button>
                                    </span>
                                </template>
                            </div>

                            <div class="mt-2 flex flex-wrap gap-3 text-xs">
                                <a :href="part.pdf_url" target="_blank" class="text-stone-500 hover:text-stone-800"><i class="far fa-file-pdf me-1"></i>PDF</a>
                                <a x-show="part.versions.length" :href="`${extractUrl}/${part.id}/compare`" target="_blank" class="text-blue-700 hover:text-blue-900 font-medium">
                                    <i class="fas fa-columns me-1"></i><span x-text="part.versions.length > 1 ? @js(__('Read and compare')) : @js(__('Read'))"></span>
                                </a>
                                <button type="button" x-show="canRead(part)" @click="extractPart(part)" :disabled="!!part.sending"
                                        class="text-green-700 hover:text-green-900 font-medium">
                                    <i class="fas fa-magic me-1"></i><span x-text="readLabel(part)"></span>
                                </button>
                            </div>
                        </li>
                    </template>
                </ol>

                <div class="mt-4 pt-4 border-t border-stone-200 space-y-2">
                    <button type="button" x-show="count('pending') + count('failed') > 0" @click="extractAll()" :disabled="busy"
                            class="w-full inline-flex justify-center items-center gap-2 px-4 py-3 rounded-xl bg-blue-600 text-white font-medium hover:bg-blue-700 disabled:opacity-50">
                        <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-magic'"></i>
                        <span>
                            {{ __('Read all parts') }} · <span x-text="info(engine).label"></span>
                            <span class="block text-xs font-normal opacity-90">
                                <span class="tabular-nums" x-text="unreadPages()"></span> {{ __('pages') }} · <span class="tabular-nums" x-text="costLabel(unreadPages())"></span>
                            </span>
                        </span>
                    </button>
                    <a x-show="count('done') > 0" href="{{ route('file-manager.show', $book->book_identify) }}"
                       class="w-full inline-flex justify-center items-center gap-2 px-4 py-3 rounded-xl bg-green-600 text-white font-medium hover:bg-green-700">
                        <i class="fas fa-folder-open"></i>{{ __('Open extracted files') }}
                    </a>
                    <button type="button" @click="resplit()" :disabled="count('queued') + count('processing') > 0"
                            class="w-full px-4 py-2.5 rounded-xl ring-1 ring-stone-300 text-sm text-stone-700 hover:bg-stone-50 disabled:opacity-50">
                        <i class="fas fa-cut me-1"></i>{{ __('Split again') }}
                    </button>
                </div>
            </div>
        </template>
    </aside>

    <!-- صفحات الكتاب -->
    <main class="p-4">
        <div class="grid grid-cols-3 sm:grid-cols-5 md:grid-cols-6 xl:grid-cols-8 2xl:grid-cols-10 gap-3">
            <template x-for="p in pageCount" :key="p">
                <div class="relative group">
                    <button type="button" @click="mode === 'edit' && toggleStart(p)"
                            class="block w-full rounded-lg overflow-hidden ring-2 transition"
                            :class="[isStart(p) ? color(partOf(p)).ring : 'ring-transparent hover:ring-stone-300', skipped(p) && 'opacity-40']">
                        <img :src="thumb(p)" loading="lazy" alt="" class="w-full aspect-[1/1.42] object-cover bg-white" :class="color(partOf(p)).tint">
                    </button>
                    <span class="absolute bottom-1 start-1 px-1.5 rounded text-[11px] tabular-nums bg-white/90 text-stone-600" x-text="p"></span>
                    <span x-show="isStart(p)" class="absolute top-1 start-1 px-1.5 py-0.5 rounded text-[11px] font-semibold text-white" :class="color(partOf(p)).dot">
                        <i class="fas fa-cut me-0.5"></i><span x-text="partOf(p) + 1"></span>
                    </span>
                    <button type="button" @click.stop="openPreview(p)" class="absolute top-1 end-1 w-7 h-7 grid place-items-center rounded-full bg-white/90 text-stone-600 opacity-0 group-hover:opacity-100 focus:opacity-100 hover:text-blue-700" title="{{ __('Preview') }}">
                        <i class="fas fa-search-plus text-xs"></i>
                    </button>
                </div>
            </template>
        </div>
    </main>
</div>

<!-- المعاينة -->
<div x-show="preview" x-cloak x-transition.opacity class="fixed inset-0 z-50 bg-stone-900/80 flex items-center justify-center p-2 sm:p-4" @click.self="preview = null">
    <div class="bg-white rounded-2xl h-full w-full max-w-6xl flex flex-col overflow-hidden">
        <div class="flex items-center gap-2 p-3 border-b border-stone-200">
            <button type="button" @click="go(-1)" class="w-9 h-9 grid place-items-center rounded-full hover:bg-stone-100"><i class="fas fa-chevron-{{ $rtl ? 'right' : 'left' }}"></i></button>
            <span class="text-sm tabular-nums">{{ __('Page') }} <span x-text="preview"></span> / <span x-text="pageCount"></span></span>
            <button type="button" @click="go(1)" class="w-9 h-9 grid place-items-center rounded-full hover:bg-stone-100"><i class="fas fa-chevron-{{ $rtl ? 'left' : 'right' }}"></i></button>
            {{-- التكبير: 100% = ملء العرض، والنقر على الصورة يبدّل بين 100% و200% --}}
            <div class="flex items-center gap-1 ms-2 border-s border-stone-200 ps-2">
                <button type="button" @click="zoomBy(-1)" :disabled="zoom <= ZOOMS[0]" title="{{ __('Zoom out') }}" class="w-9 h-9 grid place-items-center rounded-full hover:bg-stone-100 disabled:opacity-30"><i class="fas fa-search-minus"></i></button>
                <button type="button" @click="zoom = 1" title="{{ __('Fit width') }}" class="min-w-[3.5rem] h-9 px-2 rounded-full text-sm tabular-nums hover:bg-stone-100" x-text="Math.round(zoom * 100) + '%'"></button>
                <button type="button" @click="zoomBy(1)" :disabled="zoom >= ZOOMS[ZOOMS.length - 1]" title="{{ __('Zoom in') }}" class="w-9 h-9 grid place-items-center rounded-full hover:bg-stone-100 disabled:opacity-30"><i class="fas fa-search-plus"></i></button>
            </div>
            <template x-if="mode === 'edit' && preview > 1">
                <button type="button" @click="toggleStart(preview)" class="ms-auto px-3 py-2 rounded-lg text-sm font-medium"
                        :class="isStart(preview) ? 'bg-red-50 text-red-700 hover:bg-red-100' : 'bg-blue-600 text-white hover:bg-blue-700'">
                    <i class="fas fa-cut me-1"></i><span x-text="isStart(preview) ? @js(__('Remove split here')) : @js(__('Start a part here'))"></span>
                </button>
            </template>
            <button type="button" @click="preview = null" class="w-9 h-9 grid place-items-center rounded-full hover:bg-stone-100" :class="!(mode === 'edit' && preview > 1) && 'ms-auto'"><i class="fas fa-times"></i></button>
        </div>
        <div x-ref="viewer" class="flex-1 min-h-0 overflow-auto bg-stone-100 p-3">
            <div class="relative mx-auto" :style="`width: ${zoom * 100}%`">
                <div x-show="loading" class="absolute inset-x-0 top-6 text-center text-stone-500 text-sm"><i class="fas fa-spinner fa-spin me-1"></i>{{ __('Loading...') }}</div>
                <img :src="preview && `${previewUrl}/${preview}`" alt="" @load="loading = false" @click="zoom = zoom === 1 ? 2 : 1"
                     class="block w-full max-w-none bg-white shadow" :class="zoom === 1 ? 'cursor-zoom-in' : 'cursor-zoom-out'">
            </div>
        </div>
        <template x-if="mode === 'edit' && preview && isStart(preview)">
            <div class="p-3 border-t border-stone-200">
                <input type="text" x-model="parts[partOf(preview)].title" dir="auto" maxlength="200" placeholder="{{ __('Part title') }}"
                       class="w-full rounded-lg border-stone-300 text-sm focus:border-blue-500 focus:ring-blue-500">
            </div>
        </template>
    </div>
</div>

<script>
    function splitter(cfg) {
        // استهلاك Claude مقيس على كتاب ممسوح: نحو 1700 رمز مدخل و400 رمز ناتج للصفحة
        const PRICES = { 'claude-opus-5-5': [4, 20], 'claude-sonnet-5-5': [2, 10], 'claude-haiku-5-5': [0.1, 0.5] };
        const TOKENS_PER_PAGE = [1700, 400];
        const ENGINE_INFO = {
            tesseract: { icon: 'fa-laptop', label: @js(__('Free reader')), note: @js(__('Free · runs on this server · medium accuracy (≈5% character errors)')) },
            gemini:    { icon: 'fa-gem', label: 'Gemini', note: @js(__('Good accuracy (≈1.2% character errors) · modernizes old spelling (فى → في) · slower')) },
            claude:    { icon: 'fa-star', label: 'Claude', note: @js(__('Highest accuracy (≈0.2% character errors) · ≈1.5¢ per page')) },
        };
        const storedEngine = () => { try { return localStorage.getItem('ocr-engine'); } catch (e) { return null; } };
        const COLORS = [
            { dot: 'bg-blue-600', ring: 'ring-blue-600', tint: 'bg-blue-50' },
            { dot: 'bg-amber-600', ring: 'ring-amber-600', tint: 'bg-amber-50' },
            { dot: 'bg-emerald-600', ring: 'ring-emerald-600', tint: 'bg-emerald-50' },
            { dot: 'bg-rose-600', ring: 'ring-rose-600', tint: 'bg-rose-50' },
        ];
        const pad = n => String(n).padStart(4, '0');

        return {
            ...cfg,
            mode: cfg.server.length ? 'status' : 'edit',
            parts: cfg.server.length
                ? cfg.server.map(p => ({ start: p.start, title: p.title, skip: p.status === 'skipped' }))
                : [{ start: 1, title: `${cfg.defaultTitle} 1`, skip: false }],
            extract: true,
            busy: false,
            editing: null,
            draft: '',
            error: '',
            preview: null,
            timer: null,
            // آخر محرك اختاره المستخدم إن كان متاحًا، وإلا المجاني
            engine: cfg.engines.some(e => e.key === storedEngine() && e.available) ? storedEngine() : 'tesseract',

            init() {
                this.$watch('engine', v => { try { localStorage.setItem('ocr-engine', v); } catch (e) {} });
                this.poll();
            },

            info(key) { return ENGINE_INFO[key] ?? { icon: 'fa-file-alt', label: key, note: '' }; },
            engineModel(key) { return this.engines.find(e => e.key === key)?.model; },
            busyPart(part) { return ['queued', 'processing'].includes(part.status); },
            hasVersion(part, key) { return part.versions.some(v => v.engine === key); },
            canRead(part) {
                if (part.status === 'pending' || part.status === 'failed') return true;
                // جزء مقروء: يمكن قراءته بمحرك آخر للمقارنة (لا بنفس المحرك، تجنبًا لدفع التكلفة مرتين)
                return part.status === 'done' && !this.hasVersion(part, this.engine);
            },
            readLabel(part) {
                if (part.status === 'failed') return @js(__('Retry with')) + ' ' + this.info(this.engine).label;
                return @js(__('Read with')) + ' ' + this.info(this.engine).label;
            },

            thumb(p) { return `${this.thumbBase}/p${pad(p)}.png`; },
            color(i) { return COLORS[i % COLORS.length]; },
            isStart(p) { return this.parts.some(x => x.start === p); },
            partOf(p) { let i = 0; this.parts.forEach((x, k) => { if (x.start <= p) i = k; }); return i; },
            end(i) { return this.parts[i + 1] ? this.parts[i + 1].start - 1 : this.pageCount; },
            skipped(p) { return this.mode === 'edit' && this.parts[this.partOf(p)].skip; },

            toggleStart(p) {
                if (p === 1) return;
                if (this.isStart(p)) return this.removeStart(p);
                this.parts.push({ start: p, title: `${this.defaultTitle} ${this.parts.length + 1}`, skip: false });
                this.parts.sort((a, b) => a.start - b.start);
            },
            removeStart(p) { this.parts = this.parts.filter(x => x.start !== p); },

            activePages() { return this.parts.reduce((n, x, i) => n + (x.skip ? 0 : this.end(i) - x.start + 1), 0); },
            unreadPages() { return this.server.filter(x => ['pending', 'failed'].includes(x.status)).reduce((n, x) => n + x.pages, 0); },
            // التكلفة التقديرية للمحرك المختار: المجاني صفر، و Gemini غير مقيس بعد
            costLabel(pages) {
                if (this.engine === 'tesseract') return @js(__('free'));
                if (this.engine === 'gemini') return @js(__('low cost (see Google pricing)'));
                const [pin, pout] = PRICES[this.engineModel('claude')] ?? PRICES['claude-opus-5-5'];
                return @js(__('about')) + ' $' + (pages * (TOKENS_PER_PAGE[0] * pin + TOKENS_PER_PAGE[1] * pout) / 1e6).toFixed(2);
            },
            // ما أُنفق على Claude فعليًا (من الرموز المسجلة لكل نسخة)
            spent() {
                const [pin, pout] = PRICES[this.engineModel('claude')] ?? PRICES['claude-opus-5-5'];
                return this.server.flatMap(x => x.versions).filter(v => v.engine === 'claude')
                    .reduce((s, v) => s + (v.input_tokens * pin + v.output_tokens * pout) / 1e6, 0).toFixed(2);
            },
            valid() { return this.parts.every(x => x.title.trim() !== ''); },
            count(status) { return this.server.filter(x => x.status === status).length; },

            badge(status) {
                return ({
                    pending:    { label: @js(__('Not read')),   cls: 'bg-stone-100 text-stone-600' },
                    queued:     { label: @js(__('Queued')),     cls: 'bg-stone-100 text-stone-700' },
                    processing: { label: @js(__('Reading…')),  cls: 'bg-blue-50 text-blue-700' },
                    done:       { label: @js(__('Done')),       cls: 'bg-green-50 text-green-700' },
                    failed:     { label: @js(__('Failed')),     cls: 'bg-red-50 text-red-700' },
                    skipped:    { label: @js(__('Skipped')),    cls: 'bg-stone-50 text-stone-400' },
                })[status];
            },

            ZOOMS: [0.5, 0.75, 1, 1.5, 2, 3],
            zoom: 1,
            loading: false,
            openPreview(p) { this.loading = true; this.zoom = 1; this.preview = p; },
            go(d) {
                const next = Math.min(this.pageCount, Math.max(1, this.preview + d));
                if (next === this.preview) return;
                this.loading = true;
                this.preview = next;
                this.$nextTick(() => this.$refs.viewer && (this.$refs.viewer.scrollTop = 0));
            },
            zoomBy(step) {
                const i = this.ZOOMS.findIndex(z => z >= this.zoom);
                const at = i === -1 ? this.ZOOMS.length - 1 : i;
                this.zoom = this.ZOOMS[Math.min(this.ZOOMS.length - 1, Math.max(0, at + step))];
            },
            onKey(e) {
                if (!this.preview || e.target.tagName === 'INPUT') return;
                const rtl = document.dir === 'rtl';
                if (e.key === 'Escape') this.preview = null;
                if (e.key === '+' || e.key === '=') this.zoomBy(1);
                if (e.key === '-') this.zoomBy(-1);
                if (e.key === '0') this.zoom = 1;
                if (e.key === 'ArrowRight') this.go(rtl ? -1 : 1);
                if (e.key === 'ArrowLeft') this.go(rtl ? 1 : -1);
            },

            async request(url, method = 'GET', body = null) {
                const res = await fetch(url, {
                    method,
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: body && JSON.stringify(body),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || Object.values(data.errors ?? {}).flat()[0] || `HTTP ${res.status}`);
                return data;
            },

            async submit() {
                this.busy = true; this.error = '';
                try {
                    const data = await this.request(this.storeUrl, 'POST', { parts: this.parts, extract: this.extract, engine: this.engine });
                    this.server = data.parts;
                    this.mode = 'status';
                    this.poll();
                } catch (e) { this.error = e.message; }
                this.busy = false;
            },

            async extractPart(part) {
                if (part.sending) return;   // نقرة مزدوجة: طلب واحد فقط
                part.sending = true;
                try {
                    await this.request(`${this.extractUrl}/${part.id}/extract`, 'POST', { engine: this.engine });
                    part.status = 'queued';
                    part.error = null;
                    this.poll();
                } catch (e) { alert(e.message); }
                part.sending = false;
            },

            // تعديل عنوان جزء من لوحة المتابعة
            startEdit(part) {
                this.editing = part.id;
                this.draft = part.title;
                this.$nextTick(() => document.getElementById(`title-${part.id}`)?.select());
            },
            async saveTitle(part) {
                if (this.draft.trim() === part.title) { this.editing = null; return; }
                this.busy = true;
                try {
                    const data = await this.request(`${this.extractUrl}/${part.id}`, 'PATCH', { title: this.draft.trim() });
                    Object.assign(part, data.part);
                    this.editing = null;
                } catch (e) { alert(e.message); }
                this.busy = false;
            },

            async activate(part, engine) {
                try {
                    const data = await this.request(`${this.extractUrl}/${part.id}/activate`, 'POST', { engine });
                    Object.assign(part, data.part);
                } catch (e) { alert(e.message); }
            },

            async extractAll() {
                if (!confirm(@js(__('Read all unread parts with:')) + ` ${this.info(this.engine).label}\n${this.unreadPages()} ${@js(__('pages'))} · ${this.costLabel(this.unreadPages())}`)) return;
                this.busy = true;
                try {
                    this.server = (await this.request(this.extractAllUrl, 'POST', { engine: this.engine })).parts;
                    this.poll();
                } catch (e) { alert(e.message); }
                this.busy = false;
            },

            resplit() {
                this.parts = this.server.map(p => ({ start: p.start, title: p.title, skip: p.status === 'skipped' }));
                this.mode = 'edit';
            },

            // متابعة التقدم ما دام هناك جزء في الانتظار أو قيد القراءة
            poll() {
                clearTimeout(this.timer);
                if (!this.server.some(x => ['queued', 'processing'].includes(x.status))) return;
                this.timer = setTimeout(async () => {
                    try { this.server = (await this.request(this.statusUrl)).parts; } catch (e) {}
                    this.poll();
                }, 4000);
            },
        };
    }
</script>
</body>
</html>
