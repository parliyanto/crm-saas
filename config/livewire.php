<?php

return [
    'temporary_file_upload' => [
        // Batas unggahan terbesar di seluruh CRM, dalam KB. Tiap fitur punya batas sendiri yang lebih ketat.
        // Kalau diubah, sesuaikan juga upload_max_filesize di deploy/php-crm.conf.
        'rules' => ['required', 'file', 'max:16384'],
    ],
];
