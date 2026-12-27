<?php

namespace App\Filament\Resources\Activities\Pages;

use App\Filament\Resources\Activities\ActivityResource;
use App\Support\LocalTime;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageActivities extends ManageRecords
{
    protected static string $resource = ActivityResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Jadwalkan follow-up')->modalHeading('Jadwalkan follow-up')];
    }

    public function getTabs(): array
    {
        return [
            'today' => Tab::make('Hari ini')
                ->modifyQueryUsing(fn (Builder $query) => $this->mine($query)->dueToday()->orderBy('due_at')),
            'upcoming' => Tab::make('Akan datang')
                ->modifyQueryUsing(fn (Builder $query) => $this->mine($query)
                    ->planned()
                    ->where('due_at', '>', LocalTime::endOfToday())
                    ->orderBy('due_at')),
            'done' => Tab::make('Selesai')
                ->modifyQueryUsing(fn (Builder $query) => $this->mine($query)
                    ->whereNotNull('completed_at')
                    ->orderByDesc('completed_at')),
        ];
    }

    /** Daftar kerja sales berisi tugasnya sendiri. Manajer memilih orangnya lewat filter. */
    private function mine(Builder $query): Builder
    {
        return auth()->user()->currentRole()?->managesAllRecords()
            ? $query
            : $query->where('owner_id', auth()->id());
    }
}
