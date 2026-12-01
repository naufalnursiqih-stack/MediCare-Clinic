# PRODUCT REQUIREMENTS DOCUMENT (PRD)
# MEIDAC
## Medical Integration for Digital Administration and Care

**Product:** MEIDAC
**Product Category:** Healthcare Information & Clinic Operations Management System
**Initial Implementation:** Klinik Sagraha Husada
**Document Version:** 0.1
**Date:** 22 November 2026
**Status:** Initial Product Baseline
**Product Vision:** Next-generation Health Operations

---

# 1. Ringkasan Produk

## 1.1. Latar Belakang

MEIDAC merupakan platform digital untuk mengintegrasikan proses operasional klinik, pelayanan medis, pengelolaan keuangan, dan hubungan kerja sama perusahaan.

Sistem ini dirancang untuk mengelola seluruh siklus pelayanan pasien, mulai dari pendaftaran, pemilihan layanan, persetujuan pemeriksaan, antrean, registrasi, pemeriksaan medis, pencatatan hasil, review dokter, hingga pembuatan resume medis.

Selain pelayanan klinik, MEIDAC juga mendukung kebutuhan manajemen bisnis, meliputi:
- Pembuatan paket Medical Check Up (MCU).
- Penetapan harga paket MCU.
- Pengelolaan invoice dan pembayaran.
- Pengelolaan piutang perusahaan.
- Pencatatan pengeluaran dan biaya operasional.
- Penyusunan laporan keuangan.
- Pengelolaan perusahaan yang bekerja sama.
- Portal perusahaan untuk mengakses hasil MCU karyawan.
- Dashboard pimpinan untuk memantau kinerja klinik.

MEIDAC tidak hanya berfungsi sebagai aplikasi pendaftaran, tetapi sebagai sistem yang menghubungkan proses pelayanan kesehatan dengan administrasi dan pengelolaan bisnis klinik.

## 1.2. Visi Produk

Membangun platform digital kesehatan yang terintegrasi, aman, terukur, dan dapat dikembangkan untuk mendukung operasional klinik serta pengambilan keputusan manajemen.

## 1.3. Tujuan Produk

1. Mendigitalisasi seluruh alur pelayanan pasien.
2. Menyediakan identitas pasien dan rekam medis yang terintegrasi.
3. Mengelola paket MCU dan harga layanan.
4. Mengintegrasikan hasil pemeriksaan ke dalam resume medis.
5. Mengotomatisasi pembuatan laporan MCU dalam format PDF.
6. Menyediakan portal perusahaan untuk mengakses laporan karyawan sesuai kewenangan.
7. Mengelola transaksi dan laporan keuangan klinik.
8. Menyediakan dashboard operasional untuk petugas.
9. Menyediakan dashboard eksekutif untuk pimpinan.
10. Menjaga kerahasiaan data pribadi dan data kesehatan pasien.

---

# 2. Ruang Lingkup Produk

## 2.1. Implementasi Saat Ini

Implementasi awal MEIDAC difokuskan pada Klinik Sagraha Husada.

MEIDAC dirancang dengan beberapa modul utama:
- Patient Portal.
- Clinic Management System (CMS).
- Medical Management.
- Finance Management.
- Company Portal.
- Executive Dashboard.

Seluruh modul tersebut merupakan bagian dari ruang lingkup produk MEIDAC,
tetapi tidak dibangun secara bersamaan.

Implementasi dilakukan secara bertahap berdasarkan sembilan tahap roadmap
pengembangan yang ditetapkan dalam dokumen ini. Setiap tahap harus
diselesaikan dan diverifikasi sebelum pengembangan berlanjut ke tahap berikutnya.

Implementasi aktif mengikuti tahap yang sedang berjalan, bukan seluruh
modul produk sekaligus.

## 2.2. Prinsip Utama Sistem

1. Satu pasien memiliki satu identitas utama.
2. Satu pasien dapat memiliki banyak kunjungan.
3. Setiap kunjungan memiliki data pelayanan tersendiri.
4. Setiap pemeriksaan terhubung dengan kunjungan.
5. Setiap hasil pemeriksaan dapat ditelusuri.
6. Setiap persetujuan pasien harus terdokumentasi.
7. Setiap dokumen medis harus memiliki pengaturan akses.
8. Setiap transaksi keuangan harus dapat ditelusuri.
9. Setiap perusahaan hanya dapat mengakses data karyawan yang berada dalam kewenangannya.
10. Perubahan data penting harus memiliki jejak audit.
11. MongoDB menjadi sumber data utama.
12. Socket.IO hanya digunakan untuk komunikasi real-time, bukan penyimpanan data utama.

## 2.3. Platform

- Patient Portal: browser-based responsive web.
- CMS: browser-based responsive web.
- Company Portal: browser-based responsive web.
- Executive Dashboard: bagian dari CMS dengan hak akses khusus.

Tidak ada rencana aplikasi Android atau iOS khusus pasien pada tahap ini.

## 2.4. Di Luar Ruang Lingkup

Untuk menghindari perluasan pekerjaan yang tidak diperlukan, hal berikut belum menjadi target:
- Aplikasi mobile native.
- Integrasi otomatis dengan seluruh sistem eksternal.
- Sistem payroll.
- Sistem akuntansi perpajakan lengkap.
- Sistem farmasi dan persediaan obat secara penuh.
- Sistem ERP perusahaan secara keseluruhan.
- Otomatisasi diagnosis AI sebagai pengganti keputusan dokter.

---

# 3. Struktur Pengguna dan Role

MEIDAC menggunakan Role-Based Access Control (RBAC).

Setiap pengguna hanya memperoleh akses sesuai tugas dan kewenangannya.

## 3.1. Patient

Pengguna eksternal yang menggunakan Patient Portal.

Hak akses:
- Registrasi akun.
- Login.
- Mengelola informasi pribadi sesuai ketentuan.
- Memilih jenis pelayanan.
- Mengisi persetujuan pemeriksaan.
- Melakukan tanda tangan.
- Melihat nomor antrean.
- Memantau status kunjungan.
- Melihat dokumen miliknya sesuai kebijakan akses.

## 3.2. SUPER_ADMIN

Pengguna dengan hak pengelolaan CMS tertinggi.

Hak akses:
- Mengelola pengguna.
- Mengatur role.
- Mengelola konfigurasi sistem.
- Mengakses modul operasional.
- Mengawasi aktivitas sistem.
- Melihat laporan sesuai kewenangan.
- Mengelola pengaturan akses.

## 3.3. REGISTRATION

Petugas registrasi dan administrasi pelayanan pasien.

Hak akses:
- Melihat daftar pasien dan kunjungan.
- Mengelola proses registrasi.
- Memanggil pasien.
- Mengisi data pemeriksaan awal.
- Mengelola master pemeriksaan sesuai kewenangan.
- Membuat paket MCU.
- Memilih pemeriksaan menggunakan checkbox.
- Menetapkan harga paket MCU.
- Mengelola informasi paket.
- Memproses administrasi pemeriksaan.

Petugas Registration merupakan pihak yang bertanggung jawab membuat paket MCU dan menetapkan harga sesuai keputusan bisnis yang telah ditetapkan.

## 3.4. DOCTOR

Tenaga medis yang bertanggung jawab atas pemeriksaan dan dokumentasi medis.

Hak akses:
- Melihat pasien sesuai penugasan.
- Melihat informasi kunjungan.
- Melihat hasil pemeriksaan.
- Mengisi diagnosis.
- Memilih kode penyakit ICD-10.
- Melakukan pembacaan hasil pemeriksaan.
- Menyusun catatan medis.
- Melakukan review resume MCU.
- Menyetujui hasil akhir.
- Melakukan revisi sesuai mekanisme yang ditetapkan.

Dokter tidak boleh digantikan oleh sistem AI dalam mengambil keputusan medis.

## 3.5. FINANCE

