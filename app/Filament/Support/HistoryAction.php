<?php

namespace App\Filament\Support;

use App\Filament\Resources\RecordChanges\RecordChangeResource;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;

/** Tombol "Riwayat" untuk data yang memakai RecordsHistory. */
class HistoryAction
{
    private const LIMIT = 100;

    public static function make(): Action
    {
        return Action::make('history')
            ->label('Riwayat')
            ->icon(Heroicon::OutlinedClock)
            ->color('gray')
            ->authorize('view')
            ->slideOver()
            ->modalWidth('xl')
            ->modalHeading('Riwayat perubahan')
            ->modalDescription(fn (Model $record): string => $record->historyName())
            ->modalContent(fn (Model $record): View => view('history.entries', [
                'changes' => $record->history()->with('user')->latest('id')->limit(self::LIMIT)->get(),
                'limit' => self::LIMIT,
                'isPartial' => $record->created_at < RecordChangeResource::startedAt(),
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup');
    }
}
