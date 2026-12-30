{!! $inviterName !!} mengundang Anda bergabung ke {!! $workspaceName !!} sebagai {!! $role !!}.
@if ($inviterEmail)
Diundang oleh {!! $inviterEmail !!}.
@endif
@if ($personalMessage)

"{!! $personalMessage !!}"
@endif

Terima undangan:
{!! $url !!}

Undangan ini berlaku {{ $validDays }} hari dan hanya untuk email Anda, jadi jangan diteruskan. Abaikan email ini kalau Anda tidak mengenal pengirimnya.
