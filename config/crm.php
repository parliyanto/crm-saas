<?php

return [
    // Zona waktu untuk tanggal yang dilihat pengguna. Database tetap memakai UTC.
    'timezone' => env('CRM_TIMEZONE', 'Asia/Jakarta'),

    // Wajib verifikasi email sebelum bisa masuk. Biarkan true di production.
    'verify_email' => (bool) env('CRM_VERIFY_EMAIL', true),

    // Pemilik CRM wajib memakai verifikasi dua langkah. Biarkan true di production.
    'owner_2fa' => (bool) env('CRM_OWNER_2FA', true),

    // Masa coba untuk perusahaan yang baru mendaftar.
    'trial_days' => (int) env('CRM_TRIAL_DAYS', 14),

    // Kelonggaran setelah jatuh tempo sebelum akses pelanggan berbayar ditutup.
    'grace_days' => (int) env('CRM_GRACE_DAYS', 3),

    // Cara membayar, tampil di halaman Langganan. Contoh: "Transfer ke BCA 123456 a.n. Budi, lalu kirim buktinya."
    'payment_info' => env('CRM_PAYMENT_INFO'),

    // Tampil di halaman perusahaan yang dinonaktifkan. Contoh: "WhatsApp 0812-3456-7890".
    'support_contact' => env('CRM_SUPPORT_CONTACT'),

    // Pihak yang menjual CRM ini. Tampil di halaman depan, ketentuan layanan, dan kebijakan privasi.
    'business' => [
        'name' => env('CRM_BUSINESS_NAME'),
        'address' => env('CRM_BUSINESS_ADDRESS'),
        'email' => env('CRM_BUSINESS_EMAIL'),
    ],

    // Email Anda. Menerima kabar kalau ada kesalahan di server atau perusahaan baru yang mendaftar.
    'alert_email' => env('CRM_ALERT_EMAIL'),

    // Panggilan API per menit untuk satu kunci.
    'api_per_minute' => (int) env('CRM_API_PER_MINUTE', 120),

    // Pembayaran online. Kosong berarti tidak ditawarkan. Kunci sandbox tidak dipakai di APP_ENV=production.
    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'production' => (bool) env('MIDTRANS_PRODUCTION', false),
    ],
];
