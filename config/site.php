<?php

return [
    /*
     * اسم الموقع وشعاره النصي ووصفه لكل لغة واجهة (App\Support\Site). لغة بلا قيمة تأخذ الإنجليزية.
     * تُغيَّر من لوحة التحكم: "إعدادات الموقع"، وما هنا (ومن .env) قيم افتراضية حين تكون الحقول فارغة.
     */
    'name' => [
        'ar' => env('SITE_NAME_AR', 'نبراس'),
        'en' => env('SITE_NAME_EN', 'Nibras Books'),
    ],

    // تحت الاسم في رأس الموقع: قصيرة
    'tagline' => [
        'ar' => env('SITE_TAGLINE_AR', 'خلاصة الكتب التراثية والعالمية'),
        'en' => env('SITE_TAGLINE_EN', 'The essence of classic books'),
    ],

    // الصفحة الرئيسية ووصف محركات البحث والمشاركة
    'description' => [
        'ar' => env('SITE_DESCRIPTION_AR', 'خلاصة الكتب التراثية والعالمية: ملخصات وأفكار رئيسية ومقالات، بلغات متعددة.'),
        'en' => env('SITE_DESCRIPTION_EN', 'The essence of classic books: summaries, key ideas and articles, in many languages.'),
    ],

    /*
     * بيانات تظهر في الصفحات القانونية (الخصوصية، شروط الاستخدام، الإبلاغ عن انتهاك الحقوق).
     * اضبطها في .env قبل النشر.
     */
    'contact_email' => env('CONTACT_EMAIL'),

    // الدولة التي تخضع الشروط لأنظمتها، مثل: "المملكة العربية السعودية"
    'jurisdiction' => env('SITE_JURISDICTION'),

    // تاريخ آخر تحديث للسياسات (يُعرض أعلاها)
    'policies_updated' => '2026-11-30',

    // حسابات التواصل الاجتماعي (روابط كاملة): تُغيَّر من "إعدادات الموقع"، والفارغ لا يظهر في التذييل
    'social' => [
        'x' => env('SOCIAL_X', 'https://x.com/nibrasbooks'),
        'facebook' => env('SOCIAL_FACEBOOK'),
        'instagram' => env('SOCIAL_INSTAGRAM'),
        'youtube' => env('SOCIAL_YOUTUBE'),
        'telegram' => env('SOCIAL_TELEGRAM'),
        'linkedin' => env('SOCIAL_LINKEDIN'),
    ],

    // لغات النشرة البريدية: قائمة لكل لغة في Brevo (تُنشأ آليًا عند أول مشترك)
    'newsletter_languages' => ['Arabic', 'English', 'French', 'Spanish', 'Turkish', 'Urdu', 'Indonesian', 'Russian'],

    /*
     * البحث في نصوص الكتب (/search). متوقف افتراضيًا منذ 2026-12-22: فهرس FULLTEXT في MySQL
     * بطيء ومرهق للخادم مع حجم النصوص (مهلات وخطأ 188). حين يتوقف، يحوَّل /search إلى بحث المكتبة
     * (العنوان والمؤلف) وتختفي روابط البحث في المحتوى. يُشغَّل بـ CONTENT_SEARCH=true.
     */
    'content_search' => (bool) env('CONTENT_SEARCH', false),

    // Google Analytics 4 (G-...): يُغيَّر من "إعدادات الموقع"، ويعمل في الإنتاج فقط
    'ga_measurement_id' => env('GA_MEASUREMENT_ID'),
];
