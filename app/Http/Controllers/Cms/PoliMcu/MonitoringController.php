<?php

namespace App\Http\Controllers\Cms\PoliMcu;

use App\Enums\McuStation;
use App\Enums\ResultFlag;
use App\Enums\StaffRole;
use App\Enums\StationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\PatientVisit;
use App\Models\VisitStation;
use App\Services\Mcu\McuQueue;
use App\Support\ApiSession;
use App\Support\StaffAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Monitoring stasiun (semua role): status penyelesaian peserta — Pemeriksaan Fisik (dokter Poli MCU, beserta
 * nama dokternya), lalu tiap unit penunjang (Visus, Lab, Rontgen, Spiro, Audio, EKG, Treadmill).
 *
 * Halaman ini bisa dibuka semua role dan diperbarui otomatis. Hanya Poli MCU yang mencatat ringkasan hasil stasiun.
 */
class MonitoringController extends Controller
{
    public function index(McuQueue $queue, ApiSession $session): Response
    {
        $role = app(StaffAccess::class)->role();

        $visits = $queue->today();
        $usedStations = collect(McuStation::cases())
            ->reject(fn (McuStation $station) => $station === McuStation::Physical)
            ->filter(fn (McuStation $station) => $visits->contains(fn (PatientVisit $visit) => $visit->stations->contains('station', $station)))
            ->values();

        return Inertia::render('cms/poli-mcu/monitoring', [
            'visits' => VisitResource::collection($visits),
            'stations' => $usedStations->map(fn (McuStation $station) => $station->toArray()),
            'readyCount' => $queue->readyForResume($visits)->count(),
            'canRecord' => $role?->canAccess(StaffRole::PoliMcu) ?? false,
        ]);
    }

    public function update(Request $request, VisitStation $station, ApiSession $session): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(StationStatus::class)],
            'result' => ['required_if:status,DONE', 'nullable', 'string', 'max:500'],
            'flag' => ['required_if:status,DONE', 'nullable', Rule::enum(ResultFlag::class)],
        ], [
            'result.required_if' => 'Isi ringkasan hasil pemeriksaan.',
        ]);

        $isDone = $data['status'] === StationStatus::Done->value;

        $station->update([
            'status' => $data['status'],
            'result' => $isDone ? $data['result'] : $station->result,
            'flag' => $isDone ? $data['flag'] : $station->flag,
            'recorded_by' => $isDone ? $session->name('cms') : $station->recorded_by,
            'started_at' => $station->started_at ?? ($data['status'] !== StationStatus::Waiting->value ? now() : null),
            'finished_at' => $isDone ? now() : null,
        ]);

        Inertia::flash('success', "{$station->station->label()} · {$station->visit->patient_name} diperbarui.");

        return back();
    }
}
