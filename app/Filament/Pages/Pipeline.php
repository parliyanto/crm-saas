<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Deals\DealResource;
use App\Filament\Support\Fields;
use App\Models\Deal;
use App\Models\Pipeline as PipelineModel;
use App\Models\Stage;
use App\Support\CurrentWorkspace;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use UnitEnum;

class Pipeline extends Page
{
    public const CARDS_PER_STAGE = 50;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedViewColumns;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 0;

    protected static ?string $title = 'Pipeline';

    protected string $view = 'filament.pages.pipeline';

    #[Url]
    public string $pipeline = '';

    #[Url]
    public string $search = '';

    #[Url]
    public string $owner = '';

    /** Papan yang memuat $deal. */
    public static function urlFor(Deal $deal): string
    {
        return self::getUrl(PipelineModel::hasSeveral() ? ['pipeline' => Stage::whereKey($deal->stage_id)->value('pipeline_id')] : []);
    }

    public function mount(): void
    {
        if (PipelineModel::hasSeveral()) {
            $this->pipeline = (string) $this->selected(PipelineModel::ordered()->get(), $this->pipeline ?: session($this->sessionKey()))->id;
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')->label('Tambah deal')->url(fn (): string => DealResource::getUrl('create', array_filter(['pipeline' => $this->pipeline]))),
        ];
    }

    #[Exposed]
    public function moveDeal(int $dealId, int $stageId, ?int $aboveId = null, ?int $belowId = null): void
    {
        $deal = $this->deals()->findOrFail($dealId);
        Gate::authorize('update', $deal);

        $stage = Stage::findOrFail($stageId);
        $neighbour = fn (?int $id): ?Deal => $id ? $this->deals()->where('stage_id', $stage->id)->find($id) : null;

        $deal->moveTo($stage, $neighbour($aboveId), $neighbour($belowId));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $filtered = fn (): Builder => $this->deals()
            ->when($this->search !== '', fn (Builder $query) => $query->where(
                fn (Builder $query) => $query
                    ->whereLike('title', "%{$this->search}%")
                    ->orWhereHas('contact', fn (Builder $query) => $query->whereLike('name', "%{$this->search}%"))
                    ->orWhereHas('company', fn (Builder $query) => $query->whereLike('name', "%{$this->search}%")),
            ))
            ->when($this->owner !== '', fn (Builder $query) => $query->where('owner_id', (int) $this->owner));

        $totals = $filtered()
            ->toBase()
            ->selectRaw('stage_id, count(*) as deals, sum(value) as value')
            ->groupBy('stage_id')
            ->get()
            ->keyBy('stage_id');

        $pipelines = PipelineModel::ordered()->get();
        $selected = $this->selected($pipelines, $this->pipeline);

        if ($pipelines->count() > 1) {
            session([$this->sessionKey() => $selected->id]);
        }

        return [
            'pipelines' => $pipelines->count() > 1 ? $pipelines->pluck('name', 'id')->all() : [],
            'columns' => $selected->stages()->orderBy('position')->orderBy('id')->get()->map(fn (Stage $stage): array => [
                'stage' => $stage,
                'count' => (int) ($totals[$stage->id]->deals ?? 0),
                'value' => (int) ($totals[$stage->id]->value ?? 0),
                'deals' => $filtered()
                    ->where('stage_id', $stage->id)
                    ->with(['contact', 'company', 'owner', 'nextActivity'])
                    ->orderBy('position')
                    ->orderBy('id')
                    ->limit(self::CARDS_PER_STAGE)
                    ->get(),
            ]),
            'owners' => auth()->user()->currentRole()?->managesAllRecords() ? Fields::members() : [],
        ];
    }

    /** @param Collection<int, PipelineModel> $pipelines */
    private function selected(Collection $pipelines, int|string|null $id): PipelineModel
    {
        return $pipelines->firstWhere('id', (int) $id) ?? $pipelines->first();
    }

    /** Papan yang terakhir dibuka diingat, terpisah untuk tiap perusahaan. */
    private function sessionKey(): string
    {
        return 'pipeline.'.app(CurrentWorkspace::class)->id();
    }

    private function deals(): Builder
    {
        return Deal::query()->visibleTo(auth()->user());
    }
}
