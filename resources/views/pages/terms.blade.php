@extends('pages.legal')

@section('title', __('Terms of use'))
@section('icon', 'fa-file-contract')
@section('description', __('The terms for using :site: accounts, AI-prepared content, quoting our summaries, our copyright policy and how to report an infringement.', ['site' => \App\Support\Site::name()]))

@php $jurisdiction = config('site.jurisdiction'); @endphp

@section('content')
@if (app()->getLocale() === 'ar')
    <p>تنظّم هذه الشروط استخدامك لموقع «{{ \App\Support\Site::name('ar') }}». باستخدامك الموقع فإنك توافق عليها؛ فإن لم توافق فلا تستخدمه.</p>

    <h2>الخدمة</h2>
    <p>الموقع مكتبة تعرّف بالكتب: ملخصات وأهم النقاط ومراجعات ومقالات وأدلة قراءة، يُعد أغلبها بمساعدة الذكاء الاصطناعي. يُنشر <strong>النص الكامل</strong> فقط للكتب التي انقضت حماية حقوقها (الملك العام) أو التي أذن أصحابها بنشرها؛ أما الكتب المحمية فيُعرض عنها ما يعرّف بها دون أن يغني عن قراءتها.</p>

    <h2 id="ai-content">المحتوى المُعد بالذكاء الاصطناعي</h2>
    <ul>
        <li>قد يحتوي المحتوى المولَّد على أخطاء أو نقص؛ فهو للتعريف والاطلاع، وليس بديلًا عن الرجوع إلى الكتاب الأصلي.</li>
        <li>ما يُنسب في الملخصات والمقالات إلى المؤلفين هو عرض لأفكارهم كما وردت في كتبهم، ولا يعبّر بالضرورة عن رأي الموقع.</li>
        <li>إن وجدت خطأ أو نسبة غير دقيقة فأبلغنا لنصححه.</li>
    </ul>

    <h2>الملكية الفكرية</h2>
    <ul>
        <li>حقوق الكتب ونصوصها لمؤلفيها وناشريها.</li>
        <li>الملخصات والمقالات وتصميم الموقع وأغلفته من إعداد الموقع. يجوز لك الاقتباس منها لاستخدامك الشخصي أو التعليمي غير التجاري مع ذكر المصدر ورابطه.</li>
        <li>لا يجوز نسخ محتوى الموقع آليًا (الكشط) أو إعادة نشره بالجملة دون إذن مكتوب.</li>
    </ul>

    <h2>الحسابات ورفع الكتب</h2>
    <ul>
        <li>أنت مسؤول عن سرية كلمة مرورك وعن كل ما يتم من خلال حسابك.</li>
        <li>رفع الكتب ومعالجتها مقصور على من تخوّلهم الإدارة. ويُقرّ الرافع بصحة حالة الحقوق التي يحددها لكل كتاب، ويتحمل مسؤولية ما يرفعه.</li>
        <li>يحق للإدارة تعليق أي حساب أو إزالة أي محتوى يخالف هذه الشروط.</li>
    </ul>

    <h2 id="copyright">سياسة حقوق المؤلف والإبلاغ عن انتهاك</h2>
    <p>نحترم حقوق المؤلفين والناشرين. إن رأيت أن محتوى في الموقع ينتهك حقًا تملكه أو تمثّله، فأرسل إلينا بلاغًا يتضمن:</p>
    <ul>
        <li>اسمك ووسيلة التواصل معك، وصفتك (صاحب الحق أو ممثله).</li>
        <li>العمل المحمي الذي ترى أنه انتُهك.</li>
        <li>رابط الصفحة أو الصفحات المعنية في الموقع.</li>
        <li>إقرارك بأن المعلومات صحيحة وبأنك تملك الحق أو مخوَّل بتمثيل مالكه.</li>
    </ul>
    <p>نراجع البلاغ ونُخفي المحتوى المعني خلال مدة قصيرة ريثما يُبتّ فيه، ونُعلم من رفعه. وللطرف الآخر أن يرد على البلاغ بما يثبت حقه.</p>

    <h2>الاستخدام المحظور</h2>
    <ul>
        <li>محاولة الوصول إلى أجزاء غير مصرح لك بها، أو تجاوز صلاحيات الحساب.</li>
        <li>إرهاق الموقع بطلبات آلية، أو استخدامه بما يضر بغيرك.</li>
        <li>رفع محتوى تعلم أنه ينتهك حقوق غيرك.</li>
    </ul>

    <h2>الروابط الخارجية وروابط الشراء</h2>
    <p>قد يحتوي الموقع روابط لمتاجر أو مواقع أخرى (مثل «اشترِ الكتاب»). لا نتحكم في تلك المواقع ولا نتحمل مسؤولية محتواها أو تعاملاتك معها.</p>

    <h2>حدود المسؤولية</h2>
    <p>يُقدَّم الموقع «كما هو». لا نضمن خلوه من الأخطاء أو الانقطاع، ولا نتحمل مسؤولية أي ضرر ينتج عن الاعتماد على محتواه بقدر ما يسمح به النظام.</p>

    <h2>تعديل الشروط</h2>
    <p>قد نعدّل هذه الشروط، ونذكر تاريخ آخر تحديث أعلى الصفحة. استمرارك في الاستخدام بعد التعديل يعني موافقتك عليه.</p>

    @if ($jurisdiction)
        <h2>النظام الواجب التطبيق</h2>
        <p>تخضع هذه الشروط لأنظمة {{ $jurisdiction }}.</p>
    @endif
