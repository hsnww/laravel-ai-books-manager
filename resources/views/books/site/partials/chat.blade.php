{{-- المحادثة مع الكتاب: زر عائم ولوحة أسئلة. المحادثة الجارية تُستأنف من المتصفح (رقمها في localStorage) --}}
@php
    $chatProviders = app(\App\Services\BookChatService::class)->providers(auth()->user());
    $chatKey = 'book-chat:' . $book->id . ':' . $language;
    $chatUser = auth()->user();
    $chatWallet = \App\Services\PointWallet::applies($chatUser);
    if ($chatWallet) {
        \App\Services\PointWallet::ensureGranted($chatUser);
    }
    if (! $chatUser) {
        // بعد التسجيل وتفعيل البريد (أو الدخول) يعود الزائر إلى الكتاب نفسه
        session(['url.intended' => url()->current()]);
    }
    $chatState = [
        'code' => $chatUser && ! $chatUser->hasVerifiedEmail() && ! $chatUser->hasRole('super_admin') ? 'unverified' : null,
        'trial_left' => $chatUser ? null : \App\Services\BookChatService::guestTrialLeft(session('book_chat_guest')),
        'balance' => $chatWallet ? \App\Services\PointWallet::balance($chatUser) : null,
    ];
    if ($chatState['trial_left'] === 0) {
        $chatState['code'] = 'trial_over';
    }
