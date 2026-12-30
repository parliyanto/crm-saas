<?php

namespace App\Filament\Pages\Tenancy;

use App\Support\Legal;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class EditWorkspace extends EditTenantProfile
{
    public static function getLabel(): string
    {
        return 'Profil perusahaan';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')
                ->label('Unduh semua data')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->url(fn (): string => Filament::getPanel('app')->route('data.download', ['tenant' => $this->tenant])),
            Action::make('erase')
                ->label('Hapus perusahaan')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->outlined()
                ->authorize('update', $this->tenant)
                ->modalHeading(fn (): string => "Hapus {$this->tenant->name}?")
                ->modalDescription('Semua anggota langsung kehilangan akses, dan tautan penawaran, tagihan, serta formulir ikut mati. Setelah '.Legal::DELETION_DAYS.' hari, semua datanya dihapus permanen. Sebelum itu, admin masih bisa membatalkan. Sisa masa langganan tidak dikembalikan. Unduh datanya dulu kalau masih diperlukan.')
                ->modalSubmitActionLabel('Hapus perusahaan')
                ->schema([
                    TextInput::make('confirmation')
                        ->label(fn (): string => "Ketik nama perusahaan: {$this->tenant->name}")
                        ->required()
                        ->rule(fn (): Closure => fn (string $attribute, mixed $value, Closure $fail) => mb_strtolower(trim((string) $value)) === mb_strtolower(trim($this->tenant->name)) ?: $fail('Namanya tidak sama.')),
                    TextInput::make('current')->label('Kata sandi Anda')->password()->currentPassword()->required(),
                ])
                ->action(function (): void {
                    $this->tenant->requestDeletion(auth()->user());
                    $this->redirect(Filament::getPanel('app')->getUrl($this->tenant));
                }),
        ];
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
