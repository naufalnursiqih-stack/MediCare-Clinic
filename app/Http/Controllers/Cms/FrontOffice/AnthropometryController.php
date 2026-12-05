<?php

namespace App\Http\Controllers\Cms\FrontOffice;

use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\PatientVisit;
use App\Services\Mcu\Anthropometry;
use App\Support\ApiSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Antropometri & tanda vital untuk kunjungan yang belum diukur saat registrasi
 * (mis. peserta rombongan yang check-in), atau untuk mengoreksi hasil ukur.
 */
class AnthropometryController extends Controller
{
    public function __construct(private readonly Anthropometry $anthropometry) {}

    public function edit(PatientVisit $visit): Response
    {
        abort_unless($visit->isMcu() || $visit->isGeneral(), 404);
        $visit->load('examination');

        return Inertia::render('cms/front-office/anthropometry', [
            'visit' => VisitResource::make($visit),
            'measurements' => $this->anthropometry->formData($visit, $visit->nik),
        ]);
    }

    public function update(Request $request, PatientVisit $visit, ApiSession $session): RedirectResponse
    {
        abort_unless($visit->isMcu() || $visit->isGeneral(), 404);

        $data = $request->validate(Anthropometry::rules(), Anthropometry::messages());
        $this->anthropometry->record($visit, $data, $session->name('cms'));

        Inertia::flash('success', "Antropometri {$visit->patient_name} tersimpan.");

        return to_route('cms.front-office.queue');
    }
}
