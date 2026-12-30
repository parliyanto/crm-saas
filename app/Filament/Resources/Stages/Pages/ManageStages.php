<?php

namespace App\Filament\Resources\Stages\Pages;

use App\Enums\StageType;
use App\Filament\Resources\Stages\StageResource;
use App\Models\Pipeline;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/** Tahap tiap pipeline ada di tabnya sendiri. Tabnya baru muncul kalau pipeline-nya lebih dari satu. */
class ManageStages extends ManageRecords
{
    protected static string $resource = StageResource::class;

    public function mount(): void
    {
        parent::mount();

        // Tautan lama bisa menunjuk pipeline yang sudah dihapus.
        if (! array_key_exists((string) $this->activeTab, $this->getCachedTabs())) {
            $this->activeTab = $this->getDefaultActiveTab();
        }
    }

    public function getTabs(): array
    {
        $pipelines = Pipeline::options();

        return count($pipelines) < 2 ? [] : collect($pipelines)
            ->map(fn (string $name, int $id): Tab => Tab::make($name)->modifyQueryUsing(fn (Builder $query) => $query->where('pipeline_id', $id)))
            ->all();
    }

    /** Pipeline yang tabnya sedang dibuka. */
    public function pipeline(): Pipeline
    {
        return ($this->activeTab ? Pipeline::find((int) $this->activeTab) : null) ?? Pipeline::main();
    }

    protected function getHeaderActions(): array
    {
        $canManage = fn (): bool => StageResource::canCreate();

        return [
            CreateAction::make()
                ->label('Tambah tahap')
                ->modalHeading(fn (): string => Pipeline::hasSeveral() ? "Tahap baru di {$this->pipeline()->name}" : 'Tahap baru')
                ->mutateDataUsing(fn (array $data): array => [
                    ...$data,
                    'pipeline_id' => $this->pipeline()->id,
                    'position' => $this->pipeline()->makeRoomFor($data['type'] instanceof StageType ? $data['type'] : StageType::from($data['type'])),
                ]),
            Action::make('createPipeline')
                ->label('Pipeline baru')
                ->color('gray')
                ->authorize($canManage)
                ->modalHeading('Pipeline baru')
                ->modalDescription('Untuk alur yang tahapnya berbeda, misalnya perpanjangan kontrak atau kerja sama reseller.')
                ->modalSubmitActionLabel('Buat')
                ->modalWidth('md')
                ->schema([
                    self::nameField(),
                    Select::make('source')
                        ->label('Salin tahapnya dari')
                        ->options(fn (): array => Pipeline::options())
                        ->default(fn (): int => $this->pipeline()->id)
                        ->selectablePlaceholder(false)
                        ->required()
                        ->helperText('Hanya tahapnya, dealnya tidak ikut. Tahapnya bisa diubah setelah ini.'),
                ])
                ->action(function (array $data, Action $action): void {
                    if (Pipeline::count() >= Pipeline::MAX) {
                        Notification::make()->danger()->title('Paling banyak '.Pipeline::MAX.' pipeline')->send();
                        $action->halt();
                    }

                    $pipeline = Pipeline::createFrom($data['name'], Pipeline::findOrFail($data['source']));
                    Notification::make()->success()->title("Pipeline {$pipeline->name} dibuat")->send();
                    $this->open($pipeline);
                }),
            ActionGroup::make([
                Action::make('renamePipeline')
                    ->label('Ubah nama')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->authorize($canManage)
                    ->modalHeading('Ubah nama pipeline')
                    ->modalSubmitActionLabel('Simpan')
                    ->modalWidth('md')
                    ->fillForm(fn (): array => ['name' => $this->pipeline()->name])
                    ->schema([self::nameField(ignoresCurrent: true)])
                    ->action(function (array $data): void {
                        $pipeline = $this->pipeline();
                        $pipeline->update($data);
                        $this->open($pipeline);
                    }),
                Action::make('makeMainPipeline')
                    ->label('Jadikan utama')
                    ->icon(Heroicon::OutlinedStar)
                    ->authorize($canManage)
                    ->hidden(fn (): bool => $this->pipeline()->is(Pipeline::main()))
                    ->requiresConfirmation()
                    ->modalHeading(fn (): string => "Jadikan {$this->pipeline()->name} pipeline utama?")
                    ->modalDescription('Pipeline utama tampil paling depan dan dipakai kalau pipeline tidak dipilih, misalnya untuk deal dari API.')
                    ->action(function (): void {
                        $pipeline = $this->pipeline();
                        $pipeline->makeMain();
                        $this->open($pipeline);
                    }),
                Action::make('deletePipeline')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->authorize($canManage)
                    ->requiresConfirmation()
                    ->modalHeading(fn (): string => "Hapus pipeline {$this->pipeline()->name}?")
                    ->modalDescription('Semua tahap di dalamnya ikut terhapus.')
                    ->action(function (): void {
                        $pipeline = $this->pipeline();

                        if ($reason = $pipeline->deletionBlocker()) {
                            Notification::make()->danger()->title('Pipeline tidak bisa dihapus')->body($reason)->send();

                            return;
                        }

                        $pipeline->delete();
                        Notification::make()->success()->title("Pipeline {$pipeline->name} dihapus")->send();
                        $this->open(Pipeline::main());
                    }),
            ])
                ->label('Atur pipeline')
                ->icon(Heroicon::ChevronDown)
                ->iconPosition('after')
                ->color('gray')
                ->button()
                ->visible(fn (): bool => Pipeline::hasSeveral()),
        ];
    }

    private static function nameField(bool $ignoresCurrent = false): TextInput
    {
        return TextInput::make('name')
            ->label('Nama')
            ->placeholder('Contoh: Perpanjangan kontrak')
            ->trim()
            ->required()
            ->maxLength(50)
            ->scopedUnique(
                model: Pipeline::class,
                modifyQueryUsing: fn (Builder $query, self $livewire) => $ignoresCurrent ? $query->whereKeyNot($livewire->pipeline()->id) : $query,
            );
    }

    /** Dimuat ulang, karena daftar tabnya sudah berubah. */
    private function open(Pipeline $pipeline): void
    {
        $this->redirect(StageResource::getUrl(parameters: ['tab' => $pipeline->id]));
    }
}
