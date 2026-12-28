<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Support\ChangeLog;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Mengenali kunci API, lalu menjalankan panggilannya di dalam workspace pemilik kunci. */
class AuthenticateApiKey
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = ($token = $request->bearerToken()) ? ApiKey::findByToken($token) : null;

        if (! $key) {
            return response()->json(['message' => 'Kunci API tidak dikenal. Kirim di header: Authorization: Bearer <kunci>'], 401);
        }

        if ($key->workspace->isBlocked()) {
            return response()->json(['message' => 'Akses perusahaan ini sedang ditutup. Admin bisa memeriksanya di halaman Langganan.'], 403);
        }

        if (! $key->can_write && ! $request->isMethodSafe()) {
            return response()->json(['message' => 'Kunci ini hanya boleh membaca data.'], 403);
        }

        if ($request->isJson() && $request->getContent() !== '' && ! is_array(json_decode($request->getContent(), true))) {
            return response()->json(['message' => 'Isi JSON-nya tidak bisa dibaca.'], 400);
        }

        $key->recordUse();
        $request->attributes->set('api_key', $key);

        $response = $this->current->run($key->workspace, fn (): Response => ChangeLog::as("API ({$key->name})", fn (): Response => $next($request)));
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
