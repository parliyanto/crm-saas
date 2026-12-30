{!! $reminderUntil ? "Undangan Anda ke {$workspaceName} masih menunggu. Anda akan bergabung" : "{$inviterName} mengundang Anda bergabung ke {$workspaceName}" !!} sebagai {!! $role !!}.
@if ($inviterEmail)
Diundang oleh {!! $reminderUntil ? "{$inviterName} ({$inviterEmail})" : $inviterEmail !!}.
@endif
@if ($personalMessage)

"{!! $personalMessage !!}"
@endif

Terima undangan:
{!! $url !!}

Undangan ini berlaku {!! $reminderUntil ? "sampai {$reminderUntil}" : "{$validDays} hari" !!} dan hanya untuk email Anda, jadi jangan diteruskan. Abaikan email ini kalau Anda tidak mengenal pengirimnya.
