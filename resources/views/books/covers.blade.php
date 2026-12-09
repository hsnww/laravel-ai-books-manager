@php $rtl = app()->getLocale() === 'ar'; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Book covers') }} · {{ $bookTitle }}</title>
    @include('partials.fonts')
    {{-- خطوط الأغلفة للمعاينة في القائمة --}}
    <link href="{{ $fontsCss }}" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="book-site bg-stone-100 text-stone-800 antialiased min-h-screen"
      x-data="coverStudio(@js([
          'covers' => $covers,
          'storeUrl' => route('book-covers.store', $book->book_identify),
          'fonts' => $fonts,
          'deleteUrl' => url("book-covers/{$book->book_identify}"),
          'language' => $defaultLanguage,
          'claudeReady' => $claudeReady,
          'geminiReady' => $geminiReady,
          'localReady' => $localReady,
      ]))">

<header class="sticky top-0 z-30 bg-white border-b border-stone-200">
    <div class="px-4 h-16 flex items-center gap-3">
        <a href="{{ route('dashboard') }}" class="w-9 h-9 grid place-items-center rounded-full text-stone-500 hover:bg-stone-100" title="{{ __('Dashboard') }}">
            <i class="fas fa-arrow-{{ $rtl ? 'right' : 'left' }}"></i>
        </a>
        <div class="min-w-0 flex-1">
            <p class="text-xs text-stone-500">{{ __('Book covers') }} · <span dir="ltr">400×600 PNG</span></p>
            <h1 class="font-semibold text-stone-900 truncate" dir="auto">{{ $bookTitle }}</h1>
        </div>
        <nav class="flex items-center gap-1 text-sm">
            <a href="{{ route('books.show', $book->siteKey()) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-stone-600 hover:bg-stone-100" title="{{ __('Book page') }}">
                <i class="fas fa-book-reader"></i><span class="hidden md:inline">{{ __('Book page') }}</span>
            </a>
            <a href="{{ route('books.index') }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-stone-600 hover:bg-stone-100" title="{{ __('Library') }}">
                <i class="fas fa-book-open"></i><span class="hidden md:inline">{{ __('Library') }}</span>
            </a>
        </nav>
    </div>
</header>

