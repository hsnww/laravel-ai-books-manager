<?php

namespace App\Listeners;

use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Auth\Events\Registered;

/** إشعار في لوحة الإدارة (جرس الإشعارات) للمدير العام عند تسجيل عضو جديد */
class NotifyAdminsOfNewMember
{
    public function handle(Registered $event): void
    {
        $member = $event->user;
        if (! $member instanceof User) {
            return;
        }
        $admins = User::role('super_admin')->get();
        if ($admins->isEmpty()) {
            return;
        }

        Notification::make()
            ->title(__('New member: :name', ['name' => $member->name]))
            ->body($member->email)
            ->icon('heroicon-o-user-plus')
            ->info()
            ->actions([
                Action::make('view')->label(__('Open'))->url(UserResource::getUrl('edit', ['record' => $member], panel: 'admin'))->markAsRead(),
            ])
            ->sendToDatabase($admins);
    }
}
