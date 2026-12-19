# MEIDAC — Portal Pasien & CMS Klinik Klinika Medika Utama

**MEIDAC** (*Medical Integration for Digital Administration and Care*) adalah aplikasi web untuk Klinik Klinika Medika Utama. Isinya dua bagian:

- **Portal Pasien**: pasien mendaftar, login, memilih tujuan kunjungan (**Medical Check Up** atau **Pelayanan Umum**), mengisi persetujuan dengan tanda tangan digital, lalu mendapat nomor antrean. Di halaman antrean, pasien bisa melihat hasil antropometri yang diisi Front Office secara langsung (realtime).
- **CMS Petugas** (`/cms`), dibagi per role:
  - **Super User**: data master (pasien, perusahaan mitra, paket MCU, item pemeriksaan).
  - **Front Office**: registrasi pasien MCU & Pelayanan Umum, antropometri, antrean dan routing stasiun, rombongan perusahaan, billing perusahaan & billing pasien (kwitansi), jadwal kontrol.
  - **Poli MCU**: anamnesa dan pemeriksaan fisik, monitoring stasiun, resume, dan Fit to Work.
  - **Poli Umum** (dokter yang sama dengan Poli MCU): pemeriksaan pasien Pelayanan Umum, yaitu anamnesis, pemeriksaan, diagnosis, tindakan & resep.
  - **Finance Klinik**: harga & tarif, riwayat perubahan harga, piutang perusahaan, laporan pendapatan.
  - **Nakes unit penunjang** dan **dokter pembaca** (per `unitCode`): isi hasil, unggah file, dan baca hasil Visus, Lab, Rontgen, Spirometri, Audiometri, EKG, Treadmill.

Data utama (pasien, perusahaan, paket MCU, pemeriksaan, akun) **disimpan di backend MEIDAC API Fase 1** yang terpisah. Aplikasi ini memanggil API tersebut dari sisi server Laravel.

---

## Daftar Isi

