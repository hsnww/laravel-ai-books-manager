<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use App\Http\Middleware\FileUploadMiddleware;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            // جرس الإشعارات: تسجيل الأعضاء الجدد وغيرها (يتحدث كل دقيقة)
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->colors([
                'primary' => Color::Amber,
            ])
            // قائمة اسم المستخدم: العودة إلى الموقع ولوحة التحكم
            // (التسميات دوال حتى تُترجم بلغة الواجهة وقت العرض لا وقت تسجيل اللوحة)
            ->userMenuItems([
                MenuItem::make()
                    ->label(fn () => __('Home'))
                    ->url(fn () => route('home'))
                    ->icon('heroicon-o-home')
                    ->sort(-2),
                MenuItem::make()
                    ->label(fn () => __('Dashboard'))
                    ->url(fn () => route('dashboard'))
                    ->icon('heroicon-o-squares-2x2')
                    ->sort(-1),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                Widgets\AccountWidget::class,
                Widgets\FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                FileUploadMiddleware::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->maxContentWidth('full')
            ->defaultAvatarProvider(\Filament\AvatarProviders\UiAvatarsProvider::class)
            // ->viteTheme('resources/css/filament/admin/theme.css')
            ->brandName(fn () => \App\Support\Site::name())
            // الشعار نفسه الذي في الموقع (العلامة والاسم)
            ->brandLogo(fn () => view('components.site-logo', ['size' => 'sm', 'tagline' => false, 'dark' => false, 'markOnly' => false, 'attributes' => new \Illuminate\View\ComponentAttributeBag()]))
            ->brandLogoHeight('2rem')
            // خطوط Google للوحة التحكم (العربية واللاتينية)
            ->font('IBM Plex Sans Arabic', provider: \Filament\FontProviders\GoogleFontProvider::class)
            ->favicon(asset('images/favicon.png'))
            ->navigationGroups([
                __('File Management'),
                __('Content Management'),
                __('Processed Texts Management'),
                __('Data Management'),
                __('System Management'),
                __('Users and permissions'),
            ]);
    }
}
