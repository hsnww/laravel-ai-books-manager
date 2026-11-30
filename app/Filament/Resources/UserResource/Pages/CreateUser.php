<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    use SyncsVerification;

    protected static string $resource = UserResource::class;

    protected function afterCreate(): void
    {
        $this->syncVerificationAndPermissions();
    }
}
