<?php

namespace App\Support\WhatsApp;

use App\Enums\LeadSource;
use App\Enums\MessageStatus;
use App\Enums\RecipientStatus;
use App\Filament\Pages\Chats;
use App\Jobs\DownloadChatMedia;
use App\Models\Broadcast;
use App\Models\BroadcastOptOut;
use App\Models\BroadcastRecipient;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Support\ChangeLog;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Mencatat pesan masuk dan kabar pengiriman ke workspace yang sedang aktif. Aman diulang. */
class Inbox
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    /**
     * @param  array<string, mixed>  $value  isi "value" dari webhook Meta
     * @return bool false kalau ada kabar untuk pesan yang belum tercatat
     */
    public function receive(array $value): bool
    {
        return ChangeLog::as('Chat WhatsApp', fn (): bool => DB::transaction(function () use ($value): bool {
            // Diproses satu per satu per perusahaan, supaya dua pesan bersamaan tidak membuat chat dobel.
            WhatsAppConnection::lockForUpdate()->first();

            foreach ($value['messages'] ?? [] as $message) {
                $this->message($message, $this->sender($message, $value['contacts'] ?? []));
            }

            $isComplete = true;

            foreach ($value['statuses'] ?? [] as $status) {
                $isComplete = $this->status($status) && $isComplete;
            }

            return $isComplete;
        }), isAutomatic: true);
    }

    /**
     * Pelanggan mematikan atau menyalakan lagi pesan promosi di aplikasi WhatsApp-nya.
     *
     * @param  array<string, mixed>  $value
     */
    public function preferences(array $value): void
    {
        ChangeLog::as('Chat WhatsApp', function () use ($value): void {
            foreach ($value['user_preferences'] ?? [] as $preference) {
                $phone = preg_replace('/\D/', '', (string) ($preference['wa_id'] ?? ''));
                $user = IncomingMessage::text($preference['user_id'] ?? null);
                $phone = $phone !== '' ? "+{$phone}" : ($user ? Chat::where('wa_user_id', $user)->first()?->phone() : null);

                if ($phone === null || ($preference['category'] ?? null) !== 'marketing_messages') {
                    continue;
                }

                match ($preference['value'] ?? null) {
                    'stop' => BroadcastOptOut::add($phone, BroadcastOptOut::WHATSAPP),
                    'resume' => BroadcastOptOut::remove($phone, BroadcastOptOut::WHATSAPP),
                    default => null,
                };
            }
        }, isAutomatic: true);
    }

    /** @return array{phone: ?string, user: ?string, name: ?string} */
    private function sender(array $message, array $contacts): array
    {
        $phone = preg_replace('/\D/', '', (string) ($message['from'] ?? '')) ?: null;
        $user = IncomingMessage::text($message['from_user_id'] ?? null);
        $profile = collect($contacts)->first(fn ($contact): bool => $user !== null && ($contact['user_id'] ?? null) === $user)
            ?? collect($contacts)->first(fn ($contact): bool => $phone !== null && ($contact['wa_id'] ?? null) === $phone)
            ?? [];

        return [
            'phone' => $phone,
            'user' => $user,
            'name' => mb_substr(IncomingMessage::text(data_get($profile, 'profile.name')) ?? IncomingMessage::text(data_get($profile, 'profile.username')) ?? '', 0, 200) ?: null,
        ];
    }

    /** @param array{phone: ?string, user: ?string, name: ?string} $sender */
    private function message(array $raw, array $sender): void
    {
        $id = IncomingMessage::text($raw['id'] ?? null);
        $incoming = IncomingMessage::from($raw);

        if ($id === null || $incoming === null || ($sender['phone'] === null && $sender['user'] === null)
            || ChatMessage::where('wa_message_id', $id)->exists()) {
            return;
        }

        $chat = $this->chat($sender);
        $sentAt = CarbonImmutable::createFromTimestampUTC((int) ($raw['timestamp'] ?? 0) ?: now()->timestamp);
        $isOptOut = BroadcastOptOut::isRequest($incoming->body);
        $isNew = $chat->awaiting_since === null && ! $isOptOut;

        $message = $chat->messages()->create([
            'wa_message_id' => $id,
            'type' => $incoming->type,
            'status' => MessageStatus::Received,
            'body' => $incoming->body,
            'media_id' => $incoming->mediaId,
            'media_mime' => $incoming->mediaMime,
            'media_name' => $incoming->mediaName,
            'sent_at' => $sentAt,
        ]);

        // Kiriman yang terlambat tidak boleh memundurkan waktu.
        $latest = fn (?CarbonImmutable $known): CarbonImmutable => $known?->gt($sentAt) ? $known : $sentAt;
        $chat->update([
            'preview' => $chat->last_message_at?->gt($sentAt) ? $chat->preview : Str::limit(Str::squish($incoming->preview()), 120),
            'last_message_at' => $latest($chat->last_message_at?->toImmutable()),
            'last_incoming_at' => $latest($chat->last_incoming_at?->toImmutable()),
            // Permintaan berhenti sudah dijalankan, jadi tidak perlu dibalas.
            'awaiting_since' => $chat->awaiting_since ?? ($isOptOut ? null : $sentAt),
        ]);

        if ($message->media_id !== null) {
            DownloadChatMedia::dispatch($message)->afterCommit();
        }

        if ($isNew) {
            $this->notify($chat, $incoming->preview());
        }

        if ($isOptOut) {
            $chat->phone() && BroadcastOptOut::add($chat->phone(), BroadcastOptOut::REPLY);
        } else {
            $this->markBroadcastReplied($chat, $sentAt);
        }

        Ticket::customerReplied($chat->contact);
    }

    private function markBroadcastReplied(Chat $chat, CarbonImmutable $sentAt): void
    {
        BroadcastRecipient::whereNull('replied_at')
            ->where('sent_at', '<=', $sentAt->addMinute())
            ->where('sent_at', '>=', $sentAt->subDays(Broadcast::REPLY_DAYS))
            ->whereHas('message', fn (Builder $query) => $query->where('chat_id', $chat->getKey()))
            ->latest('id')
            ->first()
            ?->update(['replied_at' => $sentAt]);
    }

    /** @param array{phone: ?string, user: ?string, name: ?string} $sender */
    private function chat(array $sender): Chat
    {
        ['phone' => $phone, 'user' => $user, 'name' => $name] = $sender;

        $chat = ($user ? Chat::where('wa_user_id', $user)->first() : null)
            ?? ($phone ? Chat::where('wa_id', $phone)->first() : null)
            ?? new Chat;

        $chat->wa_user_id = $user ?? $chat->wa_user_id;
        $chat->profile_name = $name ?? $chat->profile_name;

        if ($phone && $chat->wa_id !== $phone && ! Chat::where('wa_id', $phone)->exists()) {
            $chat->wa_id = $phone;
        }

        // Kontaknya bisa sudah dihapus sejak chat terakhir.
        if (! $chat->contact) {
            $contact = $this->contact($phone, $name);
            $chat->contact()->associate($contact);
        } elseif ($chat->contact->phone === null && $phone) {
            $chat->contact->update(['phone' => "+{$phone}"]);
        }

        $chat->save();

        return $chat;
    }

    /** Kontak yang sudah tercatat dengan nomor ini, atau prospek baru tanpa penanggung jawab. */
    private function contact(?string $phone, ?string $name): Contact
    {
        $known = $phone
            ? Contact::where('phone', "+{$phone}")->orderByRaw('owner_id is null')->orderBy('id')->first()
            : null;

        return $known ?? Contact::create([
            'name' => $name ?? ($phone ? "+{$phone}" : 'Tanpa nama'),
            'phone' => $phone ? "+{$phone}" : null,
            'source' => LeadSource::WhatsApp,
        ]);
    }

    private function status(array $raw): bool
    {
        $message = ChatMessage::where('wa_message_id', (string) ($raw['id'] ?? ''))->first();
        $status = match ($raw['status'] ?? null) {
            'delivered' => MessageStatus::Delivered,
            'read', 'played' => MessageStatus::Read,
            'failed' => MessageStatus::Failed,
            default => null,
        };

        if ($message === null || $status === null || ! $message->status->canBecome($status)) {
            return $message !== null;
        }

        $error = $status === MessageStatus::Failed
            ? GraphError::from(['code' => data_get($raw, 'errors.0.code', -1), 'message' => IncomingMessage::text(data_get($raw, 'errors.0.title')) ?? ''])
            : null;
        $message->update(['status' => $status, 'error' => $error === null ? null : Str::limit($error->getMessage(), 250)]);

        if ($error?->getCode() === GraphError::OPTED_OUT && $message->chat->phone()) {
            BroadcastOptOut::add($message->chat->phone(), BroadcastOptOut::WHATSAPP);
        }

        if ($message->broadcastRecipient) {
            $this->broadcastStatus($message->broadcastRecipient, $message, $error);
        } elseif ($error !== null && $message->user) {
            $this->send([$message->user], "Pesan ke {$message->chat->name()} gagal terkirim", $error->getMessage(), $message->chat);
        }

        return true;
    }

    /** Yang gagal terlihat di halaman broadcast, bukan satu lonceng untuk tiap orang. */
    private function broadcastStatus(BroadcastRecipient $recipient, ChatMessage $message, ?GraphError $error): void
    {
        $recipient->update([
            'status' => RecipientStatus::of($message->status),
            'error' => $message->error,
            'can_retry' => $error !== null && ! $error->isAboutRecipient(),
        ]);

        if ($error?->isAboutAccount()) {
            $recipient->broadcast->halt($error->getMessage());
        }
    }

    /** Hanya saat chat mulai menunggu balasan, bukan untuk setiap pesan. */
    private function notify(Chat $chat, string $preview): void
    {
        $owner = $chat->contact->owner;
        $isMember = $owner?->roleIn($this->current->get()) !== null;

        $this->send(
            $isMember ? [$owner] : $this->current->get()->users()->get()->all(),
            $isMember ? "Chat dari {$chat->name()}" : "Chat baru dari {$chat->name()}, belum ada yang menangani",
            Str::limit(Str::squish($preview), 120),
            $chat,
        );
    }

    /** @param list<User> $users */
    private function send(array $users, string $title, string $body, Chat $chat): void
    {
        $workspace = $this->current->get();

        if ($workspace->isBlocked()) {
            return;
        }

        Notification::make()
            ->title(e($title))
            ->body(e($body))
            ->icon('heroicon-o-chat-bubble-left-right')
            ->actions([
                Action::make('open')
                    ->label('Buka chat')
                    ->url(Chats::getUrl(['chat' => $chat->getKey()], panel: 'app', tenant: $workspace))
                    ->markAsRead(),
            ])
            ->sendToDatabase($users);
    }
}
