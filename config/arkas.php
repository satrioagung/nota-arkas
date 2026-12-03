<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Kunci Dekripsi Database ARKAS (SQLCipher)
    |--------------------------------------------------------------------------
    |
    | Digunakan secara otomatis hanya apabila file .db/.sqlite yang diunggah
    | terdeteksi terenkripsi (bukan SQLite plaintext standar).
    |
    */
    'decryption_key' => env('ARKAS_DB_KEY', 'K3md1kbudRIS3n4yan'),

    'cipher_legacy' => (int) env('ARKAS_CIPHER_LEGACY', 4),

    'sqlcipher_binary' => env('ARKAS_SQLCIPHER_BIN'),
];
