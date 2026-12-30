<?php

namespace App\Http\Controllers;

use App\Models\InviteLink;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Tautan undangan yang dibagikan. Emailnya tidak diketahui, jadi orangnya memilih masuk atau mendaftar. */
class InviteLinkController extends Controller
{
    public const SESSION_KEY = 'invite_link_token';

    public function show(Request $request, string $token): Response|RedirectResponse
    {
        $link = InviteLink::findValid($token);

        if (! $link) {
            return response()->view('invitations.link', ['state' => 'invalid'], 404);
        }

        $user = $request->user();

        if ($user?->roleIn($link->workspace)) {
            return redirect(Filament::getPanel('app')->getUrl($link->workspace));
        }

        $state = match (true) {
            ! $link->workspace->canInvite((string) $user?->email) => 'full',
            $user !== null => 'join',
            default => 'guest',
        };

        if ($user === null) {
            // Undangan yang terakhir dibuka yang dipakai halaman pendaftaran.
            $request->session()->forget(InvitationController::SESSION_KEY);
            $request->session()->put(self::SESSION_KEY, $token);
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return response()->view('invitations.link', compact('link', 'state', 'token'));
    }

    public function join(Request $request, string $token): RedirectResponse
    {
        $link = InviteLink::findValid($token);

        abort_if($link === null, 404);
        abort_if($request->user() === null, 403);

        $workspace = $link->join($request->user());
        $request->session()->forget(self::SESSION_KEY);

        return redirect(Filament::getPanel('app')->getUrl($workspace));
    }
}
