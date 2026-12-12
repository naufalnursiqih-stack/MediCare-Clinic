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

    'treadmill_min_age' => (int) env('TREADMILL_MIN_AGE', 40),

    /*
    |--------------------------------------------------------------------------
    | Pelayanan Umum
    |--------------------------------------------------------------------------
    |
    | Tarif konsultasi dokter Poli Umum, dibayar langsung oleh pasien
    | (tidak masuk invoice perusahaan). Dicetak pada slip antrean.
    |
    */

    'general_consultation_fee' => (float) env('GENERAL_CONSULTATION_FEE', 75000),

    /*
    |--------------------------------------------------------------------------
    | Antrean Dinamis
    |--------------------------------------------------------------------------
    |
    | call_reserve_minutes: pasien yang dipanggil dicadangkan untuk unit itu sekian menit.
    |   Bila tidak datang, pasien dilepas dan dipindah ke akhir antrean unit tersebut.
    | treadmill_recovery_minutes: jeda pemulihan setelah treadmill sebelum dipanggil unit lain.
    | treadmill_alert_systolic / _diastolic: tekanan darah (dari FO) yang memunculkan peringatan
    |   saat petugas treadmill memanggil pasien. Ambang ditentukan dokter klinik.
    | duration_minutes: perkiraan lama pemeriksaan per unit (untuk perkiraan waktu tunggu).
    |
    */

    'call_reserve_minutes' => (int) env('CALL_RESERVE_MINUTES', 5),

    'treadmill_recovery_minutes' => (int) env('TREADMILL_RECOVERY_MINUTES', 10),

    'treadmill_alert_systolic' => (int) env('TREADMILL_ALERT_SYSTOLIC', 180),

    'treadmill_alert_diastolic' => (int) env('TREADMILL_ALERT_DIASTOLIC', 110),

    'duration_minutes' => [
        'FIS' => 10,
        'MTA' => 5,
        'LAB' => 3,
        'RAD' => 5,
        'SPR' => 5,
        'AUD' => 10,
        'EKG' => 5,
        'TRD' => 15,
    ],

    /*
    | Layar TV antrean: kunci opsional di alamat (/layar-antrean?kunci=...). Kosong = tanpa kunci.
    */
    'display_key' => env('QUEUE_DISPLAY_KEY', ''),

    /*
    | Pemetaan kode unit Penunjang Medis (backend MEIDAC: category.unit.code) ke stasiun MCU.
    | Kode yang tidak ada di sini dikenali dari nama unit/kategori/pemeriksaan.
    | Stasiun: LAB, RAD, SPR, AUD, EKG, TRD, MTA.
    */
    'unit_codes' => [
        'LAB' => 'LAB',
        'RAD' => 'RAD',
        'SPR' => 'SPR',
        'AUD' => 'AUD',
        'EKG' => 'EKG',
        'TRD' => 'TRD',
        'MTA' => 'MTA',
    ],

];