<main class="max-w-6xl mx-auto px-4 py-8 lg:grid lg:grid-cols-[20rem_minmax(0,1fr)] lg:gap-8">

    <!-- نموذج التصميم -->
    <section class="bg-white rounded-2xl ring-1 ring-stone-200 p-5 h-fit lg:sticky lg:top-24 space-y-4">
        <h2 class="font-semibold text-stone-900"><i class="fas fa-palette me-1.5 text-stone-400"></i>{{ __('Design a cover') }}</h2>

        <label class="block">
            <span class="text-sm text-stone-600">{{ __('Cover language') }}</span>
            <select x-model="form.language" class="mt-1 w-full rounded-lg border-stone-300 text-sm focus:border-blue-500 focus:ring-blue-500">
                @foreach ($languages as $name => $native)
                    <option value="{{ $name }}">{{ $native }}{{ $native !== $name ? " ({$name})" : '' }}</option>
                @endforeach
            </select>
            <span class="mt-1 block text-xs text-stone-500" x-show="existing(form.language)">{{ __('A cover in this language exists; designing again replaces it.') }}</span>
        </label>

        <label class="block">
            <span class="text-sm text-stone-600">{{ __('Volume / part (optional)') }}</span>
            <input type="text" x-model="form.part" maxlength="40" dir="auto" placeholder="{{ __('e.g. Part one') }}"
                   class="mt-1 w-full rounded-lg border-stone-300 text-sm focus:border-blue-500 focus:ring-blue-500">
        </label>

        <label class="block">
            <span class="text-sm text-stone-600">{{ __('Note to the designer (optional)') }}</span>
            <textarea x-model="form.note" maxlength="300" rows="2" dir="auto" placeholder="{{ __('e.g. calm blue tones, classical style') }}"
                      class="mt-1 w-full rounded-lg border-stone-300 text-sm focus:border-blue-500 focus:ring-blue-500"></textarea>
            <span class="text-xs text-stone-400">{{ __('Used by the AI designers only (local model, Claude, Gemini).') }}</span>
        </label>

        {{-- المظهر: يتقدم على اختيار المصمم؛ الفارغ = تلقائي --}}
        <details class="rounded-xl ring-1 ring-stone-200 open:bg-stone-50" :open="customized()">
            <summary class="cursor-pointer select-none px-3 py-2.5 text-sm font-medium text-stone-700 flex items-center gap-2">
                <i class="fas fa-sliders text-stone-400"></i>{{ __('Appearance (optional)') }}
                <span x-show="customized()" class="ms-auto text-[11px] px-2 py-0.5 rounded-full bg-blue-100 text-blue-700">{{ __('Customized') }}</span>
            </summary>
            <div class="px-3 pb-3 space-y-4">
                <p class="text-xs text-stone-500">{{ __('Applies to any designer below, and can be applied to an existing cover without redesigning it. Empty = chosen by the designer.') }}</p>

                {{-- لون الخلفية --}}
                <div>
                    <span class="text-sm text-stone-600">{{ __('Background colour') }}</span>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        <button type="button" @click="style.background = ''" :class="!style.background ? 'ring-2 ring-blue-600 ring-offset-1' : 'ring-1 ring-stone-300'"
                                class="h-7 px-2 rounded-md bg-white text-[11px] text-stone-600" title="{{ __('Automatic') }}">{{ __('Auto') }}</button>
                        @foreach ($backgrounds as $hex)
                            <button type="button" @click="style.background = @js($hex)" style="background: {{ $hex }}" title="{{ $hex }}"
                                    :class="style.background === @js($hex) ? 'ring-2 ring-blue-600 ring-offset-1' : 'ring-1 ring-black/10'"
                                    class="w-7 h-7 rounded-md"></button>
                        @endforeach
                        <label class="relative w-7 h-7 rounded-md ring-1 ring-stone-300 grid place-items-center bg-white cursor-pointer" title="{{ __('Custom colour') }}">
                            <i class="fas fa-eye-dropper text-[11px] text-stone-500"></i>
                            <input type="color" class="absolute inset-0 opacity-0 cursor-pointer" :value="style.background || '#1e3a5f'" @input="style.background = $event.target.value">
                        </label>
                    </div>
                </div>

                {{-- خط العنوان وحجمه --}}
                <div class="grid grid-cols-[1fr_6rem] gap-2">
                    <label class="block">
                        <span class="text-sm text-stone-600">{{ __('Title font') }}</span>
                        <select x-model="style.title_font" class="mt-1 w-full rounded-lg border-stone-300 text-sm">
                            <option value="">{{ __('Auto') }}</option>
                            <optgroup label="{{ __('Arabic and Latin') }}">
                                <template x-for="[key, f] in fontList(true)" :key="key"><option :value="key" x-text="f.label"></option></template>
                            </optgroup>
                            <optgroup label="{{ __('Latin only') }}">
                                <template x-for="[key, f] in fontList(false)" :key="key"><option :value="key" x-text="f.label"></option></template>
                            </optgroup>
                        </select>
                    </label>
                    <label class="block">
                        <span class="text-sm text-stone-600">{{ __('Size') }}</span>
                        <select x-model="style.title_size" class="mt-1 w-full rounded-lg border-stone-300 text-sm">
                            <option value="">{{ __('Auto') }}</option>
                            @foreach ([32 => __('Small'), 40 => __('Medium'), 48 => __('Large'), 58 => __('Larger'), 68 => __('Largest')] as $px => $label)
                                <option value="{{ $px }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <p x-show="style.title_font" class="text-2xl leading-snug text-stone-800 truncate" :style="`font-family: '${fontFamily(style.title_font)}'; font-weight: 700`" dir="auto">{{ $bookTitle }}</p>

                {{-- خط الوصف (العنوان الفرعي والنبذة والمؤلف) وحجمه --}}
                <div class="grid grid-cols-[1fr_6rem] gap-2">
                    <label class="block">
                        <span class="text-sm text-stone-600">{{ __('Description font') }}</span>
                        <select x-model="style.body_font" class="mt-1 w-full rounded-lg border-stone-300 text-sm">
                            <option value="">{{ __('Auto') }}</option>
                            <optgroup label="{{ __('Arabic and Latin') }}">
                                <template x-for="[key, f] in fontList(true)" :key="key"><option :value="key" x-text="f.label"></option></template>
                            </optgroup>
                            <optgroup label="{{ __('Latin only') }}">
                                <template x-for="[key, f] in fontList(false)" :key="key"><option :value="key" x-text="f.label"></option></template>
                            </optgroup>
                        </select>
                    </label>
                    <label class="block">
                        <span class="text-sm text-stone-600">{{ __('Size') }}</span>
                        <select x-model="style.body_size" class="mt-1 w-full rounded-lg border-stone-300 text-sm">
                            <option value="">{{ __('Auto') }}</option>
                            @foreach ([85 => __('Small'), 100 => __('Medium'), 115 => __('Large'), 130 => __('Larger')] as $pct => $label)
                                <option value="{{ $pct }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <p x-show="style.body_font" class="text-sm text-stone-600 truncate" :style="`font-family: '${fontFamily(style.body_font)}'`">{{ __('The subtitle, the description line and the author name') }}</p>
                <p class="text-[11px] text-stone-400">{{ __('A Latin-only font is ignored on a cover in Arabic script.') }}</p>

                {{-- الإطار: الشكل والسمك والبعد عن الحافة --}}
                <div>
                    <span class="text-sm text-stone-600">{{ __('Frame') }}</span>
                    <div class="mt-1.5 grid grid-cols-3 gap-1.5">
                        @foreach ([
                            'auto' => [__('Auto'), ''],
                            'none' => [__('No frame'), ''],
                            'single' => [__('Single'), '<rect x="4" y="4" width="24" height="34" fill="none" stroke="currentColor" stroke-width="2"/>'],
                            'double' => [__('Double'), '<rect x="3" y="3" width="26" height="36" fill="none" stroke="currentColor" stroke-width="2"/><rect x="7" y="7" width="18" height="28" fill="none" stroke="currentColor" stroke-width="1"/>'],
                            'rounded' => [__('Rounded'), '<rect x="4" y="4" width="24" height="34" rx="6" fill="none" stroke="currentColor" stroke-width="2"/>'],
                            'corners' => [__('Corners'), '<path d="M4 12V4h8M20 4h8v8M4 30v8h8M20 38h8v-8" fill="none" stroke="currentColor" stroke-width="2"/>'],
                        ] as $frame => [$label, $icon])
                            <button type="button" @click="style.frame = @js($frame)"
                                    :class="(style.frame || 'auto') === @js($frame) ? 'ring-2 ring-blue-600 bg-blue-50 text-blue-800' : 'ring-1 ring-stone-200 bg-white text-stone-600'"
                                    class="flex items-center gap-1.5 px-2 py-1.5 rounded-lg text-xs">
                                <svg viewBox="0 0 32 42" class="w-4 h-5 shrink-0">{!! $icon ?: '<rect x="4" y="4" width="24" height="34" fill="none" stroke="currentColor" stroke-width="1" stroke-dasharray="2 2"/>' !!}</svg>{{ $label }}
                            </button>
                        @endforeach
                    </div>
                    <div x-show="!['auto', 'none', ''].includes(style.frame || 'auto')" class="mt-2 grid grid-cols-2 gap-2">
                        <label class="block">
                            <span class="text-xs text-stone-500">{{ __('Thickness') }}</span>
                            <select x-model="style.frame_width" class="mt-1 w-full rounded-lg border-stone-300 text-sm">
                                @foreach ([1 => __('Thin'), 2 => __('Medium'), 4 => __('Thick'), 7 => __('Heavy')] as $px => $label)
                                    <option value="{{ $px }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block">
                            <span class="text-xs text-stone-500">{{ __('Distance from the edge') }}</span>
                            <select x-model="style.frame_inset" class="mt-1 w-full rounded-lg border-stone-300 text-sm">
                                @foreach ([8 => __('Near the edge'), 18 => __('Medium'), 30 => __('Far'), 42 => __('Farther')] as $px => $label)
                                    <option value="{{ $px }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                </div>

                <div class="flex gap-2">
                    <button type="button" x-show="existing(form.language)" @click="restyle()" :disabled="busy"
                            class="flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg bg-stone-800 text-white text-sm hover:bg-stone-900 disabled:opacity-50">
                        <i class="fas" :class="busy === 'restyle' ? 'fa-spinner fa-spin' : 'fa-paint-roller'"></i>{{ __('Apply to the current cover') }}
                    </button>
                    <button type="button" @click="resetStyle()" class="px-3 py-2 rounded-lg ring-1 ring-stone-300 bg-white text-sm text-stone-600 hover:bg-stone-50">{{ __('Reset') }}</button>
                </div>
                <p x-show="existing(form.language)" class="text-[11px] text-stone-400">{{ __('Keeps the texts and colours of the cover in this language, changes only the appearance · free') }}</p>
            </div>
        </details>

        <div class="space-y-2 pt-1">
            {{-- الافتراضي: النموذج المحلي على جهاز المعالجة، بلا تكلفة --}}
            <button type="button" @click="generate('local')" :disabled="busy || !cfg.localReady"
                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-blue-600 text-white font-medium hover:bg-blue-700 disabled:opacity-50">
                <i class="fas" :class="busy === 'local' ? 'fa-spinner fa-spin' : 'fa-desktop'"></i>{{ __('Design with the local model') }}
            </button>
            <p class="text-xs text-center {{ $localOnline ? 'text-stone-500' : 'text-amber-700' }}">
                {{ $localOnline ? __('Same design brief, on the processing machine · free') : __('Processing machine is offline: connect it, or use another designer') }}
            </p>

            <button type="button" @click="generate('claude')" :disabled="busy || !cfg.claudeReady"
                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-white ring-1 ring-blue-300 text-blue-800 font-medium hover:bg-blue-50 disabled:opacity-50">
                <i class="fas" :class="busy === 'claude' ? 'fa-spinner fa-spin' : 'fa-star'"></i>{{ __('Design with Claude') }}
            </button>
            <p class="text-xs text-stone-500 text-center">{{ __('Colours and pattern chosen for the subject, texts translated to the cover language · about 1¢') }}</p>

            <button type="button" @click="generate('gemini')" :disabled="busy || !cfg.geminiReady"
                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-white ring-1 ring-emerald-300 text-emerald-800 font-medium hover:bg-emerald-50 disabled:opacity-50">
                <i class="fas" :class="busy === 'gemini' ? 'fa-spinner fa-spin' : 'fa-wand-magic-sparkles'"></i>{{ __('Design with Gemini') }}
            </button>
            <p class="text-xs text-stone-500 text-center">{{ __('Same design brief as Claude, cheaper · a fraction of a cent') }}</p>

            <button type="button" @click="generate('free')" :disabled="busy"
                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-white ring-1 ring-stone-300 text-stone-700 font-medium hover:bg-stone-50 disabled:opacity-50">
                <i class="fas" :class="busy === 'free' ? 'fa-spinner fa-spin' : 'fa-bolt'"></i>{{ __('Quick free design') }}
            </button>
            <p class="text-xs text-stone-500 text-center">{{ __('Ready-made colours; texts from the book information in that language, without translation') }}</p>
        </div>

        <template x-if="error">
            <p class="text-sm text-red-700 bg-red-50 rounded-lg p-2.5" x-text="error"></p>
        </template>
    </section>

    <!-- الأغلفة -->
    <section class="mt-8 lg:mt-0">
        <h2 class="font-semibold text-stone-900 mb-4">{{ __('Covers') }} <span class="text-stone-500 tabular-nums" x-text="'(' + covers.length + ')'"></span></h2>

        <template x-if="covers.length === 0">
            <div class="bg-white rounded-2xl ring-1 ring-stone-200 p-10 text-center text-stone-500">
                <i class="fas fa-image text-3xl text-stone-300"></i>
                <p class="mt-3">{{ __('No covers yet. Choose a language and design one.') }}</p>
            </div>
        </template>

        <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-5">
            <template x-for="c in covers" :key="c.id + '-' + c.url">
                <figure class="bg-white rounded-2xl ring-1 ring-stone-200 p-3">
                    <a :href="c.url" target="_blank" class="block">
                        <img :src="c.url" :alt="c.alt" width="400" height="600" class="w-full aspect-[2/3] object-cover rounded-lg shadow-sm bg-stone-100">
                    </a>
                    <figcaption class="mt-3 flex items-center gap-2 text-sm">
                        <span class="font-medium text-stone-800" x-text="c.native"></span>
                        <span class="text-xs px-2 py-0.5 rounded-full whitespace-nowrap" :class="{ claude: 'bg-blue-50 text-blue-700', gemini: 'bg-emerald-50 text-emerald-700', local: 'bg-violet-50 text-violet-700' }[c.source] || 'bg-stone-100 text-stone-600'"
                              x-text="c.source === 'free' ? @js(__('Free')) : ({ claude: 'Claude', gemini: 'Gemini', local: @js(__('Local model')) }[c.source] || c.source) + (c.cost ? ' · ' + c.cost + '¢' : '')"></span>
                        <span class="ms-auto flex gap-1">
                            <a :href="c.url" :download="'cover-' + c.language + '.png'" class="w-8 h-8 grid place-items-center rounded-full text-stone-500 hover:bg-stone-100" title="{{ __('Download PNG') }}"><i class="fas fa-download"></i></a>
                            <button type="button" @click="form.language = c.language; loadStyle(c); window.scrollTo({ top: 0, behavior: 'smooth' })" class="w-8 h-8 grid place-items-center rounded-full text-stone-500 hover:bg-stone-100" title="{{ __('Redesign') }}"><i class="fas fa-redo"></i></button>
                            <button type="button" @click="remove(c)" class="w-8 h-8 grid place-items-center rounded-full text-stone-400 hover:bg-red-50 hover:text-red-600" title="{{ __('Delete') }}"><i class="fas fa-trash"></i></button>
                        </span>
                    </figcaption>
                    <p class="mt-1 text-xs text-stone-400" x-text="c.updated"></p>
                </figure>
            </template>
        </div>
    </section>
