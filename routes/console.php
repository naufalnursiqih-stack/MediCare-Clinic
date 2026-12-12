<?php

use App\Services\Clinic\DataCleanup;
use App\Services\Clinic\VisitConsents;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
| Kunjungan portal yang belum disubmit Front Office sampai tengah malam menjadi Kedaluwarsa.
| Server sendiri: jalankan `php artisan schedule:run` tiap menit (cron).
| Vercel: dipanggil Vercel Cron lewat /cron/kunjungan-kedaluwarsa (lihat vercel.json).
*/
Artisan::command('kunjungan:kedaluwarsa', function (VisitConsents $consents) {
    $count = $consents->expireOverdue();
    $this->info("{$count} kunjungan ditandai kedaluwarsa.");
})->purpose('Tandai kunjungan portal yang belum disubmit Front Office sebelum hari ini sebagai Kedaluwarsa');

Schedule::command('kunjungan:kedaluwarsa')->dailyAt('00:01');

/*
| Pembersihan total data uji sebelum klinik mulai beroperasi: semua kunjungan, hasil penunjang,
| consent, sertifikat, kwitansi, invoice, foto, dan penomoran di aplikasi ini dikosongkan.
| Data di backend MEIDAC (pasien, perusahaan, paket) dan pengaturan (Master Consent, harga) tidak tersentuh.
| Wajib mengetik BERSIHKAN; di production juga wajib --izinkan-produksi.
*/
Artisan::command('meidac:bersihkan-data-uji {--izinkan-produksi : Izinkan dijalankan di APP_ENV=production}', function (DataCleanup $cleanup) {
    if (app()->isProduction() && ! $this->option('izinkan-produksi')) {
        $this->error('Ini lingkungan production. Tambahkan --izinkan-produksi bila benar-benar ingin mengosongkan data.');

        return 1;
    }

    $this->warn('Semua kunjungan, hasil pemeriksaan, consent, sertifikat, kwitansi, invoice, dan penomoran di aplikasi ini akan DIHAPUS PERMANEN.');

    if ($this->ask('Ketik BERSIHKAN untuk melanjutkan') !== 'BERSIHKAN') {
        $this->info('Dibatalkan. Tidak ada data yang dihapus.');

        return 0;
    }

    foreach ($cleanup->wipeAll() as $table => $count) {
        $this->line(sprintf('  %-26s %d baris', $table, $count));
    }

    $this->info('Selesai. Data uji sudah dikosongkan.');
    $this->line('Data pasien (master) tetap di backend MEIDAC; pasien uji yang ingin disembunyikan pindahkan ke Sampah Pasien.');

    return 0;
})->purpose('Kosongkan semua data uji (kunjungan & transaksi) sebelum klinik mulai beroperasi');
