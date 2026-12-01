# MEIDAC — API CONTRACT DOCUMENT

**Product:** MEIDAC  
**Full Name:** Medical Integration for Digital Administration and Care  
**Document Version:** 0.1  
**Product Version:** 0.1  
**Initial Implementation:** Klinik Sagraha Husada  
**Database:** MongoDB Atlas (`meidac`)  
**Status:** Initial API Contract Baseline  
**References:** `docs/PRD.md`, `docs/ARCHITECTURE.md`, `docs/DATABASE.md`

---

# 1. Tujuan Dokumen

Dokumen ini menjadi kontrak komunikasi antara frontend developer dan backend developer dalam pengembangan MEIDAC.

Tujuannya:
- Menyamakan format komunikasi frontend dan backend.
- Menetapkan rancangan endpoint API.
- Menentukan format request dan response.
- Menetapkan standar error.
- Menentukan aturan authentication dan authorization.
- Membagi kepemilikan endpoint berdasarkan domain.
- Menghindari endpoint ganda dan perbedaan implementasi.
- Menjaga konsistensi integrasi antar modul.

Dokumen ini merupakan baseline API v0.1. Endpoint yang belum disepakati secara teknis harus ditandai sebagai keputusan terbuka sebelum implementasi.

# 2. Prinsip API

Seluruh pengembangan API MEIDAC mengikuti prinsip berikut:

1. API menjadi jalur komunikasi antara frontend dan backend.
2. Frontend tidak mengakses MongoDB secara langsung.
3. Business rules dan validasi utama berada di backend.
4. Setiap endpoint wajib memeriksa authentication dan authorization sesuai kebutuhan.
5. Data pasien, perusahaan, klinik, dan keuangan harus mengikuti batas aksesnya.
6. Perubahan data penting harus dapat ditelusuri melalui audit log.
7. Response API menggunakan struktur yang konsisten.
8. Endpoint harus memiliki satu domain owner yang jelas.
9. Backend developer tidak boleh membuat endpoint duplikat tanpa kesepakatan.
10. Perubahan kontrak harus dikomunikasikan kepada developer lain.

# 3. API Base Configuration

## 3.1 Base URL

Base URL berikut merupakan rancangan awal:

| Environment | Base URL |
|---|---|
| Development | `http://localhost:<PORT>/api/v1` |
| Staging | Belum ditentukan |
| Production | Belum ditentukan |

Port dan domain final ditentukan ketika konfigurasi server disepakati.

## 3.2 API Versioning

Prefix versi API:

`/api/v1`

Perubahan yang tidak kompatibel dengan kontrak sebelumnya harus melalui evaluasi versioning.

Perubahan kecil yang tidak merusak kompatibilitas dapat dilakukan tanpa menaikkan versi API, selama dokumentasi diperbarui.

## 3.3 Content Type

Request dan response JSON menggunakan:

`Content-Type: application/json`

Pengecualian dapat berlaku untuk upload file, download dokumen, dan format lain yang memang diperlukan.

## 3.4 Frontend Development URL

Frontend MEIDAC berjalan melalui aplikasi yang terpisah:

| Application | Development URL |
|---|---|
| Patient Portal | `http://localhost:3000` |
| CMS | `http://localhost:3001` |

URL tersebut merupakan alamat development lokal, bukan endpoint API.

Daftar route, fungsi halaman, dan kebutuhan integrasi frontend
didokumentasikan dalam `docs/FRONTEND-HANDOFF.md`.

API server tetap menggunakan Base URL yang dijelaskan pada bagian 3.1.

# 4. HTTP Method

| Method | Penggunaan |
|---|---|
| GET | Mengambil data |
| POST | Membuat data atau menjalankan suatu proses |
| PATCH | Mengubah sebagian data |
| PUT | Mengganti keseluruhan representasi data jika diperlukan |
| DELETE | Menghapus atau menonaktifkan data sesuai kebijakan |

