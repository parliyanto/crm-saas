<?php

namespace App\Support;

use App\Enums\AutomationAction;
use App\Enums\AutomationRecipient;
use App\Enums\AutomationRunStatus;
use App\Enums\AutomationTrigger;
use App\Enums\Role;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Deals\DealResource;
use App\Models\Activity;
use App\Models\Automation;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Stage;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Menjalankan aturan otomatis. Kegagalannya dicatat, dan tidak pernah menggagalkan pekerjaan pengguna. */
class AutomationRunner
{
    private static bool $muted = false;

    /** Dipanggil model saat sesuatu terjadi. Dijalankan setelah semua perubahannya tersimpan. */
    public static function fire(AutomationTrigger $trigger, Deal|Contact $subject): void
    {
        if (self::$muted) {
            return;
        }

        // Disalin, karena objek aslinya bisa berubah lagi sebelum transaksi selesai.
        $subject = clone $subject;

        DB::afterCommit(fn () => rescue(fn () => app(CurrentWorkspace::class)->run(
            Workspace::findOrFail($subject->workspace_id),
            fn () => Automation::where('trigger', $trigger)->where('is_active', true)->orderBy('id')->get()
                ->filter(fn (Automation $automation): bool => $automation->matches($subject))
                ->each(fn (Automation $automation) => self::run($automation, $subject)),
        )));
    }

    /**
     * Tanpa aturan otomatis, misalnya saat impor ribuan kontak sekaligus.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function mute(callable $callback): mixed
    {
        $previous = self::$muted;
        self::$muted = true;

        try {
            return $callback();
        } finally {
            self::$muted = $previous;
        }
    }

    public static function run(Automation $automation, Deal|Contact $subject): void
    {
        // Dibaca ulang, karena aturan sebelumnya bisa sudah mengubahnya.
        if (! $subject = $subject->newQuery()->find($subject->getKey())) {
            return;
        }

        try {
            [$status, $message] = ChangeLog::as('Otomatisasi', fn (): array => DB::transaction(fn (): array => self::perform($automation, $subject)), isAutomatic: true);
        } catch (Throwable $exception) {
            report($exception);
            [$status, $message] = [AutomationRunStatus::Failed, 'Terjadi kesalahan di sistem.'];
        }

        $automation->runs()->create([
            'status' => $status,
            'message' => Str::limit($message, 250),
            $subject instanceof Deal ? 'deal_id' : 'contact_id' => $subject->getKey(),
        ]);
    }

    /** @return array{AutomationRunStatus, string} */
    private static function perform(Automation $automation, Deal|Contact $subject): array
    {
        return match ($automation->action) {
            AutomationAction::FollowUp => self::followUp($automation, $subject),
            AutomationAction::Notify => self::notify($automation, $subject),
            AutomationAction::MoveStage => self::moveStage($automation, $subject),
            AutomationAction::AddTag => self::addTag($automation, $subject),
        };
    }

    /** @return array{AutomationRunStatus, string} */
    private static function followUp(Automation $automation, Deal|Contact $subject): array
    {
        $link = $subject instanceof Deal ? ['deal_id' => $subject->getKey()] : ['deal_id' => null, 'contact_id' => $subject->getKey()];

        // Misalnya deal digeser keluar lalu masuk lagi ke tahap yang sama.
        if (Activity::planned()->where('title', $automation->title)->where($link)->exists()) {
            return [AutomationRunStatus::Skipped, 'Follow-up yang sama masih menunggu dikerjakan.'];
        }

        $owner = self::recipients($automation, $subject)->first();
        $activity = Activity::create([
            ...$link,
            'type' => $automation->activity_type,
            'title' => $automation->title,
            'due_at' => LocalTime::inDays($automation->due_days, $automation->due_hour)->max(now()),
            'owner_id' => $owner->getKey(),
        ]);

        return [AutomationRunStatus::Done, "Follow-up untuk {$owner->name}, "
            .$activity->due_at->timezone(config('crm.timezone'))->translatedFormat('j M Y H.i')];
    }