</main>

<script>
    function coverStudio(cfg) {
        return {
            cfg,
            covers: cfg.covers,
            form: { language: cfg.language, part: '', note: '' },
            style: {},
            init() { this.resetStyle(); },
            blankStyle() {
                return { background: '', title_font: '', title_size: '', body_font: '', body_size: '', frame: 'auto', frame_width: '2', frame_inset: '18' };
            },
            resetStyle() { this.style = this.blankStyle(); },
            /** مظهر الغلاف الموجود (عند «إعادة التصميم») ليُعدَّل منه */
            loadStyle(c) {
                const s = c.style || {};
                this.style = Object.fromEntries(Object.entries(this.blankStyle()).map(([k, v]) => [k, s[k] == null ? v : String(s[k])]));
            },
            customized() {
                const b = this.blankStyle();
                return Object.keys(b).some(k => (this.style[k] ?? '') !== b[k]);
            },
            fontList(arabic) { return Object.entries(cfg.fonts).filter(([, f]) => f.arabic === arabic); },
            fontFamily(key) { return cfg.fonts[key]?.family || ''; },
            /** المرسل للخادم: الفارغ لا يُرسل (تلقائي) */
            stylePayload() {
                return Object.fromEntries(Object.entries(this.style).filter(([, v]) => v !== '' && v != null));
            },
            busy: null,
            error: null,

            existing(language) {
                return this.covers.some(c => c.language === language);
            },

            headers() {
                return { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content };
            },

            async generate(source) {
                this.busy = source;
                this.error = null;
                try {
                    const res = await fetch(cfg.storeUrl, { method: 'POST', headers: this.headers(), body: JSON.stringify({ ...this.form, source, style: this.stylePayload() }) });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(data.message || @js(__('Designing the cover failed.')));
                    this.covers = [data.cover, ...this.covers.filter(c => c.id !== data.cover.id)];
                } catch (e) {
                    this.error = e.message;
                } finally {
                    this.busy = null;
                }
            },

            async restyle() {
                const cover = this.covers.find(c => c.language === this.form.language);
                if (!cover) return;
                this.busy = 'restyle';
                this.error = null;
                try {
                    const res = await fetch(`${cfg.deleteUrl}/${cover.id}`, { method: 'PATCH', headers: this.headers(), body: JSON.stringify({ style: this.stylePayload() }) });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(data.message || @js(__('Designing the cover failed.')));
                    this.covers = this.covers.map(c => c.id === data.cover.id ? data.cover : c);
                } catch (e) {
                    this.error = e.message;
                } finally {
                    this.busy = null;
                }
            },

            async remove(cover) {
                if (!confirm(@js(__('Delete this cover?')))) return;
                const res = await fetch(`${cfg.deleteUrl}/${cover.id}`, { method: 'DELETE', headers: this.headers() });
                if (res.ok) this.covers = this.covers.filter(c => c.id !== cover.id);
            },
        };
    }
</script>
</body>
</html>