Penghapusan data medis, transaksi, dan data historis tidak boleh dilakukan secara permanen tanpa kebijakan yang disetujui.

# 5. Standar Response

## 5.1 Success Response

Response sukses menggunakan struktur umum:

```json
{
  "success": true,
  "message": "Data berhasil diambil",
  "data": {}
}
```

Untuk response yang berisi daftar data:

```json
{
  "success": true,
  "message": "Data berhasil diambil",
  "data": [],
  "meta": {
    "page": 1,
    "limit": 10,
    "total": 100,
    "totalPages": 10
  }
}
```

`meta` digunakan apabila endpoint mendukung pagination.

## 5.2 Error Response

Response error menggunakan struktur:

```json
{
  "success": false,
  "message": "Terjadi kesalahan",
  "error": {
    "code": "VALIDATION_ERROR",
    "details": []
  }
}
```

Ketentuan:
- `success` bernilai `false`.
- `message` berisi penjelasan yang aman untuk ditampilkan.
- `error.code` berisi kode error yang konsisten.
- `error.details` bersifat opsional.
- Informasi sensitif seperti stack trace, password, token, dan konfigurasi internal tidak boleh dikirim ke frontend.

## 5.3 HTTP Status Code

| Status | Penggunaan |
|---|---|
| 200 | Request berhasil |
| 201 | Data berhasil dibuat |
| 204 | Request berhasil tanpa response body |
| 400 | Request tidak valid |
| 401 | Belum login atau session tidak valid |
| 403 | Tidak memiliki izin |
| 404 | Data atau endpoint tidak ditemukan |
| 409 | Konflik data |
| 422 | Validasi business rules gagal |
| 429 | Terlalu banyak request |
| 500 | Kesalahan internal server |

# 6. Authentication dan Authorization

## 6.1 Authentication

MEIDAC memiliki konteks pengguna yang berbeda:
- Patient Account.
- CMS User.
- Company User.

Ketiganya tidak boleh dianggap sebagai satu jenis akun tanpa pemisahan hak akses.

Metode authentication yang direncanakan:
- Login menggunakan email dan password.
- Password disimpan dalam bentuk hash.
- Session menggunakan mekanisme yang aman.
- Session token disimpan melalui HttpOnly cookie.
- Logout mengakhiri atau mencabut session.
- Session memiliki masa berlaku.

Google Login dapat digunakan jika integrasinya sudah disepakati.

Detail implementasi session dan penyimpanan session harus ditentukan oleh backend sebelum authentication dikembangkan.

## 6.2 Authorization

Backend wajib memeriksa:
- Identitas pengguna.
- Status session.
- Role pengguna.
- Hak akses terhadap modul.
- Kepemilikan data.
- Batas akses klinik dan perusahaan.

Frontend boleh menyembunyikan menu berdasarkan role, tetapi keputusan akses tetap dilakukan oleh backend.

## 6.3 Role

Role awal yang direncanakan mengikuti PRD, antara lain:
- Patient.
- Registration Staff.
- Nurse / Medical Staff.
- Doctor.
- Finance.
- Company User.
- Management.
- Administrator.

Daftar role, permission, dan hubungan antarrole harus mengikuti definisi role pada PRD dan disepakati sebelum implementasi authorization.

# 7. Patient Portal API

**Domain Owner:** Backend Developer 1 — Core & Medical  
**Frontend Consumer:** Frontend Developer

## 7.1 Patient Registration

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/patients/register` | Registrasi pasien |

Registrasi mencakup data identitas pasien sesuai PRD.

Request dan field final mengikuti definisi `patients` pada `DATABASE.md`.

Backend bertanggung jawab untuk:
- Memvalidasi data wajib.
- Memeriksa kemungkinan pasien sudah terdaftar.
- Membuat identitas pasien.
- Menangani pembuatan patient account sesuai alur registrasi yang disepakati.
- Menghasilkan identitas rekam medis sesuai aturan sistem.

Aturan pencocokan identitas dan pencegahan duplikasi pasien harus ditetapkan sebelum implementasi.

## 7.2 Patient Authentication

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/auth/patient/login` | Login pasien |
| POST | `/auth/patient/logout` | Logout pasien |
| GET | `/auth/patient/me` | Mengambil session pasien aktif |

