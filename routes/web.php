<?php

use App\Http\Controllers\Auth\PatientLoginController;
use App\Http\Controllers\Auth\PatientRegisterController;
use App\Http\Controllers\Cms;
use App\Http\Controllers\Cms\Finance;
use App\Http\Controllers\Cms\FrontOffice;
use App\Http\Controllers\Cms\PoliMcu;
use App\Http\Controllers\Cms\PoliUmum;
use App\Http\Controllers\Cms\Units;
use App\Http\Controllers\ConsentController;
use App\Http\Controllers\PatientProfileController;
use App\Http\Controllers\QueueController;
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
    Route::get('/consent/{document}', [ConsentController::class, 'show'])
        ->whereIn('document', ['mcu', 'hiv', 'narkoba', 'umum'])
        ->name('consent.show');

    Route::get('/antrian', QueueController::class)->name('queue');
});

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
            Route::resource('patients', Cms\PatientController::class)->except(['destroy']);
            Route::post('patients/{patient}/foto', [Cms\PatientPhotoController::class, 'store'])->whereNumber('patient')->name('patients.photo');
            Route::get('kunjungan/{visit}/slip', [FrontOffice\QueueController::class, 'slip'])->name('visits.slip');
            Route::get('poli-mcu/sertifikat/{visit}', [PoliMcu\ResumeController::class, 'certificate'])->name('poli-mcu.certificate');

            // Daftar kontrol pasien di beranda semua role.
            Route::get('kontrol/pasien', [Cms\ControlScheduleController::class, 'patients'])->name('controls.patients');
            Route::post('kontrol', [Cms\ControlScheduleController::class, 'store'])->name('controls.store');
            Route::post('kontrol/{schedule}/check-in', [Cms\ControlScheduleController::class, 'checkIn'])->whereNumber('schedule')->name('controls.check-in');
            Route::delete('kontrol/{schedule}', [Cms\ControlScheduleController::class, 'destroy'])->whereNumber('schedule')->name('controls.destroy');
        });

        // Monitoring stasiun bisa dilihat semua role; mencatat hasil stasiun tetap khusus Poli MCU.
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

            Route::get('antrian', [FrontOffice\QueueController::class, 'index'])->name('queue');
            Route::get('antrian/{visit}/antropometri', [FrontOffice\AnthropometryController::class, 'edit'])->name('anthropometry.edit');
            Route::put('antrian/{visit}/antropometri', [FrontOffice\AnthropometryController::class, 'update'])->name('anthropometry.update');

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
            Route::patch('billing/pasien/{visit}/lunas', [FrontOffice\PatientBillingController::class, 'markPaid'])->name('billing.patients.paid');
            Route::get('billing/pasien/{visit}/kwitansi', [FrontOffice\PatientBillingController::class, 'receipt'])->name('billing.patients.receipt');

            Route::get('billing', [FrontOffice\BillingController::class, 'index'])->name('billing.index');
            Route::get('billing/pratinjau/{company}', [FrontOffice\BillingController::class, 'preview'])->name('billing.preview');
            Route::get('billing/{invoice}', [FrontOffice\BillingController::class, 'show'])->name('billing.show');

            Route::middleware('staff.role:finance')->group(function () {
                Route::post('billing', [FrontOffice\BillingController::class, 'store'])->name('billing.store');
                Route::patch('billing/{invoice}/lunas', [FrontOffice\BillingController::class, 'markPaid'])->name('billing.paid');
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
            Route::put('pemeriksaan/{visit}', [PoliMcu\ExaminationController::class, 'update'])->name('examination.update');

            Route::patch('monitoring/stasiun/{station}', [PoliMcu\MonitoringController::class, 'update'])->name('monitoring.update');

            Route::get('resume/{visit?}', [PoliMcu\ResumeController::class, 'show'])->name('resume');
            Route::post('resume/{visit}', [PoliMcu\ResumeController::class, 'store'])->name('resume.store');
        });

        /*
        | Poli Umum: pemeriksaan dokter untuk kunjungan Pelayanan Umum (dokter yang sama dengan Poli MCU).
        */
        Route::prefix('poli-umum')->name('poli-umum.')->middleware('staff.role:poli_mcu')->group(function () {
            Route::get('/', PoliUmum\HomeController::class)->name('home');
            Route::get('pemeriksaan/{visit}', [PoliUmum\ConsultationController::class, 'show'])->name('consultation');
            Route::put('pemeriksaan/{visit}', [PoliUmum\ConsultationController::class, 'update'])->name('consultation.update');
        });

        /*
        | Unit penunjang (EKG, Treadmill, Spirometri, Audiometri, Radiologi, Visus, Laboratorium):
        | Nakes mengunggah/mengisi hasil, Dokter Pembaca membaca hasil unggahan. Unit mengikuti unitCode akun petugas.
        */
        Route::prefix('unit')->name('units.')->group(function () {
            Route::middleware('staff.role:nakes_penunjang')->group(function () {
                Route::get('nakes', [Units\NurseController::class, 'index'])->name('nurse');
                Route::post('nakes/{station}/mulai', [Units\NurseController::class, 'start'])->whereNumber('station')->name('nurse.start');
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
        | Super User: data master & pengaturan.
        */
        Route::middleware('staff.role:super_user')->group(function () {
            Route::get('/openapi.yaml', [Cms\DashboardController::class, 'openApi'])->name('openapi');
            Route::inertia('/peta-role', 'cms/roles')->name('roles');

            Route::resource('examinations', Cms\ExaminationController::class)->except(['show', 'destroy']);
            Route::patch('examinations/{examination}/status', [Cms\ExaminationController::class, 'updateStatus'])
                ->name('examinations.status');

            Route::resource('mcu-packages', Cms\McuPackageController::class)
                ->parameters(['mcu-packages' => 'package']);
            Route::put('mcu-packages/{package}/examinations', [Cms\McuPackageController::class, 'syncExaminations'])
                ->name('mcu-packages.examinations');
            Route::patch('mcu-packages/{package}/status', [Cms\McuPackageController::class, 'updateStatus'])
                ->name('mcu-packages.status');

            Route::resource('companies', Cms\CompanyController::class)->except(['destroy']);
            Route::patch('companies/{company}/status', [Cms\CompanyController::class, 'updateStatus'])
                ->name('companies.status');
            Route::put('companies/{company}/mcu-packages', [Cms\CompanyController::class, 'syncPackages'])
                ->name('companies.packages');
        });
    });
});
