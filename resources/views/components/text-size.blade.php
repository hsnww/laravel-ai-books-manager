{{--
    تكبير نص القراءة وتصغيره (A− / A / A+). يغيّر --reader-scale على الصفحة كلها (.reader في app.css)
    ويحفظ الاختيار في متصفح القارئ، فيبقى في كل الكتب والزيارات القادمة (partials/fonts يطبّقه قبل الرسم).
--}}
<div {{ $attributes->class('flex items-center rounded-lg ring-1 ring-stone-200 bg-white text-stone-600') }}
     x-data="{
        steps: [0.85, 1, 1.15, 1.3, 1.5, 1.7],
        scale: parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--reader-scale')) || 1,
        set(value) {
            this.scale = value;
            document.documentElement.style.setProperty('--reader-scale', value);
            try { value === 1 ? localStorage.removeItem('reader-scale') : localStorage.setItem('reader-scale', value); } catch (e) {}
        },
        step(dir) {
            let i = this.steps.findIndex(s => s >= this.scale - 0.001);
            i = i < 0 ? this.steps.length - 1 : i;
            this.set(this.steps[Math.min(this.steps.length - 1, Math.max(0, i + dir))]);
        },
     }"
     role="group" aria-label="{{ __('Text size') }}">
    <button type="button" @click="step(-1)" :disabled="scale <= steps[0]"
            class="w-8 h-8 grid place-items-center rounded-s-lg hover:bg-stone-100 disabled:opacity-30 disabled:hover:bg-transparent"
            title="{{ __('Smaller text') }}">
        <span class="text-[11px] font-bold leading-none">A−</span><span class="sr-only">{{ __('Smaller text') }}</span>
    </button>
    <button type="button" @click="set(1)"
            class="h-8 px-1.5 text-[11px] tabular-nums hover:bg-stone-100 border-x border-stone-200"
            title="{{ __('Default size') }}">
        <span x-text="Math.round(scale * 100) + '%'">100%</span><span class="sr-only">{{ __('Default size') }}</span>
    </button>
    <button type="button" @click="step(1)" :disabled="scale >= steps[steps.length - 1]"
            class="w-8 h-8 grid place-items-center rounded-e-lg hover:bg-stone-100 disabled:opacity-30 disabled:hover:bg-transparent"
            title="{{ __('Larger text') }}">
        <span class="text-base font-bold leading-none">A+</span><span class="sr-only">{{ __('Larger text') }}</span>
    </button>
</div>