## 7.3 Patient Profile

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/patients/me` | Mengambil profil pasien |
| PATCH | `/patients/me` | Memperbarui profil pasien |

Pasien hanya dapat mengakses profil miliknya sendiri.

## 7.4 Patient Visit

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/patient-visits` | Membuat kunjungan |
| GET | `/patient-visits` | Mengambil riwayat kunjungan pasien |
| GET | `/patient-visits/:visitId` | Mengambil detail kunjungan |

Kunjungan harus terhubung dengan:
- Patient.
- Klinik.
- Jenis layanan.
- Perusahaan jika relevan.
- Paket MCU jika relevan.
- Status kunjungan.

Satu pasien dapat memiliki banyak kunjungan.

## 7.5 Visit Type

Jenis layanan awal:
- MCU.
- GENERAL.

Jenis layanan harus menggunakan nilai yang konsisten antara frontend dan backend.

## 7.6 Consent

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/patient-visits/:visitId/consents` | Menyimpan persetujuan |
| GET | `/patient-visits/:visitId/consents` | Mengambil persetujuan |

Consent mencakup jenis persetujuan yang ditetapkan dalam PRD, termasuk:
- Persetujuan pemeriksaan MCU.
- Persetujuan pemeriksaan narkoba.
- Persetujuan pemeriksaan HIV/AIDS.

Ketentuan:
- Persetujuan dan penolakan harus dicatat.
- Penolakan pemeriksaan tertentu harus tercatat sebagai keputusan pasien.
- Pemeriksaan yang ditolak tidak dimasukkan ke daftar pemeriksaan yang harus dilakukan.
- Riwayat consent tidak boleh hilang ketika status atau pilihan berubah.
- Waktu persetujuan dan identitas pemberi persetujuan harus dicatat.

## 7.7 Digital Signature

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/patient-visits/:visitId/signatures` | Mengirim tanda tangan digital |
| GET | `/patient-visits/:visitId/signatures` | Mengambil informasi tanda tangan |

Format tanda tangan, metode verifikasi, penyimpanan, dan legalitasnya masih memerlukan keputusan tersendiri.

Endpoint ini tidak boleh dianggap siap diimplementasikan sebelum mekanisme digital signature disepakati.

## 7.8 Queue

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/queues/current` | Mengambil informasi antrian |
| GET | `/patient-visits/:visitId/queue` | Mengambil nomor antrian kunjungan |

Ketentuan:
- Antrian MCU dan GENERAL dipisahkan.
- Nomor antrian harus memiliki konteks klinik dan tanggal operasional.
- Nomor antrian tidak boleh bertabrakan dalam ruang lingkup antrian yang sama.
- Status antrian harus mengikuti proses operasional klinik.

# 8. CMS Authentication dan User API

**Domain Owner:** Backend Developer 1 untuk integrasi authentication; pengelolaan permission dikerjakan bersama sesuai kesepakatan.  
**Frontend Consumer:** Frontend Developer

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/auth/cms/login` | Login CMS |
| POST | `/auth/cms/logout` | Logout CMS |
| GET | `/auth/cms/me` | Mengambil informasi user aktif |
| GET | `/cms/users` | Mengambil daftar CMS user |
| GET | `/cms/users/:userId` | Mengambil detail CMS user |
| POST | `/cms/users` | Membuat CMS user |
| PATCH | `/cms/users/:userId` | Memperbarui CMS user |
| PATCH | `/cms/users/:userId/status` | Mengubah status CMS user |

