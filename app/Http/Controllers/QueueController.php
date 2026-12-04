<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FindsPatientVisit;
use App\Services\Mcu\Anthropometry;
use App\Services\Meidac\CurrentPatient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class QueueController extends Controller
{
    use FindsPatientVisit;

    public function __construct(private readonly CurrentPatient $patient) {}

    /**
     * Halaman informasi antrean setelah persetujuan selesai, termasuk hasil antropometri
     * yang diisi Front Office (halaman memuat ulang data ini secara berkala).
     */
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $visit = $this->findVisit($request->query('visitId'), $this->patient);

        if ($visit->needsConsent()) {
            return to_route('consent.index', ['visitId' => $visit->id]);
        }

        return Inertia::render('queue', [
            'visitId' => $visit->id,
            'purpose' => $visit->purpose,
            'queueNumber' => $visit->queue_number,
            'status' => $visit->status->value,
            'visitDate' => $visit->visit_date->toDateString(),
            'gender' => $visit->gender,
            'measurements' => Anthropometry::summaryOf($visit->examination),
            'measuredAt' => $visit->examination?->measured_at?->toIso8601String(),
        ]);
    }
}
