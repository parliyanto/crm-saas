<?php

namespace App\Jobs;

use App\Models\ChatMessage;
use App\Models\WhatsAppConnection;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\WhatsApp\GraphError;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Menyimpan berkas kiriman pelanggan. Meta menghapusnya setelah 7 hari. */
class DownloadChatMedia implements ShouldQueue
{
    use Queueable;

    public const MAX_MEGABYTES = 25;

    public int $tries = 3;

    public int $timeout = 58;

    private readonly int $workspaceId;

    private readonly int $messageId;

    public function __construct(ChatMessage $message)
    {
        $this->workspaceId = $message->workspace_id;
        $this->messageId = $message->getKey();
    }

    public function handle(CurrentWorkspace $current): void
    {
        $workspace = Workspace::find($this->workspaceId);

        if ($workspace) {
            $current->run($workspace, fn () => $this->download());
        }
    }

    private function download(): void
    {
        $message = ChatMessage::find($this->messageId);
        $api = WhatsAppConnection::current()?->api();

        if (! $api || ! $message || $message->media_path !== null) {
            return;
        }

        $disk = Storage::disk('local');
        $path = "chat/{$this->workspaceId}/".Str::ulid();

        try {
            $media = $api->media($message->media_id);

            if ($media['size'] > self::MAX_MEGABYTES * 1024 * 1024) {
                $message->update(['error' => 'Berkas lebih besar dari '.self::MAX_MEGABYTES.' MB, jadi tidak disimpan.']);

                return;
            }

            $disk->makeDirectory(dirname($path));
            $api->download($media['url'], $disk->path($path));
            $message->update(['media_path' => $path, 'error' => null]);
        } catch (GraphError) {
            $disk->delete($path);
            $message->update(['error' => 'Berkas tidak bisa diunduh dari WhatsApp.']);

            if ($this->attempts() < $this->tries) {
                $this->release(60);
            }
        }
    }
}
