<?php

namespace App\Filament\Resources\UserResource\Pages;

use Spatie\Permission\PermissionRegistrar;

/** بعد الحفظ: حالة تأكيد البريد (ليست قابلة للتعبئة في النموذج) وتفريغ ذاكرة الصلاحيات */
trait SyncsVerification
{
    protected function syncVerificationAndPermissions(): void
    {
        $verified = (bool) ($this->data['verified'] ?? false);
        $this->record->forceFill([
            'email_verified_at' => $verified ? ($this->record->email_verified_at ?? now()) : null,
        ])->save();

        // الأدوار تُحفظ عبر جدول الربط مباشرة، فلا تُفرَّغ ذاكرة Spatie تلقائيًا
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
