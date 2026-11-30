@extends('pages.legal')

@section('title', __('Privacy policy'))
@section('icon', 'fa-user-shield')
@section('description', __('How :site collects, uses and protects your data.', ['site' => \App\Support\Site::name()]))

@section('content')
@if (app()->getLocale() === 'ar')
    <p>توضح هذه السياسة البيانات التي يجمعها موقع «{{ \App\Support\Site::name('ar') }}» وكيف نستخدمها ونحميها. باستخدامك الموقع فإنك توافق على ما ورد فيها.</p>

    <h2>البيانات التي نجمعها</h2>
    <ul>
        <li><strong>بيانات الحساب:</strong> الاسم والبريد الإلكتروني وكلمة المرور (تُحفظ مشفّرة ولا يمكن لأحد قراءتها)، عند إنشائك حسابًا.</li>
        <li><strong>الملفات المرفوعة:</strong> ملفات الكتب (PDF أو نصوص) التي يرفعها المخوَّلون من إدارة الموقع، وما ينتج عن معالجتها.</li>
        <li><strong>بيانات تقنية:</strong> عنوان IP ونوع المتصفح ووقت الزيارة وسجلات الأخطاء، لتشغيل الموقع وحمايته.</li>
        <li><strong>ملفات تعريف الارتباط (Cookies):</strong> نستخدم ملفات ضرورية: جلسة الدخول، والحماية من الطلبات المزوّرة، وتذكّر لغة الواجهة، ومعرّفًا عشوائيًا للجهاز يحفظ تقييماتك بالنجوم حتى تعدّلها ولا تتكرر (لا يحوي أي بيانات عنك). ونستخدم Google Analytics لمعرفة أي الكتب واللغات يطلبها القراء أكثر، وهو يضع ملفات تعريف تحليلية تستطيع رفضها من الشريط الذي يظهر في أول زيارة، وهي موقوفة افتراضيًا لزوار أوروبا حتى يوافقوا. لا نستخدم ملفات إعلانية.</li>
    </ul>

    <h2>كيف نستخدم البيانات</h2>
    <ul>
        <li>تشغيل حسابك وتمكينك من الدخول واستعادة كلمة المرور.</li>
        <li>عرض الكتب وملخصاتها ومحتواها بلغتك المفضلة.</li>
        <li>حماية الموقع من الاستخدام المسيء وتشخيص الأعطال.</li>
    </ul>
    <p>لا نبيع بياناتك، ولا نستخدمها للإعلانات.</p>

    <h2>المعالجة بالذكاء الاصطناعي</h2>
    <p>لإعداد الملخصات والترجمات والمقالات، تُرسَل نصوص الكتب (لا بيانات حسابك) إلى مزوّدي خدمات الذكاء الاصطناعي: <strong>Anthropic</strong> (نموذج Claude) و<strong>Google</strong> (نموذج Gemini)، وتخضع هناك لسياسات الخصوصية الخاصة بكل منهما. لا يرسل الموقع إليهم أي بيانات شخصية عن الزوار.</p>

    <h2>خدمات خارجية</h2>
    <p>تُحمَّل الخطوط والأيقونات من خدمات خارجية: خطوط Google (fonts.googleapis.com و fonts.gstatic.com) والأيقونات من cdnjs.cloudflare.com، فيصلها عنوان IP لجهازك عند تحميل الصفحة كما في أي موقع يستخدمها. وتُرسَل إحصاءات الزيارات إلى Google Analytics (googletagmanager.com) ما لم ترفضها، ولا تُحسب زيارات مديري الموقع. وتحمي النماذج (التواصل، والنشرة، والدخول والتسجيل) خدمةُ Google reCAPTCHA، ولا تُحمَّل إلا عند استعمالك نموذجًا، وتخضع لسياسة الخصوصية وشروط الخدمة من Google.</p>

    <h2>مشاركة البيانات</h2>
    <p>لا نشارك بياناتك إلا مع مزوّدي الخدمات اللازمين لتشغيل الموقع (الاستضافة، البريد الإلكتروني، الذكاء الاصطناعي) وبقدر الحاجة، أو إذا ألزمنا بذلك نظام أو جهة مختصة.</p>

    <h2>حفظ البيانات وأمانها</h2>
    <ul>
        <li>كلمات المرور مشفّرة، وملفات الكتب الأصلية في تخزين خاص لا يصل إليه إلا المخوَّلون.</li>
        <li>نحتفظ ببيانات حسابك ما دام الحساب قائمًا، وتُحذف عند حذفه.</li>
        <li>لا يوجد نظام آمن بالكامل؛ نتخذ تدابير معقولة لحماية البيانات، ونُخطر المتأثرين إن وقع اختراق يمسهم.</li>
    </ul>

    <h2>حقوقك</h2>
    <ul>
        <li>الاطلاع على بياناتك وتعديلها من صفحة «الملف الشخصي».</li>
        <li>حذف حسابك وبياناته نهائيًا من الصفحة نفسها.</li>
        <li>طلب نسخة من بياناتك، أو الاستفسار عن معالجتها، عبر وسيلة التواصل أدناه.</li>
    </ul>

    <h2>الأطفال</h2>
    <p>الموقع غير موجَّه لمن هم دون الثالثة عشرة، ولا نجمع بياناتهم عن قصد.</p>

    <h2>تحديث السياسة</h2>
    <p>قد نحدّث هذه السياسة، ونذكر تاريخ آخر تحديث أعلى الصفحة. استمرارك في استخدام الموقع بعد التحديث يعني موافقتك عليه.</p>
