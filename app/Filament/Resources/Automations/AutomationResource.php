<?php

namespace App\Filament\Resources\Automations;

use App\Enums\ActivityType;
use App\Enums\AutomationAction;
use App\Enums\AutomationRecipient;
use App\Enums\AutomationTrigger;
use App\Enums\LeadSource;
use App\Filament\Support\Fields;
use App\Models\Automation;
use App\Models\Stage;
use App\Models\Tag;
use App\Support\Rupiah;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class AutomationResource extends Resource
{
    private const HISTORY = 50;

    protected static ?string $model = Automation::class;

    protected static ?string $slug = 'otomatisasi';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'aturan otomatis';

    protected static ?string $pluralModelLabel = 'otomatisasi';

    protected static ?string $navigationLabel = 'Otomatisasi';

    public static function form(Schema $schema): Schema
    {
        $trigger = fn (Get $get): ?AutomationTrigger => self::enum(AutomationTrigger::class, $get('trigger'));
        $action = fn (Get $get): ?AutomationAction => self::enum(AutomationAction::class, $get('action'));
        $needsStage = fn (Get $get): bool => $trigger($get) === AutomationTrigger::DealStage;
        $isStale = fn (Get $get): bool => $trigger($get) === AutomationTrigger::DealStale;
        $isFollowUp = fn (Get $get): bool => $action($get) === AutomationAction::FollowUp;
        $hasRecipient = fn (Get $get): bool => in_array($action($get), [AutomationAction::FollowUp, AutomationAction::Notify], true);
        $stages = fn (): array => Stage::orderBy('position')->pluck('name', 'id')->all();

        return $schema->columns(1)->components([
            Section::make('Kalau')->compact()->columns(2)->schema([
                Select::make('trigger')
                    ->label('Kejadian')
                    ->options(AutomationTrigger::class)
                    ->default(AutomationTrigger::DealStage)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Get $get, Set $set) use ($trigger, $action): void {
                        if (! in_array($action($get), $trigger($get)?->actions() ?? [], true)) {
                            $set('action', AutomationAction::FollowUp);
                        }
                    })
                    ->columnSpanFull(),
                Select::make('stage_id')
                    ->label('Tahap')
                    ->options($stages)
                    ->placeholder(fn (Get $get): string => $isStale($get) ? 'Semua tahap yang masih berjalan' : 'Pilih tahap')
                    ->visible(fn (Get $get): bool => $needsStage($get) || $isStale($get))
                    ->required($needsStage)
                    ->live(),
                TextInput::make('wait_days')
                    ->label('Berapa hari')
                    ->suffix('hari')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(365)
                    ->default(7)
                    ->required()
                    ->visible($isStale)
                    ->live(onBlur: true)
                    ->helperText(fn (Get $get, ?Automation $record): ?string => self::staleHint($get, $record)),
                Select::make('source')
                    ->label('Sumber')
                    ->options(LeadSource::class)
                    ->placeholder('Semua sumber')
                    ->visible(fn (Get $get): bool => $trigger($get) === AutomationTrigger::ContactCreated)
                    ->helperText('Kontak dari impor Excel tidak ikut.'),
                Fields::rupiah('min_value')
                    ->label('Nilai deal minimal')
                    ->default(null)
                    ->required(false)
                    ->placeholder('Boleh kosong')
                    ->visible(fn (Get $get): bool => (bool) $trigger($get)?->isAboutDeal())
                    ->live(onBlur: true),
            ]),
            Section::make('Maka')->compact()->columns(2)->schema([
                Select::make('action')
                    ->label('Tindakan')
                    ->options(fn (Get $get): array => collect($trigger($get)?->actions())
                        ->mapWithKeys(fn (AutomationAction $action): array => [$action->value => $action->getLabel()])->all())
                    ->default(AutomationAction::FollowUp->value)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Get $get, Set $set) use ($isFollowUp): void {
                        if ($isFollowUp($get) && self::enum(AutomationRecipient::class, $get('recipient')) === AutomationRecipient::Managers) {
                            $set('recipient', AutomationRecipient::Owner->value);
                        }
                    })
                    ->columnSpanFull(),
                TextInput::make('title')
                    ->label(fn (Get $get): string => $isFollowUp($get) ? 'Yang harus dilakukan' : 'Isi pemberitahuan')
                    ->placeholder(fn (Get $get): string => $isFollowUp($get) ? 'Contoh: Tanya kabar soal penawaran' : 'Contoh: Ada deal besar masuk')
                    ->trim()
                    ->required()
                    ->maxLength(150)
                    ->visible($hasRecipient)
                    ->columnSpanFull(),
                Select::make('activity_type')
                    ->label('Lewat')
                    ->options(ActivityType::class)
                    ->default(ActivityType::WhatsApp)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->visible($isFollowUp),
                TextInput::make('due_days')
                    ->label('Dikerjakan')
                    ->suffix('hari kemudian')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(365)
                    ->default(1)
                    ->required()
                    ->visible($isFollowUp),
                Select::make('due_hour')
                    ->label('Jam')
                    ->options(collect(range(6, 21))->mapWithKeys(fn (int $hour): array => [$hour => sprintf('%02d.00', $hour)])->all())
                    ->default(9)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->visible($isFollowUp),
                Select::make('recipient')
                    ->label('Untuk')
                    ->options(fn (Get $get): array => collect(AutomationRecipient::cases())
                        ->reject(fn (AutomationRecipient $recipient): bool => $isFollowUp($get) && $recipient === AutomationRecipient::Managers)
                        ->mapWithKeys(fn (AutomationRecipient $recipient): array => [$recipient->value => $recipient->getLabel()])->all())
                    ->default(AutomationRecipient::Owner->value)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live()
                    ->visible($hasRecipient)
                    ->helperText(fn (Get $get): ?string => self::enum(AutomationRecipient::class, $get('recipient')) === AutomationRecipient::Owner
                        ? 'Kalau belum ada penanggung jawabnya, diberikan ke admin.'
                        : null),
                Select::make('user_id')
                    ->label('Orangnya')
                    ->options(fn (): array => Fields::members())
                    ->required()
                    ->visible(fn (Get $get): bool => $hasRecipient($get)
                        && self::enum(AutomationRecipient::class, $get('recipient')) === AutomationRecipient::Member),
                Select::make('target_stage_id')
                    ->label('Tahap tujuan')
                    ->options($stages)
                    ->required()
                    ->different('stage_id')
                    ->visible(fn (Get $get): bool => $action($get) === AutomationAction::MoveStage)
                    ->helperText('Deal hanya dipindah maju. Yang sudah selesai tidak dipindah.'),
                Select::make('tag_id')
                    ->label('Tag')
                    ->options(fn (): array => Tag::orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->required()
                    ->visible(fn (Get $get): bool => $action($get) === AutomationAction::AddTag)
                    ->helperText('Tag baru dibuat di menu Tag.'),
            ]),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['stage', 'targetStage', 'tag', 'user'])->withMax('runs', 'created_at'))
            ->columns([
                TextColumn::make('kalau')->label('Kalau')->state(fn (Automation $record): string => $record->describeTrigger())->wrap(),
                TextColumn::make('maka')->label('Maka')->state(fn (Automation $record): string => $record->describeAction())->wrap(),
                IconColumn::make('is_active')->label('Aktif')->boolean()->falseColor('gray'),
                TextColumn::make('runs_max_created_at')->label('Terakhir jalan')->dateTime('j M Y H.i')->placeholder('Belum pernah'),
            ])
            ->defaultSort('id')
            ->paginated(false)
            ->recordActions([
                Action::make('runs')
                    ->label('Riwayat')
                    ->icon(Heroicon::OutlinedClock)
                    ->color('gray')
                    ->authorize('update')
                    ->modalHeading('Riwayat aturan')
                    ->modalDescription(fn (Automation $record): string => "{$record->describeTrigger()} → {$record->describeAction()}")
                    ->modalContent(fn (Automation $record): View => view('automations.runs', [
                        'runs' => $record->runs()->with(['deal', 'contact'])->latest('id')->limit(self::HISTORY)->get(),
                        'limit' => self::HISTORY,
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup'),
                EditAction::make(),
                DeleteAction::make()->modalDescription('Riwayatnya ikut terhapus. Follow-up yang sudah dibuat tetap ada.'),
            ])
            ->emptyStateIcon(Heroicon::OutlinedCog6Tooth)
            ->emptyStateHeading('Belum ada aturan otomatis')
            ->emptyStateDescription('Contoh: kalau deal masuk ke tahap Penawaran, maka buat follow-up 3 hari kemudian.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAutomations::route('/')];
    }

    /** Berapa deal yang langsung kena, supaya tidak kaget saat aturannya disimpan. */
    private static function staleHint(Get $get, ?Automation $record): ?string
    {
        $days = filter_var($get('wait_days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]);

        if ($days === false) {
            return null;
        }

        $rule = ($record ?? new Automation)->replicate();
        $rule->id = $record?->id;
        $rule->exists = $record !== null;
        $count = $rule->fill(['wait_days' => $days, 'stage_id' => $get('stage_id') ?: null, 'min_value' => Rupiah::parse($get('min_value'))])
            ->staleDeals()->count();

        return $count === 0
            ? 'Saat ini belum ada deal yang memenuhi.'
            : number_format($count, 0, ',', '.').' deal sudah memenuhi dan akan ikut diproses. Dicek tiap jam, pukul 08.00–20.00.';
    }

    /**
     * Isi pilihan bisa berupa enum atau teksnya, tergantung asalnya.
     *
     * @template T of BackedEnum
     *
     * @param  class-string<T>  $enum
     * @return T|null
     */
    private static function enum(string $enum, mixed $state): ?BackedEnum
    {
        return $state instanceof $enum ? $state : $enum::tryFrom((string) $state);
    }
}
