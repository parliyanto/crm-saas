<?php

namespace App\Providers\Filament;

use App\Filament\Support\InitialsAvatar;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Panel penjual CRM. Aksesnya diatur User::canAccessPanel() dan perintah crm:owner.
 * Tidak ada workspace aktif di sini, jadi isi data pelanggan memang tidak terbaca.
 */
class OwnerPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('owner')
            ->path('pemilik')
            ->brandName(config('app.name').' · Pemilik')
            ->colors(['primary' => Color::Indigo])
            ->defaultAvatarProvider(InitialsAvatar::class)
            ->login()
            ->profile()
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()->brandName(config('app.name'))], isRequired: config('crm.owner_2fa'))
            ->globalSearch(false)
            ->userMenuItems([
                Action::make('app-panel')
                    ->label('Buka CRM')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (): string => Filament::getPanel('app')->getUrl()),
            ])
            ->discoverResources(in: app_path('Filament/Owner/Resources'), for: 'App\Filament\Owner\Resources')
            ->discoverWidgets(in: app_path('Filament/Owner/Widgets'), for: 'App\Filament\Owner\Widgets')
            ->databaseTransactions()
            ->strictAuthorization()
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class]);
    }
}
