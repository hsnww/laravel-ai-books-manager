<?php

namespace App\Filament\Resources\BookResource\Pages;

use App\Filament\Resources\BookResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditBook extends EditRecord
{
    protected static string $resource = BookResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // حذف نهائي بكل الملفات والمخرجات، ثم العودة إلى قائمة الكتب
            BookResource::purgeAction(Actions\Action::make('purge'))
                ->after(fn () => $this->redirect(BookResource::getUrl('index'))),
        ];
    }
}
