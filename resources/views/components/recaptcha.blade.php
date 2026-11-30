{{--
    Google reCAPTCHA v3 داخل نموذج: <x-recaptcha action="contact" />
    - لا يُحمَّل كود Google إلا عند أول تفاعل مع النموذج (لا يُبطئ الصفحات ولا يتتبع من لم يستعمل نموذجًا).
    - الرمز يُطلب لحظة الإرسال (صلاحيته دقيقتان)، ثم يُرسل النموذج كالمعتاد.
    - شارة Google العائمة مخفية، وعبارة الحماية المطلوبة في تذييل الموقع.
    - بلا مفاتيح (التطوير المحلي) لا يُطبع شيء، والتحقق في الخادم يمر.
--}}
@props(['action', 'showError' => false])
@if (\App\Rules\Recaptcha::enabled())
    <input type="hidden" name="g-recaptcha-response" value="" data-recaptcha="{{ $action }}">
    {{-- النماذج التي تعرض الأخطاء حقلًا حقلًا (الدخول والتسجيل) لا ترى خطأ هذا الحقل إلا هنا --}}
    @if ($showError)
        @error('g-recaptcha-response')
            <p class="rounded-lg bg-red-50 p-3 text-sm text-red-700" role="alert">{{ $message }}</p>
        @enderror
    @endif
    @once
        <style>.grecaptcha-badge { visibility: hidden !important; }</style>
        <script>
            (function () {
                var key = @json(config('services.recaptcha.site_key'));
                var hl = @json(app()->getLocale());
                var loading = null;

                function load() {
                    if (loading) return loading;
                    loading = new Promise(function (resolve, reject) {
                        var s = document.createElement('script');
                        s.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(key) + '&hl=' + hl;
                        s.async = true;
                        s.onload = function () { grecaptcha.ready(resolve); };
                        s.onerror = reject;
                        document.head.appendChild(s);
                    });
                    return loading;
                }

                function bind() {
                    document.querySelectorAll('input[data-recaptcha]').forEach(function (input) {
                        var form = input.form;
                        if (!form || form.dataset.recaptchaBound) return;
                        form.dataset.recaptchaBound = '1';

                        form.addEventListener('focusin', function () { load().catch(function () {}); }, { once: true });

                        form.addEventListener('submit', function (e) {
                            if (form.dataset.recaptchaReady === '1') return; // الإرسال الثاني بعد الحصول على الرمز
                            e.preventDefault();
                            var button = e.submitter || form.querySelector('[type=submit]');
                            if (button) button.disabled = true;

                            load()
                                .then(function () { return grecaptcha.execute(key, { action: input.dataset.recaptcha }); })
                                .then(function (token) { input.value = token; })
                                .catch(function () {}) // تعذّر تحميل Google: يرسل النموذج، والخادم يقرر
                                .then(function () {
                                    form.dataset.recaptchaReady = '1';
                                    if (button) button.disabled = false;
                                    if (form.requestSubmit) { form.requestSubmit(button || undefined); } else { form.submit(); }
                                });
                        });
                    });
                }

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', bind);
                } else {
                    bind();
                }
            })();
        </script>
    @endonce
@endif
