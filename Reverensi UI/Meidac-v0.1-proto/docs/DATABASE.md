# MEIDAC — DATABASE DESIGN DOCUMENT

**Product:** MEIDAC  
**Full Name:** Medical Integration for Digital Administration and Care  
**Document Version:** 0.1  
**Product Version:** 0.1  
**Database:** MongoDB Atlas  
**Database Name:** meidac  
**Initial Implementation:** Klinik Sagraha Husada  
**Status:** Initial Database Baseline  
**Reference:** `docs/PRD.md`, `docs/ARCHITECTURE.md`

---

# 1. Tujuan Dokumen

Dokumen ini menjadi pedoman rancangan database MEIDAC bagi seluruh backend developer.

Tujuannya:
- Menyamakan struktur data yang digunakan tim.
- Menetapkan fungsi setiap collection.
- Menentukan relasi antarcollection.
- Menghindari duplikasi data dan model.
- Menjaga konsistensi data historis.
- Menentukan kepemilikan domain database.
- Menjadi acuan integrasi API dan frontend.

Dokumen ini merupakan rancangan logical database. Struktur final setiap field harus disepakati sebelum implementasi.

# 2. Database Configuration

Database utama:

| Properti | Nilai |
|---|---|
| Database Provider | MongoDB Atlas |
| Database Name | `meidac` |
| Database Driver | MongoDB Node.js Driver |
| Data Format | BSON |
| Primary Identifier | ObjectId |

Seluruh aplikasi menggunakan database utama yang sama sesuai arsitektur MEIDAC.

Akses database hanya dilakukan melalui server. Browser tidak boleh terhubung langsung ke MongoDB.

# 3. Prinsip Database Design

1. Satu pasien memiliki satu identitas pasien.
2. Satu pasien dapat memiliki banyak kunjungan.
3. Setiap kunjungan memiliki konteks pelayanan sendiri.
4. Perusahaan pasien dapat berubah sepanjang waktu.
5. Data historis tidak boleh hilang ketika master data berubah.
6. Relasi antarcollection menggunakan referensi ID.
7. Data sensitif hanya diakses sesuai role dan ownership.
8. Setiap perubahan penting dapat ditelusuri.
9. Collection dibuat sesuai kebutuhan tahap pengembangan.
10. Tidak semua collection harus dibuat sekaligus.

# 4. Collection Overview

Berikut 23 collection yang direncanakan dalam database MEIDAC.

| No. | Collection | Domain | Backend Owner |
|---:|---|---|---|
| 1 | `patients` | Patient | Backend 1 |
| 2 | `patientAccounts` | Authentication | Backend 1 |
| 3 | `patientVisits` | Visit Management | Backend 1 |
| 4 | `consents` | Consent | Backend 1 |
| 5 | `cmsUsers` | CMS Authentication | Backend 1 / koordinasi |
| 6 | `companies` | Company | Backend 2 |
| 7 | `companyUsers` | Company Authentication | Backend 2 |
| 8 | `companyEmployees` | Company Relationship | Backend 2 |
| 9 | `mcuPackages` | MCU Package | Backend 1 |
| 10 | `examinations` | Examination Master | Backend 1 |
| 11 | `packageExaminations` | Package Relationship | Backend 1 |
| 12 | `medicalRecords` | Medical Record | Backend 1 |
| 13 | `examinationResults` | Examination Result | Backend 1 |
| 14 | `diagnosisCodes` | ICD-10 | Backend 1 |
| 15 | `medicalReports` | Medical Report | Backend 1 |
| 16 | `documents` | Document Management | Backend 1 / koordinasi |
| 17 | `invoices` | Finance | Backend 2 |
| 18 | `payments` | Finance | Backend 2 |
| 19 | `expenses` | Finance | Backend 2 |
| 20 | `expenseCategories` | Finance | Backend 2 |
| 21 | `financialAccounts` | Finance | Backend 2 |
| 22 | `auditLogs` | Audit | Bersama |
| 23 | `queues` | Queue Management | Backend 1 |

