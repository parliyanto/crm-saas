<?php

namespace App\Support\WhatsApp;

use App\Enums\MessageStatus;
use App\Enums\RecipientStatus;
use App\Models\BroadcastRecipient;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Contact;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Support\ChangeLog;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Mengirim pesan atas nama anggota tim dan mencatatnya. */
class Messenger
{
    /** Batas panjang pesan teks dari Meta. */
    public const MAX_LENGTH = 4096;

    public function text(Chat $chat, string $text, User $sender): ChatMessage
    {
        $this->ensureWindowIsOpen($chat);

        return $this->deliver($chat, ['type' => 'text', 'body' => $text], fn (): array => ['type' => 'text', 'text' => ['preview_url' => true, 'body' => $text]], $sender);
    }

    public function file(Chat $chat, Attachment $file, string $caption, User $sender): ChatMessage
    {
        $this->ensureWindowIsOpen($chat);
        $path = $file->store($chat->workspace_id);

        try {
            return $this->deliver(
                $chat,
                ['type' => $file->type, 'body' => $caption === '' ? null : $caption, 'media_path' => $path, 'media_mime' => $file->mime, 'media_name' => $file->name],
                fn (Graph $api): array => $file->content($api->upload(Storage::disk('local')->path($path), $file->mime, $file->uploadName()), $caption),
                $sender,
            );
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);

            throw $exception;
        }
    }

    /** @param array<string, string> $values */
    public function template(Chat $chat, Template $template, array $values, User $sender): ChatMessage
    {
        return $this->deliver($chat, ['type' => 'template', 'body' => $template->render($values)], fn (): array => $template->content($values), $sender);
    }

    /**
     * Pesan massal. Bukan balasan untuk satu orang, jadi chat-nya tidak diambil alih, tidak naik ke atas daftar, dan tetap
     * dianggap menunggu balasan kalau pelanggannya memang sedang menunggu.
     *
     * @param  array<string, string>  $values
     */
    public function broadcast(BroadcastRecipient $recipient, Template $template, array $values, ?int $senderId): void
    {
        $connection = WhatsAppConnection::current() ?? throw GraphError::notConnected();
        $chat = Chat::forPhone($recipient->phone, $recipient->contact);
        $id = $connection->api()->send($chat, $template->content($values));

        DB::transaction(function () use ($recipient, $chat, $template, $values, $senderId, $id): void {
            $message = $chat->messages()->create([
                'type' => 'template',
                'body' => $template->render($values),
                'wa_message_id' => $id,
                'user_id' => $senderId,
                'status' => MessageStatus::Sent,
                'sent_at' => now(),
            ]);
            $recipient->update(['status' => RecipientStatus::Sent, 'chat_message_id' => $message->getKey(), 'sent_at' => now()]);
            $chat->preview ??= Str::limit(Str::squish($message->body), 120);
            $chat->save();
        });
    }

    /** Sales yang menangani chat baru menjadi penanggung jawab kontaknya. */
    public function claim(Chat $chat, User $user): void
    {
        if (! $chat->contact || $chat->contact->owner_id !== null || $user->currentRole()?->managesAllRecords()) {
            return;
        }

        // Hanya satu yang berhasil kalau dua sales mengambil bersamaan.
        if (! Contact::whereKey($chat->contact_id)->whereNull('owner_id')->update(['owner_id' => $user->getKey()])) {
            throw new GraphError('Chat ini baru saja diambil rekan Anda.');
        }

        // Lewat query langsung, jadi harus dicatat sendiri.
        ChangeLog::changed($chat->contact->refresh(), ['owner_id' => ['label' => 'Penanggung jawab', 'from' => null, 'to' => $user->name]]);
    }

    private function ensureWindowIsOpen(Chat $chat): void
    {
        $chat->isWindowOpen() || throw GraphError::windowClosed();
    }

    /**
     * @param  array<string, mixed>  $attributes  yang dicatat di CRM
     * @param  Closure(Graph): array<string, mixed>  $content  yang dikirim ke Meta
     */
    private function deliver(Chat $chat, array $attributes, Closure $content, User $sender): ChatMessage
    {
        $connection = WhatsAppConnection::current() ?? throw GraphError::notConnected();
        $answered = $chat->last_incoming_at;

        $this->claim($chat, $sender);
        $api = $connection->api();
        $id = $api->send($chat, $content($api));

        return DB::transaction(function () use ($chat, $attributes, $sender, $answered, $id): ChatMessage {
            $message = $chat->messages()->create([
                ...$attributes,
                'wa_message_id' => $id,
                'user_id' => $sender->getKey(),
                'status' => MessageStatus::Sent,
                'sent_at' => now(),
            ]);
            $chat->update(['last_message_at' => now(), 'preview' => Str::limit(Str::squish($message->body ?? IncomingMessage::label($message->type, $message->media_name)), 120)]);

            // Pesan baru yang masuk selagi mengirim belum terbaca, jadi tetap dianggap menunggu balasan.
            Chat::whereKey($chat->getKey())->where('last_incoming_at', $answered)->update(['awaiting_since' => null]);
            $chat->refresh();

            return $message;
        });
    }
}