0. [Pembaruan 10 Desember 2026 — Hasil Audit & Diskusi](#pembaruan-10-desember-2026--hasil-audit--diskusi)
0. [Pembaruan 6–9 Desember 2026 — Unit Penunjang, Billing Pasien & Finance](#pembaruan-69-desember-2026--unit-penunjang-billing-pasien--finance)
0. [Pembaruan 5 Desember 2026 — Pelayanan Umum](#pembaruan-5-desember-2026--pelayanan-umum)
0. [Pembaruan 4 Desember 2026](#pembaruan-4-desember-2026)
1. [Teknologi](#teknologi)
2. [Kebutuhan Sistem](#kebutuhan-sistem)
3. [Setup Cepat](#setup-cepat)
4. [Setup Langkah demi Langkah](#setup-langkah-demi-langkah)
5. [Menjalankan Aplikasi](#menjalankan-aplikasi)
6. [Konfigurasi `.env`](#konfigurasi-env)
7. [Akun untuk Login](#akun-untuk-login)
8. [Daftar Halaman](#daftar-halaman)
9. [Struktur Folder](#struktur-folder)
10. [Testing](#testing)
11. [Catatan Penting](#catatan-penting)
12. [Troubleshooting](#troubleshooting)
13. [Deploy ke Vercel](#deploy-ke-vercel)

---

## Pembaruan 10 Desember 2026 — Hasil Audit & Diskusi

Penerapan keputusan diskusi audit (dokumen "Audit MEIDAC — Keputusan A1 & Diskusi A2"). Dikerjakan bertahap; setiap tahap satu commit.

**Wajib setelah menarik perubahan:** `composer install`, `php artisan migrate`, `npm install` (paket baru `qrcode.react`; `package-lock.json` perlu diperbarui), `npm run build`, lalu `php artisan test`.

### Tahap 1 — Perbaikan bug & keamanan
- Membuka halaman pemeriksaan (Poli MCU/Poli Umum) tidak lagi mengubah data; pemeriksaan dimulai dengan tombol **Mulai periksa**. Monitoring stasiun hanya untuk memantau.
- Sertifikat tanpa masa berlaku (klinik tidak menetapkan; kewenangan perusahaan). Laboratorium 1 role (analis), Ishihara diisi dokter saat pemeriksaan fisik, hasil Visus otomatis masuk ke form dokter.
- Penomoran terkunci (`document_counters`): antrean, kwitansi `KW/KMU/…`, invoice `INV/KMU/…`, sertifikat `MCU/KMU/…`. Pratinjau invoice tidak memakai nomor.
- Cegah klik ganda (pendaftaran FO, resume). ID di URL divalidasi (UUID/angka). Cache API hanya untuk data master; sesi dicek ulang ke backend tiap 5 menit (akun nonaktif langsung keluar). Foto & tanda tangan divalidasi dan dikecilkan.

### Tahap 2 — Consent & status kunjungan
- **Master Consent** berversi (Super User, menu Master Consent). MCU wajib setuju semua dokumen; Pelayanan Umum memakai dokumen umum + pelepasan informasi. Hasil diserahkan ke perusahaan.
- Tombol pasien **Saya belum setuju / ada pertanyaan** → FO menjelaskan, lalu tanda tangan di layar FO, kembalikan ke HP pasien, atau batalkan.
- Status baru: Perlu penjelasan consent, Dibatalkan, Kedaluwarsa (kunjungan portal yang tidak disubmit FO sampai tengah malam; Vercel Cron `/cron/kunjungan-kedaluwarsa` dengan `CRON_SECRET`, cadangan `php artisan kunjungan:kedaluwarsa`).

### Tahap 3 — Antrean dinamis
- **Nomor antrean saat tiba.** Nomor diberikan saat pasien tiba di klinik, bukan saat mengisi consent:
  - Pasien memindai **QR kedatangan harian** di meja FO, lalu menekan **Saya sudah tiba di klinik**. QR ada di Pendaftaran → QR kedatangan hari ini, dan berganti setiap hari.
  - FO bisa menekan **Tandai hadir** untuk pasien tanpa HP.
  - Consent yang ditandatangani di meja FO langsung memberi nomor.
- **Alur di unit: Panggil → Mulai.**
  - Pasien yang dipanggil dicadangkan 5 menit (`CALL_RESERVE_MINUTES`). Selama itu unit lain tidak bisa memanggilnya.
  - **Tidak hadir** memindahkan pasien ke akhir antrean.
  - **Panggil berikutnya** memilih pasien yang sedang tidak di unit lain, dengan mendahulukan yang datang lebih awal.
- **Aturan urutan:**
  - Sampel lab diambil lebih dulu.
  - Ada jeda pemulihan 10 menit setelah treadmill.
  - Treadmill didahulukan bila alatnya kosong.
  - Petugas treadmill melihat peringatan bila tekanan darah tinggi.
- **Tidak dilakukan.** Pemeriksaan yang tidak bisa dikerjakan dicatat dengan alasan dan rencana (susulan / rujukan / tidak ada).
  - Selama hasil susulan/rujukan belum diisi unit, resume dan sertifikat bertanda **DRAF**.
  - Hasil susulan tetap muncul di dasbor unit walau beda hari.
- **Layar TV ruang tunggu** `/layar-antrean`:
  - Menampilkan nomor saja, gaya papan bandara, dan diperbarui tiap 5 detik.
  - Panggilan diumumkan dengan suara setelah tombol "Aktifkan suara" ditekan.
  - Kunci opsional lewat `QUEUE_DISPLAY_KEY`.
- **HP pasien** menampilkan banner "Anda dipanggil, silakan menuju …" disertai getar dan bunyi.
- **Database:** `patient_visits.arrived_at`; `visit_stations.called_at`, `requeued_at`, `not_performed_reason`, `follow_up_plan`. Status stasiun baru: `CALLED`, `NOT_PERFORMED`.

### Tahap 4 — Revisi hasil, penomoran & pemetaan unit
- **Revisi per unit dengan alasan.** Setiap unit hanya merevisi pemeriksaannya sendiri:
  - Nakes merevisi hasil/file. Hasil yang dibaca dokter dikirim ulang ke dokter pembaca.
  - Dokter pembaca merevisi bacaan.
  - Isi lama tersimpan di riwayat revisi.
- **Revisi setelah sertifikat terbit.** Kunjungan masuk daftar **Perlu ditinjau ulang** di Resume Poli MCU, dan titik merah muncul di menu Resume. Dokter Poli MCU lalu memilih salah satu:
  - **Kesimpulan tetap** — sertifikat tidak berubah.
  - **Terbitkan revisi sertifikat** — wajib alasan. Sertifikat lama berstatus **DICABUT** dan nomor baru bersufiks `-R1`, `-R2`, ….
- **Serah terima.** Ada penanda **Sudah diserahkan ke perusahaan** di halaman sertifikat. Bila sertifikat yang sudah diserahkan direvisi, muncul pengingat untuk mengirimkan revisinya.
- **Pemetaan unit dari paket.**
  - Rute stasiun ditentukan dari kode unit Penunjang Medis di backend (`config/clinic.php` → `unit_codes`). Bila kode belum dipetakan, rute ditentukan dari nama unit/kategori.
  - Bila backend gagal atau isi paket tidak dikenali, **submit FO ditolak dengan pesan**. Rute cadangan diam-diam sudah dihapus.
- **Tensi ulang oleh dokter.** Dokter Poli MCU bisa mengukur ulang tensi; hasil dokter menjadi patokan resume, dan hasil FO tetap tersimpan sebagai pembanding.
- **Nomor dokumen.** No. Lab / No. Radiologi berformat `LAB-YYMMDD####` / `RAD-YYMMDD####` dan diberikan saat pemeriksaan dimulai.
  - Format No. RM `KMU-003572` dibuat di backend MEIDAC (oleh tim backend).
- **Database:**
  - Tabel baru `station_revisions` dan `certificate_histories`.
  - `patient_visits.review_requested_at` / `review_reason`.
  - `fit_to_work_results.revision` / `handed_over_at` / `handed_over_by`.
  - `mcu_examinations.fo_systolic` / `fo_diastolic` / `bp_rechecked_by`.
  - `visit_stations.document_number`.

### Belum dikerjakan (ditunda sesuai diskusi)
- MCU rombongan dengan link pendaftaran khusus.
- PDF laporan hasil MCU, penunjang, dan consent (tahap akhir; menunggu contoh PDF).
- Panduan pendaftaran SATUSEHAT setelah aplikasi final.

---

## Pembaruan 6–9 Desember 2026 — Unit Penunjang, Billing Pasien & Finance

Ringkasan perubahan sejak pembaruan 5 Desember sampai 9 Desember 2026. Semua sudah live di **https://meidac.vercel.app**.

### Alur kunjungan MCU sekarang

```
Front Office                 Poli MCU (dokter)          Unit penunjang (nakes → dokter pembaca)       Poli MCU
────────────                 ─────────────────          ───────────────────────────────────────       ────────
Registrasi + antropometri ─► Pemeriksaan fisik ───────► Nakes memanggil pasien, isi hasil/unggah file ─► Resume &
Pilih penanggung biaya        (nama dokter tercatat)     → dokter pembaca menilai (Lab, Rontgen, EKG,     Fit to Work
(perusahaan / bayar sendiri)                               Spiro, Audio, Treadmill). Visus selesai di nakes.
```

- Stasiun berikutnya **tidak dimulai otomatis**. Pasien menunggu sampai dipanggil nakes unit.
- Pasien yang **sedang diperiksa di satu unit tidak bisa dipanggil unit lain**. Di antrean unit lain tampil label "Sedang di …".

### Role & dasbor

| Role backend | Dasbor | Isi |
|---|---|---|
| `NURSE` + `unitCode` | `/cms/unit/nakes` | Antrean unit sendiri, panggil pasien, isi hasil / unggah foto-PDF, tombol **Simpan & panggil berikutnya** |
| `DOCTOR` + `unitCode` | `/cms/unit/baca` | Hasil dari nakes yang perlu dibaca, kesimpulan dokter & penanda (Normal / Perhatian / Kritis) |
| `FINANCE` | `/cms/finance` | Uang masuk, piutang, harga & tarif, laporan pendapatan |
| Semua role | Beranda masing-masing | Papan pasien hari ini + daftar kontrol; Monitoring Stasiun bisa dibuka semua role |

Satu akun = satu unit (`unitCode`). Super User bisa membuka semua unit.

### Perubahan per bagian

| Bagian | Perubahan |
|---|---|
| **Unit penunjang** | Form hasil per unit (Visus, Lab, Rontgen, Spirometri, Audiometri, EKG, Treadmill). File hasil wajib untuk unit yang dibaca dokter (kecuali Lab: lampiran opsional, letaknya di bawah form). File disimpan di database (Neon). Tes narkoba & malaria digabung ke stasiun **Laboratorium**. |
| **Monitoring Stasiun** | Kolom **Pemeriksaan Fisik** sebelum Visus: status pemeriksaan dokter Poli MCU + **nama dokter** yang memeriksa. Bisa dibuka semua role. |
| **Billing Pasien** (`/cms/front-office/billing/pasien`) | Tab *Bayar sendiri · belum dibayar*, *Bayar sendiri · lunas*, *Ditanggung perusahaan*, *Semua*. Terima pembayaran (Tunai, Debit, Transfer, QRIS) → kwitansi bernomor. Pasien yang terkait perusahaan punya tombol **Alihkan ke invoice perusahaan / Alihkan ke bayar sendiri** (MCU, Kontrol, Pelayanan Umum). Harga paket MCU ikut menyesuaikan. Tidak bisa dialihkan setelah dibayar atau masuk invoice. |
| **Pendaftaran FO** | Opsi **Bayar sendiri** untuk karyawan yang mengambil paket MCU pribadi (2 paket = 2 kunjungan terpisah). Tombol **Simpan & ukur berikutnya** di antropometri. |
| **Invoice perusahaan** | Tabel **Rincian pasien**: tanggal, nama, jenis (MCU / Kontrol / Pelayanan Umum), paket/tujuan, status treadmill, harga. Kunjungan Kontrol karyawan ikut ditagihkan. |
| **Paket MCU** | Pilihan **Paket untuk: Umum / Khusus [perusahaan]**. Paket khusus otomatis masuk kontrak perusahaan itu dan tidak tampil untuk perusahaan lain maupun pasien perorangan. Tanda *Paket umum/perorangan*, tambahan Treadmill per paket, Visus sebagai item checklist, **hapus paket** (diarsipkan). |
| **Pemeriksaan Poli MCU** | Visus jauh berisi isian **Kanan / Kiri / Kacamata**. Peringatan bila pasien sedang di unit lain. |
| **Kontrol pasien** | Jadwal kontrol dari beranda, check-in menjadi antrean `K-001`, pengingat kontrol besok. |
| **Finance** | Harga & tarif (paket, harga perusahaan, treadmill, tarif konsultasi) dengan alasan wajib, **Riwayat Perubahan Harga**, **Piutang** per umur, **Laporan Pendapatan** + unduh CSV. |
| **Sidebar** | Titik merah pada menu yang punya data baru sejak terakhir dibuka. |
| **Tampilan HP** | Header, kartu, tabel, form unit (kartu per item Lab), tombol kirim, dan daftar antrean dibuat lebih ringkas. |

### Perubahan database

Semua migrasi di bawah **sudah dijalankan di Neon**. Untuk database lokal cukup `php artisan migrate`.

| Migrasi | Isi |
|---|---|
| `2026_12_05_221808_merge_narcotics_and_malaria_stations_into_laboratory` | Stasiun narkoba & malaria digabung ke Laboratorium |
| `2026_12_05_225244_create_mcu_package_addons_table` | Pengaturan tambahan per paket (treadmill, visus) |
| `2026_12_05_225245_add_visus_to_patient_visits_table` | Visus per kunjungan |
| `2026_12_07_200304_create_archived_mcu_packages_table` | Paket yang dihapus dari CMS |
| `2026_12_07_210406_add_payment_to_patient_visits_table` | Pembayaran pasien & nomor kwitansi |
| `2026_12_08_165741_create_control_schedules_table` | Jadwal kontrol |
| `2026_12_08_172547_create_price_change_logs_table` | Riwayat perubahan harga |
| `2026_12_08_172548_create_clinic_settings_table` | Pengaturan klinik (tarif konsultasi) |
| `2026_12_08_204235_add_is_general_to_mcu_package_addons_table` | Tanda paket umum/perorangan |
| `2026_12_08_211130_add_unit_results_to_visit_stations_table` | Isian nakes & bacaan dokter per stasiun |
| `2026_12_08_211131_create_station_attachments_table` | File hasil unit (foto/PDF) |
| `2026_12_08_233601_add_is_self_pay_to_patient_visits_table` | Penanggung biaya pilihan petugas (`null` = bawaan jenis kunjungan) |
| `2026_12_08_233924_add_owner_company_to_mcu_package_addons_table` | Pemilik paket khusus perusahaan |

### Aturan penagihan

| Jenis kunjungan | Bawaan pasien tanpa perusahaan | Bawaan karyawan perusahaan | Bisa dialihkan |
|---|---|---|---|
| MCU | Bayar sendiri (harga umum) | Invoice perusahaan (harga kontrak) | ✔ |
| Kontrol | Bayar sendiri | Invoice perusahaan | ✔ |
| Pelayanan Umum | Bayar sendiri | Bayar sendiri | ✔ (ke invoice perusahaan) |

### File baru yang penting

| File | Fungsi |
|---|---|
| `app/Http/Controllers/Cms/Units/*` | Dasbor nakes, dokter pembaca, lampiran file |
| `app/Services/Mcu/UnitResultForms.php` | Isian, validasi & ringkasan hasil per unit |
| `app/Support/StaffAccess.php` | Pemetaan role + `unitCode` ke menu CMS |
| `app/Http/Controllers/Cms/FrontOffice/PatientBillingController.php` | Billing pasien, kwitansi, alih penanggung |
| `app/Http/Controllers/Cms/Finance/*` | Beranda Finance, harga, riwayat harga, piutang, laporan |
| `app/Services/Clinic/PatientBoard.php` | Papan pasien & kontrol di beranda semua role |
| `app/Http/Controllers/Cms/ControlScheduleController.php` | Jadwal & check-in kontrol |
| `tests/Feature/UnitDashboardTest.php`, `BillingDetailTest.php`, `FinanceTest.php` | Test alur unit, billing, finance |

### Status pengujian

- **143 test otomatis lulus**, TypeScript bersih, `npm run build` berhasil.
- Dicoba di browser lokal dengan API tiruan: monitoring (kolom Pemeriksaan Fisik + nama dokter), kunci pasien antar unit, simpan & panggil berikutnya, alih penanggung biaya (MCU & Pelayanan Umum), paket khusus perusahaan, dan tampilan HP (375 px).

---

## Pembaruan 5 Desember 2026 — Pelayanan Umum

**Pelayanan Umum sudah aktif.** Sebelumnya kartu ini tampil dengan label "Segera hadir". Sekarang pasien bisa memilihnya, dan alurnya berjalan dari portal sampai dokter.

### Alur kunjungan Pelayanan Umum

```
Pasien (portal)                     Front Office                         Poli Umum (dokter)
───────────────                     ────────────                         ──────────────────
Foto wajah (kamera)
  → Tujuan Kunjungan: Pelayanan Umum
  → Persetujuan Umum + tanda tangan
  → Halaman antrean (U-001) ◄─────── Verifikasi data pasien
     └ Antropometri realtime ◄──────── Keluhan utama (wajib)
     └ status "menunggu dokter"        Antropometri & tanda vital
                                       Tarif konsultasi (dibayar pasien)
                                       → Slip antrean (tanpa stasiun) ───► Anamnesis, pemeriksaan fisik,
                                                                           diagnosis, tindakan & resep
                                                                           → kunjungan selesai
```

### Perubahan per bagian

| Bagian | Perubahan |
|---|---|
| **Portal `/tujuan`** | Kartu *Pelayanan Umum* bisa dipilih. Nomor antrean terpisah dari MCU: `U-001`, `U-002`, dst. (MCU tetap `M-001`). |
| **Persetujuan** | Kunjungan Pelayanan Umum hanya meminta satu dokumen, **Persetujuan Umum (General Consent)** di `/consent/umum`. Dokumen MCU, HIV, dan narkoba tetap khusus kunjungan MCU. Server menolak dokumen yang tidak sesuai jenis kunjungan. |
| **Antrean pasien** | Teks status menyesuaikan Pelayanan Umum (menunggu dipanggil dokter, sedang diperiksa, selesai lalu bayar di Front Office). Antropometri tetap tampil realtime. |
| **Front Office: Pendaftaran** | Ada pilihan **Jenis kunjungan** (MCU / Pelayanan Umum) untuk pasien walk-in. Kunjungan dari portal mengikuti pilihan pasien. Pelayanan Umum: isi **keluhan utama** dan antropometri, tanpa paket MCU, dengan ringkasan tarif konsultasi. |
| **Front Office: Antrian & Routing** | Filter **Semua / MCU / Umum** beserta jumlahnya. Untuk kunjungan umum, kolom layanan menampilkan keluhan dan tarif, kolom progres menampilkan Poli Umum dan diagnosis. Tombol **Ukur** antropometri berlaku juga untuk kunjungan umum. |
| **Slip antrean** | Kunjungan umum menampilkan tujuan Poli Umum, keluhan, dan **tarif konsultasi**. |
| **Menu Poli Umum** (role DOCTOR) | Beranda `/cms/poli-umum` berisi antrean menunggu, selesai hari ini, dan jumlah yang belum diverifikasi FO. Halaman pemeriksaan `/cms/poli-umum/pemeriksaan/{id}` memuat anamnesis, pemeriksaan fisik, diagnosis (wajib), tindakan & edukasi, resep, catatan/rujukan, tanda vital dari FO, dan riwayat Poli Umum pasien. Setelah disimpan, kunjungan selesai dan pasien berikutnya otomatis dibuka. |
| **Beranda FO & Peta Role** | Statistik "Terdaftar hari ini" memisahkan MCU dan Pelayanan Umum. Unit Poli Umum di Peta Role berstatus *Tersedia*. |

### Keputusan bawaan (bisa diubah)

- **Tarif konsultasi** Rp75.000, diatur lewat `GENERAL_CONSULTATION_FEE` di `.env`. Tarif disimpan per kunjungan, jadi perubahan tarif tidak mengubah kunjungan lama.
- **Dibayar langsung oleh pasien.** Tarif tidak masuk invoice perusahaan (billing perusahaan tetap khusus MCU).
- **Dokter Poli Umum = akun DOCTOR yang sama** dengan Poli MCU. Backend belum punya role terpisah, jadi menu Poli Umum ditambahkan di sidebar dokter (dan Super User).

### Perubahan database

Dua migrasi baru. **Jalankan juga di Neon sebelum deploy.**

| Migrasi | Isi |
|---|---|
| `2026_12_05_202107_add_consultation_fee_to_patient_visits_table` | Kolom `consultation_fee` di `patient_visits` |
| `2026_12_05_202108_create_general_consultations_table` | Tabel `general_consultations` (hasil pemeriksaan dokter Poli Umum) |

### File baru yang penting

| File | Fungsi |
|---|---|
| `app/Http/Controllers/Cms/PoliUmum/HomeController.php` | Beranda & antrean Poli Umum |
| `app/Http/Controllers/Cms/PoliUmum/ConsultationController.php` | Pemeriksaan dokter Poli Umum |
| `app/Models/GeneralConsultation.php` | Hasil pemeriksaan Poli Umum |
| `resources/js/pages/cms/poli-umum/home.tsx`, `consultation.tsx` | Halaman Poli Umum |
| `tests/Feature/GeneralServiceTest.php` | 10 test alur Pelayanan Umum |

### Status pengujian

- 84 test otomatis lulus, TypeScript bersih, `npm run build` berhasil.
- Dicoba di browser dengan API tiruan: portal pilih Pelayanan Umum → persetujuan umum → `U-001` → verifikasi FO (keluhan + antropometri, slip dengan tarif) → filter antrean Umum → antropometri tampil realtime di halaman pasien → dokter Poli Umum menyimpan diagnosis & resep → kunjungan selesai. Tidak ada error server maupun error console.

---

## Pembaruan 4 Desember 2026

Ringkasan perubahan hari ini, mengikuti daftar permintaan 12 poin. Poin 11 (audit log) ditunda.

### Alur kunjungan MCU sekarang

```
Pasien (portal)                     Front Office                         Poli MCU
───────────────                     ────────────                         ────────
Foto wajah (kamera)
  → Tujuan Kunjungan (MCU)
  → Persetujuan + tanda tangan
  → Halaman antrean (M-001) ◄─────── Verifikasi data pasien (terisi otomatis)
     └ kartu Antropometri ◄──realtime── Foto pasien (cadangan bila belum ada)
                                       Antropometri & tanda vital (wajib)
                                       Paket MCU + tambahan Treadmill
                                       → Slip antrean + rute stasiun ─────► Anamnesa & Pemeriksaan Fisik
                                                                           → Stasiun (Lab, Rontgen, Audio, EKG, Treadmill)
                                                                           → Resume & Fit to Work → Sertifikat
```

### Perubahan per bagian

| No | Perubahan | Di mana |
|---|---|---|
| 1 | **Foto wajah lewat kamera di portal pasien**, sebagai langkah 1 di halaman *Tujuan Kunjungan* sebelum memilih tujuan. Foto diambil ulang setiap kunjungan, dan pilihan tujuan baru terbuka setelah berfoto hari ini. Bila perangkat tidak punya kamera, pasien bisa lanjut tanpa foto lalu foto diambil Front Office. Di Profil foto hanya ditampilkan. Foto tampil di verifikasi Front Office dan halaman pemeriksaan dokter, dan disimpan di database (tabel `patient_photos`) karena disk Vercel tidak permanen. | `/tujuan`, `/cms/front-office/pendaftaran` |
| 2 | **Verifikasi kunjungan portal terisi otomatis.** Nama, NIK, HP, alamat, dan jabatan diambil dari master pasien dan bisa dikoreksi. Hanya data yang berubah yang dikirim ke backend. | Pendaftaran Front Office |
| 3 | **Tambahan Treadmill** dengan harga jelas (default Rp500.000). Otomatis dicentang untuk peserta berumur 40 tahun ke atas. Tidak dikenai biaya bila paket sudah berisi treadmill. Harga ikut tampil di slip, total, dan invoice perusahaan. | Pendaftaran, slip, billing |
| 4 | **Kode paket MCU otomatis** melanjutkan pola kode yang ada (mis. `KMU-012` → `KMU-013`). Kode yang sudah dipakai ditandai dan ditolak saat disimpan. | `/cms/mcu-packages/create` |
| 5 | **Jenis kunjungan disederhanakan.** Pasien memilih tujuan di halaman *Tujuan Kunjungan*. *Pelayanan Umum* tetap tampil dengan label "Segera hadir", dan sistem saat ini memproses MCU. Pilihan jenis kunjungan di Front Office dihapus. *(Diperbarui 5 Desember: Pelayanan Umum sudah aktif.)* | `/tujuan`, Front Office |
| 6 | **Redirect lebih aman.** Lihat [Redirect & fallback](#redirect--fallback). | Seluruh aplikasi |
| 7 | **Antropometri pindah ke Front Office** dan diisi saat registrasi (tinggi, berat, tensi wajib; lingkar perut, nadi, napas, suhu opsional). Tinggi badan diambil dari MCU sebelumnya bila ada. Peserta rombongan yang belum diukur diberi tombol **Ukur** di menu Antrean. | Pendaftaran, `/cms/front-office/antrian` |
| 8 | **Pembagian pemeriksaan:** antropometri & tanda vital di Front Office, hasil per stasiun di Monitoring Stasiun, anamnesa & pemeriksaan fisik di dokter Poli MCU. | — |
| 9–10 | **Form Poli MCU mengikuti form lama.** Isinya *A. Anamnesa* (keluhan, riwayat penyakit, kebiasaan, anamnesa okupasi) dan *B. Pemeriksaan Fisik* (umum s.d. refleks, odontogram, catatan lain, tanggal kontrol). Tiap item diberi label **Wajib** atau **Opsional**. Item wajib otomatis bernilai normal, jadi dokter cukup mengubah yang tidak normal. Temuan tidak normal otomatis masuk ke resume. | `/cms/poli-mcu/pemeriksaan` |
| 12 | **Checkbox dirapikan.** Checkbox grup/"Semua normal" hanya muncul bila grup berisi 2 item atau lebih. Tombol dobel di antrean dihapus. | Paket MCU, Poli MCU |

### Tambahan dari hasil pengujian menyeluruh

- **Halaman antrean pasien menampilkan status sebenarnya:** menunggu registrasi, sudah terdaftar, sedang diperiksa, atau selesai.
- **Antropometri realtime di halaman antrean pasien.** Halaman memuat ulang data antropometri dan status setiap 5 detik tanpa refresh, lengkap dengan IMT, obesitas sentral, dan kategori tekanan darah.
- **Pasien walk-in** (didaftarkan langsung di Front Office) tidak diminta mengisi persetujuan portal lagi dan langsung melihat antreannya.
- **Tidak ada nomor antrean ganda.** Check-in rombongan memakai kunjungan hari ini bila peserta sudah terdaftar. Bila peserta masih menunggu verifikasi portal, petugas diarahkan ke menu Pendaftaran.
- **Pesan gagal check-in rombongan** kini tampil di atas daftar peserta.
- **Unduh OpenAPI** menampilkan halaman error yang rapi bila dokumen backend tidak tersedia, bukan error 500.
- **Perbaikan untuk PostgreSQL (Neon):** nomor antrean tidak lagi memakai `MAX() ... FOR UPDATE` yang ditolak PostgreSQL.

### Redirect & fallback

| Kejadian | Hasil |
|---|---|
| Membuka halaman tanpa login | Diarahkan ke login. Setelah login, kembali ke halaman tadi |
| Halaman tadi bukan hak role petugas / beda area (portal vs CMS) | Diarahkan ke beranda role, bukan halaman error |
| Sesi backend habis saat membuka halaman | Logout otomatis. Setelah login ulang, kembali ke halaman yang sama |
| Form dikirim saat sesi sudah habis | Setelah login, ke beranda (form tidak dibuka ulang) |
| Halaman terlalu lama dibuka (error 419) | Kembali ke halaman tadi dengan pesan "Silakan ulangi lagi" |
| Link antrean/persetujuan tanpa kunjungan yang valid | Diarahkan ke `/tujuan`, yang meneruskan ke kunjungan hari ini bila ada |
| Error validasi tanpa halaman sebelumnya | Tetap di area yang sama (CMS tidak terlempar ke beranda portal) |

### Perubahan database

Tiga migrasi baru. Jalankan `php artisan migrate` di lokal, dan **jalankan juga di Neon sebelum deploy** (lihat [Deploy ke Vercel](#deploy-ke-vercel)).

| Migrasi | Isi |
|---|---|
| `2026_12_04_193507_add_structured_examination_to_mcu_examinations_table` | `measured_by`, `measured_at`, `anamnesis` (json), `physical_exam` (json), `odontogram` (json), `other_notes`, `control_date` |
| `2026_12_04_193509_add_treadmill_to_patient_visits_table` | `includes_treadmill`, `treadmill_price` |
| `2026_12_04_193510_create_patient_photos_table` | Tabel `patient_photos` (satu foto per pasien) |

### File baru yang penting

| File | Fungsi |
|---|---|
| `app/Services/Mcu/ExaminationForm.php` | Satu sumber daftar item anamnesa & pemeriksaan fisik (wajib/opsional, nilai normal, sisi kanan/kiri) |
| `app/Services/Mcu/Anthropometry.php` | Aturan, simpan, dan ringkasan antropometri |
| `app/Services/Mcu/PackageCodeGenerator.php` | Kode paket MCU otomatis |
| `app/Support/SafeRedirect.php` | Redirect dengan fallback per area dan role |
| `app/Http/Controllers/Cms/FrontOffice/AnthropometryController.php` | Halaman **Ukur** antropometri dari menu Antrean |
| `app/Http/Controllers/Cms/PatientPhotoController.php`, `app/Models/PatientPhoto.php` | Foto pasien |
| `config/clinic.php` | Harga & umur minimal treadmill |
| `resources/js/components/camera-capture.tsx` | Ambil foto lewat kamera |
| `resources/js/components/cms/anthropometry.tsx` | Isian & ringkasan antropometri (dipakai FO, dokter, dan pasien) |

### Status pengujian

- 74 test otomatis lulus (`php artisan test`), TypeScript bersih (`npx tsc --noEmit`).
- Semua halaman per role (Super User, Front Office, Poli MCU, pasien) dibuka tanpa error server maupun error di console browser.
- Alur lengkap dicoba: kunjungan portal → persetujuan → verifikasi FO → stasiun → resume → sertifikat, billing (invoice & lunas), dan rombongan (unggah CSV & check-in).
- Pengujian memakai **API tiruan** di lokal. Perlu dicoba sekali dengan akun asli backend (REGISTRATION dan DOCTOR). Fitur kamera perlu dicoba di perangkat yang punya kamera.

---

## Teknologi

| Bagian | Teknologi |
|---|---|
| Backend aplikasi | Laravel 13, PHP 8.3+ |
| Frontend | React 19 + TypeScript, Inertia.js v3 |
| Styling | Tailwind CSS v4 |
| Build tool | Vite 8 |
| Database lokal | SQLite (kunjungan, persetujuan, antrean, session, cache) |
| Data utama | MEIDAC Backend API Fase 1 (`https://meidac.ftr-lab.web.id`) |
| Data wilayah | API Wilayah Indonesia (`emsifa.com`), dipanggil dari browser |

## Kebutuhan Sistem

Pastikan perintah berikut berjalan di terminal:

```powershell
php -v        # PHP 8.3 atau lebih baru
composer -V   # Composer 2
node -v       # Node.js 20.19+ atau 22+
npm -v
git --version
```

Ekstensi PHP yang dibutuhkan: `pdo_sqlite`, `sqlite3`, `mbstring`, `openssl`, `curl`, `fileinfo`. Semuanya sudah tersedia bila memakai **Laragon**.

> Pengguna Windows disarankan memakai [Laragon](https://laragon.org), karena PHP, Composer, Node.js, dan web server sudah tersedia di dalamnya.

---

## Setup Cepat

```powershell
git clone https://github.com/meidac-project/Meidac-v0.1.git meidac
cd meidac
New-Item -ItemType File database/database.sqlite
composer run setup
composer run dev
```

Buka **http://localhost:8000**.

`composer run setup` otomatis menjalankan: `composer install`, menyalin `.env.example` → `.env`, `key:generate`, `migrate`, `npm install`, dan `npm run build`.

---

## Setup Langkah demi Langkah

Ikuti bagian ini bila ingin memahami setiap langkahnya atau bila setup cepat gagal.

### 1. Clone repository

```powershell
git clone https://github.com/meidac-project/Meidac-v0.1.git meidac
cd meidac
```

> Pengguna Laragon: clone ke `C:\laragon\www\` (atau `D:\laragon\www\`) agar otomatis mendapat alamat `http://meidac.test`.

### 2. Install dependency PHP

```powershell
composer install
```

### 3. Install dependency JavaScript

```powershell
npm install
```

### 4. Buat file `.env`

```powershell
copy .env.example .env
php artisan key:generate
```

`.env.example` sudah berisi alamat backend MEIDAC (`MEIDAC_API_URL`), jadi tidak perlu diubah untuk development.

### 5. Siapkan database lokal (SQLite)

```powershell
New-Item -ItemType File database/database.sqlite
php artisan migrate
```

Perintah ini membuat tabel `patient_visits`, `visit_consents`, `sessions`, `cache`, dan tabel bawaan Laravel lainnya.

### 6. Build aset frontend

```powershell
npm run build
```

Langkah ini **wajib** bila aplikasi dijalankan tanpa `npm run dev`. Tanpa build, akan muncul error *"Unable to locate file in Vite manifest"*.

---

## Menjalankan Aplikasi

### Opsi A: Mode development (disarankan saat coding)

```powershell
composer run dev
```

Perintah ini menjalankan server Laravel (`http://localhost:8000`) dan Vite dengan *hot reload*, jadi perubahan file React langsung terlihat tanpa refresh manual.

Bisa juga dijalankan terpisah di dua terminal:

```powershell
php artisan serve
```

```powershell
npm run dev
```

### Opsi B: Laragon (lebih cepat untuk dipakai sehari-hari)

1. Pastikan project ada di folder `www` Laragon.
2. Buka Laragon → klik **Start All**.
3. Buka **http://meidac.test** (nama mengikuti nama folder).
4. Jalankan `npm run build` setiap kali ada perubahan frontend, atau `npm run dev` saat sedang coding.

> **Kenapa Laragon lebih cepat?** Di Windows, `php artisan serve` hanya melayani **satu request dalam satu waktu**. Sebagian data halaman dimuat belakangan (*deferred props*), sehingga request-request itu harus antre. Apache/Nginx di Laragon bisa melayani beberapa request sekaligus.
>
> Bila memakai Laragon, ubah `APP_URL` di `.env` menjadi `http://meidac.test`.

---

## Konfigurasi `.env`

Nilai penting di `.env` (sudah terisi dari `.env.example`):

| Variabel | Nilai default | Keterangan |
|---|---|---|
| `APP_NAME` | `MEIDAC` | Nama aplikasi |
| `APP_URL` | `http://localhost:8000` | Ganti ke `http://meidac.test` bila memakai Laragon |
| `APP_LOCALE` | `id` | Pesan validasi dalam Bahasa Indonesia |
| `DB_CONNECTION` | `sqlite` | Database lokal di `database/database.sqlite` |
| `SESSION_DRIVER` | `database` | Token login backend disimpan di session server |
| `CACHE_STORE` | `database` | Cache data master dari backend |
| `MEIDAC_API_URL` | `https://meidac.ftr-lab.web.id` | Alamat backend MEIDAC API |
| `MEIDAC_API_TIMEOUT` | `20` | Batas waktu request ke backend (detik) |
| `INERTIA_SSR_ENABLED` | `false` | Server-side rendering tidak dipakai |
| `TREADMILL_PRICE` | `500000` | Harga tambahan treadmill (opsional, tidak perlu ditulis bila memakai default) |
| `TREADMILL_MIN_AGE` | `40` | Umur minimal treadmill otomatis dicentang (opsional) |
| `GENERAL_CONSULTATION_FEE` | `75000` | Tarif konsultasi Pelayanan Umum, dibayar pasien (opsional) |

Setelah mengubah `.env`, jalankan:

```powershell
php artisan config:clear
```

---

## Akun untuk Login

Akun **disimpan di backend MEIDAC**, bukan di database lokal project ini. Tanyakan daftar akun ke pengelola backend.

### Petugas (CMS)

Buka **`/cms/login`**. Contoh akun dari dokumentasi API:

| Email | Password | Role |
|---|---|---|
| `registration@meidac.test` | `Password123!` | REGISTRATION |

Role backend dipetakan ke menu CMS seperti ini:

| Role backend | Menu CMS |
|---|---|
| `SUPER_ADMIN`, `MANAGEMENT` | **Super User** (semua menu) |
| `REGISTRATION` | **Front Office** |
| `FINANCE` | **Finance Klinik** |
| `DOCTOR` tanpa unit, atau `unitCode` `POLI_MCU` / `POLI_UMUM` | **Poli MCU** dan **Poli Umum** |
| `NURSE` + `unitCode` (`MTA`, `LAB`, `RAD`, `SPR`, `AUD`, `EKG`, `TRD`) | **Dasbor Nakes** unit tersebut (`/cms/unit/nakes`) |
| `DOCTOR` + `unitCode` (`LAB`, `RAD`, `SPR`, `AUD`, `EKG`, `TRD`) | **Baca Hasil** unit tersebut (`/cms/unit/baca`) |

Hak ubah data tetap dicek ulang oleh backend.

> Akun petugas **tidak bisa** dipakai di halaman login pasien (`/login`), begitu juga sebaliknya.

### Pasien (Portal Pasien)

Belum ada akun pasien bawaan. Ada dua cara membuatnya:

1. **Daftar sendiri** di `/register` → klik link **Verifikasi Email (Pengujian)** yang muncul → login di `/login`.
2. **Dibuatkan petugas**: CMS → **Pasien → Tambah Pasien** → centang *Buat akun portal untuk pasien ini*.

---

## Daftar Halaman

### Portal Pasien

| URL | Fungsi | Perlu login |
|---|---|---|
| `/` | Beranda | – |
| `/mcu` | Informasi MCU + paket MCU aktif | – |
| `/layanan-umum` | Informasi layanan umum | – |
| `/register` | Registrasi pasien | – |
| `/verify-email` | Hasil verifikasi email | – |
| `/login` | Login pasien | – |
| `/profil` | Profil pasien + riwayat kunjungan | ✔ |
| `/tujuan` | Foto wajah (kamera), lalu pilih tujuan kunjungan (MCU atau Pelayanan Umum) | ✔ |
| `/consent?visitId=…` | Persetujuan, tanda tangan, preview | ✔ |
| `/consent/{mcu\|hiv\|narkoba\|umum}` | Baca dokumen persetujuan (`umum` untuk Pelayanan Umum) | ✔ |
| `/antrian?visitId=…` | Nomor antrean, status kunjungan, antropometri realtime | ✔ |

### CMS Petugas

| URL | Fungsi |
|---|---|
| `/cms/login` | Login petugas |
| `/cms` | Dashboard (jumlah data, status backend, unduh OpenAPI) |
| `/cms/patients` | Data pasien |
| `/cms/companies` | Perusahaan mitra + paket MCU perusahaan |
| `/cms/mcu-packages` | Paket MCU, checklist pemeriksaan, riwayat harga |
| `/cms/examinations` | Master item pemeriksaan |
| `/cms/front-office` | Beranda Front Office |
| `/cms/front-office/pendaftaran` | Registrasi & verifikasi pasien MCU / Pelayanan Umum, foto, antropometri, paket, treadmill, keluhan |
| `/cms/front-office/antrian` | Antrean & routing stasiun, filter MCU / Umum, tombol **Ukur** antropometri |
| `/cms/front-office/rombongan` | Rombongan MCU perusahaan (unggah CSV, check-in) |
| `/cms/front-office/billing` | Billing perusahaan (invoice, tandai lunas) |
| `/cms/front-office/billing/pasien` | Billing pasien: terima bayar, kwitansi, alihkan penanggung (bayar sendiri ↔ invoice perusahaan) |
| `/cms/kontrol/pasien` | Daftar & check-in jadwal kontrol pasien |
| `/cms/poli-mcu` | Beranda Poli MCU |
| `/cms/poli-mcu/pemeriksaan` | Anamnesa & pemeriksaan fisik |
| `/cms/poli-mcu/monitoring` | Monitoring stasiun (semua role): Pemeriksaan Fisik + nama dokter, status tiap unit |
| `/cms/poli-mcu/resume` | Resume & Fit to Work, sertifikat |
| `/cms/poli-umum` | Beranda & antrean Poli Umum |
| `/cms/poli-umum/pemeriksaan/{id}` | Pemeriksaan dokter Poli Umum (anamnesis, diagnosis, tindakan, resep) |
| `/cms/unit/nakes` | Dasbor nakes unit penunjang: panggil pasien, isi hasil, unggah file |
| `/cms/unit/baca` | Dasbor dokter pembaca: baca & simpulkan hasil unit |
| `/cms/finance` | Beranda Finance Klinik |
| `/cms/finance/harga` | Harga paket, harga perusahaan, treadmill, tarif konsultasi |
| `/cms/finance/riwayat-harga` | Riwayat perubahan harga |
| `/cms/finance/piutang` | Piutang perusahaan per umur |
| `/cms/finance/laporan` | Laporan pendapatan bulanan + unduh CSV |

Daftar lengkap route bisa dilihat dengan:

```powershell
php artisan route:list --except-vendor
```

---

## Struktur Folder

```
app/
├── Http/
│   ├── Controllers/
│   │   ├── Auth/              # Login & registrasi pasien
│   │   ├── Cms/               # Semua halaman CMS petugas
│   │   ├── Concerns/          # Trait bersama controller
│   │   ├── ConsentController.php
│   │   ├── PatientProfileController.php
│   │   ├── QueueController.php
│   │   ├── ServiceController.php
│   │   └── VisitController.php
│   └── Middleware/            # Inertia & cek login (api.auth:patient / api.auth:cms)
├── Models/                    # PatientVisit, VisitConsent, McuExamination, PatientPhoto, dll. (database lokal)
├── Services/Mcu/              # Logika MCU: registrasi, antropometri, form pemeriksaan, Fit to Work, kode paket
├── Services/Meidac/           # Client MEIDAC API, cache, pembaca respons
└── Support/                   # ApiSession (token login di session), SafeRedirect (redirect + fallback)

config/clinic.php              # Harga & umur minimal treadmill

resources/js/
├── app.tsx                    # Entry point Inertia
├── pages/                     # Satu file = satu halaman (nama sama dengan Inertia::render)
│   ├── auth/  consent/  patient/  services/  visit/
│   └── cms/                   # Halaman CMS
├── layouts/                   # patient-layout, consent-layout, cms-layout
├── components/                # Komponen UI (form, consent, cms, services)
├── data/                      # Teks dokumen persetujuan & daftar layanan
├── hooks/                     # use-regions (data wilayah)
├── lib/                       # Utilitas, validasi form, helper CMS
└── types/                     # Tipe TypeScript (data API & props bersama)

routes/web.php                 # Semua route portal & CMS
lang/id/validation.php         # Pesan validasi Bahasa Indonesia
tests/Feature/                 # Test portal pasien & CMS
Reverensi UI/                  # Prototype UI awal (Next.js) + dokumen PRD & API-CONTRACT
```

---

## Testing

```powershell
php artisan test
```

Test memakai **respons API palsu** (`Http::fake`), jadi bisa dijalankan tanpa internet dan tanpa akun backend. Test ini memeriksa format request ke backend, alur login, registrasi, kunjungan → persetujuan → antrean, CMS, dan cache.

Pemeriksaan tambahan sebelum push:

```powershell
npx tsc --noEmit
```

```powershell
vendor\bin\pint --dirty
```

```powershell
npm run build
```

---

## Catatan Penting

- **Kunjungan, persetujuan, antrean, pemeriksaan, dan foto pasien disimpan di database lokal** (SQLite di lokal, PostgreSQL Neon di Vercel). Backend MEIDAC Fase 1 belum menyediakan endpoint untuk data ini. Nomor antrean berurutan per hari dan per jenis kunjungan: MCU `M-001`, `M-002`, …; Pelayanan Umum `U-001`, `U-002`, ….
- **Backend MEIDAC** berada di `https://meidac.ftr-lab.web.id` (pindah dari `be-dev-meidacv1-kuc4.vercel.app` pada 5 Desember 2026; API sama persis). Request ke backend tetap dikurangi dengan cara berikut:
  - menyimpan data master (perusahaan, paket MCU, checklist pemeriksaan) di cache selama 5 menit. Cache otomatis dibuang setiap ada perubahan data.
  - menyimpan profil pasien di session selama 5 menit.
  - menjalankan beberapa request ke backend secara paralel (dashboard CMS, detail perusahaan).
- **`GET /examinations/grouped` di backend sempat error 500.** Bila terjadi, checklist pemeriksaan otomatis disusun dari daftar item (`GET /examinations`), dan kejadiannya dicatat di `storage/logs/laravel.log`.
- **Token login tidak pernah dikirim ke browser.** Token disimpan di session server, dan browser hanya memegang cookie session Laravel.
- **Dokumentasi API backend:** https://meidac.ftr-lab.web.id/api/docs

---

## Troubleshooting

| Masalah | Solusi |
|---|---|
| `Unable to locate file in Vite manifest` | Jalankan `npm run build`, atau jalankan `npm run dev` bersamaan dengan server |
| `database.sqlite does not exist` | `New-Item -ItemType File database/database.sqlite` lalu `php artisan migrate` |
| `No application encryption key has been specified` | `php artisan key:generate` |
| Halaman error "Server Backend Tidak Tersedia" | Backend sedang mati atau internet terputus. Cek: `Invoke-RestMethod https://meidac.ftr-lab.web.id/api/v1/health` |
| Login gagal "Email atau password tidak sesuai" | Pastikan halaman login benar: pasien di `/login`, petugas di `/cms/login` |
| Perubahan `.env` tidak berpengaruh | `php artisan config:clear` |
| Data di CMS terlihat lama | Cache data master berlaku 5 menit. Hapus manual dengan `php artisan cache:clear` |
| Halaman terasa lambat | Lihat [Catatan Penting](#catatan-penting); jalankan lewat Laragon, bukan `php artisan serve` |
| Dropdown provinsi/kota kosong | Data wilayah diambil dari `emsifa.com` langsung oleh browser; cek koneksi internet |
| Semua halaman error 500 dan log berisi `No application encryption key` padahal `APP_KEY` ada di `.env` | Ada file `.env.local` buatan Vercel CLI di root project. `php artisan serve` memakainya sebagai pengganti `.env`. Pindahkan atau hapus file itu |
| Kamera tidak muncul saat ambil foto | Izinkan akses kamera di browser. Kamera hanya bisa dipakai di `localhost` atau HTTPS |
| Antropometri di halaman antrean pasien tidak berubah | Data diperbarui tiap 5 detik selama halaman terbuka. Pastikan Front Office sudah menekan **Simpan** |

---

## Deploy ke Vercel

Aplikasi live di **https://meidac.vercel.app** (runtime `vercel-php`, database PostgreSQL Neon). Konfigurasi ada di `vercel.json` dan `api/index.php`.

Langkah manual (PowerShell, dari folder project):

1. **Cek test**

   ```powershell
   php artisan test --compact
   ```

2. **Commit & push**

   ```powershell
   git add -A
   ```

   ```powershell
   git commit -m "Pesan commit"
   ```

   ```powershell
   git push origin main
   ```

3. **Migrasi database Neon** (wajib bila ada migrasi baru, lakukan sebelum deploy)

   ```powershell
   vercel env pull .vercel\.env.production --environment=production --yes
   ```

   ```powershell
   Get-Content .vercel\.env.production | ForEach-Object { if ($_ -match '^NEON_DATABASE_URL_UNPOOLED="?(.*?)"?$') { $env:DB_URL = $matches[1] } }; $env:DB_CONNECTION = 'pgsql'
   ```

   ```powershell
   php -d extension=pdo_pgsql artisan migrate:status
   ```

   ```powershell
   php -d extension=pdo_pgsql artisan migrate --force
   ```

   Hapus kredensial setelah selesai:

   ```powershell
   Remove-Item Env:DB_URL, Env:DB_CONNECTION; Remove-Item .vercel\.env.production
   ```

4. **Deploy**

   ```powershell
   vercel deploy --prod
   ```

5. **Cek log bila ada error**

   ```powershell
   vercel logs https://meidac.vercel.app
   ```

> File env dari Vercel disimpan di dalam folder `.vercel` (sudah di-ignore git), jangan di root project. File `.env.local` di root membuat `php artisan serve` lokal error 500.
>
> Di Vercel, koneksi Neon memakai env `PGOPTIONS=endpoint=<id-endpoint-neon>` karena library PostgreSQL di runtime Vercel belum mendukung SNI.

Dikembangkan bersama tim.
