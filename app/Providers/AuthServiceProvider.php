<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        //
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        // Gate للوصول إلى لوحة التحكم
        Gate::define('access-admin', function ($user) {
            return $user->hasRole('super_admin');
        });

        // رفع الكتب وكل أدواتها: الإدارة أو من مُنح books.manage (User::canManageBooks)
        Gate::define('manage-books', fn ($user) => $user->canManageBooks());

        // أسماء قديمة بنفس القاعدة
        Gate::define('manage-files', fn ($user) => $user->canManageBooks());
        Gate::define('ai-processing', fn ($user) => $user->canManageBooks());
    }
} 