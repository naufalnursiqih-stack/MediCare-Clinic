<?php

namespace App\Http\Controllers\Cms\Units;

use App\Enums\McuStation;
use App\Enums\ResultFlag;
use App\Enums\StationStatus;
use App\Enums\UnitPosition;
use App\Http\Resources\UnitWorkItemResource;
use App\Models\PatientPhoto;
use App\Models\StationAttachment;
use App\Models\StationRevision;
use App\Models\VisitStation;
use App\Services\Clinic\PatientBoard;
use App\Services\Clinic\ResultRevisions;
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
            // Foto pasien untuk mencocokkan identitas sebelum diperiksa.
            'photo' => PatientPhoto::urlFor($station->visit->patient_id),
            'schema' => $this->forms->schema($station->station),
            'measurements' => $measurements,
            'measurementSummary' => $this->forms->summary($station->station, $measurements),
            'nurseNotes' => $station->nurse_notes,
            'attachments' => $station->attachments->map(fn (StationAttachment $attachment) => $attachment->toRow()),
            'reading' => [
                'reading' => $station->reading,
                'notes' => $station->reading_notes,
                'fields' => $station->reading_fields ?? (object) [],
                'flag' => $station->flag?->value,
                'readBy' => $station->read_by,
                'readAt' => $station->read_at?->toIso8601String(),
            ],
            'canEdit' => $this->isEditableByDoctor($station),
            'canRevise' => $this->isRevisableByDoctor($station),
            'revisions' => $this->revisionRows($station),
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
        $isRevision = $this->isRevisableByDoctor($station);
        abort_unless($this->isEditableByDoctor($station) || $isRevision, 403, 'Hasil ini belum dikirim nakes.');

        $type = $station->station;
        $readingFields = $this->forms->readingFields($type);
        $data = $request->validate([
            // Unit dengan isian teks (Audiometri) tidak memakai pilihan kesimpulan.
            'reading' => $readingFields === [] ? ['required', Rule::in(array_column($this->forms->conclusions($type), 'value'))] : ['prohibited'],
            ...collect($readingFields)->mapWithKeys(fn (array $field) => ["reading_fields.{$field['key']}" => ['required', 'string', 'max:500']])->all(),
            'flag' => ['required', Rule::enum(ResultFlag::class)],
            'reading_notes' => ['nullable', 'string', 'max:2000'],
            // Bacaan setelah resume diputuskan hanya bisa direvisi dengan alasan.
            'revision_reason' => $isRevision ? ResultRevisions::reasonRules() : ['prohibited'],
        ], [
            'reading.required' => 'Pilih kesimpulan.',
            'reading_fields.*.required' => 'Wajib diisi.',
            ...ResultRevisions::reasonMessages(),
        ]);

        $name = $this->session->name('cms');

        if ($isRevision) {
            app(ResultRevisions::class)->record($station, StationRevision::ROLE_DOCTOR, $data['revision_reason'], $name);
        }
        $summary = $this->forms->summary($type, $station->measurements ?? []);
        $notes = trim((string) ($data['reading_notes'] ?? ''));

        $fieldValues = $readingFields === [] ? null : collect($readingFields)->mapWithKeys(fn (array $field) => [$field['key'] => trim((string) $data['reading_fields'][$field['key']])])->all();
        $conclusion = $fieldValues === null ? $this->forms->conclusionLabel($type, $data['reading']) : $this->forms->readingFieldsText($type, $fieldValues);

        $station->update([
            'reading' => $data['reading'] ?? null,
            'reading_fields' => $fieldValues,
            'reading_notes' => $notes !== '' ? $notes : null,
            'flag' => $data['flag'],
            'read_by' => $name,
            'read_at' => now(),
            'status' => StationStatus::Done,
            'recorded_by' => $name,
            'finished_at' => now(),
            'result' => $conclusion
                .($summary !== '' ? " ({$summary})" : '')
                .($notes !== '' ? ". {$notes}" : ''),
        ]);

        Inertia::flash('success', $isRevision
            ? "Revisi bacaan {$type->label()} · {$station->visit->patient_name} tersimpan. Poli MCU diminta meninjau ulang."
            : "{$type->label()} · {$station->visit->patient_name} selesai dibaca.");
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
