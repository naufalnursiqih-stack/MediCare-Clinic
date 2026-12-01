# MEIDAC — ARCHITECTURE DOCUMENT

**Product:** MEIDAC  
**Full Name:** Medical Integration for Digital Administration and Care  
**Document Version:** 0.1  
**Product Version:** 0.1  
**Initial Implementation:** Klinik Sagraha Husada  
**Database:** MongoDB Atlas (`meidac`)  
**Status:** Initial Architecture Baseline  
**Reference:** `docs/PRD.md`

---

# 1. Tujuan Dokumen

Dokumen ini menjelaskan arsitektur teknis MEIDAC sebagai pedoman bersama frontend developer dan backend developer.

Tujuannya:
- Menyamakan pemahaman mengenai struktur aplikasi.
- Menentukan tanggung jawab setiap lapisan sistem.
- Menetapkan batas pekerjaan frontend dan backend.
- Menghindari duplikasi implementasi.
- Menjaga konsistensi komunikasi antarmodul.
- Menetapkan prinsip keamanan dan pengelolaan data.

Dokumen ini harus dibaca bersama PRD, DATABASE, API CONTRACT, dan DEVELOPMENT GUIDELINES.

# 2. Prinsip Arsitektur

MEIDAC menggunakan prinsip berikut:

1. MongoDB merupakan sumber data utama.
2. Next.js menjadi platform aplikasi web.
3. Backend bertanggung jawab atas aturan bisnis dan pengelolaan data.
4. Frontend bertanggung jawab atas tampilan dan interaksi pengguna.
5. Socket.IO digunakan untuk komunikasi real-time.
6. Dokumen medis disimpan secara privat.
7. Setiap modul memiliki tanggung jawab yang jelas.
8. Semua akses data diperiksa di server.
9. Data historis harus tetap dapat ditelusuri.
10. Arsitektur dibuat sederhana dan dapat dikembangkan tanpa kompleksitas yang tidak diperlukan.

# 3. Teknologi

| Komponen | Teknologi |
|---|---|
| Frontend | Next.js |
| UI Library | React |
| Styling | Tailwind CSS |
| Programming Language | TypeScript / JavaScript |
| Database | MongoDB Atlas |
| Database Driver | MongoDB Node.js Driver |
| Real-time Communication | Socket.IO |
| Email Service | Resend |
| PDF Generation | PDF generation library sesuai kebutuhan |
| Package Management | npm workspaces |

Versi dependency dan konfigurasi final harus dicatat dalam repository dan disepakati tim.

# 4. Struktur Aplikasi

Struktur aplikasi mengikuti PRD:

```text
meidac-sagraha-husada/
│
├── apps/
│   ├── public/
│   │   └── Patient Portal
│   │
│   └── cms/
│       └── Clinic Management System
│
├── socket-server/
│   └── Socket.IO Server
│
├── docs/
│   ├── PRD.md
│   ├── ARCHITECTURE.md
│   ├── DATABASE.md
│   ├── API-CONTRACT.md
│   └── DEVELOPMENT-GUIDELINES.md
│
├── package.json
└── package-lock.json
```

## 4.1. Patient Portal — apps/public

Digunakan oleh pasien untuk:
- Registrasi akun.
- Login.
- Mengelola data diri.
- Memilih layanan MCU atau UMUM.
- Mengisi persetujuan pemeriksaan.
- Melakukan tanda tangan.
- Mendapatkan nomor antrean.
- Memantau status antrean.
- Mengakses informasi kunjungan sesuai kewenangan.

## 4.2. CMS — apps/cms

Digunakan oleh staf klinik sesuai role:

- SUPER_ADMIN
- REGISTRATION
- DOCTOR
- FINANCE
- MANAGEMENT / LEADERSHIP

CMS menangani:
- Operasional klinik.
- Registrasi dan pemeriksaan awal.
- Master pemeriksaan dan paket MCU.
- Pengelolaan rekam medis.
- Hasil pemeriksaan dan pembacaan dokter.
- Resume MCU.
- Pengelolaan perusahaan.
- Keuangan.
- Dashboard manajemen.