**Catatan:** Daftar ini mencakup 23 collection yang direncanakan. `queues` ditambahkan sebagai collection terpisah untuk pengelolaan antrean pasien.

# 5. Konvensi Data

## 5.1. Identifier

Gunakan `_id` sebagai identifier utama MongoDB.

Relasi menggunakan nama field yang konsisten:
- `patientId`
- `visitId`
- `companyId`
- `userId`
- `packageId`
- `examinationId`
- `invoiceId`
- `documentId`

Referensi harus menggunakan tipe data yang konsisten, yaitu ObjectId jika menggunakan MongoDB ObjectId.

## 5.2. Timestamp

Gunakan BSON Date untuk waktu.

Field umum:
- `createdAt`
- `updatedAt`

Field tambahan sesuai kebutuhan:
- `verifiedAt`
- `signedAt`
- `approvedAt`
- `paidAt`
- `deletedAt`

Waktu disimpan dalam UTC dan ditampilkan sesuai zona waktu operasional klinik.

## 5.3. Status

Status harus menggunakan nilai yang disepakati dan konsisten.

Hindari:
- Penulisan status bebas.
- Perbedaan huruf besar/kecil.
- Penggunaan satu status untuk beberapa kondisi yang berbeda.

Daftar status final ditentukan pada API Contract dan implementasi domain terkait.

# 6. Detail Collection

Field di bawah merupakan rancangan awal. Backend owner harus menyepakati field final, tipe data, validasi, dan index sebelum implementasi.

## 6.1. `patients`

**Owner:** Backend Developer 1  
**Fungsi:** Menyimpan identitas utama pasien.

Rancangan field:
| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID pasien |
| `medicalRecordNumber` | String | Nomor rekam medis |
| `fullName` | String | Nama lengkap |
| `birthPlace` | String | Tempat lahir |
| `birthDate` | Date | Tanggal lahir |
| `address` | String | Alamat |
| `district` | String | Kecamatan |
| `subDistrict` | String | Kelurahan |
| `city` | String | Kabupaten/kota |
| `province` | String | Provinsi |
| `nationality` | String | Kewarganegaraan |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Nomor rekam medis harus memiliki aturan pembentukan dan keunikan yang disepakati.

Data perusahaan dan posisi kerja yang dapat berubah tidak boleh hanya disimpan sebagai identitas permanen pasien.

## 6.2. `patientAccounts`

**Owner:** Backend Developer 1  
**Fungsi:** Menyimpan akun login pasien.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID akun |
| `patientId` | ObjectId | Referensi pasien |
| `email` | String | Email login |
| `passwordHash` | String | Hash password |
| `emailVerifiedAt` | Date / Null | Waktu verifikasi |
| `status` | String | Status akun |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Ketentuan:
- Password tidak boleh disimpan sebagai plaintext.
- Email memiliki aturan normalisasi.
- Akun harus terhubung dengan identitas pasien.
- Aturan unique email ditetapkan sesuai keputusan autentikasi. Keberadaan `emailVerifiedAt` tidak berarti verifikasi email wajib dilakukan sebelum login. Mekanisme verifikasi masih menunggu keputusan tim.

## 6.3. `patientVisits`

**Owner:** Backend Developer 1  
**Fungsi:** Menyimpan setiap kunjungan pasien.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID kunjungan |
| `patientId` | ObjectId | Referensi pasien |
| `serviceType` | String | MCU / GENERAL |
| `visitDate` | Date | Tanggal kunjungan |
| `status` | String | Status kunjungan |
| `companyId` | ObjectId / Null | Perusahaan terkait |
| `packageId` | ObjectId / Null | Paket MCU |
| `packageSnapshot` | Object | Snapshot paket saat transaksi |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Satu pasien dapat memiliki banyak `patientVisits`.

Setiap kunjungan merupakan transaksi pelayanan yang berbeda.

Informasi antrean disimpan pada collection `queues` yang terhubung melalui `visitId`. `patientVisits` dan `queues` memiliki status serta siklus operasional masing-masing.

