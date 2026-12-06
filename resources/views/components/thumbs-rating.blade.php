{{--
    تقييم الفصل أو ملخصه أو نقاطه بأبسط صورة: إعجاب 👍 أو عدم إعجاب 👎 (الكتاب نفسه بالنجوم: x-star-rating).
    <x-thumbs-rating :book="$book" kind="summary" :language="$language" :chapter="$chapter->number" :label="..." />
    تقييم واحد لكل جهاز يمكن تغييره؛ يُحفظ في عمود النجوم (5 إعجاب، 1 عدم إعجاب).
--}}
@props(['book', 'kind', 'language', 'chapter', 'label' => null])
@php
    // صفحة النقاط تسمّي نوعها key_point، والتقييم يحفظه key_points (Rating::KINDS)
    $kind = $kind === 'key_point' ? 'key_points' : $kind;
    $ratings = app(\App\Services\RatingService::class);
    $summary = $ratings->summary($book->id, $kind, $language, $chapter, $ratings->existingDevice(request()));
    $state = [
        'book' => $book->id, 'kind' => $kind, 'language' => $language, 'chapter' => $chapter,
        'up' => $summary['up'], 'down' => $summary['down'], 'mine' => $summary['mine'],
        'UP' => \App\Services\RatingService::THUMB_UP, 'DOWN' => \App\Services\RatingService::THUMB_DOWN,
        'url' => route('ratings.store'), 'token' => csrf_token(), 'error' => __('Could not save your rating. Try again.'),
    ];
    $button = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full ring-1 text-sm transition disabled:opacity-60';
@endphp
<div {{ $attributes->class('flex flex-wrap items-center gap-x-3 gap-y-1') }}
     x-data="{
        ...@js($state),
        busy: false, message: '',
        async vote(stars) {
            if (this.busy) return;
            this.busy = true; this.message = '';
            try {
                const r = await fetch(this.url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.token },
                    body: JSON.stringify({ book: this.book, kind: this.kind, language: this.language, chapter: this.chapter, stars }),
                });
                const data = await r.json().catch(() => ({}));
                if (!r.ok) { this.message = data.message || this.error; return; }
                this.up = data.up; this.down = data.down; this.mine = data.mine; this.message = data.message || '';
            } catch (e) { this.message = this.error; } finally { this.busy = false; }
        },
     }">
    @if ($label)
        <span class="text-sm font-medium text-stone-700">{{ $label }}</span>
    @endif
    <div class="flex items-center gap-2" role="group" aria-label="{{ $label ?: __('Rating') }}">
        <button type="button" @click="vote(UP)" :disabled="busy" :aria-pressed="mine === UP" title="{{ __('Useful') }}" aria-label="{{ __('Useful') }}"
                class="{{ $button }}" :class="mine === UP ? 'bg-green-50 text-green-700 ring-green-300' : 'bg-white text-stone-500 ring-stone-200 hover:text-green-700 hover:ring-green-300'">
            <i class="fas fa-thumbs-up"></i><span class="tabular-nums" x-text="up" x-show="up > 0">{{ $summary['up'] ?: '' }}</span>
        </button>
        <button type="button" @click="vote(DOWN)" :disabled="busy" :aria-pressed="mine === DOWN" title="{{ __('Not useful') }}" aria-label="{{ __('Not useful') }}"
                class="{{ $button }}" :class="mine === DOWN ? 'bg-red-50 text-red-700 ring-red-300' : 'bg-white text-stone-500 ring-stone-200 hover:text-red-700 hover:ring-red-300'">
            <i class="fas fa-thumbs-down"></i><span class="tabular-nums" x-text="down" x-show="down > 0">{{ $summary['down'] ?: '' }}</span>
        </button>
    </div>
    <span class="text-xs text-green-700" x-show="message" x-text="message" role="status" x-cloak></span>
</div>
