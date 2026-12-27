<?php

namespace App\Http\Controllers;

use App\Models\Chat;
use App\Models\ChatMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Berkas dari chat. Isinya tidak bisa dipercaya, jadi tidak pernah dijalankan browser. */
class ChatMediaController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $message = ChatMessage::whereNotNull('media_path')->findOrFail((int) $request->route('message'));
        abort_unless(Chat::visibleTo($request->user())->whereKey($message->chat_id)->exists(), 404);
        abort_unless(Storage::disk('local')->exists($message->media_path), 404);

        return response()->download(
            Storage::disk('local')->path($message->media_path),
            str_replace(['/', '\\'], '-', $message->media_name ?? "whatsapp-{$message->id}"),
            [
                'Content-Type' => $message->inlineKind() ? $message->media_mime : 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
                'Cache-Control' => 'private, max-age=86400',
            ],
            $message->inlineKind() ? 'inline' : 'attachment',
        );
    }
}
