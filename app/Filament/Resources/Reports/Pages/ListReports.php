<?php

namespace App\Filament\Resources\Reports\Pages;

use App\Filament\Resources\Reports\ReportResource;
use App\Models\Report;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListReports extends ListRecords
{
    protected static string $resource = ReportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Selama masih kosong, contohnya sudah ditawarkan di tengah halaman.
            ReportResource::presetActions()->visible(fn (): bool => Report::visibleTo(auth()->user())->exists()),
            CreateAction::make(),
        ];
    }
}
