@php $rtl = app()->getLocale() === 'ar'; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Import text') }} · {{ $bookTitle }}</title>
    @include('partials.fonts')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="book-site bg-stone-100 text-stone-800 antialiased"
      x-data="importer(@js([
          'paragraphs' => $paragraphs,
          'storeUrl' => route('book-import.store', $book->book_identify),
          'titlesUrl' => route('book-import.titles', $book->book_identify),
          'sectionsUrl' => route('book-import.sections', $book->book_identify),
          'providers' => $titleProviders,
          'defaultProvider' => $defaultTitleProvider,
          'current' => $current,
          'linkedOutputs' => $linkedOutputs,
          'openingTitle' => __('Opening'),
          'longChapter' => 6000,
          'pageSize' => 500,
      ]))">

<!-- الشريط العلوي -->
<header class="sticky top-0 z-30 bg-white border-b border-stone-200">
    <div class="px-4 h-16 flex items-center gap-3">
        <a href="{{ route('books.index') }}" class="w-9 h-9 grid place-items-center rounded-full text-stone-500 hover:bg-stone-100" title="{{ __('Library') }}">
            <i class="fas fa-arrow-{{ $rtl ? 'right' : 'left' }}"></i>
        </a>
        <div class="min-w-0 flex-1">
            <p class="text-xs text-stone-500">{{ __('Import text') }} · <span dir="ltr">{{ $fileName }}</span> · <span class="tabular-nums" x-text="paragraphs.length"></span> {{ __('paragraphs') }}</p>
            <h1 class="font-semibold text-stone-900 truncate" dir="auto">{{ $bookTitle }}</h1>
        </div>
        <nav class="flex items-center gap-1 text-sm">
            <a href="{{ route('books.show', $book->siteKey()) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-stone-600 hover:bg-stone-100" title="{{ __('Book page') }}">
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

    <!-- اللوحة الجانبية: الفصول -->
    <aside class="lg:sticky lg:top-16 lg:h-[calc(100vh-4rem)] lg:overflow-y-auto bg-white border-b lg:border-b-0 lg:border-e border-stone-200 p-4 flex flex-col gap-4">
        <div>
            <p class="text-sm text-stone-600 leading-relaxed">
                {{ __('Click a paragraph to start a new chapter there. Suggested starts come from the file headings; review them before saving.') }}
            </p>
        </div>

        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-stone-900">{{ __('Chapters') }} <span class="tabular-nums text-stone-500" x-text="'(' + chapters.length + ')'"></span></h2>
            <div class="flex gap-1 text-xs">
                <template x-if="hasCurrent">
                    <button type="button" @click="useCurrent()" class="px-2 py-1 rounded-md text-blue-700 hover:bg-blue-50">{{ __('Current split') }}</button>
                </template>
                <button type="button" @click="useSuggestions()" class="px-2 py-1 rounded-md text-blue-700 hover:bg-blue-50">{{ __('Use suggestions') }}</button>
                <button type="button" @click="clearAll()" class="px-2 py-1 rounded-md text-stone-500 hover:bg-stone-100">{{ __('Clear') }}</button>
            </div>
        </div>

        <div class="rounded-lg bg-violet-50 ring-1 ring-violet-200 p-2.5 space-y-2">
            {{-- اختيار المساعد الذكي --}}
            <div class="grid grid-cols-3 gap-1 rounded-lg bg-white ring-1 ring-violet-200 p-0.5 text-xs">
                <template x-for="(p, key) in cfg.providers" :key="key">
                    <button type="button" @click="setProvider(key)" :disabled="!p.ready || naming || splitting"
                            :title="p.ready ? (p.model || p.label) : @js(__('Not configured'))"
                            :class="provider === key ? 'bg-violet-600 text-white' : 'text-violet-800 hover:bg-violet-50'"
                            class="inline-flex items-center justify-center gap-1 px-2 py-1.5 rounded-md font-medium truncate disabled:opacity-40 disabled:cursor-not-allowed">
                        <i class="fas" :class="{ gemini: 'fa-star', claude: 'fa-feather-alt', local: 'fa-desktop' }[key]"></i>
                        <span class="truncate" x-text="key === 'local' ? @js(__('Local')) : p.label"></span>
                        <template x-if="p.online !== null">
                            <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="p.online ? 'bg-green-500' : 'bg-amber-500'"></span>
                        </template>
                    </button>
                </template>
            </div>
            <template x-if="provider === 'local' && cfg.providers.local.online === false">
                <p class="text-xs text-amber-800">{{ __('Processing machine is offline: connect it, or choose another assistant') }}</p>
            </template>
            <div class="flex items-center gap-2">
                <button type="button" @click="smartTitles()" :disabled="naming || splitting || chapters.length === 0 || !provider"
                        class="flex-1 inline-flex items-center justify-center gap-2 px-3 py-2 rounded-lg bg-violet-600 text-white text-sm font-medium hover:bg-violet-700 disabled:opacity-50">
                    <i class="fas" :class="naming ? 'fa-spinner fa-spin' : 'fa-magic'"></i>
                    <span x-text="naming ? @js(__('Reading the chapters...')) : @js(__('Smart chapter titles'))"></span>
                </button>
                <button type="button" x-show="beforeNaming" @click="undoTitles()" class="px-2.5 py-2 rounded-lg text-sm text-violet-700 hover:bg-violet-100" title="{{ __('Restore the previous titles') }}">
                    <i class="fas fa-undo"></i>
                </button>
            </div>
            <p class="text-xs text-violet-900/80 leading-relaxed">{{ __('AI reads the start of each chapter and suggests a descriptive title, used as the file name. One small request; review the titles before saving.') }}</p>
            <template x-if="namingNote">
                <p class="text-xs text-violet-800" x-text="namingNote"></p>
            </template>

            {{-- تقسيم موضوعي مقترح للفصول الطويلة --}}
            <div class="border-t border-violet-200 pt-2 space-y-2">
                <div class="flex items-center gap-2 text-xs text-violet-900">
                    <span class="shrink-0">{{ __('Section size') }}</span>
                    <div class="flex-1 grid grid-cols-3 gap-1 rounded-lg bg-white ring-1 ring-violet-200 p-0.5">
                        <template x-for="size in [1500, 3000, 5000]" :key="size">
                            <button type="button" @click="setSplitTarget(size)" :disabled="splitting"
                                    :class="splitTarget === size ? 'bg-violet-600 text-white' : 'text-violet-800 hover:bg-violet-50'"
                                    class="px-1.5 py-1 rounded-md tabular-nums disabled:opacity-50"
                                    x-text="'~' + size.toLocaleString()"></button>
                        </template>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" @click="splitting ? (splitCancel = true) : smartSplit()" :disabled="naming || chapters.length === 0 || !provider || splitCancel"
                            class="flex-1 inline-flex items-center justify-center gap-2 px-3 py-2 rounded-lg text-sm font-medium disabled:opacity-50"
                            :class="splitting ? 'bg-white text-violet-700 ring-1 ring-violet-300 hover:bg-violet-100' : 'bg-violet-600 text-white hover:bg-violet-700'">
                        <i class="fas" :class="splitting ? 'fa-stop' : 'fa-stream'"></i>
                        <span x-text="splitting ? (splitCancel ? @js(__('Stopping...')) : @js(__('Stop'))) : @js(__('Suggest thematic sections'))"></span>
                    </button>
                    <button type="button" x-show="beforeSplit && !splitting" @click="undoSplit()" class="px-2.5 py-2 rounded-lg text-sm text-violet-700 hover:bg-violet-100" title="{{ __('Remove the suggested sections') }}">
                        <i class="fas fa-undo"></i>
                    </button>
                </div>
                {{-- توقف التقسيم (إيقاف أو خطأ): نكمل من الموضع نفسه دون إعادة ما تم --}}
                <button type="button" x-show="splitRest && !splitting" @click="resumeSplit()" :disabled="naming || !provider"
                        class="w-full inline-flex items-center justify-center gap-2 px-3 py-2 rounded-lg text-sm font-medium bg-white text-violet-700 ring-1 ring-violet-300 hover:bg-violet-100 disabled:opacity-50">
                    <i class="fas fa-play"></i>{{ __('Continue from where it stopped') }}
                </button>
                <template x-if="splitting">
                    <div class="space-y-1">
                        <div class="h-1.5 rounded-full bg-violet-200 overflow-hidden">
                            <div class="h-full bg-violet-600 transition-all" :style="'width:' + Math.round(splitDone * 100) + '%'"></div>
                        </div>
                        <p class="text-xs text-violet-800 tabular-nums" x-text="splitStatus"></p>
                    </div>
                </template>
                <p class="text-xs text-violet-900/80 leading-relaxed">{{ __('AI reads every chapter longer than one and a half times the chosen size and suggests where its topic changes, with a title for each new section. Existing chapter starts are kept. Suggested sections are marked in violet: remove any you do not want, then save.') }}</p>
                <template x-if="splitNote">
                    <p class="text-xs text-violet-800" x-text="splitNote"></p>
                </template>
            </div>
        </div>

        <ol class="space-y-1.5 text-sm flex-1 lg:overflow-y-auto -mx-1 px-1">
            <template x-for="(c, n) in chapters" :key="c.start">
                <li class="flex items-start gap-2 p-2 rounded-lg ring-1 ring-stone-200 hover:ring-blue-300">
                    <button type="button" @click="jump(c.start)" class="shrink-0 w-6 h-6 mt-1 grid place-items-center rounded-full text-white text-xs tabular-nums"
                            :class="c.ai ? 'bg-violet-600' : 'bg-blue-600'" :title="c.ai ? @js(__('Section suggested by AI')) : ''" x-text="n + 1"></button>
                    <div class="min-w-0 flex-1">
                        <input type="text" x-model="starts[c.start]" maxlength="200" dir="auto"
                               class="w-full rounded-md border-stone-200 text-sm py-1 focus:border-blue-500 focus:ring-blue-500">
                        <p class="mt-1 text-xs tabular-nums" :class="c.words > cfg.longChapter ? 'text-amber-700' : 'text-stone-400'">
                            <span x-text="c.words.toLocaleString()"></span> {{ __('words') }}
                            <template x-if="c.words > cfg.longChapter">
                                <span><i class="fas fa-exclamation-triangle ms-1"></i> {{ __('long — consider splitting') }}</span>
                            </template>
                        </p>
                        <button type="button" x-show="c.words > splitTarget" @click="splitChapter(c.start)" :disabled="splitting || naming || !provider"
                                class="mt-1 inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-xs font-medium text-violet-700 bg-violet-50 ring-1 ring-violet-200 hover:bg-violet-100 disabled:opacity-50">
                            <i class="fas" :class="splittingStart === c.start ? 'fa-spinner fa-spin' : 'fa-stream'"></i>{{ __('Split this chapter') }}
                        </button>
                    </div>
                    <button type="button" x-show="c.start > 0" @click="toggle(c.start)" class="shrink-0 w-7 h-7 grid place-items-center rounded-full text-stone-400 hover:bg-red-50 hover:text-red-600" title="{{ __('Remove split here') }}">
                        <i class="fas fa-times text-xs"></i>
                    </button>
                </li>
            </template>
        </ol>

        <div class="border-t border-stone-200 pt-4 space-y-3">
            {{-- التقسيم المعروض هو الحالي نفسه: الحفظ يعيد تسمية الملفات فقط (الأعداد تتبع آخر حفظ) --}}
            <p x-show="current.total > 0 && sameAsCurrent" class="text-xs text-green-800 bg-green-50 ring-1 ring-green-200 rounded-lg p-2.5">
                <i class="fas fa-check-circle me-1"></i><span x-text="@js(__('This is the current split of the book (:count files, including manual edits from the files page). Saving only renames the files; processing outputs stay linked.')).replace(':count', current.total)"></span>
            </p>
            <p x-show="current.total > 0 && !sameAsCurrent" class="text-xs text-amber-800 bg-amber-50 ring-1 ring-amber-200 rounded-lg p-2.5">
                <i class="fas fa-exclamation-triangle me-1"></i><span x-text="@js(__('This split differs from the current :count files. Saving rewrites the chapters from the original file and moves the current files to a backup folder; manual edits are lost.')).replace(':count', current.total)"></span>
                <strong x-show="linkedOutputs > 0" class="block mt-1" x-text="@js(__(':count processing outputs are linked to the current files. Saving a new split deletes them (after a confirmation, with a backup copy) and can reprocess the new chapters.')).replace(':count', linkedOutputs)"></strong>
            </p>
            @if ($existingCount && $current['matched'] < $current['total'])
                <p x-show="!hasCurrent" class="text-xs text-stone-600 bg-stone-50 ring-1 ring-stone-200 rounded-lg p-2.5">
                    <i class="fas fa-info-circle me-1"></i>{{ __('Only :matched of the :total current files could be located in the original file (their text was edited), so the current split cannot be shown here. To rename the chapters, use "Rename chapters" on the files page.', ['matched' => $current['matched'], 'total' => $current['total']]) }}
                    <a href="{{ route('file-manager.show', $book->book_identify) }}" class="text-blue-700 underline">{{ __('Files') }}</a>
                </p>
            @endif
            <p class="text-xs text-stone-500" x-show="longCount > 0">
                <i class="fas fa-lightbulb me-1 text-amber-500"></i>{{ __('Very long chapters can be cut off when enhanced or translated. Split them at subheadings.') }}
            </p>

            <button type="button" @click="save()" :disabled="saving || splitting || chapters.length === 0"
                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-blue-600 text-white font-medium hover:bg-blue-700 disabled:opacity-50">
                <i class="fas" :class="saving ? 'fa-spinner fa-spin' : 'fa-check'"></i>
                <span x-text="saving ? @js(__('Saving...')) : @js(__('Save chapters'))"></span>
            </button>

            <template x-if="error">
                <p class="text-sm text-red-700 bg-red-50 rounded-lg p-2.5" x-text="error"></p>
            </template>

            <template x-if="result">
                <div class="text-sm bg-green-50 ring-1 ring-green-200 rounded-lg p-3 space-y-2">
                    <p class="text-green-800 font-medium"><i class="fas fa-check-circle me-1"></i><span x-text="result.message"></span></p>
                    <div class="flex flex-wrap gap-2">
                        <a x-show="result.run_url" :href="result.run_url" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-green-600 text-white hover:bg-green-700">
                            <i class="fas fa-tasks"></i>{{ __('Follow the reprocessing') }}
                        </a>
                        <a :href="result.process_url" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-600 text-white hover:bg-blue-700">
                            <i class="fas fa-cogs"></i>{{ __('Go to AI processing') }}
                        </a>
                        <a :href="result.files_url" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white ring-1 ring-stone-200 text-stone-700 hover:bg-stone-50">
                            <i class="fas fa-folder-open"></i>{{ __('View files') }}
                        </a>
                    </div>
                </div>
            </template>
        </div>
    </aside>

    <!-- النص -->
    <main class="p-4 lg:p-6 min-w-0">
        <div class="max-w-4xl mx-auto">
            <div class="sticky top-16 z-20 -mx-1 px-1 py-2 bg-stone-100 flex flex-wrap items-center gap-2">
                <div class="inline-flex rounded-lg bg-white ring-1 ring-stone-200 p-0.5 text-sm">
                    <button type="button" @click="filter = 'headings'" :class="filter === 'headings' ? 'bg-blue-600 text-white' : 'text-stone-600 hover:bg-stone-50'" class="px-3 py-1.5 rounded-md">
                        {{ __('Headings and starts') }}
                    </button>
                    <button type="button" @click="filter = 'all'" :class="filter === 'all' ? 'bg-blue-600 text-white' : 'text-stone-600 hover:bg-stone-50'" class="px-3 py-1.5 rounded-md">
                        {{ __('All paragraphs') }}
                    </button>
                </div>
                <div class="relative flex-1 min-w-[12rem]">
                    <i class="fas fa-search absolute top-1/2 -translate-y-1/2 start-3 text-stone-400 text-sm"></i>
                    <input type="search" x-model.debounce.250ms="query" placeholder="{{ __('Search the text') }}" dir="auto"
                           class="w-full rounded-lg border-stone-200 ps-9 text-sm focus:border-blue-500 focus:ring-blue-500">
                </div>
                <span class="text-xs text-stone-500 tabular-nums" x-text="visible.length + ' / ' + paragraphs.length"></span>
            </div>

            <template x-if="filter === 'headings' && visible.length <= 1 && !query">
                <p class="mt-4 text-sm text-stone-600 bg-white rounded-xl ring-1 ring-stone-200 p-4">
                    <i class="fas fa-info-circle me-1 text-blue-500"></i>{{ __('No headings were detected in this file. Show all paragraphs and click where each chapter starts.') }}
                </p>
            </template>

            <ol class="mt-3 space-y-1.5" dir="{{ $contentDir }}">
                <template x-for="i in shown" :key="i">
                    <li :id="'para-' + i">
                        <div class="group flex gap-3 rounded-xl px-3 py-2.5 cursor-pointer ring-1 transition"
                             :class="i in starts ? (aiStarts[i] ? 'bg-violet-50 ring-violet-300' : 'bg-blue-50 ring-blue-300') : 'bg-white ring-stone-200 hover:ring-blue-300'"
                             @click="toggle(i)">
                            <span class="shrink-0 w-12 text-xs tabular-nums text-stone-400 pt-0.5" x-text="'#' + (i + 1)"></span>
                            <div class="min-w-0 flex-1">
                                <template x-if="i in starts">
                                    <p class="text-xs font-semibold mb-1" :class="aiStarts[i] ? 'text-violet-700' : 'text-blue-700'">
                                        <i class="fas fa-cut me-1"></i>{{ __('Chapter') }} <span class="tabular-nums" x-text="chapterNumber(i)"></span>
                                        <template x-if="aiStarts[i]">
                                            <span class="ms-1 font-normal"><i class="fas fa-magic me-0.5"></i>{{ __('Section suggested by AI') }}</span>
                                        </template>
                                    </p>
                                </template>
                                <p class="leading-relaxed break-words"
                                   :class="paragraphs[i].h !== null ? 'font-bold text-stone-900' : 'text-stone-700 text-sm'"
                                   x-text="paragraphs[i].p"></p>
                                <template x-if="i in starts">
                                    <input type="text" x-model="starts[i]" @click.stop maxlength="200" dir="auto"
                                           placeholder="{{ __('Chapter title') }}"
                                           class="mt-2 w-full rounded-md border-blue-200 text-sm py-1.5 focus:border-blue-500 focus:ring-blue-500">
                                </template>
                            </div>
                            <span class="shrink-0 flex flex-col items-end gap-1">
                                <template x-if="paragraphs[i].h !== null">
                                    <span class="px-1.5 py-0.5 rounded bg-stone-100 text-[10px] font-semibold text-stone-500" x-text="paragraphs[i].h === 0 ? 'T' : 'H' + paragraphs[i].h"></span>
                                </template>
                                <template x-if="paragraphs[i].s && !(i in starts)">
                                    <span class="px-1.5 py-0.5 rounded bg-amber-50 text-[10px] text-amber-700">{{ __('suggested') }}</span>
                                </template>
                            </span>
                        </div>
                    </li>
                </template>
            </ol>

            {{-- الملفات الكبيرة (آلاف الفقرات): نرسم دفعة واحدة كل مرة حتى لا يتجمّد المتصفح --}}
            <template x-if="visible.length > limit">
                <div class="mt-4 text-center">
                    <button type="button" @click="limit += cfg.pageSize" class="px-4 py-2 rounded-lg bg-white ring-1 ring-stone-200 text-sm text-blue-700 hover:bg-blue-50">
                        {{ __('Show more') }} <span class="tabular-nums text-stone-500" x-text="'(' + (visible.length - limit).toLocaleString() + ')'"></span>
                    </button>
                </div>
            </template>
        </div>
    </main>
