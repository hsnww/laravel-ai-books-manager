<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    use SyncsVerification;

    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->hidden(fn () => $this->record->is(auth()->user()) || UserResource::isLastSuperAdmin($this->record)),
        ];
    }

    protected function afterSave(): void
    {
        $this->syncVerificationAndPermissions();
    }
}
