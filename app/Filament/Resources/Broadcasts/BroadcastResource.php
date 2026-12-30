<?php

namespace App\Filament\Resources\Broadcasts;

use App\Enums\BroadcastStatus;
use App\Enums\LeadSource;
use App\Filament\Pages\WhatsAppSettings;
use App\Filament\Resources\Broadcasts\RelationManagers\RecipientsRelationManager;
use App\Filament\Support\Fields;
use App\Models\Broadcast;
use App\Models\Stage;
use App\Models\Tag;
use App\Models\WhatsAppConnection;
use App\Support\Broadcasts\Audience;
use App\Support\Broadcasts\Personalization;
use App\Support\WhatsApp\GraphError;
use App\Support\WhatsApp\Template;
use BackedEnum;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use UnitEnum;

class BroadcastResource extends Resource
{
    protected static ?string $model = Broadcast::class;

    protected static ?string $slug = 'broadcast';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'Pelanggan';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'broadcast';

    protected static ?string $pluralModelLabel = 'broadcast';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Pesan')
                ->description(fn (): string => WhatsAppConnection::current()?->isDemo()
                    ? 'Ini nomor contoh. Tidak ada pesan yang benar-benar terkirim, dan hasilnya hanya tiruan.'
                    : 'Meta menagih tiap pesan yang sampai ke akun WhatsApp perusahaan Anda. Template bertanda promosi tarifnya lebih mahal.')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nama broadcast')->placeholder('Contoh: Promo Januari')->helperText('Tidak dilihat pelanggan.')->trim()->required()->maxLength(100),
                    Select::make('template')
                        ->label('Template')
                        ->options(fn (): Collection => self::templates()->map->label())
                        ->helperText(fn (): ?string => self::templates()->isEmpty() ? self::templateProblem() : null)
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (?string $state, Set $set) => $set('values', self::defaultValues($state))),
                    Group::make(fn (Get $get): array => self::variableFields(self::templates()->get($get('template'))))
                        ->statePath('values')
                        ->columnSpanFull(),
                    TextEntry::make('preview')
                        ->label(fn (Get $get): string => ($contact = self::audience($get)->example()) ? "Yang diterima {$contact->name}" : 'Yang diterima pelanggan')
                        ->visible(fn (Get $get): bool => self::templates()->has((string) $get('template')))
                        ->state(fn (Get $get): HtmlString => self::preview($get))
                        ->columnSpanFull(),
                ]),
            Section::make('Penerima')
                ->description('Semua kontak, kalau tidak ada yang dipilih. Kalau beberapa kotak diisi, kontaknya harus cocok dengan semuanya.')
                ->schema([
                    Group::make([
                        self::choices('tags', 'Punya tag', fn (): array => Tag::orderBy('name')->pluck('name', 'id')->all()),
                        self::choices('without_tags', 'Kecuali yang punya tag', fn (): array => Tag::orderBy('name')->pluck('name', 'id')->all()),
                        self::choices('stages', 'Punya deal di tahap', fn (): array => Stage::options()),
                        self::choices('sources', 'Sumber', LeadSource::class),
                        self::choices('owners', 'Penanggung jawab', fn (): array => Fields::members()),
                        Select::make('quiet_days')
                            ->label('Lewati yang baru dikirimi broadcast')
                            ->options([0 => 'Jangan dilewati', 1 => '1 hari terakhir', 3 => '3 hari terakhir', 7 => '7 hari terakhir', 14 => '14 hari terakhir', 30 => '30 hari terakhir'])
                            ->default(7)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->live(),
                    ])->statePath('audience')->columns(['md' => 2, 'xl' => 3]),
                    TextEntry::make('summary')->label('Yang akan dikirimi')->state(fn (Get $get): HtmlString => self::summary($get)),
                    Checkbox::make('consent')
                        ->label('Mereka sudah setuju menerima pesan WhatsApp dari perusahaan kami')
                        ->helperText('Diwajibkan Meta. Nomor yang sering diblokir atau dilaporkan bisa dibatasi, termasuk untuk membalas chat.')
                        ->accepted()
                        ->validationMessages(['accepted' => 'Pastikan dulu penerimanya sudah setuju.'])
                        ->dehydrated(false),
                ]),
            Section::make('Waktu kirim')->columns(2)->schema([
                Radio::make('when')
                    ->hiddenLabel()
                    ->options(['now' => 'Langsung dikirim', 'later' => 'Dijadwalkan'])
                    ->default('now')
                    ->required()
                    ->live(),
                DateTimePicker::make('at')
                    ->label('Kapan')
                    ->seconds(false)
                    ->visible(fn (Get $get): bool => $get('when') === 'later')
                    ->required()
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        // Di sini isinya masih jam setempat.
                        $at = rescue(fn (): CarbonImmutable => CarbonImmutable::parse($value, config('crm.timezone')), report: false);

                        match (true) {
                            $at === null, $at->isPast() => $fail('Waktunya sudah lewat.'),
                            $at->gt(now()->addDays(90)) => $fail('Paling lama 90 hari dari sekarang.'),
                            default => null,
                        };
                    }),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.broadcast-results')->viewData(fn (Broadcast $record): array => ['broadcast' => Broadcast::withResults()->with('user')->findOrFail($record->getKey())]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $percent = fn (string $count): callable => fn (Broadcast $record): string => $record->sent_count > 0 ? round($record->{$count} / $record->sent_count * 100).'%' : '–';

        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->description(fn (Broadcast $record): string => Str::limit(Str::squish($record->body), 70))->searchable()->wrap(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('time')->label('Waktu kirim')->state(fn (Broadcast $record) => $record->started_at ?? $record->next_at)->dateTime('j M Y H.i')->placeholder('–'),
                TextColumn::make('recipients_count')->label('Penerima')->numeric()->alignEnd(),
                TextColumn::make('sent_count')->label('Terkirim')->numeric()->alignEnd(),
                TextColumn::make('read')->label('Dibaca')->state($percent('read_count'))->alignEnd(),
                TextColumn::make('replied')->label('Membalas')->state($percent('replied_count'))->alignEnd(),
                TextColumn::make('user.name')->label('Dibuat oleh')->placeholder('–')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('id', 'desc')
            ->filters([SelectFilter::make('status')->label('Status')->options(BroadcastStatus::class)])
            ->recordActions([
                ViewAction::make()->label('Buka'),
                DeleteAction::make(),
            ])
            ->poll(fn (): ?string => Broadcast::whereIn('status', BroadcastStatus::RUNNING)->exists() ? '15s' : null)
            ->emptyStateIcon(Heroicon::OutlinedMegaphone)
            ->emptyStateHeading(fn (): string => WhatsAppConnection::current() ? 'Belum ada broadcast' : 'WhatsApp perusahaan belum terhubung')
            ->emptyStateDescription(fn (): string => match (true) {
                WhatsAppConnection::current() !== null => 'Kirim satu pesan ke banyak kontak sekaligus, misalnya promo untuk pelanggan dengan tag tertentu.',
                WhatsAppSettings::canAccess() => 'Broadcast dikirim dari nomor perusahaan Anda, jadi hubungkan dulu nomornya.',
                default => 'Broadcast dikirim dari nomor perusahaan. Minta admin menghubungkannya di Pengaturan > WhatsApp.',
            })
            ->emptyStateActions([
                Action::make('connect')
                    ->label('Buka pengaturan WhatsApp')
                    ->visible(fn (): bool => WhatsAppConnection::current() === null && WhatsAppSettings::canAccess())
                    ->url(fn (): string => WhatsAppSettings::getUrl()),
            ]);
    }

    public static function canCreate(): bool
    {
        return parent::canCreate() && WhatsAppConnection::current() !== null;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user')->withResults();
    }

    public static function getRelations(): array
    {
        return [RecipientsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBroadcasts::route('/'),
            'create' => Pages\CreateBroadcast::route('/create'),
            'view' => Pages\ViewBroadcast::route('/{record}'),
        ];
    }

    /** @return Collection<string, Template> */
    public static function templates(): Collection
    {
        return self::loadTemplates()[0];
    }

    /** @return array{Collection<string, Template>, ?string} templatenya, atau sebab gagal mengambilnya. Sekali saja per permintaan. */
    private static function loadTemplates(): array
    {
        return once(function (): array {
            try {
                return [Template::all(WhatsAppConnection::current() ?? throw GraphError::notConnected()), null];
            } catch (GraphError $error) {
                return [collect(), $error->getMessage()];
            }
        });
    }

    private static function templateProblem(): string
    {
        return self::loadTemplates()[1]
            ?? 'Belum ada template yang bisa dipakai. Buat di WhatsApp Manager > Template pesan, lalu tunggu disetujui Meta. Template yang baru disetujui muncul di sini paling lama 5 menit kemudian.';
    }

    /** @return array<string, array{source: string, text: string}> isian pertama biasanya nama */
    private static function defaultValues(?string $template): array
    {
        return collect(self::templates()->get((string) $template)?->variables)->values()
            ->mapWithKeys(fn (string $variable, int $index): array => ["v{$variable}" => $index === 0
                ? ['source' => 'name', 'text' => 'Bapak/Ibu']
                : ['source' => Personalization::TEXT, 'text' => '']])
            ->all();
    }

    /** @return list<Fieldset> */
    private static function variableFields(?Template $template): array
    {
        return collect($template?->variables)->map(fn (string $variable): Fieldset => Fieldset::make('Isian {{'.$variable.'}}')
            ->statePath("v{$variable}")
            ->columns(2)
            ->schema([
                Select::make('source')->label('Diisi dengan')->options(Personalization::sources())->selectablePlaceholder(false)->required()->live(),
                TextInput::make('text')
                    ->label(fn (Get $get): string => $get('source') === Personalization::TEXT ? 'Teksnya' : 'Kalau datanya kosong, tulis')
                    ->required()
                    ->maxLength(Personalization::MAX_LENGTH)
                    ->dehydrateStateUsing(fn (?string $state): string => Personalization::clean($state))
                    ->live(onBlur: true),
            ]))->all();
    }

    private static function choices(string $name, string $label, Closure|string $options): Select
    {
        return Select::make($name)->label($label)->options($options)->multiple()->searchable()->preload()->live();
    }

    public static function audience(Get $get): Audience
    {
        return new Audience($get('audience') ?? []);
    }

    /**
     * Isian form memakai awalan "v", supaya {{1}} dan {{2}} tidak dibaca sebagai urutan.
     *
     * @param  array<string, array{source: ?string, text: ?string}>|null  $values
     * @return array<string, array{source: string, text: string}>
     */
    public static function mapping(?array $values): array
    {
        return collect($values)->mapWithKeys(fn (array $value, string $key): array => [substr($key, 1) => [
            'source' => $value['source'] ?? Personalization::TEXT,
            'text' => Personalization::clean($value['text'] ?? ''),
        ]])->all();
    }

    private static function preview(Get $get): HtmlString
    {
        $template = self::templates()->get($get('template'));
        $mapping = self::mapping($get('values'));
        $contact = self::audience($get)->example();
        $text = $template->render($contact ? (new Personalization($mapping))->for($contact) : array_map(fn (array $value): string => $value['text'], $mapping));

        return new HtmlString('<div style="white-space: pre-wrap; overflow-wrap: anywhere; max-width: 34rem; padding: .625rem .875rem; border-radius: .75rem; background: color-mix(in srgb, var(--primary-500) 14%, transparent)">'.e($text).'</div>');
    }

    private static function summary(Get $get): HtmlString
    {
        $summary = self::audience($get)->summary();
        $number = fn (int $value): string => number_format($value, 0, ',', '.');
        $skipped = collect([
            'tanpa nomor WhatsApp yang lengkap' => $summary['without_phone'],
            'tidak mau dikirimi' => $summary['opted_out'],
            'baru dikirimi broadcast' => $summary['recent'],
            'nomornya sama dengan kontak lain' => $summary['duplicate'],
        ])->filter()->map(fn (int $count, string $reason): string => "{$number($count)} {$reason}");
        $limit = WhatsAppConnection::current()?->messagingLimit();

        return new HtmlString('<strong>'.$number($summary['total']).' orang</strong>'
            .($skipped->isEmpty() ? '' : '<br>Dilewati: '.e($skipped->join(', ')).'.')
            .($limit !== null && $summary['total'] > $limit
                ? '<br>Batas Meta untuk nomor Anda '.$number($limit).' orang per 24 jam, jadi dikirim bertahap otomatis selama sekitar '.ceil($summary['total'] / $limit).' hari.'
                : ''));
    }
}
