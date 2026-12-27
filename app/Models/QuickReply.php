<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** Jawaban chat yang sering dipakai. Dipakai semua anggota, diatur manajer dan admin. */
class QuickReply extends Model
{
    use BelongsToWorkspace;

    /** Di bawah batas pesan WhatsApp, supaya tetap muat setelah nama diisikan. */
    public const MAX_LENGTH = 3500;

    public const PLACEHOLDERS = ['nama', 'saya'];

    protected $fillable = ['title', 'body'];

    public function render(Chat $chat, User $sender): string
    {
        return strtr($this->body, ['{nama}' => $chat->name(), '{saya}' => $sender->name]);
    }

    /** @return list<string> isian yang salah tulis, misalnya "{namaa}" */
    public static function unknownPlaceholders(string $body): array
    {
        preg_match_all('/\{\s*(\w+)\s*\}/u', $body, $matches, PREG_SET_ORDER);

        return array_values(array_unique(array_column(
            array_filter($matches, fn (array $match): bool => ! in_array($match[0], array_map(fn (string $name): string => "{{$name}}", self::PLACEHOLDERS), true)),
            0,
        )));
    }
}
