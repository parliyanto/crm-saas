<?php

namespace App\Filament\Owner\Resources\Workspaces\Pages;

use App\Filament\Owner\Resources\Workspaces\WorkspaceResource;
use App\Filament\Owner\Widgets\WorkspaceStats;
use Filament\Resources\Pages\ListRecords;

class ListWorkspaces extends ListRecords
{
    protected static string $resource = WorkspaceResource::class;

    protected function getHeaderWidgets(): array
    {
        return [WorkspaceStats::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }
}
