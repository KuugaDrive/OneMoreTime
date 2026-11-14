<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Batas Ukuran File PDF (dalam Kilobytes)
    |--------------------------------------------------------------------------
    */
    'max_kb' => (int) env('EKSTRAKSI_MAX_KB', 2048),

    /*
    |--------------------------------------------------------------------------
    | Batas Waktu Eksekusi Parsing (Detik)
    |--------------------------------------------------------------------------
    */
    'timeout' => (int) env('EKSTRAKSI_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | Masa Berlaku Token Sesi Ekstraksi Admin (Menit)
    |--------------------------------------------------------------------------
    */
    'token_ttl_menit' => (int) env('EKSTRAKSI_TOKEN_TTL_MENIT', 30),

    /*
    |--------------------------------------------------------------------------
    | Driver / Pustaka Parser PDF yang Didukung
    |--------------------------------------------------------------------------
    */
    'library' => 'smalot/pdfparser',

    'allowed_mimes' => ['pdf'],
    'allowed_mime_types' => ['application/pdf', 'application/x-pdf'],
];
