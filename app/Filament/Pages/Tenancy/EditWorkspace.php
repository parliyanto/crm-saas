<?php

namespace App\Filament\Pages\Tenancy;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class EditWorkspace extends EditTenantProfile
{
    public static function getLabel(): string
    {
        return 'Profil perusahaan';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Nama perusahaan')
                ->required()
                ->maxLength(100),
            Section::make('Kop dan isi awal penawaran')
                ->description('Kopnya tampil di dokumen penawaran dan tagihan yang diterima pelanggan.')
                ->columns(2)
                ->components([
                    Textarea::make('address')->label('Alamat')->rows(2)->maxLength(1000)->columnSpanFull(),
                    TextInput::make('phone')->label('Telepon')->tel()->maxLength(30),
                    TextInput::make('email')->label('Email')->email()->maxLength(255),
                    TextInput::make('tax_id')->label('NPWP')->maxLength(30),
                    TextInput::make('quote_tax_rate')
                        ->label('PPN')
                        ->suffix('%')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(100)
                        ->required()
                        ->helperText('Isi 0 jika tidak memungut PPN.'),
                    Textarea::make('quote_terms')
                        ->label('Syarat dan ketentuan')
                        ->placeholder('Contoh: DP 50%, pelunasan setelah barang diterima. Garansi 1 tahun.')
                        ->rows(4)
                        ->maxLength(5000)
                        ->columnSpanFull(),
                ]),
            Section::make('Tagihan')
                ->components([
                    Textarea::make('payment_instructions')
                        ->label('Cara pembayaran')
                        ->placeholder('Contoh: Transfer ke BCA 123456 a.n. PT Contoh. Kirim bukti transfer lewat WhatsApp.')
                        ->helperText('Tampil di setiap tagihan baru. Tagihan yang sudah dibuat tidak ikut berubah.')
                        ->rows(4)
                        ->maxLength(5000),
                ]),
        ]);
    }
}