Pengguna yang mengelola administrasi dan keuangan klinik.

Hak akses:
- Melihat daftar paket MCU dan harga yang telah ditetapkan Registration.
- Melihat transaksi pelayanan.
- Membuat dan mengelola invoice.
- Mencatat pembayaran.
- Mengelola piutang.
- Mencatat pengeluaran.
- Mengelola biaya operasional.
- Melihat pendapatan.
- Menyusun laporan keuangan.
- Mengelola rekap transaksi perusahaan.

Finance tidak mengubah komposisi paket MCU atau harga paket yang menjadi kewenangan Registration.

## 3.6. MANAGEMENT / LEADERSHIP

Pengguna pimpinan yang memerlukan gambaran keseluruhan operasional dan performa bisnis klinik.

Hak akses:
- Melihat dashboard eksekutif.
- Melihat statistik kunjungan.
- Memantau progres pemeriksaan.
- Melihat performa pelayanan.
- Melihat pendapatan.
- Melihat piutang.
- Melihat pengeluaran.
- Melihat laporan laba rugi.
- Melihat performa kerja sama perusahaan.
- Melihat indikator operasional klinik.

Hak akses terhadap detail rekam medis pasien tidak otomatis diberikan hanya karena pengguna memiliki role pimpinan.

## 3.7. COMPANY

Pengguna perusahaan yang bekerja sama dengan klinik.

Hak akses:
- Login ke Company Portal.
- Melihat profil perusahaan sendiri.
- Melihat daftar karyawan yang terdaftar dan berada dalam cakupan kerja sama.
- Mencari karyawan berdasarkan nama atau identitas yang diizinkan.
- Melihat status pemeriksaan karyawan sesuai kewenangan.
- Mengunduh resume MCU lengkap karyawan sesuai dasar akses dan persetujuan yang berlaku.
- Melihat riwayat laporan yang dapat diakses.
- Mengunduh kembali dokumen yang tersedia.

Perusahaan tidak boleh:
- Mengakses data perusahaan lain.
- Melihat pasien yang bukan karyawannya.
- Mengubah hasil pemeriksaan medis.
- Mengubah diagnosis dokter.
- Mengubah dokumen resume medis.
- Mengakses informasi yang tidak termasuk kewenangannya.

## 3.8. Role Tambahan

Role seperti Laboratory Staff, Radiology Staff, Nurse, dan Medical Assistant dapat ditambahkan apabila kebutuhan operasional sudah ditetapkan.

Role tersebut tidak perlu dibuat sebelum alur kerja dan tanggung jawab masing-masing jelas.

---

# 4. Modul Patient Portal

## 4.1. Registrasi Pasien

Pasien baru dapat membuat akun melalui formulir registrasi.

Data pasien:
- Nama lengkap.
- Tempat lahir.
- Tanggal lahir.
- Alamat.
- Kecamatan.
- Kelurahan.
- Kabupaten/Kota.
- Provinsi.
- Kewarganegaraan.
- Perusahaan.
- Posisi pekerjaan.
- Email.
- Password.
- Konfirmasi password.

Persyaratan:
- Sistem mendeteksi kemungkinan pasien sudah terdaftar.
- Sistem mencegah duplikasi identitas pasien.
- Sistem membuat identitas pasien.
- Sistem membuat rekam medis dasar secara otomatis.
- Sistem membuat akun pasien.
- Pasien diarahkan ke halaman login setelah registrasi berhasil.
- Kebijakan verifikasi email belum ditetapkan dan akan diputuskan sebelum implementasi final.
- Password disimpan dalam bentuk hash.

## 4.2. Login Pasien

Fitur:
- Login menggunakan email dan password.
- Session management.
- Logout.
- Pemulihan akun sesuai kebijakan.
- Pembatasan akses berdasarkan kepemilikan data.

Kebijakan verifikasi email masih menunggu keputusan. Apabila verifikasi email diberlakukan, mekanisme dan persyaratan penggunaannya harus ditetapkan sebelum implementasi.

Session menggunakan cookie HTTP-only dan token session yang disimpan dalam bentuk hash di MongoDB.

## 4.3. Pemilihan Pelayanan

Pasien memilih salah satu jenis pelayanan:
- MCU.
- GENERAL.

Setiap pilihan membuat data kunjungan baru.

## 4.4. Consent

Consent disesuaikan dengan jenis pelayanan yang dipilih pasien.

Untuk pelayanan MCU, consent mencakup:
- Persetujuan pemeriksaan MCU.
- Persetujuan pemeriksaan narkoba.
- Persetujuan pemeriksaan HIV/AIDS.

Ketentuan:
- Pasien memilih setuju atau tidak setuju untuk setiap persetujuan yang relevan.
- Setiap keputusan disimpan dan terhubung dengan kunjungan.
- Pemeriksaan yang tidak disetujui tidak dimasukkan ke daftar pemeriksaan yang harus dijalankan.
- Petugas dapat melihat keputusan pasien.
- Dokumen persetujuan memiliki versi.
- Keputusan pasien dapat ditelusuri berdasarkan identitas pasien dan kunjungan.

## 4.5. Tanda Tangan Pasien

Tanda tangan pasien menjadi bagian dari bukti persetujuan.

Informasi yang disimpan:
- Identitas pasien.
- Identitas kunjungan.
- Dokumen yang disetujui.
- Versi dokumen.
- Waktu persetujuan.
- Bukti tanda tangan.

Tanda tangan harus terhubung dengan keputusan consent dan kunjungan yang bersangkutan.

Integrasi layanan tanda tangan elektronik tersertifikasi akan ditentukan pada tahap implementasi yang relevan.

## 4.6. Antrean

Antrean dibagi menjadi:
- MCU.
- GENERAL.

Nomor antrean dibuat secara otomatis setelah seluruh consent yang relevan dan bukti tanda tangan pasien berhasil disimpan.

Informasi halaman antrean:
- Nomor antrean.
- Jenis pelayanan.
- Klinik.
- Tanggal kunjungan.
- Status antrean.
- Petunjuk berikutnya.

Status proses kunjungan dan antrean:
- `PENDING_CONSENT`: pasien belum menyelesaikan seluruh persetujuan yang diperlukan.
- `CONSENT_COMPLETED`: consent dan tanda tangan berhasil disimpan; nomor antrean dibuat.
- `CALLED`: pasien telah dipanggil petugas.
- `COMPLETED`: proses pelayanan sesuai alur telah diselesaikan.

Nomor antrean harus unik sesuai jenis pelayanan, klinik, dan periode penomoran yang ditetapkan.

Pembuatan nomor antrean harus dilakukan secara konsisten agar tidak terjadi nomor ganda.

## 4.7. Real-Time Notification

Status antrean diperbarui menggunakan Socket.IO.

Ketentuan:
- MongoDB menjadi sumber utama status kunjungan dan antrean.
- Socket.IO digunakan untuk mengirim notifikasi perubahan status secara real-time.
- Pasien hanya menerima notifikasi untuk kunjungannya sendiri.
- Server memverifikasi session dan kepemilikan kunjungan.
- API GET menjadi mekanisme sinkronisasi awal dan pemulihan koneksi.


# 5. Modul CMS dan Operasional Klinik

## 5.1. Dashboard Operasional

Dashboard menampilkan:
- Total kunjungan hari ini.
- Jumlah MCU.
- Jumlah pelayanan umum.
- Pasien menunggu.
- Pasien sedang dilayani.
- Pemeriksaan selesai.
- Pemeriksaan tertunda.
- Pasien yang memerlukan tindak lanjut.

Data harus berasal dari transaksi dan kunjungan yang sebenarnya.

## 5.2. Registrasi Pasien

Fitur:
- Daftar kunjungan.
- Detail pasien.
- Detail persetujuan.
- Status antrean.
- Pemanggilan pasien.
- Verifikasi data.
- Pengisian pemeriksaan awal.