Company Portal dan Executive Dashboard dapat menjadi modul di dalam aplikasi yang ada. Pemisahan aplikasi hanya dilakukan jika kebutuhan keamanan dan operasional memang memerlukannya.

## 4.3. Socket Server

Socket.IO digunakan untuk:
- Pembaruan status antrean.
- Notifikasi pemanggilan pasien.
- Komunikasi status kunjungan secara real-time.

Socket server bukan sumber data utama. Semua perubahan status harus disimpan melalui backend ke MongoDB terlebih dahulu.

# 5. Arsitektur Komunikasi

Alur umum aplikasi:

```text
                  USER
                   |
          +--------+--------+
          |                 |
          v                 v
    Patient Portal       CMS
     apps/public       apps/cms
          |                 |
          v                 v
      Server API         Server API
          |                 |
          +--------+--------+
                   |
                   v
              MongoDB Atlas
                meidac
                   |
                   v
             Persistent Data
```

Komunikasi real-time:

```text
CMS
 |
 | Update status melalui API
 v
Backend
 |
 | Simpan perubahan
 v
MongoDB
 |
 | Setelah berhasil
 v
Socket.IO Server
 |
 | Emit event
 v
Patient Portal
 |
 v
Update tampilan antrean
```

Frontend tidak diperbolehkan melakukan perubahan langsung ke MongoDB.

# 6. Pembagian Tanggung Jawab Developer

Tim MEIDAC terdiri dari tiga orang.

## 6.1. Frontend Developer — Product Lead

Tanggung jawab:
- Patient Portal.
- CMS User Interface.
- Company Portal Interface.
- Finance Dashboard Interface.
- Executive Dashboard Interface.
- UI/UX dan design system.
- Integrasi API.
- Integrasi Socket.IO Client.
- Loading, error, empty, dan success states.
- Pengujian alur antarmuka.

Frontend Developer tidak bertanggung jawab atas:
- Pembuatan aturan bisnis backend.
- Query database.
- Pengelolaan session secara server-side.
- Penentuan hak akses final.
- Pengelolaan file privat di server.

## 6.2. Backend Developer 1 — Core & Medical

Menjadi penanggung jawab domain inti pasien dan pelayanan medis.

Tanggung jawab:

**Patient Management**
- Patient registration.
- Patient account.
- Patient identity.
- Patient authentication.

**Visit Management**
- Patient visits.
- Service type MCU dan UMUM.
- Consent.
- Queue management.
- Visit status.

**Medical Management**
- Medical records.
- Master examinations.
- MCU packages.
- Package examinations.
- ICD-10.
- Examination results.
- Doctor assessment.
- Medical report.
- Resume PDF.

Backend Developer 1 menjadi pemilik definisi dan aturan data inti pasien, kunjungan, pemeriksaan, dan consent.

## 6.3. Backend Developer 2 — Company & Business

Menjadi penanggung jawab domain perusahaan dan administrasi bisnis.

Tanggung jawab:

**Company Management**
- Company master.
- Company users.
- Company employees.
- Riwayat hubungan perusahaan dan karyawan.
- Company Portal API.
- Akses dan unduhan resume perusahaan.

**Finance Management**
- Invoice.
- Payment.
- Receivables.
- Expenses.
- Expense categories.
- Financial accounts jika diperlukan.
- Financial reports.
- Profit and loss.

**Executive Management**
- Executive dashboard API.
- Aggregated operational data.
- Financial indicators.
- Company performance indicators.

Backend Developer 2 menggunakan data kunjungan, pasien, paket, dan hasil medis melalui kontrak yang disepakati dengan Backend Developer 1.

Tidak boleh membuat collection atau model duplikat untuk entitas yang sudah dimiliki domain Core & Medical.

# 7. Pembagian Kepemilikan Domain

