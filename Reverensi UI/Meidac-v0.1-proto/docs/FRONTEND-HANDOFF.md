# MEIDAC — Frontend Handoff Document

**Product:** MEIDAC  
**Full Name:** Medical Integration for Digital Administration and Care  
**Document Version:** 0.1  
**Initial Implementation:** Klinik Sagraha Husada  
**Status:** Development Handoff  
**References:** `PRD.md`, `API-CONTRACT.md`, `ARCHITECTURE.md`, `DATABASE.md`

---

# 1. Tujuan Dokumen

Dokumen ini menjadi panduan bagi frontend dan backend developer
untuk memahami aplikasi frontend MEIDAC yang sedang dikembangkan.

Dokumen mencakup:
- Alamat aplikasi frontend pada lingkungan development.
- Daftar halaman dan route.
- Fungsi masing-masing halaman.
- Status implementasi halaman.
- Kebutuhan integrasi backend.
- Alur kerja development.

Status implementasi dalam dokumen ini menunjukkan ketersediaan
route frontend, bukan status kesiapan endpoint backend.

Daftar route dapat diperbarui seiring perkembangan aplikasi.

# 2. Frontend Applications

MEIDAC memiliki aplikasi frontend yang dipisahkan berdasarkan kebutuhan pengguna.

| Application | Local Development URL | Port | Status |
|---|---|---|---|
| Patient Portal | http://localhost:3000 | 3000 | Implemented |
| CMS | http://localhost:3001 | 3001 | Planned |

Kedua aplikasi direncanakan berjalan secara terpisah.

Catatan:
- URL localhost hanya dapat diakses pada komputer tempat aplikasi dijalankan.
- Developer yang melakukan clone repository harus menjalankan aplikasi secara lokal.
- URL development bukan URL production atau public preview.
- API server memiliki konfigurasi Base URL tersendiri yang dijelaskan dalam `API-CONTRACT.md`.
- CMS belum tersedia dalam struktur aplikasi saat dokumen ini diperbarui.

# 3. Patient Portal

**Application URL:** http://localhost:3000  
**Application Directory:** `apps/public`  
**Status:** Implemented

Patient Portal digunakan pasien untuk melakukan registrasi, memilih pelayanan,
mengisi persetujuan, melakukan tanda tangan, dan melihat informasi antrean.

## 3.1. Patient Portal Routes

Seluruh route berikut telah ditemukan dalam struktur `apps/public/src/app`.

| Route | Example URL | Fungsi | Status |
|---|---|---|---|
| `/` | http://localhost:3000 | Halaman utama | Implemented |
| `/register` | http://localhost:3000/register | Registrasi mandiri pasien | Implemented |
| `/login` | http://localhost:3000/login | Login pasien | Implemented |
| `/tujuan` | http://localhost:3000/tujuan | Memilih jenis pelayanan | Implemented |
| `/mcu` | http://localhost:3000/mcu | Informasi pelayanan MCU | Implemented |
| `/layanan-umum` | http://localhost:3000/layanan-umum | Informasi pelayanan umum | Implemented |
| `/consent` | http://localhost:3000/consent?visitId=TEST-001 | Ringkasan persetujuan | Implemented |
| `/consent/mcu` | http://localhost:3000/consent/mcu?visitId=TEST-001 | Persetujuan MCU | Implemented |
| `/consent/hiv` | http://localhost:3000/consent/hiv?visitId=TEST-001 | Persetujuan pemeriksaan HIV/AIDS | Implemented |
| `/consent/narkoba` | http://localhost:3000/consent/narkoba?visitId=TEST-001 | Persetujuan pemeriksaan narkoba | Implemented |
| `/antrian` | http://localhost:3000/antrian?visitId=TEST-001 | Informasi antrean pasien | Implemented |

`TEST-001` merupakan contoh parameter untuk pengujian frontend,
bukan identitas kunjungan yang valid di database.

Status Implemented menunjukkan bahwa file route tersedia,
bukan bahwa seluruh integrasi backend telah selesai.

## 3.2. Patient Portal Backend Integration

