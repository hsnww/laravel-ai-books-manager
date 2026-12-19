<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LoveReadBookResource\Pages;

/**
 * كتب loveread.ec: تُضاف برقم الكتاب من زر "جلب بالرقم" في رأس الصفحة، فتُجلب معلوماتها
 * ونصها صفحةً صفحة إلى الإنتاج مباشرة، ويُنشأ الكتاب مقسمًا على فصوله (#####) بمعلومات عربية.
 * الجدول والأزرار نفسها كمكتبة Standard Ebooks (SourceBookResource)، مقصورة على هذا المصدر.
 */
class LoveReadBookResource extends SourceBookResource
{
    protected static ?string $navigationIcon = 'heroicon-o-book-open';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'loveread-books';

    public static function source(): string
    {
        return \App\Services\LoveReadService::SOURCE;
    }

    public static function getNavigationLabel(): string
    {
        return __('LoveRead library');
    }

    public static function getModelLabel(): string
    {
        return __('LoveRead book');
    }

    public static function getPluralModelLabel(): string
    {
        return __('LoveRead library');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLoveReadBooks::route('/'),
        ];
    }
}
