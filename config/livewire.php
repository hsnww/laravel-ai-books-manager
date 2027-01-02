<?php

/*
 * إعدادات Livewire التي تختلف عن الافتراضي فقط.
 * مفتاح temporary_file_upload يُستبدل كاملًا عند الدمج، لذلك نذكر كل حقوله بقيمها الافتراضية.
 */
return [
    'temporary_file_upload' => [
        'disk' => null,
        // الافتراضي max:12288 (12MB) كان يرفض ملفات الكتب الكبيرة قبل وصولها لحد التطبيق
        'rules' => ['required', 'file', 'max:' . ((int) env('PDF_UPLOAD_MAX_MB', 50) * 1024)],
        'directory' => null,
        // throttle هو الافتراضي في Livewire؛ والثاني يقصّر الأسماء العربية الطويلة (حد نظام الملفات 255 بايت)
        'middleware' => ['throttle:60,1', \App\Http\Middleware\ShortenUploadNames::class],
        'preview_mimes' => [
            'png', 'gif', 'bmp', 'svg', 'wav', 'mp4',
            'mov', 'avi', 'wmv', 'mp3', 'm4a',
            'jpg', 'jpeg', 'mpga', 'webp', 'wma',
        ],
        // دقائق: ملف 50MB على اتصال بطيء يحتاج وقتًا أطول من الافتراضي (5)
        'max_upload_time' => 15,
        'cleanup' => true,
    ],
];
