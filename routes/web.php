<?php

use App\Http\Controllers\Auth\PatientLoginController;
use App\Http\Controllers\Auth\PatientRegisterController;
use App\Http\Controllers\Cms;
use App\Http\Controllers\ConsentController;
use App\Http\Controllers\PatientProfileController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\VisitController;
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

    Route::get('/consent', [ConsentController::class, 'index'])->name('consent.index');
    Route::post('/consent', [ConsentController::class, 'store'])->name('consent.store');
    Route::get('/consent/{document}', [ConsentController::class, 'show'])
        ->whereIn('document', ['mcu', 'hiv', 'narkoba'])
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

    Route::middleware('api.auth:cms')->group(function () {
        Route::post('/logout', [Cms\AuthController::class, 'destroy'])->name('logout');

        Route::get('/', [Cms\DashboardController::class, 'index'])->name('dashboard');
        Route::get('/openapi.yaml', [Cms\DashboardController::class, 'openApi'])->name('openapi');

        Route::resource('examinations', Cms\ExaminationController::class)->except(['show', 'destroy']);
        Route::patch('examinations/{examination}/status', [Cms\ExaminationController::class, 'updateStatus'])
            ->name('examinations.status');

        Route::resource('mcu-packages', Cms\McuPackageController::class)
            ->parameters(['mcu-packages' => 'package'])
            ->except(['destroy']);
        Route::put('mcu-packages/{package}/examinations', [Cms\McuPackageController::class, 'syncExaminations'])
            ->name('mcu-packages.examinations');
        Route::patch('mcu-packages/{package}/status', [Cms\McuPackageController::class, 'updateStatus'])
            ->name('mcu-packages.status');

        Route::resource('companies', Cms\CompanyController::class)->except(['destroy']);
        Route::patch('companies/{company}/status', [Cms\CompanyController::class, 'updateStatus'])
            ->name('companies.status');
        Route::put('companies/{company}/mcu-packages', [Cms\CompanyController::class, 'syncPackages'])
            ->name('companies.packages');

        Route::resource('patients', Cms\PatientController::class)->except(['destroy']);
    });
});