## 6.4. `consents`

**Owner:** Backend Developer 1  
**Fungsi:** Menyimpan persetujuan pasien.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID consent |
| `patientId` | ObjectId | Referensi pasien |
| `visitId` | ObjectId | Referensi kunjungan |
| `consentType` | String | Jenis persetujuan |
| `decision` | String | AGREED / DECLINED |
| `consentTextVersion` | String | Versi teks persetujuan |
| `signedAt` | Date | Waktu persetujuan |
| `documentId` | ObjectId / Null | Bukti dokumen |
| `createdAt` | Date | Waktu dibuat |

Consent harus terhubung dengan kunjungan yang benar.

Perubahan teks consent tidak boleh mengubah bukti persetujuan yang sudah diberikan sebelumnya.

Penyimpanan tanda tangan digital belum ditetapkan. Relasi antara tanda tangan, consent, dan dokumen akan ditentukan setelah mekanisme digital signature disepakati.

## 6.5. `cmsUsers`

**Owner:** Backend Developer 1 sebagai koordinator autentikasi CMS.

**Fungsi:** Menyimpan akun pengguna internal klinik.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID pengguna |
| `name` | String | Nama pengguna |
| `email` | String | Email |
| `passwordHash` | String | Hash password |
| `role` | String | Role CMS |
| `status` | String | Status akun |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Role mengikuti PRD:
- SUPER_ADMIN
- REGISTRATION
- DOCTOR
- FINANCE
- MANAGEMENT

Hak akses tidak cukup hanya berdasarkan nilai role; setiap tindakan tetap harus diperiksa pada server.

## 6.6. `companies`

**Owner:** Backend Developer 2  
**Fungsi:** Menyimpan master perusahaan.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID perusahaan |
| `name` | String | Nama perusahaan |
| `code` | String | Kode perusahaan |
| `address` | String | Alamat |
| `contactEmail` | String | Email kontak |
| `phone` | String | Nomor kontak |
| `status` | String | Status perusahaan |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Kode perusahaan harus memiliki aturan keunikan yang disepakati.

## 6.7. `companyUsers`

**Owner:** Backend Developer 2  
**Fungsi:** Menyimpan akun pengguna portal perusahaan.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID akun |
| `companyId` | ObjectId | Referensi perusahaan |
| `name` | String | Nama pengguna |
| `email` | String | Email login |
| `passwordHash` | String | Hash password |
| `status` | String | Status akun |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Setiap company user harus terikat pada perusahaan tertentu.

## 6.8. `companyEmployees`

**Owner:** Backend Developer 2  
**Fungsi:** Menyimpan relasi perusahaan dan karyawan.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID relasi |
| `companyId` | ObjectId | Referensi perusahaan |
| `patientId` | ObjectId | Referensi pasien |
| `position` | String | Posisi pekerjaan |
| `startDate` | Date | Awal hubungan |
| `endDate` | Date / Null | Akhir hubungan |
| `status` | String | Status hubungan |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Satu pasien dapat memiliki beberapa riwayat hubungan perusahaan.

Perubahan perusahaan tidak boleh menghapus hubungan perusahaan sebelumnya.

## 6.9. `mcuPackages`

**Owner:** Backend Developer 1  
**Fungsi:** Menyimpan master paket MCU.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID paket |
| `code` | String | Kode paket |
| `name` | String | Nama paket |
| `description` | String | Deskripsi |
| `price` | Number | Harga paket |
| `version` | Number | Versi paket |
| `status` | String | Status paket |
| `createdBy` | ObjectId | Pembuat |
| `updatedBy` | ObjectId | Pengubah |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Registration memiliki kewenangan mengelola paket dan harga sesuai permission.

Finance dapat melihat harga tetapi tidak dapat mengubahnya.

## 6.10. `examinations`

**Owner:** Backend Developer 1  
**Fungsi:** Master pemeriksaan.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID pemeriksaan |
| `code` | String | Kode pemeriksaan |
| `name` | String | Nama pemeriksaan |
| `category` | String | Kategori |
| `description` | String | Deskripsi |
| `status` | String | Status pemeriksaan |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Master pemeriksaan dapat digunakan oleh banyak paket MCU.