</div>

<script>
    function importer(cfg) {
        return {
            cfg,
            paragraphs: cfg.paragraphs,
            current: cfg.current,             // التقسيم المحفوظ (يتحدّث بعد كل حفظ)
            linkedOutputs: cfg.linkedOutputs,
            starts: {},          // رقم الفقرة ← عنوان الفصل
            filter: 'headings',
            query: '',
            limit: 0,            // عدد الفقرات المرسومة من القائمة الظاهرة
            saving: false,
            naming: false,
            provider: null,      // المساعد الذكي المختار لاقتراح العناوين
            namingNote: null,
            beforeNaming: null,  // العناوين قبل الاقتراح الذكي، للتراجع
            aiStarts: {},        // بدايات أقسام اقترحها التقسيم الموضوعي (تُميَّز بلون)
            splitting: false,
            splitCancel: false,
            splitTarget: 3000,   // حجم القسم المطلوب بالكلمات
            splitDone: 0,        // نسبة التقدم 0..1
            splitStatus: '',
            splitNote: null,
            beforeSplit: null,   // التقسيم قبل الاقتراح، للتراجع
            splitRest: null,     // ما بقي من تقسيم توقف: { target, queue }، للإكمال
            splittingStart: null, // بداية الفصل الذي يُقسَّم الآن
            result: null,
            error: null,
            prefix: [],          // مجموع الكلمات التراكمي لحساب حجم كل فصل بسرعة

            init() {
                const ready = Object.keys(cfg.providers).filter(k => cfg.providers[k].ready);
                const saved = localStorage.getItem('importTitlesProvider');
                this.splitTarget = [1500, 3000, 5000].includes(+localStorage.getItem('importSplitTarget')) ? +localStorage.getItem('importSplitTarget') : 3000;
                this.provider = ready.includes(saved) ? saved : (ready.includes(cfg.defaultProvider) ? cfg.defaultProvider : (ready[0] ?? null));
                let total = 0;
                this.prefix = [0, ...this.paragraphs.map(p => (total += p.w))];
                // الكتاب مقسّم مسبقًا: نعرض تقسيمه الحالي (ما يعمل عليه المعالج) لا الاقتراح الآلي
                if (this.hasCurrent) this.useCurrent(); else this.useSuggestions();
                // ملف بلا عناوين: نعرض كل الفقرات مباشرة
                if (this.paragraphs.filter(p => p.h !== null || p.s).length <= 1) this.filter = 'all';
                this.limit = cfg.pageSize;
                this.$watch('filter', () => this.limit = cfg.pageSize);
                this.$watch('query', () => this.limit = cfg.pageSize);
            },

            get shown() {
                return this.visible.slice(0, this.limit);
            },

            titleFor(i) {
                const p = this.paragraphs[i];
                if (i === 0 && p.h === null && !p.s) return cfg.openingTitle;
                if (i === 0 && p.h === null && p.p.length > 120) return cfg.openingTitle;
                return p.p.replace(/…$/, '').slice(0, 120).trim();
            },

            useSuggestions() {
                const starts = {};
                this.paragraphs.forEach((p, i) => { if (p.s) starts[i] = this.titleFor(i); });
                starts[0] ??= cfg.openingTitle;
                this.starts = starts;
                this.aiStarts = {};
                this.splitRest = null;
                this.result = null;
            },

            get hasCurrent() {
                return this.current.total > 0 && this.current.matched === this.current.total;
            },

            useCurrent() {
                this.starts = { ...this.current.starts };
                this.starts[0] ??= cfg.openingTitle;
                this.aiStarts = {};
                this.splitRest = null;
                this.result = null;
            },

            // نفس مواضع التقسيم الحالية (العناوين قد تختلف): الحفظ = إعادة تسمية
            get sameAsCurrent() {
                if (!this.hasCurrent) return false;
                const a = Object.keys(this.current.starts).map(Number).sort((x, y) => x - y);
                const b = this.startList;
                return a.length === b.length && a.every((v, i) => v === b[i]);
            },

            clearAll() {
                this.starts = { 0: this.starts[0] ?? cfg.openingTitle };
                this.aiStarts = {};
                this.splitRest = null;
                this.result = null;
            },

            toggle(i) {
                if (i === 0) return; // الفصل الأول يبدأ دائمًا من أول النص
                if (i in this.starts) { delete this.starts[i]; delete this.aiStarts[i]; }
                else this.starts[i] = this.titleFor(i);
                this.starts = { ...this.starts };
                this.result = null;
            },

            get startList() {
                return Object.keys(this.starts).map(Number).sort((a, b) => a - b);
            },

            get chapters() {
                const list = this.startList;
                return list.map((start, n) => {
                    const end = list[n + 1] ?? this.paragraphs.length;
                    return { start, end, title: this.starts[start], words: this.prefix[end] - this.prefix[start], ai: !!this.aiStarts[start] };
                });
            },

            get longCount() {
                return this.chapters.filter(c => c.words > cfg.longChapter).length;
            },

            chapterNumber(i) {
                return this.startList.indexOf(i) + 1;
            },

            get visible() {
                const q = this.query.trim();
                const out = [];
                this.paragraphs.forEach((p, i) => {
                    if (this.filter === 'headings' && !(p.h !== null || p.s || i in this.starts)) return;
                    if (q && !p.p.includes(q)) return;
                    out.push(i);
                });
                return out;
            },

            jump(i) {
                if (!this.visible.includes(i)) { this.filter = 'all'; this.query = ''; }
                // بعد أن تعيد المراقبات ضبط الحد: نوسّعه حتى يصل الفقرة ثم ننتقل إليها
                this.$nextTick(() => {
                    const at = this.visible.indexOf(i);
                    if (at >= this.limit) this.limit = at + cfg.pageSize;
                    this.$nextTick(() => document.getElementById('para-' + i)?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
                });
            },

            setProvider(key) {
                this.provider = key;
                localStorage.setItem('importTitlesProvider', key);
            },

            async smartTitles() {
                this.naming = true;
                this.error = null;
                this.namingNote = null;
                try {
                    const res = await fetch(cfg.titlesUrl, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                        body: JSON.stringify({ provider: this.provider, parts: this.chapters.map(c => ({ start: c.start, title: String(c.title ?? '').trim() })) }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(data.message || @js(__('Could not get titles.')));

                    const before = { ...this.starts };
                    let changed = 0;
                    for (const [start, title] of Object.entries(data.titles || {})) {
                        if (start in this.starts && this.starts[start] !== title) { this.starts[start] = title; changed++; }
                    }
                    this.starts = { ...this.starts };
                    this.beforeNaming = before;
                    this.result = null;
                    this.namingNote = @js(__(':count titles updated by')).replace(':count', changed) + ' ' + data.provider;
                    if (data.missing > 0) this.namingNote += ' · ' + @js(__(':count chapters kept their titles (the assistant did not answer for them). Try again for the rest.')).replace(':count', data.missing);
                } catch (e) {
                    this.error = e.message;
                } finally {
                    this.naming = false;
                }
            },

            setSplitTarget(size) {
                this.splitTarget = size;
                localStorage.setItem('importSplitTarget', size);
            },

            // تقسيم موضوعي: كل فصل أطول من 1.5 × الحجم المطلوب يُقرأ نافذةً بعد نافذة،
            // وتُضاف الأقسام المقترحة إلى الصفحة فور وصولها (لا يُحفظ شيء حتى الضغط على الحفظ)
            smartSplit() {
                return this.startSplit(this.chapters.filter(c => c.words > this.splitTarget * 1.5));
            },

            // فصل واحد يختاره المستخدم من القائمة
            splitChapter(start) {
                return this.startSplit(this.chapters.filter(c => c.start === start));
            },

            startSplit(chapters) {
                this.error = null;
                this.splitNote = null;
                if (chapters.length === 0) {
                    this.splitNote = @js(__('No chapter is long enough to split at this size.'));
                    return;
                }
                if (chapters.every(c => c.end - c.start < 2)) {
                    this.splitNote = @js(__('This chapter is a single paragraph in the original file, so it cannot be split here.'));
                    return;
                }
                this.beforeSplit = { starts: { ...this.starts }, ai: { ...this.aiStarts } };
                return this.runSplit(this.splitTarget, chapters.map(c => ({ start: c.start, from: c.start, previous: String(c.title ?? ''), continued: false })));
            },

            // إكمال تقسيم توقف (زر الإيقاف أو خطأ) من أول نافذة لم تُقرأ
            resumeSplit() {
                const { target, queue } = this.splitRest;
                this.error = null;
                this.splitNote = null;
                this.beforeSplit ??= { starts: { ...this.starts }, ai: { ...this.aiStarts } };
                // فصل لم يبدأ وحذف المستخدم بدايته بعد التوقف: لم يعد موجودًا
                return this.runSplit(target, queue.filter(q => q.from > q.start || q.start in this.starts).map(q => ({ ...q })));
            },

            // queue: الفصول الباقية، ولكل منها الموضع الذي وصلت إليه القراءة (from)
            async runSplit(target, queue) {
                // نهاية الفصل من التقسيم المعروض الآن، فقد يكون المستخدم عدّله بعد التوقف
                const endOf = q => this.startList.find(s => s > q.from) ?? this.paragraphs.length;
                const wordsLeft = () => queue.reduce((sum, q) => sum + this.prefix[endOf(q)] - this.prefix[q.from], 0);
                const total = wordsLeft() || 1, count = queue.length;
                let added = 0, provider = '';

                this.splitting = true;
                this.splitCancel = false;
                this.splitRest = null;
                this.splitDone = 0;
                try {
                    while (queue.length && !this.splitCancel) {
                        const q = queue[0], to = endOf(q);
                        this.splittingStart = q.start;
                        this.splitStatus = @js(__('Chapter :n of :total')).replace(':n', count - queue.length + 1).replace(':total', count)
                            + ' · ' + @js(__(':count sections suggested')).replace(':count', added);
                        const res = await fetch(cfg.sectionsUrl, {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                            body: JSON.stringify({ provider: this.provider, from: q.from, to, target, previous: q.previous.slice(0, 200), continued: q.continued }),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) throw new Error(data.message || @js(__('Could not get sections.')));
                        provider = data.provider;

                        for (const s of data.sections || []) {
                            q.previous = s.title;
                            if (s.start in this.starts) continue; // بداية قائمة تبقى بعنوانها
                            added++;
                            this.starts[s.start] = s.title;
                            this.aiStarts[s.start] = true;
                        }
                        this.starts = { ...this.starts };
                        this.aiStarts = { ...this.aiStarts };
                        this.result = null;

                        if (data.next === null || data.next === undefined) {
                            queue.shift();
                        } else {
                            q.from = data.next;
                            q.continued = !!data.continued;
                        }
                        this.splitDone = Math.min(1, Math.max(0, 1 - wordsLeft() / total));
                    }
                } catch (e) {
                    this.error = e.message;
                } finally {
                    this.splitNote = added || !this.error ? @js(__(':count sections suggested')).replace(':count', added) + (provider ? ' · ' + provider : '') : null;
                    if (queue.length) {
                        this.splitRest = { target, queue };
                        if (this.splitNote) this.splitNote += ' · ' + @js(__('Stopped before the end.'));
                    }
                    this.splitting = false;
                    this.splitCancel = false;
                    this.splittingStart = null;
                    // لا شيء للتراجع عنه إن لم تُضف أقسام (الإكمال يحتفظ بما قبل التقسيم الأول)
                    if (this.beforeSplit && Object.keys(this.starts).length === Object.keys(this.beforeSplit.starts).length) this.beforeSplit = null;
                }
            },

            undoSplit() {
                if (!this.beforeSplit) return;
                this.starts = { ...this.beforeSplit.starts };
                this.aiStarts = { ...this.beforeSplit.ai };
                this.beforeSplit = null;
                this.splitRest = null;
                this.splitNote = null;
                this.result = null;
            },

            undoTitles() {
                if (!this.beforeNaming) return;
                // نستعيد العناوين فقط، ونُبقي أي تعديل في مواضع التقسيم بعد الاقتراح
                for (const start of Object.keys(this.starts)) {
                    if (start in this.beforeNaming) this.starts[start] = this.beforeNaming[start];
                }
                this.starts = { ...this.starts };
                this.beforeNaming = null;
                this.namingNote = null;
            },

            async save(reset = null) {
                const empty = this.chapters.find(c => !String(c.title ?? '').trim());
                if (empty) { this.error = @js(__('Every chapter needs a title.')); this.jump(empty.start); return; }

                this.saving = true;
                this.error = null;
                this.result = null;
                const parts = this.chapters.map(c => ({ start: c.start, title: c.title.trim() }));
                const mode = this.sameAsCurrent ? 'rename' : 'rewrite';
                try {
                    const res = await fetch(cfg.storeUrl, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                        body: JSON.stringify({
                            parts,
                            mode,
                            ...(reset ? { reset } : {}),
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (data.needs_reset) {
                        // الكتاب معالَج: تحذير بما سيُحذف، ثم إعادة الحفظ بالتأكيد
                        this.saving = false;
                        const confirmed = await outputsResetDialog(data.reset);
                        if (confirmed) return this.save(confirmed);
                        return;
                    }
                    if (!res.ok) throw new Error(data.message || @js(__('Saving failed.')));
                    this.result = data;
                    // ما حُفظ صار هو التقسيم الحالي: زر "التقسيم الحالي" والحفظ التالي يعتمدان عليه
                    this.current = { starts: Object.fromEntries(parts.map(p => [p.start, p.title])), matched: parts.length, total: parts.length };
                    if (mode === 'rewrite') this.linkedOutputs = 0;
                    if (data.run_url) setTimeout(() => { window.location.href = data.run_url; }, 2500);
                } catch (e) {
                    this.error = e.message;
                } finally {
                    this.saving = false;
                }
            },
        };
    }
</script>
@include('partials.outputs-reset-dialog')
</body>
</html>