## 5.3. Pemeriksaan Awal

Data:
- Berat badan.
- Tinggi badan.
- Tekanan darah.
- Suhu tubuh.
- Denyut nadi.
- Keluhan pasien.

Seluruh data terhubung dengan kunjungan yang sedang berlangsung.

## 5.4. Master Pemeriksaan

Registration dapat mengelola daftar pemeriksaan sesuai kewenangan.

Contoh:
- Dokter umum.
- Penyakit dalam.
- Kardiologi.
- Laboratorium.
- Treadmill.
- EKG.
- Audiometri.
- Spirometri.
- Radiologi.
- X-Ray Thorax.

Pemeriksaan yang belum tersedia di fasilitas klinik harus dapat dinonaktifkan.

## 5.5. Modul Paket MCU

<PRIVATE_PERSON>

Modul paket MCU memungkinkan Registration membentuk paket pemeriksaan berdasarkan kebutuhan layanan perusahaan atau pasien.

### A. Pembuatan Paket

Data paket:
- Nama paket.
- Kode paket.
- Deskripsi.
- Daftar pemeriksaan.
- Harga paket.
- Status paket.
- Tanggal dibuat.
- Pembuat paket.
- Tanggal perubahan.

### B. Checklist Pemeriksaan

Petugas memilih pemeriksaan menggunakan checkbox.

Contoh:

| Pemeriksaan | Pilih |
|---|---|
| Pemeriksaan dokter umum | ☑ |
| Darah lengkap | ☑ |
| Urine lengkap | ☑ |
| EKG | ☑ |
| Audiometri | ☑ |
| Spirometri | ☐ |
| Treadmill | ☐ |
| X-Ray Thorax | ☑ |

Petugas dapat:
- Mencentang pemeriksaan.
- Membatalkan pilihan.
- Melihat jumlah pemeriksaan.
- Menyimpan paket.
- Mengubah paket sesuai kewenangan.

### C. Pengelolaan Harga Paket

Registration memiliki kewenangan menetapkan harga paket MCU.

Informasi harga:
- Harga paket.
- Harga komponen pemeriksaan jika diperlukan.
- Tanggal berlaku.
- Status harga.
- Riwayat perubahan harga.

Finance memiliki akses untuk melihat harga paket dan menggunakannya dalam proses transaksi.

Perubahan harga tidak boleh mengubah transaksi historis yang telah dibuat.

### D. Penggunaan Paket

Paket dapat digunakan untuk:
- Pasien individu.
- Pasien perusahaan.
- Kunjungan MCU.

Sistem harus menyimpan versi paket dan harga yang digunakan pada saat transaksi atau kunjungan dibuat.

Perubahan paket berikutnya tidak boleh mengubah daftar pemeriksaan dan harga historis.

## 5.6. Status Paket MCU

Status yang direncanakan:
- `DRAFT`
- `ACTIVE`
- `INACTIVE`

Paket hanya dapat digunakan untuk transaksi baru apabila berstatus `ACTIVE`.

## 5.7. Master Perusahaan

Registration atau pengguna yang ditunjuk dapat mengelola:
- Nama perusahaan.
- Kode perusahaan.
- Alamat.
- Kontak perusahaan.
- PIC perusahaan.
- Email resmi.
- Informasi kerja sama.
- Status kerja sama.
- Tanggal mulai kerja sama.
- Tanggal berakhir kerja sama.

Status:
- ACTIVE.
- INACTIVE.
- EXPIRED.

Daftar perusahaan menjadi dasar hubungan pasien, kunjungan, paket MCU, transaksi, dan Company Portal.

---

# 6. Modul Medical Management

## 6.1. Rekam Medis

Setiap pasien memiliki identitas rekam medis yang tetap.

Satu pasien dapat memiliki banyak kunjungan.

Setiap kunjungan memiliki:
- Data pelayanan.
- Consent.
- Hasil pemeriksaan.
- Catatan medis.
- Diagnosis.
- Resume.
- Dokumen pendukung.

## 6.2. Master Kode Penyakit ICD-10

MEIDAC menyediakan master kode diagnosis berdasarkan ICD-10.

Fitur:
- Pencarian berdasarkan kode.
- Pencarian berdasarkan nama penyakit.
- Kategori atau kelompok penyakit.
- Detail kode.
- Status kode.
- Penggunaan kode dalam catatan medis.

Ketentuan:
- Master kode harus menggunakan referensi ICD-10 yang ditetapkan.
- Sistem harus mendukung pembaruan versi master kode.
- Dokter memilih diagnosis berdasarkan hasil pemeriksaan.
- Sistem tidak menetapkan diagnosis secara otomatis.
- Riwayat diagnosis harus terhubung dengan kunjungan.

Pengelolaan kode dan penggunaannya harus mengikuti standar klasifikasi yang berlaku dan kebutuhan pelaporan klinik.

## 6.3. Pemeriksaan MCU

Sistem menampilkan daftar pemeriksaan berdasarkan paket MCU.

Setiap pemeriksaan memiliki:
- Identitas pemeriksaan.
- Status.
- Petugas pelaksana.
- Waktu pemeriksaan.
- Hasil.
- Dokumen pendukung.
- Status review apabila diperlukan.

## 6.4. Hasil Pemeriksaan

Hasil dapat berupa:
- Nilai numerik.
- Hasil kualitatif.
- Interpretasi pemeriksaan.
- Dokumen hasil.
- Catatan petugas.

Setiap hasil harus memiliki relasi dengan:
- Pasien.
- Kunjungan.
- Jenis pemeriksaan.
- Petugas.
- Waktu pemeriksaan.

## 6.5. Pembacaan Dokter

Dokter melakukan review terhadap hasil pemeriksaan yang membutuhkan interpretasi medis.

Informasi:
- Hasil pemeriksaan.
- Interpretasi dokter.
- Diagnosis.
- Rekomendasi.
- Catatan tindak lanjut.
- Identitas dokter.
- Waktu review.
- Status persetujuan.

## 6.6. Resume MCU

Resume MCU merupakan dokumen hasil akhir yang menggabungkan informasi pemeriksaan pasien dalam satu dokumen.

### A. Isi Resume

1. Identitas pasien.
2. Nomor rekam medis.
3. Informasi perusahaan.
4. Tanggal pemeriksaan.
5. Jenis paket MCU.
6. Daftar pemeriksaan.
7. Hasil laboratorium.
8. Hasil pemeriksaan penunjang.
9. Hasil pemeriksaan fisik.
10. Hasil pembacaan dokter.
11. Diagnosis.
12. Kesimpulan medis.
13. Rekomendasi dokter.
14. Informasi persetujuan pasien yang relevan.
15. Identitas dokter dan pengesahan yang diperlukan.

### B. Proses Pembuatan Resume

1. Pemeriksaan pasien selesai.
2. Seluruh hasil pemeriksaan tersedia.
3. Hasil yang memerlukan pembacaan dokter telah direview.
4. Dokter menyelesaikan kesimpulan medis.
5. Sistem memvalidasi kelengkapan data.
6. Resume dibuat.
7. Dokumen final dihasilkan dalam format PDF.
8. PDF disimpan di private document storage.
9. Resume tersedia bagi pengguna yang berwenang.

### C. Status Resume

- `DRAFT`
- `PENDING_REVIEW`
- `APPROVED`
- `GENERATED`
- `REVISED`

PDF final hanya dapat dipublikasikan setelah persetujuan yang diperlukan selesai.

### D. Pengendalian Dokumen

- Resume memiliki identitas dokumen.
- Resume memiliki versi.
- Resume memiliki waktu pembuatan.
- Resume memiliki identitas dokter yang menyetujui.
- Perubahan setelah persetujuan harus menghasilkan proses revisi yang dapat ditelusuri.
- Dokumen lama tidak boleh diam-diam ditimpa.

### E. Penggunaan Resume

