{{--
    تحذير إعادة تقسيم كتاب معالَج (OutputsResetService): ما سيُحذف من مخرجات، وخيارات إعادة المعالجة.
    الاستعمال: const reset = await outputsResetDialog(data.reset); // null = إلغاء
    ثم يُعاد الطلب نفسه مع { reset } فيه.
--}}
<div id="outputsResetDialog" class="fixed inset-0 z-[60] hidden bg-gray-900/50 overflow-y-auto" role="dialog" aria-modal="true">
    <div class="relative mx-auto my-12 w-full max-w-lg rounded-xl bg-white p-5 shadow-xl">
        <h3 class="mb-3 flex items-center gap-2 text-lg font-semibold text-red-700">
            <i class="fas fa-exclamation-triangle"></i>{{ __('Re-splitting deletes the processing outputs') }}
        </h3>
        <p class="mb-2 text-sm text-gray-700">{{ __('This book has processing outputs built on the current chapters. After re-splitting they no longer match the chapters, so all of them will be deleted:') }}</p>
        <ul id="ordKinds" class="mb-2 list-disc ps-6 text-sm text-gray-800"></ul>
        <p class="mb-4 text-xs text-gray-500">{{ __('A copy of the deleted outputs is saved in the chapters backup folder. Book information and the processing log are kept.') }}</p>

        <label class="mb-3 flex items-center gap-2 text-sm font-medium text-gray-800">
            <input type="checkbox" id="ordReprocess" checked class="rounded">
            {{ __('Process the new chapters again right after splitting') }}
        </label>

        <div id="ordOptions" class="space-y-3 rounded-lg bg-gray-50 p-3 ring-1 ring-gray-200">
            <div>
                <div class="mb-1 text-xs font-semibold text-gray-600">{{ __('Processing types') }}</div>
                <div id="ordTypes" class="grid grid-cols-2 gap-1 text-sm"></div>
            </div>
            <div>
                <div class="mb-1 text-xs font-semibold text-gray-600">{{ __('Languages') }}</div>
                <div id="ordLanguages" class="flex flex-wrap gap-x-3 gap-y-1 text-sm"></div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <label class="text-xs font-semibold text-gray-600">{{ __('Main language') }}
                    <select id="ordPrimary" class="mt-1 w-full rounded-lg border-gray-300 text-sm"></select>
                </label>
                <label class="text-xs font-semibold text-gray-600">{{ __('AI assistant') }}
                    <select id="ordProvider" class="mt-1 w-full rounded-lg border-gray-300 text-sm"></select>
                </label>
            </div>
            <p class="text-xs text-gray-500">{{ __('The processing cost is shown on the run page; you can pause or cancel it there.') }}</p>
        </div>

        <p id="ordError" class="mt-3 hidden text-sm text-red-700"></p>

        <div class="mt-5 flex justify-end gap-2">
            <button type="button" id="ordCancel" class="rounded-lg bg-gray-500 px-4 py-2 text-white hover:bg-gray-600">{{ __('Cancel') }}</button>
            <button type="button" id="ordConfirm" class="rounded-lg bg-red-600 px-4 py-2 text-white hover:bg-red-700">
                <i class="fas fa-trash-alt me-1"></i><span id="ordConfirmText">{{ __('Delete outputs and split') }}</span>
            </button>
        </div>
    </div>
</div>

<script>
    window.outputsResetDialog = function (reset) {
        const $ = id => document.getElementById(id);
        const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const box = (name, value, label, checked) =>
            `<label class="flex items-center gap-1.5"><input type="checkbox" name="${name}" value="${esc(value)}" ${checked ? 'checked' : ''} class="rounded"> ${esc(label)}</label>`;

        $('ordKinds').innerHTML = Object.entries(reset.by_kind).map(([k, n]) => `<li>${esc(k)}: <strong>${n}</strong></li>`).join('');
        $('ordTypes').innerHTML = Object.entries(reset.type_labels).map(([k, l]) => box('ordType', k, l, reset.types.includes(k))).join('');
        // اللغات: المعروفة التي كانت للكتاب أولًا، ثم العربية والإنجليزية إن لم تكونا
        const langs = [...new Set([...reset.languages, 'Arabic', 'English'])].filter(l => reset.language_labels[l]);
        $('ordLanguages').innerHTML = langs.map(l => box('ordLang', l, reset.language_labels[l], reset.languages.includes(l))).join('');
        $('ordPrimary').innerHTML = langs.map(l => `<option value="${esc(l)}" ${l === reset.primary_language ? 'selected' : ''}>${esc(reset.language_labels[l])}</option>`).join('');
        $('ordProvider').innerHTML = Object.entries(reset.providers).map(([k, l]) => `<option value="${esc(k)}" ${k === reset.provider ? 'selected' : ''}>${esc(l)}</option>`).join('');
        $('ordReprocess').checked = reset.types.length > 0 && Object.keys(reset.providers).length > 0;
        $('ordError').classList.add('hidden');

        const sync = () => {
            const on = $('ordReprocess').checked;
            $('ordOptions').classList.toggle('opacity-50', !on);
            $('ordOptions').querySelectorAll('input,select').forEach(el => el.disabled = !on);
            $('ordConfirmText').textContent = on ? @js(__('Delete outputs, split and reprocess')) : @js(__('Delete outputs and split'));
        };
        $('ordReprocess').onchange = sync;
        sync();
        $('outputsResetDialog').classList.remove('hidden');

        return new Promise(resolve => {
            const close = value => { $('outputsResetDialog').classList.add('hidden'); resolve(value); };
            $('ordCancel').onclick = () => close(null);
            $('ordConfirm').onclick = () => {
                const reprocess = $('ordReprocess').checked;
                const types = [...document.querySelectorAll('input[name=ordType]:checked')].map(i => i.value);
                const primary = $('ordPrimary').value;
                const languages = [...new Set([primary, ...[...document.querySelectorAll('input[name=ordLang]:checked')].map(i => i.value)])];
                if (reprocess && !types.length) {
                    $('ordError').textContent = @js(__('Choose at least one processing type, or untick reprocessing.'));
                    $('ordError').classList.remove('hidden');
                    return;
                }
                close({ confirmed: true, reprocess, types, languages, primary_language: primary, provider: $('ordProvider').value });
            };
        });
    };
</script>