| Domain | Owner | Konsumen |
|---|---|---|
| Patient | Backend 1 | Backend 2, Frontend |
| Patient Account | Backend 1 | Frontend |
| Patient Visit | Backend 1 | Backend 2, Frontend |
| Consent | Backend 1 | Frontend |
| Queue | Backend 1 | Frontend |
| Examination | Backend 1 | Backend 2, Frontend |
| MCU Package | Backend 1 | Backend 2, Frontend |
| Medical Record | Backend 1 | Backend 2 sesuai kebutuhan, Frontend |
| Examination Result | Backend 1 | Backend 2 sesuai kebutuhan, Frontend |
| ICD-10 | Backend 1 | Frontend |
| Medical Report | Backend 1 | Backend 2 sesuai izin, Frontend |
| Company | Backend 2 | Backend 1 sesuai kebutuhan, Frontend |
| Company Employees | Backend 2 | Backend 1 sesuai kebutuhan, Frontend |
| Invoice | Backend 2 | Frontend |
| Payment | Backend 2 | Frontend |
| Expenses | Backend 2 | Frontend |
| Financial Reports | Backend 2 | Frontend |
| Executive Dashboard | Backend 2 | Frontend |
| Authentication Integration | Backend 1 dan 2 | Seluruh aplikasi |

Pembagian owner tidak berarti setiap developer bebas mengubah domain developer lain.

Perubahan terhadap shared schema harus dibicarakan dan disepakati sebelum implementasi.

# 8. Backend Architecture

Setiap backend harus memisahkan tanggung jawab:

```text
Request
   |
   v
API Route / Controller
   |
   v
Authentication
   |
   v
Authorization
   |
   v
Input Validation
   |
   v
Business Logic
   |
   v
Database Access
   |
   v
MongoDB
   |
   v
JSON Response
```

Tanggung jawab setiap lapisan:

| Lapisan | Tanggung Jawab |
|---|---|
| API Route | Menerima HTTP request dan mengirim response |
| Authentication | Memverifikasi identitas pengguna |
| Authorization | Memeriksa role dan kepemilikan resource |
| Validation | Memvalidasi input |
| Business Logic | Menjalankan aturan bisnis |
| Database Access | Membaca dan menulis MongoDB |
| Response | Mengirim hasil sesuai API Contract |

Aturan bisnis tidak boleh hanya berada di frontend.

# 9. Database Architecture

Database utama:

```text
MongoDB Atlas
Database: meidac
```

Prinsip:
- Collection mengikuti rancangan DATABASE.md.
- Setiap collection memiliki tujuan yang jelas.
- Relasi antarcollection menggunakan referensi ID yang konsisten.
- Query wajib memperhatikan ownership dan scope akses.
- Data historis tidak boleh berubah karena perubahan master.
- Data transaksi menggunakan snapshot jika diperlukan.
- Index ditentukan berdasarkan kebutuhan query.
- Perubahan schema harus dikomunikasikan kepada developer terkait.

Backend Developer 1 memiliki kepemilikan domain inti medis.

Backend Developer 2 memiliki kepemilikan domain perusahaan dan keuangan.

# 10. Authentication dan Authorization

Setiap aplikasi dan API wajib menerapkan kontrol akses.

Prinsip:
1. Password disimpan dalam bentuk hash.
2. Token session disimpan dalam bentuk hash.
3. Cookie session menggunakan HTTP-only.
4. Session memiliki masa berlaku.
5. Logout mencabut session.
6. Setiap API memverifikasi session.
7. Setiap API memverifikasi role.
8. Setiap API memeriksa ownership dan scope data.

Akses data:
- Patient hanya dapat mengakses data miliknya.
- Registration mengakses data sesuai tugas registrasi.
- Doctor mengakses data sesuai tanggung jawab medis.
- Finance mengakses data keuangan sesuai kewenangan.
- Management mengakses informasi sesuai kewenangan.
- Company hanya mengakses data perusahaan dan karyawan yang menjadi cakupannya.

