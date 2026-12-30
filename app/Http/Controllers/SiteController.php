<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Halaman depan. Yang sudah masuk langsung dibawa ke CRM-nya. */
class SiteController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect(Filament::getPanel('app')->getPath());
        }

        return view('site.home', ['plans' => Plan::offered()->get()]);
    }
}
