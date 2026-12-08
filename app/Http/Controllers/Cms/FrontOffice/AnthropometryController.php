<?php

namespace App\Http\Controllers\Cms\FrontOffice;

use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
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

        $data = $request->validate([...Anthropometry::rules(), 'next' => ['sometimes', 'boolean']], Anthropometry::messages());
        $this->anthropometry->record($visit, $data, $session->name('cms'));
        $message = "Antropometri {$visit->patient_name} tersimpan.";

        // "Simpan & ukur berikutnya": pasien hari ini berikutnya yang belum diukur, tanpa kembali ke antrean.
        if ($request->boolean('next')) {
            $next = PatientVisit::query()
                ->queuedToday()
                ->whereIn('purpose', [VisitPurpose::Mcu, VisitPurpose::General])
                ->where('status', '!=', VisitStatus::Done)
                ->whereKeyNot($visit->id)
                ->with('examination')
                ->orderBy('purpose')
                ->orderBy('queue_sequence')
                ->get()
                ->first(fn (PatientVisit $candidate) => ! $candidate->examination?->hasMeasurements());

            if ($next !== null) {
                Inertia::flash('success', "{$message} Lanjut: {$next->queue_number} {$next->patient_name}.");

                return to_route('cms.front-office.anthropometry.edit', $next);
            }

            $message .= ' Semua pasien hari ini sudah diukur.';
        }

        Inertia::flash('success', $message);

        return to_route('cms.front-office.queue');
    }
}
