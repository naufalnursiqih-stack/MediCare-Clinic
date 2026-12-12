<?php

namespace App\Http\Controllers\Cms\FrontOffice;

use App\Http\Controllers\ArrivalController as PatientArrival;
use App\Http\Controllers\Controller;
use App\Models\PatientVisit;
use App\Support\ArrivalCode;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * QR kedatangan harian (dicetak / ditampilkan di meja klinik) dan "Tandai hadir" untuk pasien
 * yang tidak bisa memindai QR (HP mati, tanpa kuota, dll.).
 */
class ArrivalController extends Controller
{
    public function qr(): Response
    {
        return Inertia::render('cms/front-office/arrival-qr', [
            'url' => ArrivalCode::url(),
            'date' => today()->toDateString(),
            'displayUrl' => route('queue-display', array_filter(['kunci' => config('clinic.display_key') ?: null])),
        ]);
    }

    public function store(PatientVisit $visit): RedirectResponse
    {
        if (! PatientArrival::markArrived($visit)) {
            Inertia::flash('error', 'Kunjungan ini tidak bisa ditandai hadir (bukan hari ini atau persetujuan belum lengkap).');

            return back();
        }

        Inertia::flash('success', "{$visit->patient_name} ditandai hadir · nomor antrean {$visit->queue_number}.");

        return back();
    }
}
