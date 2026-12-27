<?php

namespace App\Providers;

use App\Support\CurrentWorkspace;
use Filament\Events\TenantSet;
use Filament\Resources\Resource;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentWorkspace::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Nama perusahaan diisi pelanggan. Tanpa ini, tautan bisa diselipkan ke email yang kita kirim.
        Markdown::withSecuredEncoding();

        FilamentTimezone::set(config('crm.timezone'));

        // Pemisahan data ditangani BelongsToWorkspace, yang juga berlaku di luar panel.
        // Lapisan bawaan Filament dimatikan karena bisa menimpa workspace_id saat run().
        Resource::scopeToTenant(false);

        // Satu-satunya jembatan antara tenant Filament dan WorkspaceScope.
        Event::listen(function (TenantSet $event): void {
            app(CurrentWorkspace::class)->set($event->getTenant());
        });
    }
}
