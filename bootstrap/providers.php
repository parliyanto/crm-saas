<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AppPanelProvider;
use App\Providers\Filament\OwnerPanelProvider;

return [
    AppServiceProvider::class,
    AppPanelProvider::class,
    OwnerPanelProvider::class,
];
