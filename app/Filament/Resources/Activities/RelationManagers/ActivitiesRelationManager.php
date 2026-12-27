<?php

namespace App\Filament\Resources\Activities\RelationManagers;

use App\Enums\ActivityType;
use App\Filament\Resources\Activities\ActivityResource;
use App\Models\Activity;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Riwayat dan rencana aktivitas, dipasang di halaman deal dan kontak. */
class ActivitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'activities';

    protected static ?string $title = 'Aktivitas';

    protected static ?string $modelLabel = 'aktivitas';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            ...ActivityResource::planFields(),
            Textarea::make('notes')->label('Catatan')->rows(3)->maxLength(5000)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            // Rencana di atas (terdekat dulu), lalu riwayat dari yang terbaru.
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->visibleTo(auth()->user())
                ->with('owner')
                ->orderByRaw('case when completed_at is null then 0 else 1 end')
                ->orderByRaw('case when completed_at is null then due_at end')
                ->orderByDesc('completed_at'))
            ->columns([
                ActivityResource::dueColumn(),
                TextColumn::make('title')
                    ->label('Aktivitas')
                    ->icon(fn (Activity $record) => $record->type->getIcon())
                    ->description(fn (Activity $record): ?string => $record->result ?? $record->notes)
                    ->wrap(),
                TextColumn::make('owner.name')->label('Oleh')->placeholder('–'),
            ])
            ->headerActions([
                CreateAction::make('log')
                    ->label('Catat aktivitas')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->color('gray')
                    ->modalHeading('Catat yang sudah dilakukan')
                    ->createAnother(false)
                    ->schema([
                        ActivityResource::typeField()->default(ActivityType::Call),
                        TextInput::make('title')
                            ->label('Yang dilakukan')
                            ->placeholder('Contoh: Telepon menjelaskan paket')
                            ->required()
                            ->maxLength(255),
                        Textarea::make('result')->label('Hasilnya')->rows(3)->maxLength(5000),
                    ])
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'completed_at' => now()]),
                CreateAction::make()
                    ->label('Jadwalkan follow-up')
                    ->icon(Heroicon::OutlinedBellAlert)
                    ->modalHeading('Jadwalkan follow-up')
                    ->createAnother(false),
            ])
            ->recordActions(ActivityResource::recordActions())
            ->emptyStateHeading('Belum ada aktivitas')
            ->emptyStateDescription('Catat telepon atau meeting, dan jadwalkan follow-up supaya tidak terlupa.');
    }
}
