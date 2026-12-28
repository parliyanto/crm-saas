<?php

namespace App\Support;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Bentuk jawaban API saat ada masalah. Tidak membocorkan nama kelas atau isi sistem. */
class ApiProblem
{
    public static function from(Throwable $exception): ?JsonResponse
    {
        if ($exception instanceof HttpResponseException) {
            return null;
        }

        if ($exception instanceof ValidationException) {
            return self::respond(['message' => 'Ada isian yang belum benar.', 'errors' => $exception->errors()], 422);
        }

        if (! $exception instanceof HttpExceptionInterface) {
            // Saat mengembangkan, rincian galatnya tetap ditampilkan.
            return config('app.debug') ? null : self::respond(['message' => 'Terjadi kesalahan di sistem. Coba lagi nanti.'], 500);
        }

        $headers = $exception->getHeaders();

        return self::respond(['message' => match ($exception->getStatusCode()) {
            404 => 'Data atau alamat ini tidak ditemukan.',
            405 => 'Cara memanggil alamat ini tidak tersedia. Lihat dokumentasi.',
            429 => 'Terlalu banyak panggilan. Coba lagi dalam '.($headers['Retry-After'] ?? 60).' detik.',
            503 => 'Sistem sedang diperbarui. Coba lagi beberapa menit lagi.',
            default => 'Permintaan ini tidak bisa diproses.',
        }], $exception->getStatusCode(), $headers);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string|int>  $headers
     */
    private static function respond(array $data, int $status, array $headers = []): JsonResponse
    {
        return response()->json($data, $status, $headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