## 6.11. `packageExaminations`

**Owner:** Backend Developer 1  
**Fungsi:** Relasi paket MCU dan pemeriksaan.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID relasi |
| `packageId` | ObjectId | Referensi paket |
| `examinationId` | ObjectId | Referensi pemeriksaan |
| `createdAt` | Date | Waktu dibuat |

Collection ini menghubungkan:
- Satu paket dengan banyak pemeriksaan.
- Satu pemeriksaan dengan banyak paket.

Hindari duplikasi pasangan `packageId` dan `examinationId`.

## 6.12. `medicalRecords`

**Owner:** Backend Developer 1  
**Fungsi:** Rekam medis pasien.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID rekam medis |
| `patientId` | ObjectId | Referensi pasien |
| `medicalRecordNumber` | String | Nomor rekam medis |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Struktur detail rekam medis harus disesuaikan dengan kebutuhan klinis dan kebijakan pencatatan.

Jangan menduplikasi seluruh identitas pasien tanpa alasan. Gunakan referensi ke `patients`.

## 6.13. `examinationResults`

**Owner:** Backend Developer 1  
**Fungsi:** Menyimpan hasil pemeriksaan.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID hasil |
| `patientId` | ObjectId | Referensi pasien |
| `visitId` | ObjectId | Referensi kunjungan |
| `examinationId` | ObjectId | Referensi pemeriksaan |
| `result` | Object / sesuai tipe | Hasil pemeriksaan |
| `unit` | String / Null | Satuan |
| `referenceRange` | Object / Null | Nilai rujukan |
| `status` | String | Status hasil |
| `enteredBy` | ObjectId | Penginput |
| `reviewedBy` | ObjectId / Null | Pemeriksa/reviewer |
| `reviewedAt` | Date / Null | Waktu review |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Struktur hasil harus disesuaikan dengan jenis pemeriksaan.

Perubahan hasil medis harus memiliki jejak revisi dan tidak boleh menghilangkan histori sebelumnya.

## 6.14. `diagnosisCodes`

**Owner:** Backend Developer 1  
**Fungsi:** Master kode diagnosis ICD-10.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID kode |
| `code` | String | Kode ICD-10 |
| `description` | String | Deskripsi |
| `category` | String / Null | Kategori |
| `version` | String | Versi sumber data |
| `status` | String | Status kode |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Kode diagnosis harus dapat ditelusuri ke sumber dan versi master yang digunakan.

## 6.15. `medicalReports`

**Owner:** Backend Developer 1  
**Fungsi:** Resume dan laporan medis.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID laporan |
| `patientId` | ObjectId | Referensi pasien |
| `visitId` | ObjectId | Referensi kunjungan |
| `documentId` | ObjectId | Referensi dokumen |
| `version` | Number | Versi resume |
| `status` | String | Status resume |
| `approvedBy` | ObjectId | Dokter yang menyetujui |
| `approvedAt` | Date | Waktu persetujuan |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Resume harus memiliki versi.

Hanya resume yang sudah disetujui sesuai proses klinis yang dapat diperlakukan sebagai laporan final.

## 6.16. `documents`

**Owner:** Backend Developer 1 untuk integrasi dokumen medis; penggunaan lintas domain dikoordinasikan bersama Backend Developer 2.

**Fungsi:** Menyimpan metadata file.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID dokumen |
| `ownerType` | String | Jenis pemilik |
| `ownerId` | ObjectId | ID pemilik |
| `patientId` | ObjectId / Null | Referensi pasien |
| `visitId` | ObjectId / Null | Referensi kunjungan |
| `documentType` | String | Jenis dokumen |
| `storageKey` | String | Lokasi internal file |
| `mimeType` | String | Jenis file |
| `size` | Number | Ukuran file |
| `createdBy` | ObjectId | Pembuat dokumen |
| `createdAt` | Date | Waktu dibuat |

