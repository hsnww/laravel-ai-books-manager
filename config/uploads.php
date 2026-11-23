<?php

return [
    /*
     * الحد الأقصى لحجم ملف PDF المرفوع (بالميغابايت).
     * يقرؤه نموذج الرفع في لوحة الإدارة وقواعد الرفع المؤقت في Livewire (config/livewire.php)،
     * ويجب أن يبقى أقل من حدود PHP و Nginx (100M في Docker).
     */
    'pdf_max_mb' => (int) env('PDF_UPLOAD_MAX_MB', 50),
];
