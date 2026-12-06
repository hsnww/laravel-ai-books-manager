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
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="book-site bg-stone-100 text-stone-800 antialiased min-h-screen"
      x-data="coverStudio(@js([
          'covers' => $covers,
          'storeUrl' => route('book-covers.store', $book->book_identify),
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
                            <button type="button" @click="form.language = c.language; window.scrollTo({ top: 0, behavior: 'smooth' })" class="w-8 h-8 grid place-items-center rounded-full text-stone-500 hover:bg-stone-100" title="{{ __('Redesign') }}"><i class="fas fa-redo"></i></button>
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
                    const res = await fetch(cfg.storeUrl, { method: 'POST', headers: this.headers(), body: JSON.stringify({ ...this.form, source }) });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(data.message || @js(__('Designing the cover failed.')));
                    this.covers = [data.cover, ...this.covers.filter(c => c.id !== data.cover.id)];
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
