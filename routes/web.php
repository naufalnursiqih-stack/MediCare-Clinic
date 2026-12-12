<?php

use App\Http\Controllers\ArrivalController;
use App\Http\Controllers\Auth\PatientLoginController;
use App\Http\Controllers\Auth\PatientRegisterController;
use App\Http\Controllers\Cms;
use App\Http\Controllers\Cms\Finance;
use App\Http\Controllers\Cms\FrontOffice;
use App\Http\Controllers\Cms\PoliMcu;
use App\Http\Controllers\Cms\PoliUmum;
use App\Http\Controllers\Cms\Units;
use App\Http\Controllers\ConsentController;
use App\Http\Controllers\CronController;
use App\Http\Controllers\PatientProfileController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\QueueDisplayController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\VisitController;
use App\Http\Middleware\MarkNavigationSeen;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Portal Pasien MEIDAC
|--------------------------------------------------------------------------
*/

Route::inertia('/', 'home')->name('home');

// Tugas terjadwal dari Vercel Cron (dilindungi CRON_SECRET).
Route::get('/cron/kunjungan-kedaluwarsa', [CronController::class, 'expireVisits'])->name('cron.expire-visits');

// Informasi layanan
Route::get('/mcu', [ServiceController::class, 'mcu'])->name('services.mcu');
Route::get('/layanan-umum', [ServiceController::class, 'general'])->name('services.general');

// Akun pasien
Route::get('/login', [PatientLoginController::class, 'create'])->name('login');
Route::post('/login', [PatientLoginController::class, 'store'])->middleware('throttle:10,1');
Route::post('/logout', [PatientLoginController::class, 'destroy'])->name('logout');

Route::get('/register', [PatientRegisterController::class, 'create'])->name('register');
Route::post('/register', [PatientRegisterController::class, 'store'])->middleware('throttle:10,1');
Route::get('/verify-email', [PatientRegisterController::class, 'verifyEmail'])->name('verify-email');

Route::middleware('api.auth:patient')->group(function () {
    Route::get('/profil', [PatientProfileController::class, 'show'])->name('patient.profile');
    Route::patch('/profil', [PatientProfileController::class, 'update']);

    // Alur kunjungan: tujuan → persetujuan → antrean
    Route::get('/tujuan', [VisitController::class, 'create'])->name('visit.create');
    Route::post('/tujuan', [VisitController::class, 'store'])->name('visit.store');
    Route::post('/tujuan/foto', [VisitController::class, 'storePhoto'])->name('visit.photo');

    Route::get('/consent', [ConsentController::class, 'index'])->name('consent.index');
    Route::post('/consent', [ConsentController::class, 'store'])->name('consent.store');
    Route::post('/consent/tanya', [ConsentController::class, 'question'])->name('consent.question');
    // Kode dokumen dari Master Consent (huruf kecil, angka, tanda hubung).
    Route::get('/consent/{document}', [ConsentController::class, 'show'])
        ->where('document', '[a-z0-9-]+')
        ->name('consent.show');

    Route::post('/kunjungan/batal', [VisitController::class, 'cancel'])->name('visit.cancel');

    Route::get('/antrian', QueueController::class)->name('queue');

    // Kedatangan: QR harian di meja klinik → tombol "Saya sudah tiba" → nomor antrean.
    Route::get('/tiba', [ArrivalController::class, 'scan'])->name('arrival.scan');
    Route::post('/tiba', [ArrivalController::class, 'store'])->middleware('throttle:20,1')->name('arrival.store');
});

// Layar TV antrean di ruang tunggu (opsional ?kunci= bila QUEUE_DISPLAY_KEY diisi).
Route::get('/layar-antrean', QueueDisplayController::class)->name('queue-display');

/*
|--------------------------------------------------------------------------
| CMS Petugas Klinik
|--------------------------------------------------------------------------
*/