Pengelolaan user harus mengikuti permission administrator yang disepakati.

# 9. CMS Operational API

**Domain Owner:** Backend Developer 1 — Core & Medical  
**Frontend Consumer:** Frontend Developer

## 9.1 Patient Management

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/cms/patients` | Daftar pasien |
| GET | `/cms/patients/:patientId` | Detail pasien |
| PATCH | `/cms/patients/:patientId` | Memperbarui data pasien |

Akses terhadap data pasien harus sesuai role dan kebutuhan operasional.

## 9.2 Registration dan Visit Management

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/cms/patient-visits` | Daftar kunjungan |
| GET | `/cms/patient-visits/:visitId` | Detail kunjungan |
| PATCH | `/cms/patient-visits/:visitId/status` | Memperbarui status kunjungan |

Status kunjungan harus menggunakan daftar status yang disepakati bersama.

## 9.3 Queue Management

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/cms/queues` | Mengambil daftar antrian |
| POST | `/cms/queues/:queueId/call` | Memanggil pasien |
| PATCH | `/cms/queues/:queueId/status` | Memperbarui status antrian |

Pemanggilan pasien dapat memicu notifikasi real-time melalui Socket.IO.

## 9.4 Vital Signs

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/patient-visits/:visitId/vital-signs` | Menyimpan tanda vital |
| GET | `/patient-visits/:visitId/vital-signs` | Mengambil tanda vital |

Data yang direncanakan:
- Berat badan.
- Tinggi badan.
- Tekanan darah.
- Suhu tubuh.
- Denyut nadi.
- Keluhan pasien.

Validasi nilai medis dan satuan harus disepakati dengan pihak klinik.

## 9.5 Examination Master

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/examinations` | Daftar pemeriksaan |
| GET | `/examinations/:examinationId` | Detail pemeriksaan |
| POST | `/examinations` | Membuat pemeriksaan |
| PATCH | `/examinations/:examinationId` | Memperbarui pemeriksaan |
| PATCH | `/examinations/:examinationId/status` | Mengubah status pemeriksaan |

Perubahan master pemeriksaan tidak boleh mengubah hasil pemeriksaan historis.

## 9.6 MCU Package

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/mcu-packages` | Daftar paket MCU |
| GET | `/mcu-packages/:packageId` | Detail paket MCU |
| POST | `/mcu-packages` | Membuat paket MCU |
| PATCH | `/mcu-packages/:packageId` | Memperbarui paket MCU |
| PATCH | `/mcu-packages/:packageId/status` | Mengubah status paket |

Paket MCU berisi kumpulan pemeriksaan.

Perubahan paket dan harga harus mempertahankan snapshot transaksi atau kunjungan yang sudah berjalan.

## 9.7 Examination Results

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/patient-visits/:visitId/examination-results` | Mengambil hasil pemeriksaan |
| POST | `/patient-visits/:visitId/examination-results` | Menambahkan hasil pemeriksaan |
| PATCH | `/examination-results/:resultId` | Memperbarui hasil pemeriksaan |

Perubahan hasil pemeriksaan harus memiliki riwayat perubahan sesuai kebijakan audit.

## 9.8 Diagnosis dan Medical Assessment

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/diagnosis-codes` | Mengambil master kode diagnosis |
| GET | `/diagnosis-codes/:diagnosisId` | Detail kode diagnosis |
| POST | `/patient-visits/:visitId/diagnoses` | Menambahkan diagnosis |
| GET | `/patient-visits/:visitId/diagnoses` | Mengambil diagnosis kunjungan |

Master diagnosis menggunakan referensi ICD-10 sesuai keputusan PRD.

AI diagnosis suggestion, apabila dikembangkan, hanya memberikan saran. Keputusan klinis tetap menjadi tanggung jawab tenaga medis yang berwenang.

