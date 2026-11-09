<?php
namespace App\Providers\Filament;
use Filament\Panel;
use Filament\PanelProvider;
class AdminPanelProvider extends PanelProvider {
    public function panel(Panel $panel): Panel {
        return $panel->default()->id('admin')->path('admin')->login()->databaseTransactions()
            ->multiFactorAuthentication([\Filament\Auth\MultiFactor\App\AppAuthentication::make()->recoverable()->brandName('Mya Cosmetics')->codeWindow(1)], isRequired: true)
            ->sidebarCollapsibleOnDesktop()
            ->defaultAvatarProvider(\App\Support\LocalAvatarProvider::class)
            ->brandName('Mya Cosmetics')->profile(\App\Filament\Pages\EditProfile::class, isSimple: false)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->pages([\App\Filament\Pages\ShopSettings::class, \App\Filament\Pages\StockAlerts::class, \App\Filament\Pages\ExpiryAlerts::class, \App\Filament\Pages\ImportProducts::class, \App\Filament\Pages\Reports::class])
            ->navigationGroups(['Danh mục', 'Bán hàng', 'Tư vấn', 'Nội dung', 'Hệ thống'])
            ->pages([\App\Filament\Pages\Dashboard::class])
            ->middleware([\Illuminate\Cookie\Middleware\EncryptCookies::class, \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class, \Illuminate\Session\Middleware\StartSession::class, \Filament\Http\Middleware\AuthenticateSession::class, \Illuminate\View\Middleware\ShareErrorsFromSession::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class, \Illuminate\Routing\Middleware\SubstituteBindings::class, \Filament\Http\Middleware\DisableBladeIconComponents::class, \Filament\Http\Middleware\DispatchServingFilamentEvent::class])
            ->authMiddleware([\Filament\Http\Middleware\Authenticate::class, \App\Http\Middleware\EnsureBackofficeUser::class], isPersistent: true);
    }
}