Ketentuan:
- File medis tidak boleh disimpan di direktori publik.
- `storageKey` bukan URL publik.
- Download harus melalui pemeriksaan otorisasi server.
- Dokumen harus dapat ditelusuri berdasarkan pemilik dan kunjungan.

## 6.17. `invoices`

**Owner:** Backend Developer 2  
**Fungsi:** Menyimpan tagihan.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID invoice |
| `invoiceNumber` | String | Nomor invoice |
| `companyId` | ObjectId / Null | Perusahaan |
| `patientId` | ObjectId | Pasien terkait |
| `visitId` | ObjectId | Kunjungan terkait |
| `itemsSnapshot` | Array | Rincian tagihan |
| `subtotal` | Number | Subtotal |
| `discount` | Number | Diskon |
| `tax` | Number | Pajak |
| `total` | Number | Total |
| `status` | String | Status invoice |
| `issuedAt` | Date | Tanggal penerbitan |
| `dueAt` | Date / Null | Jatuh tempo |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Harga pada invoice harus menjadi snapshot transaksi.

Perubahan harga master tidak boleh mengubah invoice yang sudah diterbitkan.

## 6.18. `payments`

**Owner:** Backend Developer 2  
**Fungsi:** Mencatat pembayaran invoice.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID pembayaran |
| `invoiceId` | ObjectId | Referensi invoice |
| `amount` | Number | Nominal pembayaran |
| `paymentMethod` | String | Metode pembayaran |
| `reference` | String / Null | Referensi pembayaran |
| `paidAt` | Date | Waktu pembayaran |
| `status` | String | Status pembayaran |
| `recordedBy` | ObjectId | Penginput |
| `createdAt` | Date | Waktu dibuat |

Satu invoice dapat memiliki beberapa pembayaran.

Pembayaran sebagian harus dapat dicatat tanpa menimpa nilai invoice.

## 6.19. `expenses`

**Owner:** Backend Developer 2  
**Fungsi:** Mencatat pengeluaran.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID pengeluaran |
| `expenseNumber` | String | Nomor pengeluaran |
| `categoryId` | ObjectId | Kategori pengeluaran |
| `description` | String | Keterangan |
| `amount` | Number | Nominal |
| `expenseDate` | Date | Tanggal pengeluaran |
| `documentId` | ObjectId / Null | Bukti pengeluaran |
| `status` | String | Status |
| `recordedBy` | ObjectId | Penginput |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Setiap pengeluaran harus memiliki kategori yang sesuai.

## 6.20. `expenseCategories`

**Owner:** Backend Developer 2  
**Fungsi:** Master kategori pengeluaran.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID kategori |
| `name` | String | Nama kategori |
| `description` | String | Deskripsi |
| `status` | String | Status |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Kategori digunakan untuk pengelompokan dan laporan pengeluaran.

## 6.21. `financialAccounts`

**Owner:** Backend Developer 2  
**Fungsi:** Klasifikasi akun keuangan jika kebutuhan laporan memerlukannya.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID akun |
| `code` | String | Kode akun |
| `name` | String | Nama akun |
| `type` | String | Jenis akun |
| `parentId` | ObjectId / Null | Akun induk |
| `status` | String | Status |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Detail struktur akun harus ditetapkan bersama kebutuhan laporan keuangan.

## 6.22. `auditLogs`

**Owner:** Seluruh backend developer sesuai domain aktivitas.

**Fungsi:** Mencatat aktivitas penting sistem.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID log |
| `actorType` | String | Jenis aktor |
| `actorId` | ObjectId | ID aktor |
| `action` | String | Tindakan |
| `resourceType` | String | Jenis resource |
| `resourceId` | ObjectId | ID resource |
| `timestamp` | Date | Waktu kejadian |
| `metadata` | Object | Metadata yang aman |

Jangan mencatat password, token, API key, atau data medis berlebihan.

Audit log harus memiliki pembatasan akses dan tidak boleh dapat diubah sembarangan.

