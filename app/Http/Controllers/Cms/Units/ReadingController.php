<?php

namespace App\Http\Controllers\Cms\Units;

use App\Enums\McuStation;
use App\Enums\ResultFlag;
use App\Enums\StationStatus;
use App\Enums\UnitPosition;
use App\Http\Resources\UnitWorkItemResource;
use App\Models\StationAttachment;
use App\Models\VisitStation;
use App\Services\Clinic\PatientBoard;
use App\Services\Mcu\UnitResultForms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dasbor Dokter Pembaca: hasil unggahan nakes (Laboratorium, EKG, Treadmill, Spirometri, Audiometri, Radiologi)
 * yang menunggu dibaca, dari semua tanggal, yang terlama di atas.
 */
class ReadingController extends UnitController
{
    public function index(Request $request, PatientBoard $board): Response
    {
        abort_unless($this->staff->canWorkAs(UnitPosition::Doctor), 403, 'Akun Anda belum ditempatkan sebagai Dokter Pembaca. Hubungi Super User.');

        $stations = $this->placedStations(UnitPosition::Doctor);
        $selected = McuStation::tryFrom((string) $request->query('unit'));
        $selected = in_array($selected, $stations, true) ? $selected : null;
        $codes = $this->codes($selected ? [$selected] : $stations);

        $awaiting = VisitStation::query()
            ->whereIn('station', $this->codes($stations))
            ->where('status', StationStatus::AwaitingReading)
            ->with('visit')
            ->withCount('attachments')
            ->orderBy('submitted_at')
            ->get();

        $readToday = VisitStation::query()
            ->whereIn('station', $codes)
            ->whereDate('read_at', today())
            ->with('visit')
            ->withCount('attachments')
            ->latest('read_at')
            ->limit(50)
            ->get();

        return Inertia::render('cms/units/reading', [
            'board' => $board->toArray($stations),
            'staffName' => $this->session->name('cms'),
            'selectedUnit' => $selected?->value,
            'units' => array_map(fn (McuStation $station) => [
                ...$station->toArray(),
                'awaiting' => $awaiting->where('station', $station)->count(),
            ], $stations),
            'stats' => [
                'awaiting' => $awaiting->count(),
                'oldestSubmittedAt' => $awaiting->first()?->submitted_at?->toIso8601String(),
                'readToday' => VisitStation::query()->whereIn('station', $this->codes($stations))->whereDate('read_at', today())->count(),
                'critical' => $readToday->where('flag', ResultFlag::Critical)->count(),
            ],
            'awaiting' => UnitWorkItemResource::collection($selected ? $awaiting->where('station', $selected)->values() : $awaiting),
            'readToday' => UnitWorkItemResource::collection($readToday),
        ]);
    }

    public function show(VisitStation $station): Response
    {
        $this->authorizeStation($station, UnitPosition::Doctor);
        $station->load(['visit.fitToWork', 'attachments'])->loadCount('attachments');
        $measurements = $station->measurements ?? [];

        return Inertia::render('cms/units/reading-form', [
            'item' => new UnitWorkItemResource($station),
            'schema' => $this->forms->schema($station->station),
            'measurements' => $measurements,
            'measurementSummary' => $this->forms->summary($station->station, $measurements),
            'nurseNotes' => $station->nurse_notes,
            'labFlags' => UnitResultForms::LAB_FLAGS,
            'attachments' => $station->attachments->map(fn (StationAttachment $attachment) => $attachment->toRow()),
            'reading' => [
                'reading' => $station->reading,
                'notes' => $station->reading_notes,
                'flag' => $station->flag?->value,
                'readBy' => $station->read_by,
                'readAt' => $station->read_at?->toIso8601String(),
            ],
            'canEdit' => $this->isEditableByDoctor($station),
            'nextId' => $this->nextAwaiting($station)?->id,
        ]);
    }

    /**
     * Simpan bacaan dokter: stasiun selesai, ringkasan hasil masuk ke Monitoring & Resume Poli MCU.
     */
    public function update(Request $request, VisitStation $station): RedirectResponse
    {
        $this->authorizeStation($station, UnitPosition::Doctor);
        $station->load('visit.fitToWork');
        abort_unless($this->isEditableByDoctor($station), 403, 'Hasil ini belum dikirim nakes atau resume sudah diputuskan.');

        $type = $station->station;
        $data = $request->validate([
            'reading' => ['required', Rule::in(array_column($this->forms->conclusions($type), 'value'))],
            'flag' => ['required', Rule::enum(ResultFlag::class)],
            'reading_notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'reading.required' => 'Pilih kesimpulan.',
        ]);

        $name = $this->session->name('cms');
        $summary = $this->forms->summary($type, $station->measurements ?? []);
        $notes = trim((string) ($data['reading_notes'] ?? ''));

        $station->update([
            'reading' => $data['reading'],
            'reading_notes' => $notes !== '' ? $notes : null,
            'flag' => $data['flag'],
            'read_by' => $name,
            'read_at' => now(),
            'status' => StationStatus::Done,
            'recorded_by' => $name,
            'finished_at' => now(),
            'result' => $this->forms->conclusionLabel($type, $data['reading'])
                .($summary !== '' ? " ({$summary})" : '')
                .($notes !== '' ? ". {$notes}" : ''),
        ]);

        Inertia::flash('success', "{$type->label()} · {$station->visit->patient_name} selesai dibaca.");
        $next = $this->nextAwaiting($station);

        return $next ? to_route('cms.units.reading.show', $next) : to_route('cms.units.reading');
    }

    /**
     * Hasil berikutnya yang menunggu dibaca di unit dokter.
     */
    private function nextAwaiting(VisitStation $current): ?VisitStation
    {
        return VisitStation::query()
            ->whereIn('station', $this->codes($this->placedStations(UnitPosition::Doctor)))
            ->where('status', StationStatus::AwaitingReading)
            ->whereKeyNot($current->id)
            ->orderBy('submitted_at')
            ->first();
    }
}
