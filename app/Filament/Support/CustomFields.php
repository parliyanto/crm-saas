<?php

namespace App\Filament\Support;

use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Models\CustomField;
use App\Support\Rupiah;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

/** Menampilkan kolom tambahan di form dan tabel. */
class CustomFields
{
    public static function section(CustomFieldEntity $entity): Section
    {
        return Section::make('Info tambahan')
            ->statePath('custom')
            ->columns(2)
            ->columnSpanFull()
            ->visible(fn (): bool => CustomField::for($entity)->isNotEmpty())
            ->components(fn (): array => CustomField::for($entity)->map(self::input(...))->all());
    }

    /** @return list<TextColumn> tersembunyi dulu, dinyalakan pengguna dari tombol kolom di tabel */
    public static function columns(CustomFieldEntity $entity): array
    {
        return CustomField::for($entity)->map(function (CustomField $field): TextColumn {
            $column = TextColumn::make("custom_{$field->key()}")
                ->label($field->label)
                ->state(fn ($record): ?string => $field->display($record->custom[$field->key()] ?? null))
                ->placeholder('–')
                ->toggleable(isToggledHiddenByDefault: true);

            if ($field->type->isNumeric()) {
                $column->alignEnd();
            }

            if ($field->type === CustomFieldType::Text) {
                $column->searchable(query: fn (Builder $query, string $search) => $query->whereLike(self::path($query, $field), "%{$search}%"));
            }

            // Pilihan disimpan sebagai id, jadi urutannya tidak berarti apa-apa.
            return $field->type->hasOptions() ? $column : $column->sortable(query: function (Builder $query, string $direction) use ($field): void {
                $value = $query->getQuery()->getGrammar()->wrap(self::path($query, $field));
                $value = $field->type->isNumeric() ? "cast({$value} as numeric)" : $value;
                $query->orderByRaw("{$value} ".($direction === 'desc' ? 'desc' : 'asc').' nulls last');
            });
        })->all();
    }

    /** @return list<SelectFilter> */
    public static function filters(CustomFieldEntity $entity): array
    {
        return CustomField::for($entity)->filter(fn (CustomField $field): bool => $field->type->hasOptions())
            ->map(fn (CustomField $field): SelectFilter => SelectFilter::make("custom_{$field->key()}")
                ->label($field->label)
                ->options($field->choices())
                ->multiple()
                ->query(fn (Builder $query, array $data) => $query->when(
                    $data['values'] ?? [],
                    fn (Builder $query, array $values) => $query->whereIn(self::path($query, $field), $values),
                )))
            ->values()->all();
    }

    private static function input(CustomField $field): Field
    {
        $key = $field->key();

        $input = match ($field->type) {
            CustomFieldType::Text => TextInput::make($key)->maxLength(CustomField::MAX_TEXT),
            CustomFieldType::Number => TextInput::make($key)->numeric()->step(0.01)->minValue(-Rupiah::MAX)->maxValue(Rupiah::MAX),
            CustomFieldType::Money => Fields::rupiah($key)->default(null),
            CustomFieldType::Date => DatePicker::make($key)->minDate('1900-01-01')->maxDate('2200-12-31'),
            CustomFieldType::Select, CustomFieldType::YesNo => Select::make($key)->options($field->choices()),
        };

        return $input
            ->label($field->label)
            ->required($field->is_required)
            ->dehydrateStateUsing(fn (mixed $state): mixed => $field->normalize($state));
    }

    private static function path(Builder $query, CustomField $field): string
    {
        return $query->qualifyColumn('custom')."->{$field->key()}";
    }
}