@endphp
<div x-data="bookChat({
        ask: @js(route('books.chat.ask', [$book->siteKey(), $site->slug($language)])),
        show: @js(route('books.chat.show', [$book->siteKey(), $site->slug($language), '__ID__'])),
        key: @js($chatKey),
        token: @js(csrf_token()),
        providers: @js($chatProviders),
        max: {{ \App\Services\BookChatService::MAX_QUESTION }},
        state: @js($chatState),
     })"
     class="fixed bottom-4 end-4 z-40 print:hidden" dir="{{ $contentDir }}">
    <button type="button" x-show="!open" @click="toggle()"
            class="flex items-center gap-2 px-4 py-3 rounded-full shadow-lg bg-blue-700 text-white hover:bg-blue-800">
        <i class="fas fa-comments"></i>
        <span class="text-sm font-semibold">{{ __('Ask the book') }}</span>
    </button>

    <section x-show="open" x-cloak x-transition.origin.bottom
             class="w-[min(26rem,calc(100vw-2rem))] h-[min(36rem,calc(100vh-6rem))] flex flex-col bg-white rounded-2xl shadow-2xl ring-1 ring-stone-200"
             aria-label="{{ __('Ask the book') }}">
        <header class="flex items-center gap-2 px-4 py-3 border-b border-stone-100">
            <i class="fas fa-comments text-blue-700"></i>
            <h2 class="font-semibold text-stone-900 flex-1 truncate">{{ __('Ask the book') }}</h2>
            <span x-show="balance !== null" x-cloak class="text-xs px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 ring-1 ring-amber-200"
                  title="{{ __('Your points balance') }}"><i class="fas fa-coins me-1"></i><span x-text="balance"></span></span>
            <template x-if="providers.length > 1">
                <select x-model="provider" class="text-xs border-stone-200 rounded-lg py-1">
                    <template x-for="p in providers" :key="p"><option :value="p" x-text="p"></option></template>
                </select>
            </template>
            <button type="button" @click="reset()" class="text-stone-400 hover:text-stone-700 text-sm" title="{{ __('New conversation') }}">
                <i class="fas fa-rotate-right"></i>
            </button>
            <button type="button" @click="open = false" class="text-stone-400 hover:text-stone-700" aria-label="{{ __('Close') }}">
                <i class="fas fa-xmark"></i>
            </button>
        </header>

        <div x-ref="log" class="flex-1 overflow-y-auto px-4 py-3 space-y-3 text-sm leading-relaxed">
            <p x-show="messages.length === 0" class="text-stone-500">
                {{ __('Ask about an idea, a chapter or a term in this book. Answers are short and based on the book\'s content.') }}
            </p>
            <p x-show="trialLeft !== null && trialLeft > 0" x-cloak class="text-xs text-stone-500">
                <i class="fas fa-gift me-1 text-blue-700"></i><span x-text="@js(__('Free trial: :n questions left.')).replace(':n', trialLeft)"></span>
            </p>
            <template x-for="(m, i) in messages" :key="i">
                <div :class="m.role === 'user' ? 'ms-8 bg-blue-50 text-stone-800' : 'me-4 bg-stone-50 text-stone-800'" class="rounded-xl px-3 py-2">
                    <template x-if="m.role === 'assistant' && m.general_html">
                        <p class="text-xs font-semibold text-blue-800 mb-1"><i class="fas fa-book me-1"></i>{{ __('From the book') }}</p>
                    </template>
                    <div class="prose prose-sm max-w-none" x-html="m.html"></div>
                    <p x-show="m.points" class="mt-1 text-[11px] text-stone-400"><i class="fas fa-coins me-1"></i><span x-text="@js(__(':n points')).replace(':n', m.points)"></span></p>
                    <template x-if="m.sources && m.sources.length">
                        <div class="mt-2 flex flex-wrap gap-1">
                            <template x-for="s in m.sources" :key="s.url">
                                <a :href="s.url" class="text-xs px-2 py-0.5 rounded-full bg-white ring-1 ring-stone-200 text-blue-700 hover:bg-blue-50"
                                   x-text="s.number + ' · ' + (s.title || '')"></a>
                            </template>
                        </div>
                    </template>
                    {{-- توضيح عام: من معرفة النموذج، منفصل بصريًا عما جاء من الكتاب --}}
                    <template x-if="m.general_html">
                        <div class="mt-3 rounded-lg bg-white ring-1 ring-stone-200 px-3 py-2">
                            <p class="text-xs font-semibold text-stone-500 mb-1"><i class="fas fa-circle-info me-1"></i>{{ __('General context, from outside the book') }}</p>
                            <div class="prose prose-sm max-w-none text-stone-600" x-html="m.general_html"></div>
                            <p class="mt-1 text-[11px] text-stone-400">{{ __('From the assistant\'s general knowledge, not the book; it may contain errors.') }}</p>
                        </div>
                    </template>
                </div>
            </template>
            <p x-show="busy" class="text-stone-400"><i class="fas fa-circle-notch fa-spin me-1"></i>{{ __('Reading the book…') }}</p>
            <p x-show="error && !code" x-text="error" class="text-red-600"></p>

            {{-- الزائر بعد التجربة: تسجيل أو دخول --}}
            <div x-show="code === 'trial_over'" x-cloak class="rounded-xl bg-blue-50 ring-1 ring-blue-100 px-3 py-3 space-y-2">
                <p class="text-stone-800">{{ __('You used the free trial questions. Create a free account to continue, and get :points points.', ['points' => \App\Services\PointWallet::settings()['signup']]) }}</p>
                <div class="flex gap-2">
                    <a href="{{ route('register') }}" class="px-3 py-1.5 rounded-lg bg-blue-700 text-white text-xs font-semibold hover:bg-blue-800">{{ __('Create an account') }}</a>
                    <a href="{{ route('login') }}" class="px-3 py-1.5 rounded-lg bg-white ring-1 ring-stone-200 text-xs text-stone-700 hover:bg-stone-50">{{ __('Log in') }}</a>
                </div>
            </div>
            {{-- عضو لم يفعّل بريده --}}
            <div x-show="code === 'unverified'" x-cloak class="rounded-xl bg-amber-50 ring-1 ring-amber-100 px-3 py-3 space-y-2">
                <p class="text-stone-800">{{ __('Verify your email address to use the chat with the book.') }}</p>
                @auth
                    <form method="POST" action="{{ route('verification.send') }}">
                        @csrf
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-amber-700 text-white text-xs font-semibold hover:bg-amber-800">{{ __('Resend Verification Email') }}</button>
                    </form>
                @endauth
            </div>
            {{-- نفد الرصيد --}}
            <div x-show="code === 'no_points'" x-cloak class="rounded-xl bg-stone-50 ring-1 ring-stone-200 px-3 py-3 space-y-2">
                <p class="text-stone-800">{{ __('Your points balance has run out. Contact us to top up your wallet.') }}</p>
                <a href="{{ route('contact') }}" class="inline-block px-3 py-1.5 rounded-lg bg-blue-700 text-white text-xs font-semibold hover:bg-blue-800">{{ __('Contact us') }}</a>
            </div>
        </div>

        <form @submit.prevent="send()" class="border-t border-stone-100 p-3 flex items-end gap-2">
            <textarea x-model="question" :maxlength="max" rows="2" @keydown.enter.prevent="if (!$event.shiftKey) send()"
                      class="flex-1 resize-none rounded-xl border-stone-200 text-sm focus:ring-blue-500 focus:border-blue-500"
                      placeholder="{{ __('Your question about the book…') }}"></textarea>
            <button type="submit" :disabled="busy || !!code || question.trim().length < 2"
                    class="shrink-0 w-10 h-10 grid place-items-center rounded-full bg-blue-700 text-white disabled:opacity-40" aria-label="{{ __('Send') }}">
                <i class="fas fa-paper-plane"></i>
            </button>
        </form>
    </section>