@else
    <p>These terms govern your use of {{ \App\Support\Site::name('en') }}. By using the site you agree to them; if you do not agree, do not use it.</p>

    <h2>The service</h2>
    <p>The site is a library that introduces books: summaries, key points, reviews, articles and reading guides, mostly prepared with the help of AI. The <strong>full text</strong> is published only for books whose copyright has expired (public domain) or whose rights holders permitted it; for protected books we show content that introduces them without replacing them.</p>

    <h2 id="ai-content">AI-prepared content</h2>
    <ul>
        <li>Generated content may contain errors or omissions; it is for orientation and does not replace the original book.</li>
        <li>What summaries and articles attribute to authors presents their ideas as stated in their books, and does not necessarily reflect the site's views.</li>
        <li>If you find an error or an inaccurate attribution, tell us so we can correct it.</li>
    </ul>

    <h2>Intellectual property</h2>
    <ul>
        <li>The rights to books and their texts belong to their authors and publishers.</li>
        <li>Summaries, articles, the site design and its covers are prepared by the site. You may quote them for personal or educational non-commercial use, citing the source and its link.</li>
        <li>Automated copying (scraping) or bulk republishing of the site's content is not allowed without written permission.</li>
    </ul>

    <h2>Accounts and uploads</h2>
    <ul>
        <li>You are responsible for keeping your password secret and for all activity under your account.</li>
        <li>Uploading and processing books is limited to people authorised by the administration. The uploader confirms the rights status set for each book and is responsible for the upload.</li>
        <li>The administration may suspend any account or remove any content that breaks these terms.</li>
    </ul>

    <h2 id="copyright">Copyright policy and infringement reports</h2>
    <p>We respect the rights of authors and publishers. If you believe content on the site infringes a right you own or represent, send us a report that includes:</p>
    <ul>
        <li>Your name, contact details and capacity (rights holder or representative).</li>
        <li>The protected work you believe was infringed.</li>
        <li>The link(s) to the page(s) concerned on the site.</li>
        <li>A statement that the information is accurate and that you own the right or are authorised to act for its owner.</li>
    </ul>
    <p>We review reports and hide the content concerned promptly while the matter is decided, and inform whoever uploaded it, who may respond with evidence of their right.</p>

    <h2>Prohibited use</h2>
    <ul>
        <li>Trying to access parts you are not authorised to, or bypassing account permissions.</li>
        <li>Overloading the site with automated requests, or using it in ways that harm others.</li>
        <li>Uploading content you know infringes others' rights.</li>
    </ul>

    <h2>External and purchase links</h2>
    <p>The site may link to stores or other sites (such as "Buy the book"). We do not control those sites and are not responsible for their content or your dealings with them.</p>

    <h2>Limitation of liability</h2>
    <p>The site is provided "as is". We do not guarantee it is free of errors or interruptions, and to the extent the law allows we are not liable for any harm from relying on its content.</p>

    <h2>Changes to these terms</h2>
    <p>We may change these terms; the date of the last update is shown at the top. Continuing to use the site after a change means you accept it.</p>

    @if ($jurisdiction)
        <h2>Governing law</h2>
        <p>These terms are governed by the laws of {{ $jurisdiction }}.</p>
    @endif
@endif
@endsection
