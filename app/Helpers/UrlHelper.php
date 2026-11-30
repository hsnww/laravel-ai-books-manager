<?php

namespace App\Helpers;

class UrlHelper
{
    /**
     * إنشاء URL آمن للملفات
     */
    public static function generateFileUrl(string $relativePath): string
    {
        // ملفات الكتب خاصة: تُعرض عبر المسار المحمي لا عبر /storage العام
        return route('book-files.show', ltrim(self::normalizePath($relativePath), '/'));
    }
    
    /**
     * إنشاء URL آمن للملفات المستخرجة
     */
    public static function generateExtractedFileUrl(string $relativePath): string
    {
        return route('book-files.show', 'extracted_texts/' . ltrim(self::normalizePath($relativePath), '/'));
    }
    
    /**
     * تنظيف المسار لاستخدام forward slash
     */
    public static function normalizePath(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
    
    /**
     * التحقق من صحة URL
     */
    public static function isValidUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
} 