## 9.9 Doctor Review dan Approval

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/patient-visits/:visitId/doctor-review` | Mengirim hasil untuk ditinjau dokter |
| POST | `/patient-visits/:visitId/approve` | Persetujuan dokter |
| POST | `/patient-visits/:visitId/revision` | Meminta revisi hasil |

Persetujuan harus mencatat dokter, waktu, dan status hasil yang disetujui.

Hasil yang belum disetujui dokter tidak boleh diperlakukan sebagai laporan medis final.

## 9.10 Medical Report

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/patient-visits/:visitId/medical-reports` | Membuat laporan medis |
| GET | `/patient-visits/:visitId/medical-reports` | Mengambil laporan medis |
| GET | `/medical-reports/:reportId` | Detail laporan medis |

Pembuatan laporan final mengikuti proses review dan approval dokter.

# 10. Document API

**Domain Owner:** Backend Developer 1 untuk dokumen medis; integrasi storage dan kebijakan akses dikoordinasikan bersama.

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/documents` | Membuat atau mengunggah dokumen |
| GET | `/documents/:documentId` | Mengambil metadata dokumen |
| GET | `/documents/:documentId/download` | Mengunduh dokumen melalui otorisasi |
| PATCH | `/documents/:documentId` | Memperbarui metadata dokumen |

Ketentuan:
- Dokumen medis disimpan pada private storage.
- Dokumen tidak boleh menggunakan public permanent URL.
- Backend memeriksa permission sebelum memberikan akses.
- Akses download harus dapat dicatat.
- Dokumen hasil pemeriksaan harus mempertahankan versi historis.
- File upload harus memiliki validasi tipe, ukuran, dan keamanan.

Provider storage, format file, dan mekanisme akses final masih harus ditentukan.

# 11. Company Management API

**Domain Owner:** Backend Developer 2 — Company & Business  
**Frontend Consumer:** Frontend Developer

## 11.1 Company

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/companies` | Daftar perusahaan |
| GET | `/companies/:companyId` | Detail perusahaan |
| POST | `/companies` | Membuat perusahaan |
| PATCH | `/companies/:companyId` | Memperbarui perusahaan |
| PATCH | `/companies/:companyId/status` | Mengubah status perusahaan |

## 11.2 Company Users

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/auth/company/login` | Login company user |
| POST | `/auth/company/logout` | Logout company user |
| GET | `/auth/company/me` | Informasi company user aktif |
| GET | `/companies/:companyId/users` | Daftar pengguna perusahaan |
| POST | `/companies/:companyId/users` | Membuat pengguna perusahaan |
| PATCH | `/companies/:companyId/users/:userId` | Memperbarui pengguna perusahaan |

## 11.3 Company Employees

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/companies/:companyId/employees` | Daftar karyawan perusahaan |
| POST | `/companies/:companyId/employees` | Menambahkan karyawan |
| GET | `/companies/:companyId/employees/:employeeId` | Detail karyawan |
| PATCH | `/companies/:companyId/employees/:employeeId` | Memperbarui data karyawan |

Riwayat hubungan pasien dengan perusahaan harus tetap terjaga ketika pasien berpindah perusahaan.

# 12. Company Portal API