@else
    <p>This policy explains what data {{ \App\Support\Site::name('en') }} collects, and how we use and protect it. By using the site you agree to it.</p>

    <h2>Data we collect</h2>
    <ul>
        <li><strong>Account data:</strong> your name, email address and password (stored hashed, unreadable by anyone) when you create an account.</li>
        <li><strong>Uploaded files:</strong> book files (PDF or text) uploaded by authorised site staff, and the results of processing them.</li>
        <li><strong>Technical data:</strong> IP address, browser type, visit time and error logs, to run and protect the site.</li>
        <li><strong>Cookies:</strong> essential ones for your login session, protection against forged requests, your interface language, and a random device ID that keeps your star ratings so you can change them and they are not counted twice (it holds no information about you). We also use Google Analytics to learn which books and languages readers want most; it sets analytics cookies that you can decline from the banner shown on your first visit, and they are off by default for visitors in Europe until they agree. No advertising cookies.</li>
    </ul>

    <h2>How we use data</h2>
    <ul>
        <li>To run your account, sign you in and reset your password.</li>
        <li>To show books, their summaries and content in your preferred language.</li>
        <li>To protect the site from abuse and diagnose problems.</li>
    </ul>
    <p>We do not sell your data or use it for advertising.</p>

    <h2>AI processing</h2>
    <p>To prepare summaries, translations and articles, book texts (not your account data) are sent to AI providers: <strong>Anthropic</strong> (Claude) and <strong>Google</strong> (Gemini), where they are subject to each provider's privacy policy. The site sends them no personal data about visitors.</p>

    <h2>Third-party services</h2>
    <p>Fonts and icons are loaded from external services: Google Fonts (fonts.googleapis.com and fonts.gstatic.com) and icons from cdnjs.cloudflare.com, which receive your device's IP address when a page loads, as on any site that uses them. Visit statistics are sent to Google Analytics (googletagmanager.com) unless you decline them; visits by site managers are not counted. Forms (contact, newsletter, sign-in and registration) are protected by Google reCAPTCHA, which loads only when you use a form and is subject to Google's Privacy Policy and Terms of Service.</p>

    <h2>Sharing</h2>
    <p>We share data only with the service providers needed to run the site (hosting, email, AI), as far as needed, or when required by law or a competent authority.</p>

    <h2>Retention and security</h2>
    <ul>
        <li>Passwords are hashed, and original book files are kept in private storage that only authorised staff can reach.</li>
        <li>We keep your account data while your account exists, and delete it when the account is deleted.</li>
        <li>No system is perfectly secure; we take reasonable measures and will notify affected users of any breach that concerns them.</li>
    </ul>

    <h2>Your rights</h2>
    <ul>
        <li>View and edit your data from your Profile page.</li>
        <li>Permanently delete your account and its data from the same page.</li>
        <li>Request a copy of your data, or ask about its processing, using the contact below.</li>
    </ul>

    <h2>Children</h2>
    <p>The site is not directed at children under 13, and we do not knowingly collect their data.</p>

    <h2>Changes</h2>
    <p>We may update this policy; the date of the last update is shown at the top. Continuing to use the site after an update means you accept it.</p>
@endif
@endsection
