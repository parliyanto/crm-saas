<?php

namespace App\Http\Controllers;

use App\Models\WebForm;
use App\Support\CurrentWorkspace;
use App\Support\WebFormSubmission;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response as BaseResponse;
use Throwable;

/**
 * Formulir untuk calon pelanggan, sering kali di dalam iframe website lain. Karena itu tanpa sesi dan
 * cookie: browser tidak mengirim cookie di sana. Tidak ada yang bisa dipalsukan, sebab siapa pun boleh mengisi.
 */
class PublicWebFormController extends Controller
{
    /** Robot mengirim dalam sekejap; orang butuh waktu untuk mengetik. */
    private const MIN_SECONDS = 2;

    private const MAX_PER_HOUR = 200;

    private const HEADERS = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow'];

    public function show(Request $request, string $token): BaseResponse
    {
        return $this->respond($token, fn (WebForm $form): Response => $this->page($request, $form));
    }

    public function submit(Request $request, string $token): BaseResponse
    {
        return $this->respond($token, function (WebForm $form) use ($request): Response|RedirectResponse {
            $submission = new WebFormSubmission($form, $request->post());
            $thanks = redirect()->route('web-forms.thanks', ['token' => $form->token, ...$this->embed($request)], 303);

            // Kolom ini tersembunyi dari orang. Robot yang mengisinya dibiarkan mengira berhasil.
            if (filled($request->post('website'))) {
                return $thanks;
            }

            if ($submission->errors) {
                return $this->page($request, $form, $submission, status: 422);
            }

            if (now()->timestamp - ($this->startedAt($request, $form) ?? now()->timestamp) < self::MIN_SECONDS) {
                return $this->page($request, $form, $submission, 'Belum terkirim. Periksa lagi isiannya, lalu tekan tombolnya sekali lagi.', 422);
            }

            if (RateLimiter::tooManyAttempts($limit = "web-form:{$form->id}", self::MAX_PER_HOUR)) {
                return $this->page($request, $form, $submission, 'Formulir ini sedang sangat ramai. Coba lagi nanti, atau hubungi perusahaannya langsung.', 429);
            }

            RateLimiter::hit($limit, 3600);
            $submission->save();

            return $thanks;
        });
    }

    public function thanks(Request $request, string $token): BaseResponse
    {
        return $this->respond($token, fn (WebForm $form): Response => response()->view('web-forms.thanks', [
            'form' => $form,
            'isEmbedded' => $request->boolean('embed'),
        ]));
    }

    private function page(Request $request, WebForm $form, ?WebFormSubmission $submission = null, ?string $problem = null, int $status = 200): Response
    {
        return response()->view('web-forms.show', [
            'form' => $form,
            'inputs' => $form->inputs(),
            'values' => $submission->values ?? [],
            'errors' => $submission->errors ?? [],
            'problem' => $problem,
            'action' => route('web-forms.submit', ['token' => $form->token, ...$this->embed($request)]),
            'started' => Crypt::encryptString($form->id.'|'.($this->startedAt($request, $form) ?? now()->timestamp)),
            'isEmbedded' => $request->boolean('embed'),
        ], $status);
    }

    /** @return array<string, int> */
    private function embed(Request $request): array
    {
        return $request->boolean('embed') ? ['embed' => 1] : [];
    }

    /** Kapan formulir pertama dibuka, atau null bila penandanya tidak ada atau palsu. */
    private function startedAt(Request $request, WebForm $form): ?int
    {
        try {
            [$id, $time] = explode('|', Crypt::decryptString((string) $request->string('started')));
        } catch (Throwable) {
            return null;
        }

        return (int) $id === $form->id ? (int) $time : null;
    }

    /** @param Closure(WebForm): BaseResponse $callback */
    private function respond(string $token, Closure $callback): BaseResponse
    {
        $form = WebForm::findPublic($token);

        $response = $form
            ? app(CurrentWorkspace::class)->run($form->workspace, fn () => $callback($form))
            : response()->view('web-forms.closed', status: 404);

        foreach (self::HEADERS as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }
}