</div>

@push('scripts')
<script>
    function bookChat(cfg) {
        return {
            ...cfg, open: false, busy: false, error: '', question: '', messages: [], loaded: false,
            code: cfg.state.code, trialLeft: cfg.state.trial_left, balance: cfg.state.balance,
            provider: cfg.providers[0] ?? null,
            chatId: Number(localStorage.getItem(cfg.key)) || null,
            async toggle() {
                this.open = true;
                if (!this.loaded && this.chatId) {
                    this.loaded = true;
                    const r = await fetch(this.show.replace('__ID__', this.chatId), { headers: { Accept: 'application/json' } });
                    if (r.ok) { this.messages = (await r.json()).messages; } else { this.reset(); }
                    this.scroll();
                }
            },
            reset() { this.chatId = null; this.messages = []; this.error = ''; localStorage.removeItem(this.key); },
            scroll() { this.$nextTick(() => this.$refs.log.scrollTop = this.$refs.log.scrollHeight); },
            async send() {
                const q = this.question.trim();
                if (this.busy || this.code || q.length < 2) return;
                const div = document.createElement('div'); div.textContent = q;
                this.messages.push({ role: 'user', html: div.innerHTML, sources: [] });
                this.question = ''; this.error = ''; this.busy = true; this.scroll();
                try {
                    const r = await fetch(this.ask, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.token },
                        body: JSON.stringify({ question: q, chat_id: this.chatId, provider: this.provider }),
                    });
                    const data = await r.json().catch(() => ({}));
                    if (data.chat_id) { this.chatId = data.chat_id; localStorage.setItem(this.key, data.chat_id); }
                    if ('trial_left' in data) { this.trialLeft = data.trial_left; }
                    if ('balance' in data) { this.balance = data.balance; }
                    if (data.code) { this.code = data.code; this.messages.pop(); this.question = q; }
                    if (r.ok) { this.messages.push({ role: 'assistant', html: data.html, general_html: data.general_html, sources: data.sources || [], points: data.points }); }
                    else if (!data.code) { this.error = data.error || data.message || @js(__('The assistant could not answer now. Please try again.')); }
                    // آخر سؤال في تجربة الزائر: يُعرض جوابه، ثم بطاقة التسجيل
                    if (this.trialLeft === 0 && !this.code) { this.code = 'trial_over'; }
                } catch (e) {
                    this.error = @js(__('The assistant could not answer now. Please try again.'));
                } finally { this.busy = false; this.scroll(); }
            },
        };
    }
</script>
@endpush
