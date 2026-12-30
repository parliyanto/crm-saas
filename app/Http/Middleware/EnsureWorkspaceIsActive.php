<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Models\Plan;
use App\Support\Billing\Checkout;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Berlaku juga untuk tab yang sudah terbuka, karena dipasang sebagai middleware tetap Livewire. */
class EnsureWorkspaceIsActive
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $this->current->get();

        if ($workspace?->isBlocked()) {
            $closed = $workspace->isSuspended() || $workspace->isBeingDeleted();
            $checkout = $closed ? null : Checkout::make();

            abort(response()->view('workspaces.blocked', [
                'workspace' => $workspace,
                'plans' => $closed ? collect() : Plan::offered()->get(),
                'checkout' => $checkout,
                'openOrder' => $checkout?->openOrder($workspace),
                'isAdmin' => $request->user()->roleIn($workspace) === Role::Admin,
                'others' => $request->user()->workspaces->reject->isBlocked(),
            ], 403));
        }

        return $next($request);
    }
}
