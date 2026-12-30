<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Register;
use App\Filament\Pages\Tenancy\EditWorkspace;
use App\Filament\Pages\Tenancy\RegisterWorkspace;
use App\Filament\Resources\Memberships\MembershipResource;
use App\Filament\Support\InitialsAvatar;
use App\Http\Controllers\ChatMediaController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\WorkspaceDataController;
use App\Http\Middleware\EnsureWorkspaceIsActive;
use App\Http\Middleware\RecordMemberActivity;
use App\Models\Invitation;
use App\Models\Workspace;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('app')
            ->path('app')
            ->brandName(config('app.name'))
            ->colors(['primary' => Color::Teal])
            ->defaultAvatarProvider(InitialsAvatar::class)
            ->login()
            ->registration(Register::class)
            ->passwordReset()
            ->emailVerification(isRequired: config('crm.verify_email'))
            ->profile(EditProfile::class)
            // Sesi login dipakai bersama panel pemilik, jadi kodenya juga harus diminta di sini.
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()->brandName(config('app.name'))])
            ->tenant(Workspace::class, slugAttribute: 'slug')
            ->tenantRegistration(RegisterWorkspace::class)
            ->tenantProfile(EditWorkspace::class)
            ->tenantMiddleware([EnsureWorkspaceIsActive::class, RecordMemberActivity::class], isPersistent: true)
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_END, fn (): View => view('site.auth-links'))
            ->renderHook(PanelsRenderHook::CONTENT_START, fn (): View => view('billing.banner'))
            ->tenantMenuItems([
                Action::make('invite-members')
                    ->label('Undang anggota')
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->url(fn (): string => MembershipResource::getUrl(parameters: ['action' => 'invite']))
                    ->visible(fn (): bool => auth()->user()->can('create', Invitation::class)),
            ])
            ->userMenuItems([
                Action::make('owner-panel')
                    ->label('Panel pemilik')
                    ->icon(Heroicon::OutlinedBuildingOffice2)
                    ->url(fn (): string => Filament::getPanel('owner')->getUrl())
                    ->visible(fn (): bool => auth()->user()->is_platform_owner),
            ])
            ->userMenuItems([
                Action::make('help')
                    ->label('Bantuan')
                    ->icon(Heroicon::OutlinedQuestionMarkCircle)
                    ->url(fn (): string => route('help'), shouldOpenInNewTab: true),
            ])
            ->navigationGroups([
                NavigationGroup::make('Penjualan'),
                NavigationGroup::make('Pelanggan'),
                NavigationGroup::make('Pengaturan'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->authenticatedTenantRoutes(function (): void {
                Route::get('/chat/berkas/{message}', ChatMediaController::class)->whereNumber('message')->name('chat.media');
                Route::get('/langganan/{payment}/bukti', ReceiptController::class)->whereNumber('payment')->middleware('throttle:30,1')->name('billing.receipt');
                Route::get('/unduh-data', [WorkspaceDataController::class, 'download'])->middleware('throttle:5,10')->name('data.download');
            })
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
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
