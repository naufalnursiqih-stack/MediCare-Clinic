<?php

namespace App\Http\Controllers\Cms\PoliMcu;

use App\Enums\VisitPurpose;
use App\Http\Controllers\Controller;
use App\Models\PatientVisit;
use App\Services\Mcu\McuReport;
use Illuminate\Contracts\View\View;

/**
 * Laporan MCU lengkap siap cetak / simpan sebagai PDF (mengikuti PDF aplikasi lama).
 */
class McuReportController extends Controller
{
    public function show(PatientVisit $visit, McuReport $report): View
    {
        abort_unless($visit->purpose === VisitPurpose::Mcu, 404, 'Laporan MCU hanya untuk kunjungan MCU.');

        return view('reports.mcu', [
            'report' => $report->build($visit),
            'title' => 'Laporan MCU '.$visit->patient_name.' '.$visit->visit_date->format('d-m-Y'),
            'autoPrint' => request()->boolean('cetak'),
        ]);
    }
}