Route::prefix('cms')->name('cms.')->group(function () {
    Route::get('/login', [Cms\AuthController::class, 'create'])->name('login');
    Route::post('/login', [Cms\AuthController::class, 'store'])->middleware('throttle:10,1')->name('login.attempt');

    Route::middleware(['api.auth:cms', MarkNavigationSeen::class])->group(function () {
        Route::post('/logout', [Cms\AuthController::class, 'destroy'])->name('logout');

        // Titik merah menu sidebar (data baru sejak menu terakhir dibuka).
        Route::get('/nav-badges', Cms\NavigationBadgeController::class)->name('nav-badges');

        // Dashboard: Super User. Role lain diarahkan ke berandanya sendiri.
        Route::get('/', [Cms\DashboardController::class, 'index'])->name('dashboard');

        // Data pasien dipakai semua role (Front Office mendaftarkan, Poli MCU melihat riwayat).
        Route::middleware('staff.role:front_office,poli_mcu')->group(function () {
            // Pasien baru didaftarkan lewat /register (form yang sama dengan portal pasien).
            Route::resource('patients', Cms\PatientController::class)->except(['destroy', 'create', 'store']);
            Route::post('patients/{patient}/foto', [Cms\PatientPhotoController::class, 'store'])->whereNumber('patient')->name('patients.photo');
            Route::get('kunjungan/{visit}/slip', [FrontOffice\QueueController::class, 'slip'])->name('visits.slip');
            Route::get('poli-mcu/sertifikat/{visit}', [PoliMcu\ResumeController::class, 'certificate'])->name('poli-mcu.certificate');
            // Laporan MCU lengkap (resume, pemeriksaan, hasil unit, persetujuan) siap cetak / simpan PDF.
            Route::get('poli-mcu/laporan/{visit}', [PoliMcu\McuReportController::class, 'show'])->name('poli-mcu.report');
            // Hasil MCU hanya diserahkan ke perusahaan: tandai sudah diserahkan.
            Route::post('poli-mcu/sertifikat/{visit}/diserahkan', [PoliMcu\ResumeController::class, 'handOver'])->name('poli-mcu.certificate.hand-over');

            // Daftar kontrol pasien di beranda semua role.
            Route::get('kontrol/pasien', [Cms\ControlScheduleController::class, 'patients'])->name('controls.patients');
            Route::post('kontrol', [Cms\ControlScheduleController::class, 'store'])->name('controls.store');
            Route::post('kontrol/{schedule}/check-in', [Cms\ControlScheduleController::class, 'checkIn'])->whereNumber('schedule')->name('controls.check-in');
            Route::delete('kontrol/{schedule}', [Cms\ControlScheduleController::class, 'destroy'])->whereNumber('schedule')->name('controls.destroy');
        });

        // Monitoring stasiun hanya untuk memantau dan bisa dilihat semua role; hasil diisi di dasbor unit.
        Route::get('poli-mcu/monitoring', [PoliMcu\MonitoringController::class, 'index'])
            ->middleware('staff.role:front_office,poli_mcu,finance,nakes_penunjang,dokter_pembaca')
            ->name('poli-mcu.monitoring');

        /*
        | Front Office: Registrasi Peserta MCU, Penentuan Paket MCU, Nomor Antrian & Routing.
        | Billing ada di grup bersama Finance di bawah.
        */
        Route::prefix('front-office')->name('front-office.')->middleware('staff.role:front_office')->group(function () {
            Route::get('/', FrontOffice\HomeController::class)->name('home');

            Route::get('pendaftaran', [FrontOffice\RegistrationController::class, 'index'])->name('registration');
            Route::post('pendaftaran', [FrontOffice\RegistrationController::class, 'store'])->name('registration.store');
            Route::post('pendaftaran/{visit}/verifikasi', [FrontOffice\RegistrationController::class, 'verify'])->name('registration.verify');

            // Consent di meja FO: tanda tangan di layar FO, kembalikan ke pasien, atau batalkan kunjungan.
            Route::get('kunjungan/{visit}/consent', [FrontOffice\ConsentController::class, 'show'])->name('consent');
            Route::post('kunjungan/{visit}/consent', [FrontOffice\ConsentController::class, 'store'])->name('consent.store');
            Route::post('kunjungan/{visit}/consent/kembalikan', [FrontOffice\ConsentController::class, 'returnToPatient'])->name('consent.return');
            Route::post('kunjungan/{visit}/batal', [FrontOffice\ConsentController::class, 'cancel'])->name('visits.cancel');
            Route::patch('kunjungan/{visit}/consent/{document}/resume', [FrontOffice\ConsentController::class, 'forward'])
                ->where('document', '[a-z0-9-]+')
                ->name('consent.forward');

            // Kedatangan pasien: QR harian & tandai hadir manual.
            Route::get('qr-kedatangan', [FrontOffice\ArrivalController::class, 'qr'])->name('arrival.qr');
            Route::post('kunjungan/{visit}/hadir', [FrontOffice\ArrivalController::class, 'store'])->name('arrival.store');

            Route::get('antrian', [FrontOffice\QueueController::class, 'index'])->name('queue');
            Route::get('antrian/{visit}/antropometri', [FrontOffice\AnthropometryController::class, 'edit'])->name('anthropometry.edit');
            Route::put('antrian/{visit}/antropometri', [FrontOffice\AnthropometryController::class, 'update'])->name('anthropometry.update');
            Route::post('antrian/{visit}/panggil-vital', [FrontOffice\AnthropometryController::class, 'call'])->name('anthropometry.call');

            Route::get('rombongan/template', [FrontOffice\BatchController::class, 'template'])->name('batches.template');
            Route::resource('rombongan', FrontOffice\BatchController::class)
                ->only(['index', 'store', 'show'])
                ->parameters(['rombongan' => 'batch'])
                ->names('batches');
            Route::post('rombongan/{batch}/peserta/{participant}/hadir', [FrontOffice\BatchController::class, 'checkIn'])
                ->name('batches.check-in');

        });

        /*
        | Billing: Front Office menerima pembayaran pasien (kasir) & melihat billing perusahaan;
        | menerbitkan invoice & mencatat pelunasan perusahaan khusus Finance.
        */
        Route::prefix('front-office')->name('front-office.')->middleware('staff.role:front_office,finance')->group(function () {
            Route::get('billing/pasien', [FrontOffice\PatientBillingController::class, 'index'])->name('billing.patients.index');
            Route::patch('billing/pasien/{visit}/penanggung', [FrontOffice\PatientBillingController::class, 'switchPayer'])->name('billing.patients.payer');
            Route::patch('billing/pasien/{visit}/perusahaan', [FrontOffice\PatientBillingController::class, 'assignCompany'])->name('billing.patients.company');
            Route::patch('billing/pasien/{visit}/lunas', [FrontOffice\PatientBillingController::class, 'markPaid'])->name('billing.patients.paid');
            Route::get('billing/pasien/{visit}/kwitansi', [FrontOffice\PatientBillingController::class, 'receipt'])->name('billing.patients.receipt');

            Route::get('billing', [FrontOffice\BillingController::class, 'index'])->name('billing.index');
            Route::get('billing/pratinjau/{company}', [FrontOffice\BillingController::class, 'preview'])->name('billing.preview');
            Route::get('billing/{invoice}', [FrontOffice\BillingController::class, 'show'])->name('billing.show');

            Route::middleware('staff.role:finance')->group(function () {
                Route::post('billing', [FrontOffice\BillingController::class, 'store'])->name('billing.store');
                Route::patch('billing/{invoice}/lunas', [FrontOffice\BillingController::class, 'markPaid'])->name('billing.paid');
                Route::delete('billing/{invoice}', [FrontOffice\BillingController::class, 'destroy'])->name('billing.destroy');
            });
        });

        /*
        | Finance Klinik: beranda keuangan, piutang perusahaan, laporan pendapatan,
        | harga & tarif (dengan riwayat perubahan harga).
        */
        Route::prefix('finance')->name('finance.')->middleware('staff.role:finance')->group(function () {
            Route::get('/', Finance\HomeController::class)->name('home');
            Route::get('piutang', Finance\ReceivableController::class)->name('receivables');
            Route::get('laporan', [Finance\RevenueReportController::class, 'index'])->name('reports');
            Route::get('laporan/unduh', [Finance\RevenueReportController::class, 'export'])->name('reports.export');

            Route::get('harga', [Finance\PriceController::class, 'index'])->name('prices');
            Route::patch('harga/paket/{package}', [Finance\PriceController::class, 'updatePackage'])->whereNumber('package')->name('prices.package');
            Route::patch('harga/perusahaan/{company}/paket/{package}', [Finance\PriceController::class, 'updateCompanyPackage'])->whereNumber(['company', 'package'])->name('prices.company-package');
            Route::patch('harga/tarif-konsultasi', [Finance\PriceController::class, 'updateConsultationFee'])->name('prices.consultation-fee');
            Route::get('riwayat-harga', Finance\PriceHistoryController::class)->name('price-history');
        });

        /*
        | Poli MCU (Koordinator & Dokter Okupasi): Triage & Antropometri, Anamnesa Okupasi,
        | Pemeriksaan Fisik, Monitoring Stasiun, Resume & Fit to Work.
        */
        Route::prefix('poli-mcu')->name('poli-mcu.')->middleware('staff.role:poli_mcu')->group(function () {
            Route::get('/', PoliMcu\HomeController::class)->name('home');

            Route::get('pemeriksaan/{visit?}', [PoliMcu\ExaminationController::class, 'show'])->name('examination');
            Route::post('pemeriksaan/{visit}/mulai', [PoliMcu\ExaminationController::class, 'start'])->name('examination.start');
            Route::put('pemeriksaan/{visit}', [PoliMcu\ExaminationController::class, 'update'])->name('examination.update');

            // Riwayat MCU: peserta yang sudah diperiksa (semua tanggal), dibuka kembali untuk revisi.
            Route::get('riwayat', PoliMcu\HistoryController::class)->name('history');
            Route::get('resume/{visit?}', [PoliMcu\ResumeController::class, 'show'])->name('resume');
            Route::post('resume/{visit}', [PoliMcu\ResumeController::class, 'store'])->name('resume.store');
            Route::post('resume/{visit}/tinjau', [PoliMcu\ResumeController::class, 'confirmReview'])->name('resume.review');
        });

        /*
        | Poli Umum: pemeriksaan dokter untuk kunjungan Pelayanan Umum (dokter yang sama dengan Poli MCU).
        */
        Route::prefix('poli-umum')->name('poli-umum.')->middleware('staff.role:poli_mcu')->group(function () {
            Route::get('/', PoliUmum\HomeController::class)->name('home');
            Route::get('pemeriksaan/{visit}', [PoliUmum\ConsultationController::class, 'show'])->name('consultation');
            Route::post('pemeriksaan/{visit}/mulai', [PoliUmum\ConsultationController::class, 'start'])->name('consultation.start');
            Route::put('pemeriksaan/{visit}', [PoliUmum\ConsultationController::class, 'update'])->name('consultation.update');
        });

        /*
        | Unit penunjang (EKG, Treadmill, Spirometri, Audiometri, Radiologi, Visus, Laboratorium):
        | Nakes mengunggah/mengisi hasil, Dokter Pembaca membaca hasil unggahan. Unit mengikuti unitCode akun petugas.
        */
        Route::prefix('unit')->name('units.')->group(function () {
            Route::middleware('staff.role:nakes_penunjang')->group(function () {
                Route::get('nakes', [Units\NurseController::class, 'index'])->name('nurse');
                // Antrean dinamis: panggil (dicadangkan), mulai, tidak hadir → akhir antrean, tidak dilakukan.
                Route::post('nakes/panggil-berikutnya', [Units\NurseController::class, 'callNext'])->name('nurse.call-next');
                Route::post('nakes/{station}/panggil', [Units\NurseController::class, 'call'])->whereNumber('station')->name('nurse.call');
                Route::post('nakes/{station}/mulai', [Units\NurseController::class, 'start'])->whereNumber('station')->name('nurse.start');
                Route::post('nakes/{station}/sampel', [Units\NurseController::class, 'takeSample'])->whereNumber('station')->name('nurse.sample');
                Route::post('nakes/{station}/lewati', [Units\NurseController::class, 'skip'])->whereNumber('station')->name('nurse.skip');
                Route::post('nakes/{station}/tidak-dilakukan', [Units\NurseController::class, 'notPerformed'])->whereNumber('station')->name('nurse.not-performed');
                Route::get('nakes/{station}', [Units\NurseController::class, 'show'])->whereNumber('station')->name('nurse.show');
                Route::put('nakes/{station}', [Units\NurseController::class, 'update'])->whereNumber('station')->name('nurse.update');
                Route::post('nakes/{station}/file', [Units\AttachmentController::class, 'store'])->whereNumber('station')->name('attachments.store');
                Route::delete('file/{attachment}', [Units\AttachmentController::class, 'destroy'])->whereNumber('attachment')->name('attachments.destroy');
            });

            Route::middleware('staff.role:dokter_pembaca,poli_mcu')->group(function () {
                Route::get('baca', [Units\ReadingController::class, 'index'])->name('reading');
                Route::get('baca/{station}', [Units\ReadingController::class, 'show'])->whereNumber('station')->name('reading.show');
                Route::put('baca/{station}', [Units\ReadingController::class, 'update'])->whereNumber('station')->name('reading.update');
            });

            Route::get('file/{attachment}', [Units\AttachmentController::class, 'show'])
                ->whereNumber('attachment')
                ->middleware('staff.role:nakes_penunjang,dokter_pembaca,poli_mcu')
                ->name('attachments.show');
        });

        /*
        | FO-5: Front Office boleh menambah perusahaan dan membuat paket baru (agar tidak menunggu Super User).
        | Mengubah, menghapus, status, dan harga kontrak tetap Super User / Finance.
        */
        Route::middleware('staff.role:front_office')->group(function () {
            Route::resource('mcu-packages', Cms\McuPackageController::class)
                ->parameters(['mcu-packages' => 'package'])
                ->only(['index', 'create', 'store', 'show']);
            Route::resource('companies', Cms\CompanyController::class)->only(['index', 'create', 'store', 'show']);
        });

        /*
        | Super User: data master & pengaturan.
        */
        Route::middleware('staff.role:super_user')->group(function () {
            Route::get('/openapi.yaml', [Cms\DashboardController::class, 'openApi'])->name('openapi');
            Route::inertia('/peta-role', 'cms/roles')->name('roles');

            Route::resource('examinations', Cms\ExaminationController::class)->except(['show', 'destroy']);
            Route::patch('examinations/{examination}/status', [Cms\ExaminationController::class, 'updateStatus'])
                ->name('examinations.status');

            // Melihat & membuat paket dibuka untuk Front Office (FO-5, di grup Front Office).
            Route::resource('mcu-packages', Cms\McuPackageController::class)
                ->parameters(['mcu-packages' => 'package'])
                ->except(['index', 'create', 'store', 'show']);
            Route::put('mcu-packages/{package}/examinations', [Cms\McuPackageController::class, 'syncExaminations'])
                ->name('mcu-packages.examinations');
            Route::patch('mcu-packages/{package}/status', [Cms\McuPackageController::class, 'updateStatus'])
                ->name('mcu-packages.status');

            // Master Consent: isi dokumen persetujuan, berversi. {consent} = kode dokumen.
            Route::get('consent', [Cms\ConsentTemplateController::class, 'index'])->name('consents.index');
            Route::get('consent/tambah', [Cms\ConsentTemplateController::class, 'create'])->name('consents.create');
            Route::post('consent', [Cms\ConsentTemplateController::class, 'store'])->name('consents.store');
            Route::get('consent/{consent}/ubah', [Cms\ConsentTemplateController::class, 'edit'])->where('consent', '[a-z0-9-]+')->name('consents.edit');
            Route::put('consent/{consent}', [Cms\ConsentTemplateController::class, 'update'])->where('consent', '[a-z0-9-]+')->name('consents.update');
            Route::patch('consent/{consent}/status', [Cms\ConsentTemplateController::class, 'updateStatus'])->where('consent', '[a-z0-9-]+')->name('consents.status');

            // Sampah Pasien: sembunyikan, pulihkan, atau hapus permanen riwayat kunjungan & transaksi.
            Route::get('sampah-pasien', [Cms\PatientTrashController::class, 'index'])->name('patients.trash');
            Route::post('sampah-pasien/lepas-nik', [Cms\PatientTrashController::class, 'releaseNiks'])->name('patients.trash.release-niks');
            Route::post('patients/{patient}/sampah', [Cms\PatientTrashController::class, 'store'])->whereNumber('patient')->name('patients.trash.store');
            Route::post('sampah-pasien/{patient}/pulihkan', [Cms\PatientTrashController::class, 'restore'])->whereNumber('patient')->name('patients.trash.restore');
            Route::delete('sampah-pasien/{patient}', [Cms\PatientTrashController::class, 'destroy'])->whereNumber('patient')->name('patients.trash.destroy');

            // Melihat & menambah perusahaan dibuka untuk Front Office (FO-5, di grup Front Office).
            // Perusahaan terhapus: rapikan pasien yang masih terhubung (backend belum bisa hapus perusahaan).
            Route::get('perusahaan-terhapus', [Cms\ArchivedCompanyController::class, 'index'])->name('companies.archived');
            Route::post('perusahaan-terhapus/{company}/rapikan', [Cms\ArchivedCompanyController::class, 'tidy'])->whereNumber('company')->name('companies.archived.tidy');
            Route::resource('companies', Cms\CompanyController::class)->except(['index', 'create', 'store', 'show']);
            Route::patch('companies/{company}/status', [Cms\CompanyController::class, 'updateStatus'])
                ->name('companies.status');
            Route::put('companies/{company}/mcu-packages', [Cms\CompanyController::class, 'syncPackages'])
                ->name('companies.packages');
        });
    });
});