    /** @return array{AutomationRunStatus, string} */
    private static function notify(Automation $automation, Deal|Contact $subject): array
    {
        $isDeal = $subject instanceof Deal;
        $resource = $isDeal ? DealResource::class : ContactResource::class;
        $recipients = self::recipients($automation, $subject);

        foreach ($recipients as $user) {
            Notification::make()
                ->title(e($automation->title))
                ->body(collect($isDeal ? [$subject->title, $subject->contact?->name] : [$subject->name])->filter()->map(e(...))->join(' · '))
                ->icon(Heroicon::OutlinedBolt)
                // Sales tidak bisa membuka data milik orang lain.
                ->actions($user->can('update', $subject) ? [
                    Action::make('open')
                        ->label($isDeal ? 'Buka deal' : 'Buka kontak')
                        ->url($resource::getUrl('edit', ['record' => $subject], panel: 'app', tenant: app(CurrentWorkspace::class)->get()))
                        ->markAsRead(),
                ] : [])
                ->sendToDatabase($user);
        }

        return [AutomationRunStatus::Done, "Dikirim ke {$recipients->pluck('name')->join(', ', ' dan ')}"];
    }

    /** @return array{AutomationRunStatus, string} */
    private static function moveStage(Automation $automation, Deal $deal): array
    {
        $target = $automation->targetStage;

        if (! $target) {
            return [AutomationRunStatus::Failed, 'Tahap tujuannya sudah dihapus.'];
        }

        $labels = Stage::labels();

        // Tidak pernah mundur: penawaran yang dikirim ulang saat negosiasi tidak mengembalikan deal ke tahap Penawaran.
        if ($deal->stage->type->isClosed() || self::isBackwards($deal->stage, $target)) {
            return [AutomationRunStatus::Skipped, "Deal sudah di tahap {$labels[$deal->stage_id]}."];
        }

        $from = $labels[$deal->stage_id];
        $deal->moveTo($target);

        return [AutomationRunStatus::Done, "Dipindah dari {$from} ke {$labels[$target->id]}"];
    }

    /** Urutan tahap hanya bisa dibandingkan di dalam pipeline yang sama. */
    private static function isBackwards(Stage $from, Stage $to): bool
    {
        return ! $to->type->isClosed() && $to->pipeline_id === $from->pipeline_id && $to->position <= $from->position;
    }

    /** @return array{AutomationRunStatus, string} */
    private static function addTag(Automation $automation, Deal|Contact $subject): array
    {
        $contact = $subject instanceof Deal ? $subject->contact : $subject;

        if (! $automation->tag) {
            return [AutomationRunStatus::Failed, 'Tag-nya sudah dihapus.'];
        }

        if (! $contact) {
            return [AutomationRunStatus::Skipped, 'Deal ini tidak punya kontak.'];
        }

        $contact->tags()->syncWithoutDetaching([$automation->tag_id]);

        return [AutomationRunStatus::Done, "{$contact->name} diberi tag {$automation->tag->name}"];
    }

    /**
     * Penerima yang masih menjadi anggota. Tanpa penanggung jawab, jatuh ke admin supaya tidak hilang.
     *
     * @return Collection<int, User>
     */
    private static function recipients(Automation $automation, Deal|Contact $subject): Collection
    {
        $members = app(CurrentWorkspace::class)->get()->users()->with('workspaces')->orderBy('memberships.id')->get();

        $found = match ($automation->recipient) {
            AutomationRecipient::Managers => $members->filter(fn (User $user): bool => Role::from($user->pivot->role)->managesAllRecords()),
            AutomationRecipient::Member => $members->where('id', $automation->user_id),
            default => $members->where('id', $subject->owner_id),
        };

        return $found->isEmpty() ? $members->where('pivot.role', Role::Admin->value)->take(1)->values() : $found->values();
    }
}