| Frontend Feature | API Contract Reference |
|---|---|
| Registrasi pasien | `POST /patients/register` |
| Login pasien | `POST /auth/patient/login` |
| Session pasien | `GET /auth/patient/me` |
| Profil pasien | `/patients/me` |
| Membuat kunjungan | `POST /patient-visits` |
| Detail kunjungan | `GET /patient-visits/:visitId` |
| Menyimpan consent | `POST /patient-visits/:visitId/consents` |
| Menyimpan tanda tangan | `POST /patient-visits/:visitId/signatures` |
| Mengambil informasi antrean | `GET /patient-visits/:visitId/queue` |

Referensi endpoint mengikuti `API-CONTRACT.md`.

Implementasi dan integrasi setiap endpoint harus diverifikasi
bersama backend developer. Ketersediaan route frontend tidak
menjadi bukti bahwa endpoint backend sudah tersedia.

# 4. CMS

**Application URL:** http://localhost:3001  
**Planned Application Directory:** `apps/cms`  
**Status:** Planned

CMS digunakan oleh petugas dan manajemen klinik untuk mengelola
proses operasional sesuai role dan permission.

Aplikasi CMS belum tersedia dalam struktur repository saat dokumen ini diperbarui.

## 4.1. CMS Routes

| Route | Example URL | Fungsi | Status |
|---|---|---|---|
| `/registrasi` | http://localhost:3001/registrasi | Halaman registrasi operasional pasien oleh petugas | Planned |

Route `/registrasi` pada CMS berbeda dengan `/register` pada Patient Portal.

- `/register` digunakan untuk registrasi mandiri pasien.
- `/registrasi` direncanakan untuk proses registrasi operasional oleh petugas klinik.

Daftar route CMS lainnya akan ditambahkan setelah halaman frontend
dan struktur navigasinya diverifikasi.

## 4.2. CMS Backend Integration

Integrasi CMS mengikuti domain API yang didefinisikan dalam
`API-CONTRACT.md`, antara lain:
- CMS Authentication dan User API.
- Patient Management API.
- Registration dan Visit Management API.
- Queue Management API.
- Vital Signs API.
- Examination Master API.
- MCU Package API.
- Examination Results API.
- Diagnosis dan Medical Assessment API.
- Doctor Review dan Approval API.
- Medical Report API.

Daftar tersebut merupakan cakupan integrasi yang direncanakan,
bukan pernyataan bahwa seluruh modul CMS sudah tersedia.

# 5. Integration Notes

1. Frontend tidak mengakses MongoDB secara langsung.
2. Seluruh komunikasi data dilakukan melalui API.
3. Business rules dan validasi utama berada di backend.
4. Frontend menangani loading, error, empty, dan success state.
5. Frontend mengikuti role dan permission yang diberikan backend.
6. Data kunjungan menggunakan `visitId` yang diberikan backend.
7. Nomor antrean dibuat otomatis setelah consent dan bukti tanda tangan
   berhasil disimpan.
8. Socket.IO digunakan untuk notifikasi perubahan status antrean.
9. API GET digunakan untuk sinkronisasi awal dan pemulihan koneksi.

# 6. Development Workflow

## 6.1. Patient Portal

Patient Portal tersedia di dalam repository pada direktori `apps/public`.

Jalankan dari root repository:

```bash
cd apps/public
npm run dev -- --port 3000
```

Kemudian buka:

http://localhost:3000

Jika server development sudah berjalan pada port 3000,
tidak perlu menjalankan server kedua pada port yang sama.

## 6.2. CMS

CMS direncanakan menggunakan port 3001.

Instruksi menjalankan CMS akan ditambahkan setelah direktori
`apps/cms` dan konfigurasi aplikasinya tersedia.

# 7. Important Notes for Backend Developers

- Daftar halaman frontend bukan bukti bahwa endpoint backend sudah tersedia.
- Endpoint yang tercantum merupakan referensi kontrak API.
- Integrasi harus dilakukan berdasarkan request dan response yang disepakati.
- Jangan menggunakan `TEST-001` sebagai data produksi.
- Perubahan endpoint harus diperbarui pada `API-CONTRACT.md`.
- Pengembangan harus mengikuti urutan sembilan tahap roadmap pada `PRD.md`.
- Modul yang berada pada tahap berikutnya tidak otomatis menjadi prioritas implementasi saat ini.
- Status route harus diperbarui apabila terdapat perubahan pada struktur aplikasi frontend.

---

**End of Document — MEIDAC Frontend Handoff v0.1**