Resume menjadi dokumen utama untuk:
- Arsip rekam medis.
- Dokumentasi hasil MCU.
- Akses pasien sesuai kebijakan.
- Unduhan perusahaan sesuai kewenangan dan persetujuan.

Petugas tidak perlu mengirimkan hasil MCU satu per satu melalui email apabila dokumen final sudah tersedia di portal perusahaan.

---

# 7. Modul Finance Management

Finance Management merupakan modul untuk mengelola transaksi dan kondisi keuangan klinik.

Modul ini mencakup administrasi pendapatan dan pengeluaran, bukan sekadar pencatatan invoice.

## 7.1. Dashboard Keuangan

Informasi:
- Total pendapatan.
- Total invoice.
- Invoice belum dibayar.
- Invoice dibayar sebagian.
- Invoice lunas.
- Total piutang.
- Total pengeluaran.
- Biaya operasional.
- Pendapatan bersih.
- Ringkasan laba rugi.

Filter:
- Harian.
- Bulanan.
- Tahunan.
- Rentang tanggal.
- Perusahaan.
- Jenis pelayanan.

## 7.2. Pengelolaan Harga

Finance dapat melihat:
- Daftar paket MCU.
- Harga paket.
- Harga yang berlaku.
- Perubahan harga.
- Transaksi berdasarkan paket.

Penetapan harga paket tetap menjadi kewenangan Registration.

## 7.3. Invoice

Invoice dibuat berdasarkan transaksi pelayanan.

Informasi:
- Nomor invoice.
- Tanggal invoice.
- Perusahaan atau pelanggan.
- Pasien atau daftar karyawan terkait.
- Paket MCU.
- Jumlah layanan.
- Harga.
- Diskon jika diizinkan.
- Pajak jika berlaku.
- Total tagihan.
- Jatuh tempo.
- Status pembayaran.

Status invoice:
- `DRAFT`
- `ISSUED`
- `PARTIALLY_PAID`
- `PAID`
- `OVERDUE`
- `CANCELLED`

Nomor invoice harus unik.

## 7.4. Pembayaran

Fitur:
- Pencatatan pembayaran.
- Tanggal pembayaran.
- Metode pembayaran.
- Jumlah pembayaran.
- Nomor referensi.
- Bukti pembayaran.
- Riwayat pembayaran.

Sistem harus mendukung pembayaran bertahap jika dibutuhkan.

## 7.5. Piutang

Informasi:
- Perusahaan.
- Nomor invoice.
- Total tagihan.
- Total pembayaran.
- Sisa tagihan.
- Jatuh tempo.
- Umur piutang.
- Status penagihan.

Laporan piutang dapat difilter berdasarkan perusahaan dan periode.

## 7.6. Pengeluaran

Sistem mencatat pengeluaran operasional klinik.

Kategori dapat mencakup:
- Gaji dan honorarium.
- Bahan medis.
- Laboratorium.
- Peralatan.
- Utilitas.
- Sewa.
- Pemeliharaan.
- Administrasi.
- Transportasi.
- Pengeluaran lainnya.

Informasi transaksi:
- Nomor transaksi.
- Tanggal.
- Kategori.
- Deskripsi.
- Nilai.
- Penerima pembayaran.
- Metode pembayaran.
- Bukti transaksi.
- Pengguna pencatat.

## 7.7. Biaya Operasional

Sistem dapat mengelompokkan pengeluaran berdasarkan:
- Kategori biaya.
- Periode.
- Unit atau bagian.
- Jenis aktivitas.
- Proyek atau kebutuhan operasional apabila diperlukan.

## 7.8. Laporan Keuangan

Laporan yang direncanakan:
- Laporan pendapatan.
- Laporan pengeluaran.
- Laporan biaya operasional.
- Laporan piutang.
- Laporan pembayaran.
- Laporan laba rugi.
- Rekap transaksi perusahaan.
- Rekap pendapatan berdasarkan jenis pelayanan.
- Rekap pendapatan berdasarkan paket MCU.

Laporan laba rugi harus menggunakan klasifikasi akun dan kebijakan pencatatan yang ditetapkan oleh pihak keuangan.

PRD ini belum menetapkan sistem buku besar, jurnal akuntansi penuh, perpajakan, atau integrasi bank. Hal tersebut membutuhkan spesifikasi akuntansi tersendiri.

## 7.9. Pengendalian Keuangan

- Transaksi harus memiliki identitas unik.
- Perubahan transaksi harus tercatat.
- Pembayaran harus terhubung dengan invoice.
- Invoice tidak boleh dihapus sembarangan setelah diterbitkan.
- Koreksi transaksi harus melalui mekanisme yang dapat diaudit.
- Data keuangan historis tidak boleh berubah akibat perubahan harga paket.

---

# 8. Modul Company Management dan Company Portal

## 8.1. Tujuan

Company Portal disediakan untuk memudahkan perusahaan yang bekerja sama dengan klinik dalam memantau dan mengakses hasil MCU karyawan.

Perusahaan tidak lagi bergantung pada pengiriman dokumen melalui email secara manual oleh petugas klinik.

## 8.2. Master Perusahaan

Informasi:
- Nama perusahaan.
- Kode perusahaan.
- Alamat.
- Nomor telepon.
- Email resmi.
- PIC perusahaan.
- Kontak PIC.
- Status kerja sama.
- Periode kerja sama.
- Informasi kontrak.
- Catatan kerja sama.

## 8.3. Data Karyawan

Setiap perusahaan memiliki daftar karyawan yang terdaftar.

Informasi:
- Nama karyawan.
- Nomor identitas yang relevan.
- Nomor rekam medis atau referensi pasien sesuai kebijakan.
- Posisi.
- Departemen.
- Status karyawan.
- Riwayat MCU.

Karyawan harus dipetakan ke identitas pasien yang benar.

Perubahan perusahaan tidak membuat identitas pasien baru.

## 8.4. Akun Perusahaan

Setiap perusahaan dapat memiliki akun pengguna dengan role COMPANY.

Akses perusahaan harus dibatasi berdasarkan identitas perusahaan yang terhubung dengan akun tersebut.

Satu perusahaan dapat memiliki beberapa pengguna perusahaan apabila diperlukan.

## 8.5. Company Dashboard

Informasi:
- Jumlah karyawan terdaftar.
- Jumlah karyawan sudah menjalani MCU.
- Jumlah karyawan menunggu pemeriksaan.
- Jumlah pemeriksaan selesai.
- Jumlah resume tersedia.
- Daftar karyawan.
- Status laporan MCU.

Informasi kesehatan individu hanya ditampilkan jika pengguna perusahaan memiliki hak akses yang sah.

## 8.6. Filter Karyawan

Perusahaan dapat mencari dan memfilter karyawan berdasarkan:
- Nama.
- Nomor identitas yang diizinkan.
- Departemen.
- Posisi.
- Periode pemeriksaan.
- Status MCU.
- Ketersediaan resume.

Filter hanya bekerja pada data perusahaan yang sedang login.

## 8.7. Unduh Resume MCU

Perusahaan dapat:
1. Login.
2. Membuka daftar karyawan.
3. Memilih karyawan.
4. Melihat riwayat MCU yang dapat diakses.
5. Memilih laporan yang tersedia.
6. Mengunduh PDF resume MCU lengkap.

Dokumen yang tersedia dapat berisi hasil pemeriksaan, hasil pembacaan dokter, diagnosis, rekomendasi, dan informasi consent yang relevan.

### Persyaratan Perlindungan Data

Akses terhadap resume lengkap harus didasarkan pada persetujuan pasien dan dasar pemrosesan data yang sah.

Sistem harus memastikan:
- Pasien mengetahui tujuan akses perusahaan.
- Ruang lingkup informasi yang diberikan jelas.
- Akses dibatasi pada perusahaan yang berwenang.
- Akses dapat ditelusuri.
- Pencabutan atau perubahan kewenangan ditangani sesuai kebijakan dan ketentuan yang berlaku.
- Perusahaan tidak dapat mengunduh resume karyawan di luar cakupannya.