Role yang ditampilkan atau disembunyikan di frontend bukan pengganti pemeriksaan otorisasi di backend.

# 11. Realtime Architecture

Socket.IO digunakan sebagai media notifikasi, bukan tempat menyimpan status utama.

Alur:
1. CMS mengirim request perubahan status.
2. Backend memverifikasi session dan permission.
3. Backend memvalidasi transisi status.
4. Backend menyimpan perubahan ke MongoDB.
5. Setelah penyimpanan berhasil, backend mengirim event.
6. Socket server meneruskan event kepada client yang berhak.
7. Patient Portal memperbarui tampilan antrean.

Ketentuan keamanan:
- Client tidak boleh bebas bergabung ke room berdasarkan visit ID.
- Identitas dan kepemilikan visit harus diverifikasi server.
- Event hanya membawa data yang diperlukan.
- Jangan mengirim informasi medis sensitif melalui event.
- Client mengambil ulang data melalui API saat koneksi terputus dan tersambung kembali.

# 12. Document Storage Architecture

Dokumen medis dan resume MCU harus disimpan secara privat.

Ketentuan:
- File tidak disimpan pada direktori publik.
- Metadata dokumen disimpan di MongoDB.
- Lokasi penyimpanan file tidak diekspos sebagai URL publik permanen.
- Setiap akses atau unduhan harus melalui pemeriksaan otorisasi.
- Aktivitas pembuatan dan unduhan dokumen dicatat.
- Versi dokumen harus dapat ditelusuri.

Pemilihan provider penyimpanan privat ditetapkan sebelum implementasi tahap 3.

# 13. Audit Trail Architecture

Aktivitas penting harus dapat ditelusuri.

Contoh aktivitas:
- Login dan logout.
- Pembuatan dan perubahan akun.
- Pembuatan paket MCU.
- Perubahan harga.
- Pembuatan kunjungan.
- Perubahan consent.
- Pemanggilan pasien.
- Perubahan hasil pemeriksaan.
- Approval dokter.
- Pembuatan resume.
- Unduhan resume perusahaan.
- Pembuatan invoice.
- Pembayaran.
- Pengeluaran.
- Perubahan konfigurasi akses.

Audit log minimal mencatat aktor, tindakan, resource, dan waktu.

Jangan menyimpan password, token, API key, atau data medis berlebihan dalam log.

# 14. Environment dan Configuration

Setiap aplikasi menggunakan environment variable sesuai kebutuhan.

Ketentuan:
- File `.env` tidak boleh di-commit.
- Sediakan `.env.example`.
- Secret hanya digunakan di server.
- Jangan mengekspos secret melalui variabel `NEXT_PUBLIC_*`.
- Setiap developer mengelola environment lokal masing-masing.
- Environment development dan production harus dipisahkan.

# 15. Keputusan Teknis yang Memerlukan Persetujuan Tim

Sebelum implementasi fitur terkait, sepakati:

1. Versi Node.js dan dependency.
2. Pembagian API antara `apps/public` dan `apps/cms`.
3. Pola shared database connection.
4. Model autentikasi patient, CMS, dan company.
5. Mekanisme integrasi Socket.IO.
6. Provider penyimpanan dokumen privat.
7. Library pembuatan PDF.
8. Pola validasi request.
9. Standar response dan error API.
10. Strategi testing dan deployment.

Jangan mengubah struktur aplikasi atau menambahkan infrastruktur tanpa alasan teknis dan persetujuan tim.

# 16. Aturan Perubahan Arsitektur

Setiap perubahan arsitektur harus:
1. Memiliki alasan teknis atau kebutuhan produk.
2. Dinilai dampaknya terhadap aplikasi lain.
3. Dibahas oleh developer terkait.
4. Disetujui sebelum implementasi.
5. Didokumentasikan.
6. Diikuti pembaruan API Contract dan Database Document jika terdampak.

---

**End of Document — MEIDAC Architecture v0.1**
