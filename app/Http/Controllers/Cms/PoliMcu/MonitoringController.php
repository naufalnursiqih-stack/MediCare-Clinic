<?php

namespace App\Http\Controllers\Cms\PoliMcu;

use App\Enums\McuStation;
use App\Enums\ResultFlag;
use App\Enums\StationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\PatientVisit;
use App\Models\VisitStation;
use App\Services\Mcu\McuQueue;
use App\Support\ApiSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Monitoring stasiun (file role): status penyelesaian peserta di tiap unit
 * (Lab, Rontgen, Spiro, Audio, EKG/Treadmill).
 *
 * Selama role unit (Lab, Radiologi, dll.) belum dibuat, koordinator Poli MCU
 * dapat mencatat ringkasan hasil stasiun dari sini.
 */
class MonitoringController extends Controller
{
    public function index(McuQueue $queue): Response
    {
        $visits = $queue->today();
        $usedStations = collect(McuStation::cases())
            ->filter(fn (McuStation $station) => $visits->contains(fn (PatientVisit $visit) => $visit->stations->contains('station', $station)))
            ->values();

        return Inertia::render('cms/poli-mcu/monitoring', [
            'visits' => VisitResource::collection($visits),
            'stations' => $usedStations->map(fn (McuStation $station) => $station->toArray()),
            'readyCount' => $queue->readyForResume($visits)->count(),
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