## 6.23. `queues`

**Owner:** Backend Developer 1  
**Fungsi:** Menyimpan data antrean untuk setiap kunjungan pasien.

| Field | Tipe | Keterangan |
|---|---|---|
| `_id` | ObjectId | ID antrean |
| `visitId` | ObjectId | Referensi kunjungan |
| `patientId` | ObjectId | Referensi pasien |
| `serviceType` | String | MCU / GENERAL |
| `queueDate` | Date | Tanggal operasional antrean |
| `queueNumber` | String | Nomor antrean |
| `status` | String | Status antrean |
| `calledAt` | Date / Null | Waktu pasien dipanggil |
| `completedAt` | Date / Null | Waktu antrean selesai |
| `createdAt` | Date | Waktu dibuat |
| `updatedAt` | Date | Waktu diperbarui |

Ketentuan:
- Satu kunjungan hanya memiliki satu antrean aktif sesuai alur pelayanan awal.
- Antrean MCU dan GENERAL dikelola secara terpisah.
- Nomor antrean memiliki konteks tanggal operasional dan jenis layanan.
- Pembuatan antrean dilakukan otomatis setelah consent dan bukti tanda tangan berhasil disimpan. Implementasinya menunggu keputusan mekanisme digital signature.
- Backend harus mencegah antrean ganda ketika request dikirim ulang.
- Status antrean dikelola terpisah dari status kunjungan.
- Kandidat unique index nomor antrean menggunakan kombinasi tanggal operasional, jenis layanan, dan nomor antrean.
- `visitId` harus dilindungi dari pembuatan antrean aktif ganda.

# 7. Relasi Antarcollection

Gambaran relasi utama:

```text
patients
   |
   +---- patientAccounts
   |
   +---- patientVisits
             |
             +---- consents
             |
             +---- queues
             |
             +---- examinationResults
             |          |
             |          +---- examinations
             |
             +---- medicalRecords
             |
             +---- medicalReports
             |          |
             |          +---- documents
             |
             +---- invoices
                        |
                        +---- payments


companies
   |
   +---- companyUsers
   |
   +---- companyEmployees
   |          |
   |          +---- patients
   |
   +---- invoices


mcuPackages
   |
   +---- packageExaminations
               |
               +---- examinations


expenses
   |
   +---- expenseCategories


cmsUsers
   |
   +---- auditLogs


financialAccounts
   |
   +---- transaksi keuangan sesuai desain final
```

Diagram tersebut menunjukkan relasi logis. Implementasi aktual menggunakan referensi ID dan aturan validasi pada backend.

# 8. Aturan Kepemilikan Data

## 8.1. Backend Developer 1

Bertanggung jawab atas:
- `patients`
- `patientAccounts`
- `patientVisits`
- `consents`
- `queues`
- `cmsUsers` bersama koordinasi autentikasi
- `mcuPackages`
- `examinations`
- `packageExaminations`
- `medicalRecords`
- `examinationResults`
- `diagnosisCodes`
- `medicalReports`
- `documents` untuk domain medis

## 8.2. Backend Developer 2

Bertanggung jawab atas:
- `companies`
- `companyUsers`
- `companyEmployees`
- `invoices`
- `payments`
- `expenses`
- `expenseCategories`
- `financialAccounts`

## 8.3. Shared Responsibility

- `auditLogs`
- Integrasi authentication dan authorization.
- Integrasi dokumen lintas domain.
- Integrasi company dengan visit dan medical report.
- Integrasi data keuangan dengan kunjungan.

Perubahan collection yang dimiliki developer lain harus dibahas bersama owner domain.

# 9. Data Historis dan Snapshot

MEIDAC harus mempertahankan histori.

Ketentuan:
1. Perubahan harga paket tidak mengubah transaksi sebelumnya.
2. Perubahan paket tidak mengubah pemeriksaan pada kunjungan lama.
3. Perubahan perusahaan tidak menghapus riwayat perusahaan pasien.
4. Perubahan hasil medis harus dapat ditelusuri.
5. Perubahan resume harus menghasilkan versi baru.
6. Perubahan teks consent tidak mengubah consent yang telah disetujui.
7. Perubahan invoice harus melalui mekanisme koreksi yang dapat diaudit.