---

# 9. Executive Dashboard

## 9.1. Tujuan

Executive Dashboard memberikan gambaran menyeluruh mengenai performa klinik bagi pimpinan.

Dashboard ini menghubungkan informasi operasional, medis, perusahaan, dan keuangan tanpa mengharuskan pimpinan membuka setiap modul satu per satu.

## 9.2. Indikator Operasional

- Total kunjungan.
- Total MCU.
- Total pelayanan umum.
- Kunjungan berdasarkan periode.
- Jumlah pasien menunggu.
- Jumlah pasien sedang dilayani.
- Jumlah pemeriksaan selesai.
- Jumlah pemeriksaan tertunda.
- Rata-rata waktu pelayanan jika data tersedia.

## 9.3. Indikator Medis

- Total pemeriksaan.
- Pemeriksaan selesai.
- Pemeriksaan belum selesai.
- Resume menunggu review.
- Resume disetujui.
- Resume sudah diterbitkan.
- Distribusi jenis pemeriksaan.

Data medis individual tetap dibatasi sesuai hak akses.

## 9.4. Indikator Keuangan

- Total pendapatan.
- Total pengeluaran.
- Total biaya operasional.
- Total piutang.
- Invoice belum dibayar.
- Pendapatan berdasarkan jenis layanan.
- Pendapatan berdasarkan perusahaan.
- Ringkasan laba rugi.

## 9.5. Indikator Perusahaan

- Jumlah perusahaan aktif.
- Jumlah perusahaan bekerja sama.
- Total karyawan terdaftar.
- Jumlah MCU perusahaan.
- Jumlah laporan tersedia.
- Performa kerja sama berdasarkan periode.

## 9.6. Filter Dashboard

- Hari ini.
- Minggu ini.
- Bulan ini.
- Tahun ini.
- Rentang tanggal.
- Perusahaan.
- Jenis pelayanan.

## 9.7. Prinsip Dashboard

- Semua angka berasal dari data transaksi.
- Setiap indikator harus memiliki definisi perhitungan.
- Data yang belum tersedia tidak boleh ditampilkan sebagai angka fiktif.
- Dashboard harus membedakan pendapatan, penerimaan kas, dan laba.
- Pimpinan tidak otomatis memperoleh akses ke seluruh isi rekam medis.

---

# 10. Alur Bisnis Terintegrasi

## 10.1. Pasien Baru

1. Pasien membuka Patient Portal.
2. Pasien mengisi data identitas dan informasi akun.
3. Sistem memeriksa kemungkinan identitas pasien sudah terdaftar.
4. Sistem membuat identitas pasien.
5. Sistem membuat rekam medis dasar.
6. Sistem membuat akun pasien.
7. Pasien diarahkan ke halaman login setelah registrasi berhasil.
8. Pasien login menggunakan akun yang telah dibuat.
9. Kebijakan verifikasi email mengikuti keputusan yang akan ditetapkan.
10. Pasien memilih MCU atau GENERAL.
11. Sistem membuat kunjungan baru.
12. Pasien menyelesaikan consent sesuai jenis pelayanan.
13. Pasien melakukan tanda tangan.
14. Sistem menyimpan keputusan consent dan bukti tanda tangan.
15. Setelah penyimpanan berhasil, sistem membuat nomor antrean secara otomatis.
16. Pasien melihat informasi antrean dan menunggu pemanggilan.

## 10.2. Pasien Lama

1. Pasien membuka Patient Portal.
2. Pasien login menggunakan akun yang telah terdaftar.
3. Sistem mengenali identitas pasien.
4. Pasien memilih MCU atau GENERAL.
5. Sistem membuat kunjungan baru yang terhubung dengan identitas pasien.
6. Pasien menyelesaikan consent sesuai jenis pelayanan dan kebutuhan kunjungan.
7. Pasien melakukan tanda tangan.
8. Sistem menyimpan keputusan consent dan bukti tanda tangan.
9. Setelah penyimpanan berhasil, sistem membuat nomor antrean secara otomatis.
10. Pasien melihat informasi antrean dan menunggu pemanggilan.

## 10.3. Pembuatan Paket MCU

1. Registration membuka menu Paket MCU.
2. Registration memilih Buat Paket.
3. Mengisi nama dan informasi paket.
4. Sistem menampilkan master pemeriksaan.
5. Registration memilih pemeriksaan menggunakan checkbox.
6. Sistem menyusun daftar pemeriksaan.
7. Registration menetapkan harga paket.
8. Sistem menyimpan paket.
9. Paket diaktifkan.
10. Finance dapat melihat paket dan harga.
11. Paket dapat digunakan dalam transaksi MCU.

## 10.4. Alur Pelayanan MCU

1. Pasien memilih MCU.
2. Sistem mengidentifikasi paket MCU yang digunakan sesuai ketentuan pelayanan.
3. Sistem membuat kunjungan.
4. Pasien menyelesaikan consent MCU, narkoba, dan HIV/AIDS sesuai keputusan masing-masing.
5. Pasien melakukan tanda tangan.
6. Sistem menyimpan consent dan bukti tanda tangan.
7. Sistem membuat nomor antrean MCU secara otomatis setelah penyimpanan berhasil.
8. Petugas memanggil pasien.
9. Petugas melakukan verifikasi.
10. Petugas mengisi pemeriksaan awal.
11. Pasien menjalani pemeriksaan sesuai paket dan persetujuan.
12. Hasil pemeriksaan dicatat.
13. Dokter melakukan pembacaan.
14. Dokter mengisi diagnosis menggunakan ICD-10 jika relevan.
15. Dokter menyusun kesimpulan.
16. Dokter menyetujui resume.
17. Sistem menghasilkan PDF.
18. Resume disimpan secara privat.

## 10.5. Alur Keuangan Perusahaan

1. Paket MCU telah tersedia.
2. Perusahaan melakukan pemesanan layanan atau kesepakatan pemeriksaan.
3. Sistem mencatat transaksi.
4. Finance membuat invoice.
5. Invoice dikirim atau disediakan melalui kanal yang ditetapkan.
6. Perusahaan melakukan pembayaran.
7. Finance mencatat pembayaran.
8. Sistem menghitung sisa tagihan.
9. Status invoice diperbarui.
10. Piutang perusahaan diperbarui.
11. Transaksi masuk ke laporan pendapatan.

## 10.6. Alur Pengeluaran

1. Finance membuka modul pengeluaran.
2. Mengisi kategori dan deskripsi.
3. Mengisi nilai transaksi.
4. Mengunggah bukti transaksi apabila diperlukan.
5. Sistem menyimpan pengeluaran.
6. Pengeluaran masuk ke laporan biaya operasional.
7. Data digunakan dalam penyusunan laporan keuangan.

## 10.7. Alur Resume dan Company Portal

1. Pemeriksaan karyawan selesai.
2. Semua hasil pemeriksaan tersedia.
3. Dokter melakukan review.
4. Dokter menyetujui hasil akhir.
5. Sistem membuat resume lengkap.
6. PDF disimpan di private storage.
7. Sistem memeriksa kewenangan akses perusahaan.
8. Perusahaan login.
9. Perusahaan memilih karyawan.
10. Perusahaan membuka daftar resume.
11. Perusahaan mengunduh PDF.
12. Aktivitas unduh dicatat dalam audit log.

## 10.8. Alur Pimpinan

1. Pimpinan login.
2. Membuka Executive Dashboard.
3. Memilih periode laporan.
4. Melihat performa operasional.
5. Melihat progres pemeriksaan.
6. Melihat ringkasan keuangan.
7. Melihat performa kerja sama perusahaan.
8. Membuka laporan detail sesuai kewenangan.


