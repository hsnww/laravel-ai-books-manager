{{--
    الاشتراك في النشرة البريدية: البريد ولغة النشرة (الافتراضي لغة الواجهة).
    بعد الإرسال يعود القارئ إلى الصفحة نفسها (#newsletter) مع رسالة الحالة.
--}}
@props(['source' => 'footer'])
@php
    $languages = \App\Http\Controllers\NewsletterController::languages();
    $current = app(\App\Services\BookSiteService::class)->normalizeLanguage(app()->getLocale());
    $selected = array_key_exists($current, $languages) ? $current : array_key_first($languages);
    $status = session('newsletter_status');
    $messages = [
        'check_email' => __('Almost done: check your email and press the confirmation link.'),
        'already' => __('You are already subscribed in this language.'),
        'error' => __('We could not send the confirmation email. Try again later.'),
    ];
    $nlErrors = $errors->getBag('newsletter');
@endphp
<div id="newsletter" {{ $attributes }}>
    <form method="POST" action="{{ route('newsletter.store') }}" class="flex flex-col sm:flex-row gap-2">
        @csrf
        {!! \App\Support\SpamGuard::fields() !!}
        <x-recaptcha action="newsletter" />
        <input type="hidden" name="source" value="{{ $source }}">
        <label class="sr-only" for="newsletter-email-{{ $source }}">{{ __('Email') }}</label>
        <input id="newsletter-email-{{ $source }}" type="email" name="email" required maxlength="190" dir="ltr"
               value="{{ $nlErrors->any() ? old('email') : '' }}" placeholder="you@example.com" autocomplete="email"
               class="min-w-0 flex-1 rounded-lg border-0 bg-stone-800 px-3 py-2.5 text-white placeholder-stone-500 ring-1 ring-stone-700 focus:ring-2 focus:ring-amber-500">
        <label class="sr-only" for="newsletter-language-{{ $source }}">{{ __('Newsletter language') }}</label>
        <select id="newsletter-language-{{ $source }}" name="language"
                class="min-w-0 max-w-full rounded-lg border-0 bg-stone-800 py-2.5 ps-3 pe-8 text-white ring-1 ring-stone-700 focus:ring-2 focus:ring-amber-500">
            @foreach ($languages as $value => $label)
                <option value="{{ $value }}" @selected($selected === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button type="submit" class="rounded-lg bg-amber-500 px-5 py-2.5 font-semibold text-stone-900 hover:bg-amber-400 whitespace-nowrap">
            {{ __('Subscribe') }}
        </button>
    </form>

    @if ($status && isset($messages[$status]))
        <p class="mt-2 text-sm {{ $status === 'error' ? 'text-red-300' : 'text-amber-300' }}" role="status">{{ $messages[$status] }}</p>
    @endif
    @foreach ($nlErrors->all() as $error)
        <p class="mt-2 text-sm text-red-300" role="alert">{{ $error }}</p>
    @endforeach
</div>
