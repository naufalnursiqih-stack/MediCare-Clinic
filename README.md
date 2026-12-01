# MEIDAC — Portal Pasien & CMS Klinik Sagraha Husada

**MEIDAC** (*Medical Integration for Digital Administration and Care*) adalah aplikasi web untuk Klinik Sagraha Husada. Isinya dua bagian:

- **Portal Pasien**: pasien mendaftar, login, memilih tujuan kunjungan (MCU / Pelayanan Umum), mengisi persetujuan dengan tanda tangan digital, lalu mendapat nomor antrean.
- **CMS Petugas** (`/cms`): petugas klinik mengelola data pasien, perusahaan mitra, paket MCU, dan item pemeriksaan.

Data utama (pasien, perusahaan, paket MCU, pemeriksaan, akun) **disimpan di backend MEIDAC API Fase 1** yang terpisah. Aplikasi ini memanggil API tersebut dari sisi server Laravel.

---

## Daftar Isi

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

---

## Teknologi

| Bagian | Teknologi |
|---|---|
| Backend aplikasi | Laravel 13, PHP 8.3+ |
| Frontend | React 19 + TypeScript, Inertia.js v3 |
| Styling | Tailwind CSS v4 |
| Build tool | Vite 8 |
| Database lokal | SQLite (kunjungan, persetujuan, antrean, session, cache) |
| Data utama | MEIDAC Backend API Fase 1 (`https://be-dev-meidacv1-kuc4.vercel.app`) |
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
git clone https://github.com/naufalnursiqih-stack/MediCare-Clinic.git meidac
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
git clone https://github.com/naufalnursiqih-stack/MediCare-Clinic.git meidac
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
| `MEIDAC_API_URL` | `https://be-dev-meidacv1-kuc4.vercel.app` | Alamat backend MEIDAC API |
| `MEIDAC_API_TIMEOUT` | `20` | Batas waktu request ke backend (detik) |
| `INERTIA_SSR_ENABLED` | `false` | Server-side rendering tidak dipakai |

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

Role yang tersedia: `SUPER_ADMIN`, `REGISTRATION`, `DOCTOR`, `FINANCE`, `MANAGEMENT`. Hanya **SUPER_ADMIN** dan **REGISTRATION** yang bisa menambah dan mengubah data master.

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
| `/tujuan` | Pilih tujuan kunjungan | ✔ |
| `/consent?visitId=…` | Persetujuan, tanda tangan, preview | ✔ |
| `/consent/{mcu\|hiv\|narkoba}` | Baca dokumen persetujuan | ✔ |
| `/antrian?visitId=…` | Nomor antrean | ✔ |

### CMS Petugas

| URL | Fungsi |
|---|---|
| `/cms/login` | Login petugas |
| `/cms` | Dashboard (jumlah data, status backend, unduh OpenAPI) |
| `/cms/patients` | Data pasien |
| `/cms/companies` | Perusahaan mitra + paket MCU perusahaan |
| `/cms/mcu-packages` | Paket MCU, checklist pemeriksaan, riwayat harga |
| `/cms/examinations` | Master item pemeriksaan |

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
├── Models/                    # PatientVisit, VisitConsent (database lokal)
├── Services/Meidac/           # Client MEIDAC API, cache, pembaca respons
└── Support/ApiSession.php     # Penyimpanan token login di session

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

- **Kunjungan, persetujuan, dan antrean disimpan di database lokal.** Backend MEIDAC Fase 1 belum menyediakan endpoint untuk ketiganya. Nomor antrean dipisah per layanan per hari (`M-001` untuk MCU, `U-001` untuk Umum).
- **Backend cukup lambat (±2–4 detik per request)** karena diproses di region Vercel `iad1` (Amerika). Untuk mengurangi waktu tunggu, aplikasi ini:
  - menyimpan data master (perusahaan, paket MCU, checklist pemeriksaan) di cache selama 5 menit. Cache otomatis dibuang setiap ada perubahan data.
  - menyimpan profil pasien di session selama 5 menit.
  - menjalankan beberapa request ke backend secara paralel (dashboard CMS, detail perusahaan).
- **`GET /examinations/grouped` di backend sempat error 500.** Bila terjadi, checklist pemeriksaan otomatis disusun dari daftar item (`GET /examinations`), dan kejadiannya dicatat di `storage/logs/laravel.log`.
- **Token login tidak pernah dikirim ke browser.** Token disimpan di session server, dan browser hanya memegang cookie session Laravel.
- **Dokumentasi API backend:** https://be-dev-meidacv1-kuc4.vercel.app/api/docs

---

## Troubleshooting

| Masalah | Solusi |
|---|---|
| `Unable to locate file in Vite manifest` | Jalankan `npm run build`, atau jalankan `npm run dev` bersamaan dengan server |
| `database.sqlite does not exist` | `New-Item -ItemType File database/database.sqlite` lalu `php artisan migrate` |
| `No application encryption key has been specified` | `php artisan key:generate` |
| Halaman error "Server Backend Tidak Tersedia" | Backend sedang mati atau internet terputus. Cek: `Invoke-RestMethod https://be-dev-meidacv1-kuc4.vercel.app/api/v1/health` |
| Login gagal "Email atau password tidak sesuai" | Pastikan halaman login benar: pasien di `/login`, petugas di `/cms/login` |
| Perubahan `.env` tidak berpengaruh | `php artisan config:clear` |
| Data di CMS terlihat lama | Cache data master berlaku 5 menit. Hapus manual dengan `php artisan cache:clear` |
| Halaman terasa lambat | Lihat [Catatan Penting](#catatan-penting); jalankan lewat Laragon, bukan `php artisan serve` |
| Dropdown provinsi/kota kosong | Data wilayah diambil dari `emsifa.com` langsung oleh browser; cek koneksi internet |