# 11. Model Data dan Entitas Utama

Database utama menggunakan MongoDB dengan nama database `meidac`.

Collection yang direncanakan:

| Collection | Fungsi |
|---|---|
| `patients` | Identitas pasien |
| `patientAccounts` | Akun pasien |
| `patientVisits` | Kunjungan pasien |
| `consents` | Persetujuan pasien |
| `cmsUsers` | Pengguna CMS |
| `companies` | Data perusahaan |
| `companyUsers` | Pengguna perusahaan |
| `companyEmployees` | Relasi perusahaan dan karyawan |
| `mcuPackages` | Paket MCU |
| `examinations` | Master pemeriksaan |
| `packageExaminations` | Relasi paket dan pemeriksaan |
| `medicalRecords` | Rekam medis |
| `examinationResults` | Hasil pemeriksaan |
| `diagnosisCodes` | Master ICD-10 |
| `medicalReports` | Resume MCU |
| `documents` | Metadata dokumen |
| `invoices` | Tagihan |
| `payments` | Pembayaran |
| `expenses` | Pengeluaran |
| `expenseCategories` | Kategori pengeluaran |
| `financialAccounts` | Klasifikasi akun keuangan jika dibutuhkan |
| `auditLogs` | Jejak aktivitas |

Daftar tersebut merupakan rancangan domain, bukan perintah untuk membuat seluruh collection sekaligus.

## 11.1. Relasi Data

- Satu pasien dapat memiliki banyak kunjungan.
- Satu pasien dapat memiliki banyak riwayat perusahaan.
- Satu kunjungan dapat memiliki banyak pemeriksaan.
- Satu kunjungan dapat memiliki banyak consent.
- Satu paket berisi banyak pemeriksaan.
- Satu pemeriksaan dapat digunakan dalam banyak paket.
- Satu kunjungan dapat memiliki satu atau beberapa dokumen resume berdasarkan versi.
- Satu perusahaan dapat memiliki banyak karyawan.
- Satu karyawan dapat memiliki riwayat hubungan dengan perusahaan berbeda.
- Satu perusahaan dapat memiliki banyak invoice.
- Satu invoice dapat memiliki banyak pembayaran.
- Satu periode dapat memiliki banyak transaksi pengeluaran.

## 11.2. Data Historis

- Perubahan harga tidak mengubah transaksi sebelumnya.
- Perubahan paket tidak mengubah paket yang sudah digunakan pada kunjungan lama.
- Perubahan perusahaan tidak menghapus riwayat perusahaan sebelumnya.
- Perubahan hasil medis harus memiliki jejak revisi.
- Perubahan dokumen resume harus memiliki versi.

## 11.3. Kepemilikan dan Isolasi Data

Walaupun implementasi awal hanya untuk Klinik Sagraha Husada, desain data tidak boleh mengasumsikan bahwa seluruh klinik atau perusahaan di masa depan memiliki pemilik dan hak akses yang sama.

Model multi-entitas dan multi-cabang akan ditetapkan secara terpisah sebelum implementasi lintas fasilitas.

---

# 12. Arsitektur Teknologi

## 12.1. Struktur Aplikasi

```text
meidac-sagraha-husada/
├── apps/
│   ├── public/
│   │   └── Patient Portal
│   └── cms/
│       └── Clinic Management System
├── socket-server/
│   └── Socket.IO Server
├── package.json
└── package-lock.json
```

Company Portal dan Executive Dashboard dapat dikembangkan sebagai modul terpisah dalam arsitektur aplikasi yang ada atau dipisahkan apabila kebutuhan keamanan dan operasional membuktikannya perlu.

## 12.2. Teknologi

| Komponen | Teknologi |
|---|---|
| Frontend | Next.js |
| UI | React |
| Styling | Tailwind CSS |
| Bahasa | TypeScript / JavaScript |
| Database | MongoDB Atlas |
| Database Driver | MongoDB Node.js Driver |
| Real-time | Socket.IO |
| Email | Resend |
| PDF | PDF generation library sesuai kebutuhan |
| Package Management | npm workspaces |

## 12.3. Prinsip Arsitektur

- MongoDB merupakan sumber data utama.
- API server memproses aturan bisnis.
- Frontend tidak boleh mengubah data penting secara langsung.
- Socket.IO digunakan untuk notifikasi.
- Penyimpanan dokumen harus privat.
- Setiap modul memiliki tanggung jawab jelas.
- Tidak menambahkan dependensi tanpa alasan teknis.

---

# 13. Keamanan dan Perlindungan Data

## 13.1. Autentikasi

- Password disimpan dalam bentuk hash.
- Token session disimpan dalam bentuk hash.
- Cookie session menggunakan HTTP-only.
- Session memiliki masa berlaku.
- Logout mencabut session.
- Akun tidak aktif tidak dapat digunakan.

## 13.2. Otorisasi

- Setiap API memvalidasi session.
- Setiap API memvalidasi role.
- Pasien hanya dapat mengakses data miliknya.
- Company hanya dapat mengakses data dalam cakupan perusahaannya.
- Finance tidak otomatis memiliki akses ke seluruh isi rekam medis.
- Pimpinan hanya memperoleh akses sesuai kewenangannya.
- Dokter hanya mengakses data sesuai tanggung jawab medisnya.

## 13.3. Perlindungan Data Medis

- Data medis harus memiliki kontrol akses.
- Resume perusahaan hanya tersedia berdasarkan dasar akses yang sah.
- Dokumen tidak boleh menggunakan URL publik permanen.
- Akses dokumen harus melalui mekanisme otorisasi.
- Aktivitas unduh harus dapat dicatat.
- Persetujuan pasien harus terdokumentasi.
- Pencabutan kewenangan akses harus ditangani sesuai kebijakan dan ketentuan yang berlaku.

## 13.4. Keamanan Keuangan

- Akses modul keuangan dibatasi.
- Perubahan transaksi harus tercatat.
- Pembayaran harus memiliki bukti atau referensi.
- Invoice historis tidak boleh diubah tanpa mekanisme koreksi.
- Laporan harus memiliki sumber perhitungan yang jelas.

## 13.5. Audit Trail

Aktivitas yang perlu dicatat:
- Login dan logout.
- Pembuatan dan perubahan akun.
- Pembuatan paket MCU.
- Perubahan harga paket.
- Pembuatan kunjungan.
- Perubahan consent.
- Pemanggilan pasien.
- Perubahan hasil pemeriksaan.
- Persetujuan dokter.
- Pembuatan resume.
- Pengunduhan resume perusahaan.
- Pembuatan invoice.
- Pencatatan pembayaran.
- Pencatatan pengeluaran.
- Perubahan konfigurasi akses.

---

# 14. Persyaratan Non-Fungsional

## 14.1. UI/UX

- Minimalis.
- Bersih.
- Profesional.
- Menggunakan identitas visual MEIDAC.
- Tidak didominasi warna hijau atau teal.
- Tidak menggunakan ikon sementara HeartPulse sebagai identitas utama.
- Responsif pada perangkat desktop dan smartphone.
- Menggunakan bahasa Indonesia sederhana untuk pasien.

## 14.2. Kinerja

- Query database harus efisien.
- Dashboard menggunakan agregasi yang sesuai.
- Dokumen PDF dapat dihasilkan tanpa menghambat seluruh sistem.
- Notifikasi real-time harus efisien.
- Kegagalan koneksi harus dapat dipulihkan.

## 14.3. Konsistensi

- Setiap transaksi memiliki identitas unik.
- Status divalidasi di server.
- Riwayat harga tersimpan.
- Dokumen memiliki versi.
- Data medis tidak boleh berubah diam-diam.
- Data keuangan harus dapat ditelusuri.

## 14.4. Pemeliharaan

- Kode modular.
- Pemisahan logika bisnis dan UI.
- Struktur data konsisten.
- Dependensi seminimal mungkin.
- Pengembangan bertahap.
- Pengujian setiap modul sebelum melanjutkan.

