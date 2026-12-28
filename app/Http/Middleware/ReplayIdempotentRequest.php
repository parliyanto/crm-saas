<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pengirim yang tidak mendapat jawaban (misalnya jaringan putus) boleh mengulang dengan Idempotency-Key
 * yang sama. Datanya tidak dibuat dua kali; ia mendapat jawaban yang pertama.
 */
class ReplayIdempotentRequest
{
    private const HOURS = 24;

    public function handle(Request $request, Closure $next): Response
    {
        $header = $request->header('Idempotency-Key');

        if (! $request->isMethod('POST') || blank($header)) {
            return $next($request);
        }

        $name = "api-idempotency:{$request->attributes->get('api_key')->id}:".hash('sha256', $header);
        $fingerprint = hash('sha256', $request->path()."\n".$request->getContent().json_encode($request->request->all()));
        $lock = Cache::lock("{$name}:lock", 60);

        if (! $lock->get()) {
            return response()->json(['message' => 'Permintaan dengan Idempotency-Key ini masih diproses. Coba lagi sebentar.'], 409);
        }

        try {
            if ($saved = Cache::get($name)) {
                return $saved['fingerprint'] === $fingerprint
                    ? JsonResponse::fromJsonString($saved['body'], $saved['status'], ['Idempotent-Replayed' => 'true'])
                    : response()->json(['message' => 'Idempotency-Key ini sudah dipakai untuk isi yang berbeda.'], 422);
            }

            $response = $next($request);

            // Yang gagal boleh dicoba lagi dengan kunci yang sama.
            if ($response->isSuccessful()) {
                Cache::put($name, ['fingerprint' => $fingerprint, 'status' => $response->getStatusCode(), 'body' => $response->getContent()], now()->addHours(self::HOURS));
            }

            return $response;
        } finally {
            $lock->release();
        }
    }
}