**Domain Owner:** Backend Developer 2 — Company & Business  
**Frontend Consumer:** Frontend Developer

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/company-portal/dashboard` | Ringkasan perusahaan |
| GET | `/company-portal/employees` | Daftar karyawan |
| GET | `/company-portal/employees/:employeeId` | Detail karyawan |
| GET | `/company-portal/mcu-reports` | Daftar laporan MCU yang dapat diakses |
| GET | `/company-portal/mcu-reports/:reportId` | Detail laporan MCU |
| GET | `/company-portal/mcu-reports/:reportId/download` | Mengunduh laporan MCU |

Ketentuan:
- Company User hanya dapat mengakses data perusahaan yang menjadi kewenangannya.
- Perusahaan tidak otomatis memiliki akses terhadap seluruh rekam medis pasien.
- Akses laporan harus mengikuti consent, dasar pemrosesan yang sah, dan kebijakan klinik.
- Akses laporan harus dicatat dalam audit log.
- Data antarperusahaan tidak boleh saling terlihat.

# 13. Finance API

**Domain Owner:** Backend Developer 2 — Company & Business  
**Frontend Consumer:** Frontend Developer

## 13.1 Invoices

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/finance/invoices` | Daftar invoice |
| POST | `/finance/invoices` | Membuat invoice |
| GET | `/finance/invoices/:invoiceId` | Detail invoice |
| PATCH | `/finance/invoices/:invoiceId` | Memperbarui invoice sesuai kebijakan |
| PATCH | `/finance/invoices/:invoiceId/status` | Memperbarui status invoice |

## 13.2 Payments

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/finance/payments` | Daftar pembayaran |
| POST | `/finance/payments` | Mencatat pembayaran |
| GET | `/finance/payments/:paymentId` | Detail pembayaran |

## 13.3 Receivables

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/finance/receivables` | Daftar piutang |
| GET | `/finance/receivables/:companyId` | Ringkasan piutang perusahaan |

Piutang dihitung berdasarkan invoice dan pembayaran yang tercatat.

## 13.4 Expenses

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/finance/expenses` | Daftar pengeluaran |
| POST | `/finance/expenses` | Mencatat pengeluaran |
| GET | `/finance/expenses/:expenseId` | Detail pengeluaran |
| PATCH | `/finance/expenses/:expenseId` | Memperbarui pengeluaran sesuai kebijakan |

## 13.5 Expense Categories

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/finance/expense-categories` | Daftar kategori pengeluaran |
| POST | `/finance/expense-categories` | Membuat kategori |
| PATCH | `/finance/expense-categories/:categoryId` | Memperbarui kategori |

## 13.6 Financial Accounts

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/finance/accounts` | Daftar akun keuangan |
| POST | `/finance/accounts` | Membuat akun keuangan |
| PATCH | `/finance/accounts/:accountId` | Memperbarui akun |

Ketersediaan dan ruang lingkup financial account harus mengikuti kebutuhan operasional yang telah disetujui.

# 14. Executive Dashboard API

**Domain Owner:** Backend Developer 2 — Company & Business  
**Frontend Consumer:** Frontend Developer

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/dashboard/executive/summary` | Ringkasan eksekutif |
| GET | `/dashboard/executive/operations` | Ringkasan operasional |
| GET | `/dashboard/executive/medical` | Ringkasan aktivitas medis |
| GET | `/dashboard/executive/revenue` | Ringkasan pendapatan |
| GET | `/dashboard/executive/expenses` | Ringkasan pengeluaran |
| GET | `/dashboard/executive/receivables` | Ringkasan piutang |
| GET | `/dashboard/executive/companies` | Ringkasan performa perusahaan |

Dashboard harus menampilkan data sesuai permission pengguna.

Ringkasan manajemen tidak berarti pengguna otomatis dapat membuka seluruh rekam medis pasien.

# 15. Socket.IO Event Contract

**Domain Owner:** Backend Developer 1 untuk event antrian dan operasional awal.  
**Frontend Consumer:** Frontend Developer.

Socket.IO digunakan untuk kebutuhan notifikasi real-time, bukan sebagai pengganti REST API untuk seluruh operasi data.

## 15.1 Initial Event List

| Event | Direction | Fungsi |
|---|---|---|
| `queue:updated` | Server → Client | Perubahan data antrian |
| `queue:called` | Server → Client | Pasien dipanggil |
| `queue:statusChanged` | Server → Client | Status antrian berubah |
| `visit:statusChanged` | Server → Client | Status kunjungan berubah |

Nama event merupakan rancangan awal dan harus disepakati sebelum implementasi.

