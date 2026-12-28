<?php

namespace App\Filament\Support;

use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Support\Phone;
use App\Support\Rupiah;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Support\RawJs;
use Filament\Tables\Columns\TextColumn;

/** Komponen form dan tabel yang dipakai di beberapa halaman. */
class Fields
{
    public static function owner(): Select
    {
        return Select::make('owner_id')
            ->label('Penanggung jawab')
            ->options(fn (): array => self::members())
            ->default(fn () => auth()->id())
            ->searchable()
            ->required()
            // Data sales otomatis menjadi miliknya sendiri (lihat HasOwner).
            ->visible(fn (): bool => (bool) auth()->user()->currentRole()?->managesAllRecords());
    }

    public static function phone(): TextInput
    {
        return TextInput::make('phone')
            ->label('Telepon / WhatsApp')
            ->tel()
            ->telRegex('/^[+]?[0-9\s().-]{6,25}$/')
            ->maxLength(25)
            ->placeholder('0812 3456 7890');
    }

    public static function phoneColumn(string $name = 'phone'): TextColumn
    {
        return TextColumn::make($name)
            ->label('Telepon')
            ->searchable()
            ->url(fn (?string $state): ?string => Phone::whatsappUrl($state), shouldOpenInNewTab: true)
            ->tooltip(fn (?string $state): ?string => $state ? 'Buka di WhatsApp' : null)
            ->placeholder('–');
    }

    public static function rupiah(string $name): TextInput
    {
        return TextInput::make($name)
            ->prefix('Rp')
            ->mask(RawJs::make("\$money(\$input, ',', '.', 0)"))
            ->stripCharacters('.')
            // Angka 0 bawaan ikut terganti saat orang langsung mengetik, supaya tidak menjadi "03.000".
            ->extraInputAttributes(['x-on:focus' => "if (\$el.value === '0') setTimeout(() => \$el.select())"])
            ->numeric()
            ->integer()
            ->minValue(0)
            ->maxValue(Rupiah::MAX)
            ->default(0)
            ->required();
    }

    /** @return array<int, string> */
    public static function members(): array
    {
        return app(CurrentWorkspace::class)->get()
            ?->users()->orderBy('name')->pluck('users.name', 'users.id')->all() ?? [];
    }

    /** Filter pilihan kontak atau deal: yang boleh dilihat user, plus yang sudah terpilih. */
    public static function visibleOrSelected(?int ...$selected): Closure
    {
        /** @var User $user */
        $user = auth()->user();
        $selected = array_filter($selected);

        return fn ($query) => $query->where(
            fn ($query) => $query->visibleTo($user)->when(
                $selected,
                fn ($query) => $query->orWhereIn($query->qualifyColumn('id'), $selected),
            ),
        );
    }
}
