@php $rtl = app()->getLocale() === 'ar'; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('X threads') }} · {{ $bookTitle }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|ibm-plex-sans-arabic:400,500,600,700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="book-site bg-stone-100 text-stone-800 antialiased min-h-screen"
      x-data="socialThreads(@js(['deleteUrl' => url("book-social/{$book->book_identify}")]))">

<header class="sticky top-0 z-30 bg-white border-b border-stone-200">
    <div class="px-4 h-16 flex items-center gap-3">
        <a href="{{ route('dashboard') }}" class="w-9 h-9 grid place-items-center rounded-full text-stone-500 hover:bg-stone-100" title="{{ __('Dashboard') }}">
            <i class="fas fa-arrow-{{ $rtl ? 'right' : 'left' }}"></i>
        </a>
        <div class="min-w-0 flex-1">
            <p class="text-xs text-stone-500"><i class="fab fa-twitter me-1"></i>{{ __('X threads') }}</p>
            <h1 class="font-semibold text-stone-900 truncate" dir="auto">{{ $bookTitle }}</h1>
        </div>
        <nav class="flex items-center gap-1 text-sm">
            <a href="{{ route('ai-processor.show', $book->book_identify) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-700">
                <i class="fas fa-plus"></i><span class="hidden md:inline">{{ __('New thread') }}</span>
            </a>
            <a href="{{ route('books.show', $book->siteKey()) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-stone-600 hover:bg-stone-100" title="{{ __('Book page') }}">
                <i class="fas fa-book-reader"></i><span class="hidden md:inline">{{ __('Book page') }}</span>
            </a>
        </nav>
    </div>
</header>

<main class="max-w-3xl mx-auto px-4 py-8 space-y-6">
    <p class="text-sm text-stone-600 bg-white rounded-xl ring-1 ring-stone-200 p-4">
        <i class="fas fa-info-circle me-1 text-blue-500"></i>
        {{ __('Threads are written by the AI processor: choose "X thread" there for a chapter or for the whole book. Copy each post, or open the first one in X and continue the thread as replies.') }}
        @unless ($handle)
            <span class="block mt-2 text-amber-700"><i class="fas fa-at me-1"></i>{{ __('Set X_HANDLE in .env so the last post mentions the library account.') }}</span>
        @endunless
    </p>

    @forelse ($threads as $thread)
        <section class="bg-white rounded-2xl ring-1 ring-stone-200 overflow-hidden" x-ref="thread{{ $thread->id }}" x-show="!removed.includes({{ $thread->id }})">
            <header class="p-4 border-b border-stone-100 flex flex-wrap items-center gap-2">
                <div class="min-w-0 flex-1">
                    <h2 class="font-semibold text-stone-900" dir="{{ $thread->dir }}">{{ $thread->title ?: __('X thread') }}</h2>
                    <p class="text-xs text-stone-500 mt-0.5">
                        <span dir="auto">{{ $thread->scope }}</span> · {{ $thread->language }} · {{ count($thread->tweets) }} {{ __('posts') }} · {{ $thread->updated }}
                    </p>
                </div>
                <button type="button" @click="copy(@js(collect($thread->tweets)->pluck('text')->implode("\n\n")), 'all{{ $thread->id }}')"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm bg-stone-100 text-stone-700 hover:bg-stone-200">
                    <i class="fas" :class="copied === 'all{{ $thread->id }}' ? 'fa-check text-green-600' : 'fa-copy'"></i>{{ __('Copy all') }}
                </button>
                @if ($thread->tweets)
                    <a href="https://x.com/intent/post?text={{ rawurlencode($thread->tweets[0]['text']) }}" target="_blank" rel="noopener"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm bg-stone-900 text-white hover:bg-black">
                        <i class="fab fa-twitter"></i>{{ __('Open in X') }}
                    </a>
                @endif
                <button type="button" @click="remove({{ $thread->id }})" class="w-8 h-8 grid place-items-center rounded-full text-stone-400 hover:bg-red-50 hover:text-red-600" title="{{ __('Delete') }}">
                    <i class="fas fa-trash"></i>
                </button>
            </header>

            <ol class="divide-y divide-stone-100">
                @foreach ($thread->tweets as $i => $tweet)
                    <li class="p-4 flex gap-3">
                        <div class="min-w-0 flex-1">
                            <p class="whitespace-pre-line leading-relaxed text-stone-800 break-words" dir="{{ $thread->dir }}">{{ $tweet['text'] }}</p>
                            <p class="mt-2 text-xs tabular-nums {{ $tweet['length'] > 280 ? 'text-red-600 font-semibold' : 'text-stone-400' }}">
                                {{ $tweet['length'] }} / 280
                                @if ($tweet['length'] > 280)
                                    · {{ __('too long for X, shorten it before posting') }}
                                @endif
                            </p>
                        </div>
                        <button type="button" @click="copy(@js($tweet['text']), '{{ $thread->id }}-{{ $i }}')"
                                class="shrink-0 self-start w-9 h-9 grid place-items-center rounded-full text-stone-500 hover:bg-stone-100" title="{{ __('Copy') }}">
                            <i class="fas" :class="copied === '{{ $thread->id }}-{{ $i }}' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                        </button>
                    </li>
                @endforeach
            </ol>

            <footer class="px-4 py-3 bg-stone-50 text-xs text-stone-500 break-all" dir="ltr">
                <i class="fas fa-link me-1"></i>{{ urldecode($thread->link) }}
            </footer>
        </section>
    @empty
        <div class="bg-white rounded-2xl ring-1 ring-stone-200 p-10 text-center text-stone-500">
            <i class="fab fa-twitter text-3xl text-stone-300"></i>
            <p class="mt-3">{{ __('No threads yet. Open the AI processor and choose "X thread".') }}</p>
        </div>
    @endforelse
</main>

<script>
    function socialThreads(cfg) {
        return {
            copied: null,
            removed: [],

            async copy(text, key) {
                try {
                    await navigator.clipboard.writeText(text);
                } catch (e) {
                    // متصفح بلا صلاحية الحافظة: تحديد نص مؤقت ونسخه
                    const area = Object.assign(document.createElement('textarea'), { value: text });
                    document.body.appendChild(area);
                    area.select();
                    document.execCommand('copy');
                    area.remove();
                }
                this.copied = key;
                setTimeout(() => { if (this.copied === key) this.copied = null; }, 1500);
            },

            async remove(id) {
                if (!confirm(@js(__('Delete this thread?')))) return;
                const res = await fetch(`${cfg.deleteUrl}/${id}`, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                });
                if (res.ok) this.removed.push(id);
            },
        };
    }
</script>
</body>
</html>
