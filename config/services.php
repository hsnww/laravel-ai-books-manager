<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        // نموذج معالجة النصوص (تحسين/ترجمة/تلخيص). gemini-2.0-flash لم يعد متاحًا للحسابات الجديدة
        'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
        // قراءة صفحات PDF الممسوحة (OCR)
        'ocr_model' => env('GEMINI_OCR_MODEL', 'gemini-3.8-flash'),
        'ocr_pages_per_request' => (int) env('GEMINI_OCR_PAGES_PER_REQUEST', 5),
    ],

    // القارئ المجاني: مجلد نموذج tessdata_best (فارغ = النموذج الافتراضي الأسرع والأقل دقة)
    'tesseract' => [
        'tessdata_dir' => env('TESSERACT_TESSDATA_DIR'),
        'pages_per_batch' => (int) env('TESSERACT_PAGES_PER_BATCH', 16),
    ],

    // مزوّد الذكاء الاصطناعي لمعالجة النصوص: claude أو gemini
    'ai' => [
        'provider' => env('AI_PROVIDER', 'gemini'),

        // أسعار تقدير تكلفة المعالجة الدفعية وحسابها: [المدخل، المخرج] بالدولار لكل مليون توكن.
        // المفتاح اسم النموذج المضبوط، ثم المزوّد احتياطًا. حدّثها عند تغيّر الأسعار.
        'prices' => [
            'gemini-3.8-flash' => [0.75, 3.75],
            'claude-opus-5-5' => [4.0, 20.0],
            'claude-sonnet-5-5' => [2.0, 10.0],
            'claude-haiku-5-5' => [0.10, 0.50],
            'gemini' => [0.75, 3.75],
            'claude' => [4.0, 20.0],
        ],
    ],

    // حساب المكتبة على منصة X: يُذكر في آخر تغريدة من السلاسل التي يكتبها المعالج (مثل @MyLibrary)
    'x' => [
        'handle' => env('X_HANDLE', ''),
    ],

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
        // عمق التفكير: low | medium | high | xhigh | max (الافتراضي في Opus 5.5 هو medium)
        'effort' => env('ANTHROPIC_EFFORT', 'medium'),
        'max_tokens' => (int) env('ANTHROPIC_MAX_TOKENS', 16000),
        // قراءة صفحات PDF الممسوحة (OCR)
        'ocr_model' => env('ANTHROPIC_OCR_MODEL', env('ANTHROPIC_MODEL', 'claude-opus-5-5')),
        'ocr_effort' => env('ANTHROPIC_OCR_EFFORT', 'low'),
        'ocr_pages_per_request' => (int) env('OCR_PAGES_PER_REQUEST', 5),
        // تصميم أغلفة الكتب: مهمة قصيرة (ألوان ونمط وترجمة العنوان)، فـ Sonnet بجهد منخفض يكفي (~0.7 سنت للغلاف)
        'cover_model' => env('ANTHROPIC_COVER_MODEL', 'claude-sonnet-5-5'),
        'cover_effort' => env('ANTHROPIC_COVER_EFFORT', 'low'),
    ],

    // Google reCAPTCHA v3 (غير مرئي) لنماذج الموقع: بلا مفاتيح لا يعمل (التطوير المحلي)
    'recaptcha' => [
        'site_key' => env('RECAPTCHA_SITE_KEY'),
        'secret_key' => env('RECAPTCHA_SECRET_KEY'),
        'min_score' => env('RECAPTCHA_MIN_SCORE', 0.5),
    ],

    // Brevo: القائمة البريدية (مفتاح API، غير مفتاح SMTP). القوائم تُنشأ آليًا: قائمة لكل لغة
    'brevo' => [
        'api_key' => env('BREVO_API_KEY'),
        'folder' => env('BREVO_FOLDER', 'Nibras Books'),
    ],

    // مُفسّر Python المستخدم لاستخراج نص PDF (scripts/simple_extract.py)
    'python' => [
        'binary' => env('PYTHON_BIN', PHP_OS_FAMILY === 'Windows' ? 'py' : 'python3'),
        // OCR للكتب الكبيرة قد يستغرق وقتًا طويلًا (بالثواني)
        'timeout' => env('PYTHON_TIMEOUT', 900),
    ],

];
