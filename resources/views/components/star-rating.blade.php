{{--
    التقييم بالنجوم: <x-star-rating :book="$book" kind="book" />
                     <x-star-rating :book="$book" kind="summary" :language="$language" :chapter="$chapter->number" />
    يعرض المتوسط والعدد، ويقيّم القارئ (أي زائر) بضغطة؛ تقييمه يُحفظ لجهازه ويمكن تعديله.
--}}
@props(['book', 'kind', 'language' => null, 'chapter' => null, 'label' => null])
@php
    $ratings = app(\App\Services\RatingService::class);
    $summary = $ratings->summary($book->id, $kind, $language, $chapter, $ratings->existingDevice(request()));
    $state = [
        'book' => $book->id, 'kind' => $kind, 'language' => $language, 'chapter' => $chapter,
        'average' => $summary['average'], 'count' => $summary['count'], 'mine' => $summary['mine'],
        'url' => route('ratings.store'), 'token' => csrf_token(),
        't' => [
            'summary' => __(':average of 5 · :count ratings'),
            'none' => __('No ratings yet. Be the first.'),
            'star' => __(':n of 5 stars'),
            'error' => __('Could not save your rating. Try again.'),
        ],
    ];
@endphp
<div {{ $attributes->class('flex flex-wrap items-center gap-x-3 gap-y-1') }}
     x-data="{
        ...@js($state),
        hover: 0, busy: false, message: '',
        text() { return this.count ? this.t.summary.replace(':average', this.average.toFixed(1)).replace(':count', this.count) : this.t.none; },
        filled(i) { return (this.hover || this.mine || 0) >= i; },
        async rate(stars) {
            if (this.busy) return;
            this.busy = true; this.message = '';
            try {
                const r = await fetch(this.url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.token },
                    body: JSON.stringify({ book: this.book, kind: this.kind, language: this.language, chapter: this.chapter, stars }),
                });
                const data = await r.json().catch(() => ({}));
                if (!r.ok) { this.message = data.message || this.t.error; return; }
                this.average = data.average; this.count = data.count; this.mine = data.mine; this.message = data.message || '';
            } catch (e) { this.message = this.t.error; } finally { this.busy = false; }
        },
     }">
    @if ($label)
        <span class="text-sm font-medium text-stone-700">{{ $label }}</span>
    @endif
    <div class="flex items-center" role="radiogroup" aria-label="{{ $label ?: __('Rating') }}" @mouseleave="hover = 0">
        @for ($i = 1; $i <= 5; $i++)
            <button type="button" role="radio" :aria-checked="mine === {{ $i }}" :disabled="busy"
                    @mouseenter="hover = {{ $i }}" @focus="hover = {{ $i }}" @blur="hover = 0" @click="rate({{ $i }})"
                    :aria-label="t.star.replace(':n', {{ $i }})" title="{{ __(':n of 5 stars', ['n' => $i]) }}"
                    class="p-0.5 text-2xl leading-none transition-transform hover:scale-110 disabled:opacity-60"
                    :class="filled({{ $i }}) ? 'text-amber-500' : 'text-stone-300'">★</button>
        @endfor
    </div>
    <span class="text-sm text-stone-500" x-text="text()">{{ $summary['count'] ? __(':average of 5 · :count ratings', ['average' => number_format($summary['average'], 1), 'count' => $summary['count']]) : __('No ratings yet. Be the first.') }}</span>
    <span class="text-xs text-green-700" x-show="message" x-text="message" role="status" x-cloak></span>
</div>
