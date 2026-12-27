<?php

namespace App\Filament\Pages;

use App\Enums\Role;
use App\Models\Payment;
use App\Models\Plan;
use App\Support\Billing\Checkout;
use App\Support\CurrentWorkspace;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Status langganan perusahaan, untuk adminnya. Dibayar online lewat BillingController, atau dicatat pemilik CRM di panelnya. */
class Subscription extends Page
{
    /** Pengingat di atas halaman mulai muncul sekian hari sebelum berakhir. */
    public const REMIND_DAYS = 7;

    protected static ?string $slug = 'langganan';

    protected static ?string $title = 'Langganan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.subscription';

    public static function canAccess(): bool
    {
        return auth()->user()?->currentRole() === Role::Admin;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $workspace = app(CurrentWorkspace::class)->get();

        $checkout = $workspace->active_until === null ? null : Checkout::make();

        return [
            'workspace' => $workspace,
            'status' => $workspace->status(),
            'userCount' => $workspace->users()->count(),
            'checkout' => $checkout,
            'openOrder' => $checkout?->openOrder($workspace),
            'plans' => Plan::offered()->get(),
            'payments' => Payment::valid()->orderByDesc('id')->limit(24)->get(),
        ];
    }
}