# 10. Index dan Data Integrity

Index dibuat berdasarkan kebutuhan query yang nyata.

Kandidat index:
- `patients.medicalRecordNumber`
- `patientAccounts.email`
- `cmsUsers.email`
- `companyUsers.email`
- `companies.code`
- `diagnosisCodes.code`
- `invoices.invoiceNumber`
- `patientVisits.patientId`
- `patientVisits.visitDate`
- `queues.visitId`
- `queues.queueDate`
- `queues.serviceType`
- `companyEmployees.companyId`
- `companyEmployees.patientId`
- `examinationResults.visitId`
- `payments.invoiceId`

Unique index hanya diterapkan setelah aturan keunikan field disepakati.

Validasi relasi tetap harus dilakukan oleh backend karena MongoDB tidak otomatis menyediakan foreign key seperti relational database.

# 11. Security dan Data Access

1. Patient hanya dapat membaca data miliknya.
2. CMS user hanya dapat mengakses data sesuai role dan tanggung jawab.
3. Company user hanya dapat membaca data dalam cakupan perusahaannya.
4. Company A tidak boleh mengakses data Company B.
5. Akses dokumen harus divalidasi saat setiap request download.
6. Finance tidak otomatis memiliki akses ke seluruh isi rekam medis.
7. Management memperoleh akses sesuai permission.
8. Query database wajib menggunakan filter ownership yang benar.
9. Data sensitif tidak boleh dikirim ke frontend jika tidak dibutuhkan.
10. Audit log mencatat aktivitas sensitif.

# 12. Transaction dan Konsistensi

Operasi yang melibatkan lebih dari satu collection perlu dievaluasi kebutuhan konsistensinya.

Contoh:
- Pembuatan akun pasien dan identitas pasien.
- Pembuatan kunjungan dan data antrean.
- Pembuatan invoice dan rincian transaksi.
- Pencatatan pembayaran dan pembaruan status invoice.
- Pembuatan resume dan metadata dokumen.

MongoDB transaction dapat digunakan jika konfigurasi deployment mendukungnya.

Jika tidak menggunakan transaction, backend harus merancang mekanisme pencegahan data setengah jadi, pengulangan request, dan pemulihan kegagalan.

# 13. Database Development Rules

- Jangan membuat collection baru tanpa alasan kebutuhan produk.
- Jangan mengubah nama collection tanpa koordinasi.
- Jangan mengubah arti field yang sudah digunakan.
- Jangan menghapus histori transaksi atau medis secara sembarangan.
- Jangan membuat duplikasi model domain milik developer lain.
- Setiap perubahan schema harus memperbarui dokumen ini.
- Perubahan schema yang memengaruhi API harus memperbarui API Contract.
- Gunakan data dummy untuk pengujian.
- Jangan memasukkan data pasien asli ke log atau repository.

# 14. Hal yang Masih Memerlukan Keputusan

Sebelum implementasi detail, tim harus menyepakati:

1. Format nomor rekam medis.
2. Format dan aturan keunikan nomor antrean pada collection `queues`.
3. Struktur detail hasil setiap jenis pemeriksaan.
4. Struktur final rekam medis.
6. Mekanisme versioning hasil medis.
7. Format dan sumber master ICD-10.
8. Struktur snapshot paket dan harga.
9. Struktur employment history.
10. Format invoice dan aturan pajak.
11. Struktur financial accounts.
12. Provider dan struktur penyimpanan dokumen privat.
13. Retensi dan backup data.
14. Strategi transaction dan konsistensi data.
15. Mekanisme penyimpanan dan relasi tanda tangan digital.
16. Kebijakan verifikasi email pasien.

Keputusan tersebut harus dicatat sebelum domain terkait dikembangkan.

---

**End of Document — MEIDAC Database v0.1**
