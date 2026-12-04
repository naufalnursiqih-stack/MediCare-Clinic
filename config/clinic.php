<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tambahan Treadmill
    |--------------------------------------------------------------------------
    |
    | Treadmill ditawarkan sebagai tambahan paket MCU dengan harga tetap.
    | Saat registrasi, pilihan ini otomatis dicentang untuk peserta berumur
    | `treadmill_min_age` tahun ke atas (petugas tetap bisa mengubahnya).
    |
    */

    'treadmill_price' => (float) env('TREADMILL_PRICE', 500000),

    'treadmill_min_age' => (int) env('TREADMILL_MIN_AGE', 30),

];
