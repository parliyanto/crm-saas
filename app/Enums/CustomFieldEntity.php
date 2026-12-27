<?php

namespace App\Enums;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Model;

/** Jenis data yang bisa diberi kolom tambahan. */
enum CustomFieldEntity: string implements HasLabel
{
    case Contact = 'contact';
    case Company = 'company';
    case Deal = 'deal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Contact => 'Kontak',
            self::Company => 'Perusahaan',
            self::Deal => 'Deal',
        };
    }

    /** @return class-string<Model> */
    public function model(): string
    {
        return match ($this) {
            self::Contact => Contact::class,
            self::Company => Company::class,
            self::Deal => Deal::class,
        };
    }
}