## 15.2 Event Payload

Contoh payload:

```json
{
  "event": "queue:called",
  "data": {
    "queueId": "QUEUE_ID",
    "visitId": "VISIT_ID",
    "queueNumber": "A-001",
    "serviceType": "MCU",
    "status": "CALLED"
  }
}
```

## 15.3 Socket Security

- Client harus melalui proses authentication.
- Server harus memeriksa authorization sebelum bergabung ke room.
- Room harus dibatasi berdasarkan konteks klinik dan kebutuhan akses.
- Jangan mengirim informasi medis sensitif melalui event umum.
- Client tidak boleh menentukan sendiri akses terhadap room.
- Reconnection harus menangani kemungkinan event terlewat.

Daftar room, mekanisme autentikasi Socket.IO, dan strategi pemulihan event masih memerlukan keputusan teknis.

# 16. Pagination, Filtering, dan Sorting

Endpoint daftar data dapat menggunakan query parameter berikut:

| Parameter | Fungsi |
|---|---|
| `page` | Nomor halaman |
| `limit` | Jumlah data per halaman |
| `search` | Pencarian |
| `sortBy` | Field pengurutan |
| `sortOrder` | Arah pengurutan |
| `startDate` | Filter tanggal awal |
| `endDate` | Filter tanggal akhir |
| `status` | Filter status |

Contoh:

`GET /api/v1/cms/patient-visits?page=1&limit=10&status=REGISTERED`

Ketentuan:
- Backend menentukan batas maksimum `limit`.
- Field yang dapat digunakan untuk sorting harus dibatasi.
- Filter harus divalidasi.
- Filter tidak boleh melewati batas akses pengguna.

# 17. Validasi dan Business Rules

Validasi dilakukan pada backend.

Frontend dapat melakukan validasi awal untuk meningkatkan pengalaman pengguna, tetapi validasi frontend tidak menggantikan validasi backend.

Setiap domain bertanggung jawab atas business rules masing-masing.

Contoh:
- Patient tidak boleh mengakses data pasien lain.
- Company User tidak boleh melihat data perusahaan lain.
- Invoice harus memiliki referensi transaksi yang valid.
- Pembayaran tidak boleh melebihi aturan pembayaran yang disepakati.
- Hasil pemeriksaan final harus melalui proses persetujuan dokter.
- Consent harus tercatat sebelum pemeriksaan yang memerlukannya dilakukan.
- Perubahan data historis harus mempertahankan jejak perubahan.

# 18. Audit Log

**Shared Responsibility:** Backend Developer 1 dan Backend Developer 2.

Aktivitas yang memerlukan audit log mengikuti PRD dan DATABASE Design, antara lain:
- Login dan logout.
- Perubahan akun dan permission.
- Perubahan paket serta harga.
- Pembuatan dan perubahan kunjungan.
- Persetujuan consent.
- Pemanggilan pasien.
- Perubahan hasil pemeriksaan.
- Persetujuan dokter.
- Pembuatan dan perubahan laporan medis.
- Download dokumen medis.
- Pembuatan invoice.
- Pencatatan pembayaran.
- Pencatatan pengeluaran.
- Perubahan konfigurasi akses.

Audit log tidak boleh menyediakan mekanisme perubahan atau penghapusan sembarangan oleh pengguna aplikasi.

# 19. API Ownership dan Pembagian Developer

## 19.1 Frontend Developer

Tanggung jawab:
- Patient Portal UI.
- CMS UI.
- Company Portal UI.
- Finance UI.
- Executive Dashboard UI.
- Integrasi REST API.
- Integrasi Socket.IO Client.
- Loading, error, empty, dan success state.
- Menyesuaikan UI berdasarkan role dan permission.
- Menjaga frontend mengikuti kontrak API yang disepakati.

Frontend tidak bertanggung jawab membuat business rules utama atau mengakses MongoDB secara langsung.

