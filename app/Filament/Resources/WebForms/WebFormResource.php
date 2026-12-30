<?php

namespace App\Filament\Resources\WebForms;

use App\Enums\LeadSource;
use App\Enums\Role;
use App\Filament\Support\Fields;
use App\Models\Pipeline;
use App\Models\Tag;
use App\Models\WebForm;
use App\Support\CurrentWorkspace;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use UnitEnum;

class WebFormResource extends Resource
{
    protected static ?string $model = WebForm::class;

    protected static ?string $slug = 'formulir-website';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'formulir';

    protected static ?string $pluralModelLabel = 'formulir website';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Tampilan')->compact()->columns(2)->schema([
                TextInput::make('title')
                    ->label('Judul formulir')
                    ->placeholder('Contoh: Minta penawaran')
                    ->trim()
                    ->required()
                    ->maxLength(150),
                TextInput::make('name')
                    ->label('Nama untuk tim')
                    ->placeholder('Contoh: Website, halaman kontak')
                    ->helperText('Tidak dilihat pengunjung. Dipakai sebagai judul deal.')
                    ->trim()
                    ->required()
                    ->maxLength(100)
                    ->scopedUnique(ignoreRecord: true),
                Textarea::make('intro')->label('Kalimat pembuka')->placeholder('Contoh: Isi formulir ini, kami balas di hari kerja yang sama.')->rows(2)->maxLength(1000)->columnSpanFull(),
                Repeater::make('fields')
                    ->label('Isian')
                    ->helperText('Nama selalu ditanyakan paling atas. Kolom tambahan kontak juga bisa dipilih di sini.')
                    ->table([
                        TableColumn::make('Yang ditanyakan')->markAsRequired(),
                        TableColumn::make('Judul lain (boleh kosong)'),
                        TableColumn::make('Wajib')->width('5rem'),
                    ])
                    ->compact()
                    ->schema([
                        Select::make('key')->label('Yang ditanyakan')->options(fn (): array => WebForm::availableFields())->required()->distinct()->selectablePlaceholder(false),
                        TextInput::make('label')->label('Judul lain')->trim()->maxLength(100),
                        Toggle::make('required')->label('Wajib'),
                    ])
                    ->default([
                        ['key' => 'phone', 'label' => null, 'required' => true],
                        ['key' => 'message', 'label' => 'Apa yang Anda butuhkan?', 'required' => false],
                    ])
                    ->minItems(1)
                    ->maxItems(20)
                    ->addActionLabel('Tambah isian')
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (! array_intersect(['phone', 'email'], array_column($value ?? [], 'key'))) {
                            $fail('Tanyakan nomor WhatsApp atau email, supaya orangnya bisa dihubungi.');
                        }
                    })
                    ->columnSpanFull(),
                TextInput::make('button')->label('Tulisan di tombol')->default('Kirim')->trim()->required()->maxLength(40),
                ColorPicker::make('color')->label('Warna tombol')->default(WebForm::DEFAULT_COLOR)->regex('/^#[0-9a-f]{6}$/i')->required(),
                Textarea::make('thanks')->label('Pesan setelah terkirim')->default('Terima kasih. Kami akan segera menghubungi Anda.')->rows(2)->required()->maxLength(1000),
                Textarea::make('note')->label('Keterangan di bawah tombol')->placeholder('Contoh: Data Anda hanya kami pakai untuk membalas permintaan ini.')->rows(2)->maxLength(255),
            ]),
            Section::make('Setelah dikirim')->compact()->columns(2)->schema([
                Select::make('assignees')
                    ->label('Dibagi bergiliran ke')
                    ->options(fn (): array => Fields::members())
                    ->default(fn (): array => self::salesIds())
                    ->multiple()
                    ->required()
                    ->helperText('Kontak yang sudah punya penanggung jawab tetap ke orangnya.')
                    ->columnSpanFull(),
                Select::make('source')->label('Dicatat sebagai sumber')->options(LeadSource::class)->default(LeadSource::Website)->selectablePlaceholder(false)->required(),
                Select::make('tag_id')->label('Beri tag')->options(fn (): array => Tag::orderBy('name')->pluck('name', 'id')->all())->placeholder('Tanpa tag')->searchable(),
                Toggle::make('creates_deal')->label('Langsung buat deal di tahap pertama')->default(true)->live(),
                Select::make('pipeline_id')
                    ->label('Pipeline dealnya')
                    ->options(fn (): array => Pipeline::options())
                    ->placeholder(fn (): string => 'Yang utama ('.Pipeline::main()->name.')')
                    ->visible(fn (Get $get): bool => $get('creates_deal') && Pipeline::hasSeveral()),
                Toggle::make('is_active')->label('Formulir dibuka')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->description(fn (WebForm $record): string => $record->title)->searchable()->sortable()->wrap(),
                TextColumn::make('submissions_count')->label('Kiriman')->numeric()->sortable()->alignEnd(),
                TextColumn::make('last_submitted_at')->label('Terakhir')->dateTime('j M Y H.i')->placeholder('Belum ada')->sortable(),
                IconColumn::make('is_active')->label('Dibuka')->boolean()->falseColor('gray'),
            ])
            ->defaultSort('name')
            ->paginated(false)
            ->recordActions([
                Action::make('install')
                    ->label('Pasang')
                    ->icon(Heroicon::OutlinedCodeBracket)
                    ->authorize('update')
                    ->modalHeading(fn (WebForm $record): string => "Pasang formulir {$record->name}")
                    ->modalContent(fn (WebForm $record): View => view('web-forms.install', [
                        'form' => $record,
                        'isLocal' => in_array(parse_url(config('app.url'), PHP_URL_HOST), ['localhost', '127.0.0.1'], true),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup'),
                Action::make('preview')
                    ->label('Lihat')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->color('gray')
                    ->visible(fn (WebForm $record): bool => $record->is_active)
                    ->url(fn (WebForm $record): string => $record->url(), shouldOpenInNewTab: true),
                EditAction::make()->modalWidth('3xl'),
                DeleteAction::make()->modalDescription('Tautan dan kode yang sudah terpasang langsung mati. Kontak dan deal yang sudah masuk tetap ada.'),
            ])
            ->emptyStateIcon(Heroicon::OutlinedClipboardDocumentList)
            ->emptyStateHeading('Belum ada formulir')
            ->emptyStateDescription('Calon pelanggan mengisi formulir di website Anda, lalu otomatis menjadi kontak dan deal, dan dibagi ke sales.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageWebForms::route('/')];
    }

    /** @return list<int> */
    private static function salesIds(): array
    {
        return app(CurrentWorkspace::class)->get()->users()->wherePivot('role', Role::Sales->value)->pluck('users.id')->all();
    }
}
