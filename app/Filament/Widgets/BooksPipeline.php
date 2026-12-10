<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\BookResource;
use App\Filament\Resources\UploadManagerResource;
use App\Models\Book;
use App\Models\FileManager;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** ما ينتظر عملًا: ملفات لم تُستورد، وكتب لم تُعالج، وكتب منشورة لا تظهر في القوائم. كل رقم يفتح قائمته مفلترة */
class BooksPipeline extends StatsOverviewWidget
{
    protected static ?int $sort = 3;

    protected static ?string $pollingInterval = '120s';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('manage-books');
    }

    protected function getHeading(): ?string
    {
        return __('Books waiting for work');
    }

    protected function getStats(): array
    {
        $notImported = UploadManagerResource::scopeImported(FileManager::where('folder', 'uploads'), false)->count();
        $unprocessed = BookResource::scopeProcessed(Book::query(), false)->count();
        $hidden = Book::published()->where(fn ($w) => $w->whereDoesntHave('bookInfos')->orWhereDoesntHave('covers'))->count();

        return [
            Stat::make(__('Uploads not imported yet'), $notImported)
                ->description(__('Uploaded files with no book record'))
                ->descriptionIcon('heroicon-m-arrow-top-right-on-square')
                ->icon('heroicon-o-cloud-arrow-up')
                ->color($notImported ? 'warning' : 'gray')
                ->url(UploadManagerResource::getUrl('index', ['tableFilters' => ['imported' => ['value' => 0]]])),
            Stat::make(__('Books not processed yet'), $unprocessed)
                ->description(__('Imported, with no book info and no processing run'))
                ->descriptionIcon('heroicon-m-arrow-top-right-on-square')
                ->icon('heroicon-o-cpu-chip')
                ->color($unprocessed ? 'warning' : 'gray')
                ->url(BookResource::getUrl('index', ['tableFilters' => ['processed' => ['value' => 0]]])),
            Stat::make(__('Published but hidden from the lists'), $hidden)
                ->description(__('Missing book info or cover'))
                ->descriptionIcon('heroicon-m-arrow-top-right-on-square')
                ->icon('heroicon-o-eye-slash')
                ->color($hidden ? 'danger' : 'gray')
                ->url(BookResource::getUrl('index', ['tableFilters' => ['listed' => ['value' => 0], 'is_published' => ['value' => 1]]])),
        ];
    }
}
