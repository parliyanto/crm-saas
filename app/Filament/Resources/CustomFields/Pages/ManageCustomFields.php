<?php

namespace App\Filament\Resources\CustomFields\Pages;

use App\Enums\CustomFieldEntity;
use App\Filament\Resources\CustomFields\CustomFieldResource;
use App\Models\CustomField;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageCustomFields extends ManageRecords
{
    protected static string $resource = CustomFieldResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->mutateDataUsing(fn (array $data): array => [...$data, 'position' => (int) CustomField::max('position') + 1])
                ->after(fn (CustomField $record) => $this->activeTab = $record->entity->value),
        ];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return collect(CustomFieldEntity::cases())->mapWithKeys(fn (CustomFieldEntity $entity): array => [
            $entity->value => Tab::make($entity->getLabel())
                ->badge(fn (): ?int => CustomField::where('entity', $entity)->count() ?: null)
                ->modifyQueryUsing(fn (Builder $query) => $query->where('entity', $entity)),
        ])->all();
    }
}