## 19.2 Backend Developer 1 — Core & Medical

Tanggung jawab utama:
- Patient identity dan patient account.
- Patient visit.
- Consent.
- Queue.
- CMS authentication yang terintegrasi dengan sistem bersama.
- Examination master.
- MCU package dan package examination.
- Vital signs.
- Medical records.
- Examination results.
- Diagnosis dan ICD-10.
- Doctor review dan approval.
- Medical reports.
- Dokumen medis.
- Event Socket.IO untuk operasional awal.

Backend Developer 1 menjadi pemilik definisi data dan business rules domain Core & Medical.

## 19.3 Backend Developer 2 — Company & Business

Tanggung jawab utama:
- Company master.
- Company users.
- Company employees.
- Company Portal API.
- Company report access.
- Invoice.
- Payment.
- Receivables.
- Expenses.
- Expense categories.
- Financial accounts.
- Executive Dashboard API.

Backend Developer 2 menggunakan referensi domain pasien, kunjungan, dan laporan yang disediakan Backend Developer 1. Tidak membuat duplikasi collection atau model Core & Medical.

## 19.4 Shared Responsibility

Hal yang harus disepakati bersama:
- Authentication dan session contract.
- Role dan permission.
- Klinik dan batas akses data.
- Audit log.
- Document storage.
- Error handling.
- API versioning.
- Environment configuration.
- Testing dan integrasi.

# 20. API Development Workflow

Sebelum membuat endpoint:

1. Periksa apakah endpoint sudah tercantum dalam dokumen ini.
2. Pastikan domain owner endpoint.
3. Pastikan collection dan field mengacu pada `DATABASE.md`.
4. Sepakati request dan response.
5. Sepakati validasi dan permission.
6. Implementasikan endpoint.
7. Uji endpoint.
8. Berikan contoh request dan response kepada frontend developer.
9. Perbarui dokumentasi apabila ada perubahan.

Frontend developer mengintegrasikan endpoint setelah kontrak dan implementasi yang diperlukan tersedia.

# 21. API Testing

Setiap endpoint perlu diuji untuk:
- Success response.
- Invalid request.
- Missing required fields.
- Unauthorized access.
- Forbidden access.
- Data not found.
- Duplicate atau conflict data.
- Business rule violation.
- Internal server error.

Pengujian harus mencakup batas akses antar pasien, antarperusahaan, dan antarrole.

Tools pengujian API dapat ditentukan berdasarkan kebutuhan tim. Tidak perlu menambahkan dependency baru tanpa alasan yang jelas.

# 22. Perubahan API Contract

Perubahan endpoint, request, response, status code, dan permission harus:
- Dicatat dalam dokumen ini.
- Dikomunikasikan kepada developer terkait.
- Memperbarui frontend apabila berdampak pada integrasi.
- Tidak mengubah kontrak secara diam-diam.
- Mempertimbangkan kompatibilitas implementasi yang sudah berjalan.

Perubahan besar harus mendapatkan persetujuan tim sebelum diterapkan.

# 23. Keputusan Teknis yang Masih Terbuka

Hal berikut belum boleh dianggap final sebelum disepakati:

1. Port dan domain API server.
2. Pemisahan aplikasi API server dari Next.js CMS.
3. Struktur response final.
4. Format pagination final.
5. Detail session management.
6. Daftar role dan permission final.
7. Mekanisme Google Login.
8. Mekanisme digital signature.
9. Provider private document storage.
10. Mekanisme upload dan download dokumen.
11. Strategi Socket.IO room dan authentication.
12. Daftar status visit dan queue.
13. Format error code final.
14. Strategi API testing dan dokumentasi endpoint.
15. Strategi audit log dan transaksi database.

Keputusan tersebut harus dicatat dan disepakati sebelum domain terkait dikembangkan.

---

**End of Document — MEIDAC API Contract v0.1**
