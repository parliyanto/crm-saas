<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AutomationTrigger: string implements HasLabel
{
    case DealStage = 'deal_stage';
    case DealStale = 'deal_stale';
    case ContactCreated = 'contact_created';
    case QuoteSent = 'quote_sent';
    case QuoteAccepted = 'quote_accepted';
    case QuoteRejected = 'quote_rejected';

    public function getLabel(): string
    {
        return match ($this) {
            self::DealStage => 'Deal masuk ke suatu tahap',
            self::DealStale => 'Deal tidak pindah tahap selama beberapa hari',
            self::ContactCreated => 'Ada kontak baru',
            self::QuoteSent => 'Penawaran dikirim',
            self::QuoteAccepted => 'Penawaran disetujui',
            self::QuoteRejected => 'Penawaran ditolak',
        };
    }

    public static function forQuote(QuoteStatus $status): ?self
    {
        return match ($status) {
            QuoteStatus::Sent => self::QuoteSent,
            QuoteStatus::Accepted => self::QuoteAccepted,
            QuoteStatus::Rejected => self::QuoteRejected,
            default => null,
        };
    }

    public function isAboutDeal(): bool
    {
        return $this !== self::ContactCreated;
    }

    /** @return list<AutomationAction> */
    public function actions(): array
    {
        return match ($this) {
            // Pindah tahap tidak boleh memicu pindah tahap lagi, supaya aturan tidak berputar tanpa henti.
            self::DealStage, self::ContactCreated => [AutomationAction::FollowUp, AutomationAction::Notify, AutomationAction::AddTag],
            default => AutomationAction::cases(),
        };
    }
}
