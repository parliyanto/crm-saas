<?php

namespace App\Http\Controllers;

use App\Models\Invitation;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class InvitationController extends Controller
{
    public const SESSION_KEY = 'invitation_token';

    public function show(Request $request, string $token): Response|RedirectResponse
    {
        $invitation = Invitation::findValid($token);

        if (! $invitation) {
            return response()->view('invitations.show', ['state' => 'invalid'], 404);
        }

        $user = $request->user();

        $state = match (true) {
            $invitation->workspace->isFull() => 'full',
            $user && $invitation->isFor($user) => 'accept',
            $user !== null => 'wrong-account',
            User::where('email', $invitation->email)->exists() => 'login',
            default => 'register',
        };

        if ($user === null) {
            // Dibaca halaman pendaftaran; setelah login, kembali ke halaman ini.
            $request->session()->forget(InviteLinkController::SESSION_KEY);
            $request->session()->put(self::SESSION_KEY, $token);
            $request->session()->put('url.intended', $request->fullUrl());
        }

        // Orang baru langsung mengisi nama dan kata sandi; undangannya disebut di halaman itu.
        if ($state === 'register') {
            return redirect(Filament::getPanel('app')->getRegistrationUrl());
        }

        return response()->view('invitations.show', compact('invitation', 'state', 'token'));
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = Invitation::findValid($token);

        abort_if($invitation === null, 404);
        abort_if($request->user() === null, 403);

        $workspace = $invitation->accept($request->user());
        $request->session()->forget(self::SESSION_KEY);

        return redirect(Filament::getPanel('app')->getUrl($workspace));
    }
}