---

# 15. Roadmap Pengembangan MEIDAC

Roadmap pengembangan MEIDAC terdiri dari sembilan tahap berurutan.

Setiap tahap memiliki ruang lingkup dan kriteria penyelesaian tersendiri.
Tahap berikutnya hanya dapat dimulai setelah tahap aktif selesai dan
hasilnya telah diverifikasi.

## Tahap 1 — Patient Visit, Consent, dan Queue

**Tujuan:** menyelesaikan alur dasar pasien.

Ruang lingkup:
- Registrasi pasien.
- Identitas pasien.
- Rekam medis dasar.
- Akun pasien.
- Verifikasi email.
- Login.
- Pemilihan MCU dan GENERAL.
- Pembuatan kunjungan.
- Consent.
- Tanda tangan.
- Nomor antrean.
- Halaman antrean.
- Pemanggilan pasien.
- Socket.IO real-time.
- Validasi kepemilikan kunjungan.

Kriteria selesai:
- Pasien baru dan lama dapat menggunakan sistem.
- Identitas tidak terduplikasi.
- Consent tersimpan.
- Nomor antrean terbentuk.
- CMS dapat memanggil pasien.
- Status berubah secara real-time.
- Data kunjungan terlindungi.

## Tahap 2 — CMS Authentication dan Roles

**Tujuan:** menyelesaikan fondasi autentikasi dan otorisasi CMS.

Ruang lingkup:
- Login CMS.
- Logout.
- Session management.
- SUPER_ADMIN.
- REGISTRATION.
- Proteksi API.
- Proteksi halaman.
- Manajemen pengguna.

Kriteria selesai:
- Hak akses berjalan sesuai role.
- Session dapat dicabut.
- Akses tidak sah ditolak.
- Setiap role dapat diuji.

## Tahap 3 — Centralized Private Document Storage

**Tujuan:** membangun penyimpanan dokumen privat.

Ruang lingkup:
- Private storage.
- Metadata dokumen.
- Relasi pasien dan kunjungan.
- Otorisasi akses.
- Audit dokumen.
- Mekanisme unduh aman.

Kriteria selesai:
- Dokumen tidak terbuka untuk umum.
- Akses menggunakan otorisasi.
- Dokumen dapat ditelusuri.
- Aktivitas dapat diaudit.

## Tahap 4 — Digital Signature Integration

**Tujuan:** mengintegrasikan tanda tangan digital dengan dokumen privat.

Ruang lingkup:
- Dokumen persetujuan.
- Tanda tangan.
- Integrasi layanan yang diperlukan.
- Penyimpanan dokumen final.
- Versi dokumen.
- Validasi bukti penandatanganan.

Kriteria selesai:
- Dokumen final tersimpan.
- Identitas penanda tangan dapat ditelusuri.
- Dokumen dapat diverifikasi.
- Akses terlindungi.

## Tahap 5 — Medical Management, MCU Packages, dan Resume PDF

**Tujuan:** menyelesaikan pengelolaan pemeriksaan, paket MCU, dan rekam medis.

Ruang lingkup:
- Master pemeriksaan.
- Checkbox pembuatan paket MCU.
- Penetapan harga oleh Registration.
- Riwayat perubahan paket dan harga.
- Master ICD-10.
- Data pemeriksaan awal.
- Hasil pemeriksaan.
- Pembacaan dokter.
- Diagnosis.
- Review dokter.
- Resume MCU.
- Generate PDF.
- Penyimpanan resume privat.

Kriteria selesai:
- Registration dapat membuat paket.
- Pemeriksaan dapat dipilih menggunakan checkbox.
- Harga paket dapat ditetapkan.
- Finance dapat melihat harga paket.
- Harga historis tetap terlindungi.
- Dokter dapat mengisi diagnosis.
- Master ICD-10 tersedia.
- Hasil pemeriksaan dapat digabungkan ke resume.
- Dokter dapat menyetujui resume.
- Sistem dapat menghasilkan PDF.
- Resume tersimpan dengan aman.

## Tahap 6 — Security Audit Before Production

**Tujuan:** memastikan fondasi keamanan modul inti.

Ruang lingkup:
- Audit autentikasi.
- Audit otorisasi.
- Audit akses data pasien.
- Audit private storage.
- Audit tanda tangan.
- Audit rekam medis.
- Audit Socket.IO.
- Audit API.
- Audit log.

Kriteria selesai:
- Temuan kritis diperbaiki.
- Hak akses diuji.
- Dokumen terlindungi.
- Prosedur insiden tersedia.

Tahap ini merupakan gerbang keamanan sebelum modul terkait digunakan dalam lingkungan produksi. Audit akhir terintegrasi tetap wajib setelah seluruh modul tambahan selesai.

## Tahap 7 — Company Management dan Company Portal

**Tujuan:** memberikan akses mandiri bagi perusahaan terhadap hasil MCU karyawannya.

Ruang lingkup:
- Master perusahaan.
- Data kerja sama.
- Company role.
- Company accounts.
- Company employees.
- Pemetaan karyawan dengan pasien.
- Company Dashboard.
- Filter karyawan.
- Riwayat MCU.
- Akses resume PDF.
- Unduh resume lengkap.
- Audit akses perusahaan.

Kriteria selesai:
- Perusahaan dapat login.
- Perusahaan hanya melihat karyawan sendiri.
- Perusahaan dapat memfilter karyawan.
- Resume yang diizinkan dapat diunduh.
- Dokumen memiliki pembatasan akses.
- Aktivitas unduh dapat diaudit.

## Tahap 8 — Finance Management

**Tujuan:** membangun pengelolaan keuangan klinik.

Ruang lingkup:
- Dashboard keuangan.
- Invoice.
- Pembayaran.
- Piutang.
- Pengeluaran.
- Biaya operasional.
- Laporan pendapatan.
- Laporan pengeluaran.
- Laporan laba rugi.
- Rekap perusahaan.
- Audit transaksi.

Kriteria selesai:
- Invoice dapat dibuat.
- Pembayaran dapat dicatat.
- Piutang dihitung dengan benar.
- Pengeluaran tercatat.
- Pendapatan dapat direkap.
- Laporan laba rugi dapat dihasilkan berdasarkan aturan pencatatan yang disepakati.
- Transaksi dapat ditelusuri.

## Tahap 9 — Executive Dashboard dan Final Security Audit

**Tujuan:** memberikan informasi menyeluruh kepada pimpinan dan memastikan kesiapan sistem.

Ruang lingkup:
- Dashboard operasional.
- Dashboard medis berbasis indikator.
- Dashboard keuangan.
- Dashboard perusahaan.
- Filter periode.
- Laporan performa.
- Final security audit.
- Pengujian integrasi seluruh modul.
- Pengujian backup dan pemulihan.
- Evaluasi kesiapan produksi.

Kriteria selesai:
- Pimpinan dapat melihat performa klinik.
- Data dashboard sesuai transaksi.
- Indikator keuangan konsisten.
- Informasi perusahaan dapat dianalisis.
- Hak akses diuji kembali.
- Temuan keamanan kritis ditangani.
- Sistem siap digunakan berdasarkan hasil evaluasi.

---

# 16. Kriteria Penerimaan Produk Secara Keseluruhan

Kriteria penerimaan berikut merupakan target keseluruhan produk MEIDAC,
bukan persyaratan penyelesaian satu tahap atau satu versi implementasi.

Setiap tahap dinyatakan selesai berdasarkan ruang lingkup dan kriteria
penyelesaian yang ditetapkan dalam roadmap.

MEIDAC dinyatakan memenuhi seluruh kebutuhan produk apabila:

