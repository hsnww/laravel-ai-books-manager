<?php

namespace App\Support;

use App\Models\Book;
use App\Models\BookInfo;
use App\Services\BookSiteService;

/**
 * بيانات الكتاب التي تُعرض في جداول لوحة الإدارة: بلغة واجهة المدير (العربية عادة) إن وُجدت
 * ترجمة لها، وإلا بلغة الكتاب الأصلية. ولغة الكتاب الأصلية تبقى في عمودها.
 */
class AdminBookInfo
{
    /** العنوان المعروض: بلغة الواجهة، ثم الأصلية */
    public static function display(?Book $book): ?BookInfo
    {
        if (! $book) {
            return null;
        }
        $site = app(BookSiteService::class);

        // info() تعيد لغة الطلب إن وُجدت، وإلا اللغة الأصلية للكتاب
        return $site->info($book, $site->normalizeLanguage(app()->getLocale()));
    }

    /** بيانات اللغة الأصلية */
    public static function original(?Book $book): ?BookInfo
    {
        if (! $book) {
            return null;
        }
        $site = app(BookSiteService::class);

        return $site->info($book, $site->normalizeLanguage($book->book_language));
    }

    /** تلميح عند المرور: العنوان الأصلي إن كان المعروض ترجمة */
    public static function originalTooltip(?Book $book): ?string
    {
        $shown = self::display($book);
        $original = self::original($book);
        if (! $shown || ! $original || $shown->is($original)) {
            return null;
        }

        return __('Original title') . ': ' . $original->fullTitle();
    }
}
