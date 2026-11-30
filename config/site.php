<?php

return [
    /*
     * اسم الموقع ووصفه لكل لغة واجهة (App\Support\Site). لغة بلا قيمة تأخذ الإنجليزية.
     * القيم الافتراضية هنا، ويمكن تغييرها من .env دون تعديل الكود.
     */
    'name' => [
        'ar' => env('SITE_NAME_AR', 'نبراس'),
        'en' => env('SITE_NAME_EN', 'Nibras Books'),
    ],

    'description' => [
        'ar' => env('SITE_DESCRIPTION_AR', 'نبراس: خلاصة الكتب التراثية والعالمية، ملخصات وأفكار رئيسية ومقالات بلغات متعددة'),
        'en' => env('SITE_DESCRIPTION_EN', 'Nibras Books: the essence of classic books — summaries, key ideas and articles in many languages'),
    ],

    /*
     * بيانات تظهر في الصفحات القانونية (الخصوصية، شروط الاستخدام، الإبلاغ عن انتهاك الحقوق).
     * اضبطها في .env قبل النشر.
     */
    'contact_email' => env('CONTACT_EMAIL'),

    // الدولة التي تخضع الشروط لأنظمتها، مثل: "المملكة العربية السعودية"
    'jurisdiction' => env('SITE_JURISDICTION'),

    // تاريخ آخر تحديث للسياسات (يُعرض أعلاها)
    'policies_updated' => '2026-11-25',
];