## A. Pasien
1. Pasien dapat registrasi.
2. Pasien dapat login.
3. Identitas pasien tidak terduplikasi.
4. Pasien dapat memilih jenis pelayanan.
5. Pasien dapat menyelesaikan consent.
6. Pasien dapat melakukan tanda tangan.
7. Pasien mendapatkan nomor antrean.
8. Pasien menerima pembaruan status secara real-time.

## B. Operasional
9. Petugas dapat memproses registrasi.
10. Petugas dapat memanggil pasien.
11. Petugas dapat mengisi pemeriksaan awal.
12. Petugas dapat membuat paket MCU.
13. Petugas dapat memilih pemeriksaan melalui checkbox.
14. Petugas dapat menetapkan harga paket.

## C. Medical Management
15. Sistem memiliki master pemeriksaan.
16. Sistem memiliki master kode ICD-10.
17. Dokter dapat mengisi diagnosis.
18. Hasil pemeriksaan dapat disimpan.
19. Dokter dapat melakukan review.
20. Resume MCU dapat dihasilkan dalam PDF.
21. Resume memiliki versi dan riwayat persetujuan.

## D. Company Portal
22. Perusahaan memiliki akun.
23. Perusahaan dapat melihat daftar karyawannya.
24. Perusahaan dapat mencari dan memfilter karyawan.
25. Perusahaan hanya dapat mengakses data dalam kewenangannya.
26. Perusahaan dapat mengunduh resume MCU lengkap yang telah diizinkan.
27. Aktivitas unduh dapat ditelusuri.

## E. Finance Management
28. Finance dapat melihat harga paket.
29. Finance dapat membuat invoice.
30. Finance dapat mencatat pembayaran.
31. Sistem dapat menghitung piutang.
32. Finance dapat mencatat pengeluaran.
33. Biaya operasional dapat dikelola.
34. Laporan pendapatan tersedia.
35. Laporan pengeluaran tersedia.
36. Laporan laba rugi tersedia.
37. Transaksi historis tidak berubah akibat perubahan harga.

## F. Executive Dashboard
38. Pimpinan dapat melihat progres pelayanan.
39. Pimpinan dapat melihat statistik kunjungan.
40. Pimpinan dapat melihat performa MCU.
41. Pimpinan dapat melihat ringkasan keuangan.
42. Pimpinan dapat melihat performa perusahaan.
43. Seluruh data dashboard memiliki sumber perhitungan yang jelas.

## G. Keamanan
44. Setiap role memiliki batas akses.
45. Data pasien terlindungi.
46. Dokumen medis tersimpan privat.
47. Akses perusahaan dapat diaudit.
48. Transaksi keuangan dapat ditelusuri.
49. Aktivitas penting tercatat.
50. Final security audit telah dilaksanakan sebelum produksi.

---

# 17. Risiko dan Mitigasi

| Risiko | Mitigasi |
|---|---|
| Duplikasi pasien | Validasi identitas dan proses pencocokan |
| Consent tidak sesuai | Persetujuan terhubung dengan kunjungan |
| Hasil MCU tidak lengkap | Validasi kelengkapan sebelum resume |
| Kesalahan diagnosis | Review dan persetujuan dokter |
| Kesalahan harga | Riwayat harga dan pengendalian kewenangan |
| Perubahan transaksi historis | Snapshot harga dan mekanisme koreksi |
| Kebocoran hasil MCU | Company access control |
| Perusahaan salah mengakses karyawan | Pemetaan perusahaan dan pasien |
| Resume belum disetujui | Validasi status sebelum PDF final |
| Kesalahan invoice | Validasi transaksi dan audit |
| Laporan keuangan tidak konsisten | Definisi perhitungan dan rekonsiliasi |
| Dashboard salah menampilkan angka | Data bersumber dari transaksi aktual |
| Gangguan real-time | Sinkronisasi ulang melalui API |
| Perluasan scope | Roadmap dan kontrol perubahan |

---

# 18. Hal yang Masih Memerlukan Keputusan Detail

Keputusan bisnis utama telah ditetapkan, tetapi beberapa detail implementasi masih harus ditentukan sebelum modul terkait dibangun.

| Topik | Keputusan yang diperlukan |
|---|---|
| Penomoran antrean | Format dan reset nomor |
| Deteksi pasien lama | Aturan pencocokan identitas |
| Consent | Template final dan versi dokumen |
| Tanda tangan | Metode dan layanan tanda tangan |
| Paket MCU | Format kode paket dan versi |
| Harga MCU | Masa berlaku, diskon, dan perubahan harga |
| Perusahaan | Format kontrak dan hubungan kerja sama |
| Karyawan | Mekanisme verifikasi data karyawan |
| Resume | Template final dan struktur PDF |
| ICD-10 | Versi master dan mekanisme pembaruan |
| Keuangan | Klasifikasi akun dan kebijakan pencatatan |
| Invoice | Penomoran, jatuh tempo, dan ketentuan pajak |
| Pembayaran | Metode pembayaran dan rekonsiliasi |
| Pengeluaran | Persetujuan dan batas kewenangan |
| Laba rugi | Dasar pengakuan pendapatan dan biaya |
| Company Portal | Detail persetujuan dan pembatasan laporan |
| Dashboard pimpinan | Definisi KPI dan target operasional |
| Multi-klinik | Model kepemilikan dan isolasi data |

Hal-hal tersebut tidak boleh diasumsikan tanpa keputusan bisnis yang jelas.

---

# 19. Prinsip Pengendalian Scope

1. PRD versi 2.0 menjadi acuan kebutuhan produk.
2. Pengembangan mengikuti roadmap.
3. Tidak melompat ke tahap berikutnya sebelum tahap berjalan selesai.
4. Setiap fitur harus memiliki kebutuhan bisnis.
5. Perubahan scope harus dicatat.
6. Struktur data tidak boleh dibuat terlalu kompleks tanpa alasan.
7. Setiap modul harus diuji sebelum dinyatakan selesai.
8. Keamanan harus diperhatikan sejak awal, bukan hanya saat menjelang produksi.
9. Data medis dan data keuangan harus memiliki batas akses yang berbeda.
10. Setiap keputusan bisnis baru harus memperbarui PRD.

---

# 20. Arah Pengembangan Jangka Panjang

MEIDAC dirancang agar dapat berkembang menjadi platform operasional beberapa fasilitas kesehatan.

Pengembangan jangka panjang:
- Multi-klinik.
- Multi-cabang.
- Multi-entitas kepemilikan.
- Integrasi perusahaan.
- Pengelolaan kontrak kerja sama.
- Pengelolaan operasional lintas fasilitas.
- Integrasi laboratorium.
- Integrasi radiologi.
- Integrasi sistem eksternal.
- Analitik operasional.
- Pengembangan AI sebagai alat bantu administratif dan analitik yang tidak menggantikan keputusan tenaga medis.

Perluasan ke fasilitas lain harus memperhatikan kepemilikan hukum, pemisahan data pasien, keuangan, dan hak akses masing-masing entitas.

Implementasi sekarang tetap difokuskan pada Klinik Sagraha Husada.

---

# 21. Penutup

MEIDAC versi 2.0 menetapkan arah pengembangan yang lebih lengkap.

Sistem ini mencakup:

1. Patient Management.
2. Clinic Operations.
3. Medical Management.
4. MCU Package Management.
5. ICD-10 and Diagnosis Management.
6. Medical Report and PDF Generation.
7. Company Management and Company Portal.
8. Finance Management.
9. Executive Dashboard.
10. Security and Audit Management.

MEIDAC dirancang untuk menghubungkan pelayanan pasien dengan pengelolaan administrasi, keuangan, dan pengambilan keputusan manajemen.

Pengembangan harus dilakukan secara bertahap, menjaga konsistensi data, dan memastikan setiap modul memiliki tanggung jawab serta batas akses yang jelas.

**MEIDAC — Next-generation Health Operations.**

**Dokumen ini menjadi baseline Product Requirements Document versi 2.0 untuk pengembangan MEIDAC.**