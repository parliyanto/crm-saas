{{-- Gaya ditulis langsung di tiap elemen dan tata letaknya tabel, karena Gmail dan Outlook membuang <style>. --}}
@php($font = "font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;")
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Undangan ke {{ $workspaceName }}</title>
</head>
<body style="margin: 0; padding: 0; background: #f4f6f8;">
<div style="display: none; max-height: 0; overflow: hidden;">Terima undangannya untuk mulai bekerja bersama tim {{ $workspaceName }}.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background: #f4f6f8;">
    <tr>
        <td align="center" style="padding: 32px 16px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 520px;">
                <tr>
                    <td style="{{ $font }} padding: 0 4px 16px; font-size: 18px; font-weight: 700; color: #0f766e;">{{ config('app.name') }}</td>
                </tr>
                <tr>
                    <td align="center" style="{{ $font }} padding: 40px 32px; background: #ffffff; border: 1px solid #dfe5e9; border-radius: 12px; color: #1b2429;">
                        <table role="presentation" cellpadding="0" cellspacing="0">
                            <tr>
                                <td align="center" width="56" height="56" style="{{ $font }} width: 56px; height: 56px; border-radius: 28px; background: #134e4a; color: #ffffff; font-size: 20px; font-weight: 600;">{{ $initials }}</td>
                            </tr>
                        </table>
                        <h1 style="{{ $font }} margin: 20px 0 8px; font-size: 22px; line-height: 1.35; font-weight: 700; word-break: break-word;">{{ $reminderUntil ? "Undangan Anda ke {$workspaceName} masih menunggu" : "{$inviterName} mengundang Anda bergabung ke {$workspaceName}" }}</h1>
                        <p style="margin: 0 0 24px; font-size: 15px; line-height: 1.6; color: #5b6770; word-break: break-word;">Anda akan bergabung sebagai <strong style="color: #1b2429;">{{ $role }}</strong>.@if ($inviterEmail) Diundang oleh {{ $reminderUntil ? "{$inviterName} ({$inviterEmail})" : $inviterEmail }}.@endif</p>
                        @if ($personalMessage)
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 0 0 24px;">
                                <tr>
                                    <td align="left" style="{{ $font }} padding: 14px 16px; background: #f0fdfa; border-left: 4px solid #0f766e; font-size: 15px; line-height: 1.6; word-break: break-word;">{!! nl2br(e($personalMessage)) !!}</td>
                                </tr>
                            </table>
                        @endif
                        <table role="presentation" cellpadding="0" cellspacing="0">
                            <tr>
                                <td align="center" style="border-radius: 8px; background: #0f766e;">
                                    <a href="{{ $url }}" style="{{ $font }} display: inline-block; padding: 14px 32px; font-size: 16px; font-weight: 600; color: #ffffff; text-decoration: none; border-radius: 8px;">Terima undangan</a>
                                </td>
                            </tr>
                        </table>
                        <p style="margin: 24px 0 0; font-size: 13px; line-height: 1.6; color: #5b6770;">Undangan ini berlaku {{ $reminderUntil ? "sampai {$reminderUntil}" : "{$validDays} hari" }} dan hanya untuk email Anda, jadi jangan diteruskan.</p>
                    </td>
                </tr>
                <tr>
                    <td style="{{ $font }} padding: 20px 4px 0; font-size: 12px; line-height: 1.6; color: #5b6770; word-break: break-all;">
                        Tombolnya tidak bisa ditekan? Buka alamat ini di browser:<br>
                        <a href="{{ $url }}" style="color: #0f766e;">{{ $url }}</a>
                    </td>
                </tr>
                <tr>
                    <td style="{{ $font }} padding: 12px 4px 0; font-size: 12px; line-height: 1.6; color: #5b6770;">Tidak mengenal pengirimnya? Abaikan saja email ini. Tidak ada yang berubah kalau undangannya tidak diterima.</td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
