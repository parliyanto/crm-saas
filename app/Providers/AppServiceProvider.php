<?php

namespace App\Providers;

use App\Support\ChangeLog;
use App\Support\CurrentWorkspace;
use Filament\Events\TenantSet;
use Filament\Resources\Resource;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentWorkspace::class);
        $this->app->scoped(ChangeLog::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Nama perusahaan diisi pelanggan. Tanpa ini, tautan bisa diselipkan ke email yang kita kirim.
        Markdown::withSecuredEncoding();

        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(config('crm.api_per_minute'))->by('api-key:'.$request->attributes->get('api_key')->id));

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
