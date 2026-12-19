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

    // رمز التحقق من ملكية الموقع في Yandex Webmaster (ملف yandex_<الرمز>.html)
    'yandex' => [
        'verification' => env('YANDEX_VERIFICATION', '5458e7ed93b26c0f'),
    ],

    // IndexNow: إبلاغ Bing وYandex وغيرهما فورًا بالصفحات الجديدة والمعدلة (indexnow:submit)
    'indexnow' => [
        // المفتاح: من INDEXNOW_KEY، وإلا يُشتق ثابتًا من APP_KEY (32 حرفًا ست عشريًا)
        'key' => env('INDEXNOW_KEY') ?: substr(hash('sha256', 'indexnow|' . env('APP_KEY')), 0, 32),
        'endpoint' => env('INDEXNOW_ENDPOINT', 'https://api.indexnow.org/indexnow'),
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

    // مزوّد الذكاء الاصطناعي لمعالجة النصوص: claude أو gemini أو local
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
            'local' => [0, 0],
        ],
    ],

    // المحادثة مع الكتاب. enabled_for: super_admin (تجربة) | users (كل المسجلين) | off
    'book_chat' => [
        'enabled_for' => env('BOOK_CHAT_ENABLED_FOR', 'super_admin'),
        'provider' => env('BOOK_CHAT_PROVIDER', 'gemini'),
        // سقف التكلفة اليومية لكل المحادثات بالدولار: عند بلوغه تتوقف الميزة حتى الغد
        'daily_budget' => (float) env('BOOK_CHAT_DAILY_BUDGET', 3),
        // توضيح عام من معرفة النموذج (تعريف مصطلح، سياق، المؤلف) في قسم مستقل بعد ما جاء من الكتاب
        'general_knowledge' => (bool) env('BOOK_CHAT_GENERAL_KNOWLEDGE', true),
    ],

    // نموذج مفتوح على جهاز محلي بواجهة متوافقة مع OpenAI (Ollama أو LM Studio).
    // يظهر مزوّدًا ("local") فقط حين يُضبط LOCAL_AI_BASE_URL، مثل http://192.168.1.20:11434/v1
    'local_ai' => [
        'base_url' => env('LOCAL_AI_BASE_URL'),
        'api_key' => env('LOCAL_AI_API_KEY'),
        'model' => env('LOCAL_AI_MODEL', 'gemma-books'),
        'label' => env('LOCAL_AI_LABEL', 'Local model'),
        'timeout' => (int) env('LOCAL_AI_TIMEOUT', 600),
        'max_tokens' => (int) env('LOCAL_AI_MAX_TOKENS', 8000),
        'temperature' => (float) env('LOCAL_AI_TEMPERATURE', 0.3),
        // سياق النموذج (num_ctx في Modelfile): لاكتشاف قص المدخل
        'context' => (int) env('LOCAL_AI_CONTEXT', 16384),
        // سرعة التوليد المقيسة على الجهاز، لتقدير زمن المعالجة الدفعية
        'tokens_per_second' => (float) env('LOCAL_AI_TOKENS_PER_SECOND', 60),
        // الإنتاج: لا اتصال وارد إلى الجهاز. الجهاز يسحب الطلبات بهذا المفتاح (tools/ai-relay-worker.ps1).
        // يُستعمل حين لا يُضبط base_url.
        'relay_token' => env('LOCAL_AI_RELAY_TOKEN'),
        // أقصى انتظار لجواب الجهاز (أقل من مهلة عامل الطابور 900 ث)
        'relay_wait' => (int) env('LOCAL_AI_RELAY_WAIT', 780),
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
    // جلب الكتب من loveread.ec: مهلة بين طلبات الصفحات (بالثواني) حتى لا نثقل على الموقع
    'loveread' => [
        'delay' => (float) env('LOVEREAD_DELAY', 1.0),
    ],

    'python' => [
        'binary' => env('PYTHON_BIN', PHP_OS_FAMILY === 'Windows' ? 'py' : 'python3'),
        // OCR للكتب الكبيرة قد يستغرق وقتًا طويلًا (بالثواني)
        'timeout' => env('PYTHON_TIMEOUT', 900),
    ],

    // زواحف محظورة (BlockAbusiveClients): تتنكر في هيئة متصفحات وتتجاهل robots.txt. سجلات 2026-12-19:
    //  35.209.96.72: خادم على Google Cloud (ليس Googlebot)، 31 ألف طلب في 13 ساعة (84% من الزيارات)
    //  47.79/47.82: Alibaba Cloud سنغافورة، عنوان جديد لكل صفحة ومُحيل مزوّر؛ أغلب "مستخدمي" GA الوهميين
    // عناوين إضافية مفصولة بفواصل في BLOCKED_IPS
    'blocked_clients' => array_values(array_filter(array_merge(
        ['35.209.96.72', '47.79.0.0/16', '47.82.0.0/16'],
        array_map('trim', explode(',', (string) env('BLOCKED_IPS', '')))
    ))),

];
