<?php

namespace App\Http\Controllers\Cms\Units;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Enums\UnitPosition;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Http\Resources\UnitWorkItemResource;
use App\Models\PatientVisit;
use App\Models\StationAttachment;
use App\Models\VisitStation;
use App\Services\Clinic\PatientBoard;
use App\Services\Mcu\McuPackageCatalog;
use App\Services\Mcu\UnitResultForms;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dasbor Nakes Penunjang: antrean pasien hari ini di unit akunnya (unitCode), mulai pemeriksaan,
 * unggah hasil (EKG, Treadmill, Spirometri, Audiometri, Radiologi) atau isi form (Visus, Lab).
 */
class NurseController extends UnitController
{
    /** Urutan tampil: sedang diperiksa, menunggu, menunggu bacaan, selesai. */
    private const STATUS_ORDER = [
        StationStatus::InProgress->value => 0,
        StationStatus::Waiting->value => 1,
        StationStatus::AwaitingReading->value => 2,
        StationStatus::Done->value => 3,
    ];

    public function index(Request $request, PatientBoard $board): Response
    {
        $stations = $this->placedStations(UnitPosition::Nurse);
        $selected = McuStation::tryFrom((string) $request->query('unit'));
        $selected = in_array($selected, $stations, true) ? $selected : null;

        $items = $this->todayItems($this->codes($stations));
        $shown = $selected ? $items->filter(fn (VisitStation $item) => $item->station === $selected)->values() : $items;

        return Inertia::render('cms/units/nurse', [
            'board' => $board->toArray($stations),
            'staffName' => $this->session->name('cms'),
            'isPlaced' => $stations !== [],
            'selectedUnit' => $selected?->value,
            'units' => array_map(fn (McuStation $station) => [
                ...$station->toArray(),
                'readByDoctor' => $station->isReadByDoctor(),
                'active' => $items->filter(fn (VisitStation $item) => $item->station === $station && in_array($item->status, [StationStatus::Waiting, StationStatus::InProgress], true))->count(),
            ], $stations),
            'stats' => [
                'waiting' => $items->where('status', StationStatus::Waiting)->count(),
                'inProgress' => $items->where('status', StationStatus::InProgress)->count(),
                'awaitingReading' => $items->where('status', StationStatus::AwaitingReading)->count(),
                'done' => $items->where('status', StationStatus::Done)->count(),
            ],
            'items' => UnitWorkItemResource::collection($shown),
        ]);
    }

    /**
     * Panggil pasien: stasiun menjadi "sedang diperiksa". Ditolak bila pasien sedang diperiksa di stasiun lain.
     */
    public function start(VisitStation $station): RedirectResponse
    {
        $this->authorizeStation($station, UnitPosition::Nurse);

        $busy = $this->call($station);

        if ($busy !== null) {
            Inertia::flash('error', "{$station->visit->patient_name} sedang diperiksa di {$busy->station->label()}. Panggil pasien lain dulu.");

            return back();
        }

        return to_route('cms.units.nurse.show', $station);
    }

    /**
     * Ubah stasiun menunggu menjadi "sedang diperiksa" bila pasien tidak sedang di stasiun lain.
     * Kunjungan dikunci selama pengecekan agar dua unit tidak memanggil pasien yang sama bersamaan.
     *
     * @return VisitStation|null stasiun lain tempat pasien sedang diperiksa
     */
    private function call(VisitStation $station): ?VisitStation
    {
        return DB::transaction(function () use ($station) {
            PatientVisit::query()->lockForUpdate()->find($station->patient_visit_id);
            $station->refresh();

            if ($station->status !== StationStatus::Waiting) {
                return null;
            }

            $busy = $station->visit->busyStation($station->id);

            if ($busy === null) {
                $station->update(['status' => StationStatus::InProgress, 'started_at' => now(), 'performed_by' => $this->session->name('cms')]);
            }

            return $busy;
        });
    }

    /**
     * Pasien berikutnya di unit yang sama hari ini yang menunggu dan tidak sedang diperiksa di stasiun lain.
     */
    private function callNext(McuStation $type): ?VisitStation
    {
        foreach ($this->todayItems([$type->value])->where('status', StationStatus::Waiting) as $candidate) {
            if ($candidate->fresh()->status !== StationStatus::Waiting) {
                continue;
            }

            if ($this->call($candidate) === null) {
                return $candidate->fresh();
            }
        }

        return null;
    }

    public function show(VisitStation $station, McuPackageCatalog $packages): Response
    {
        $this->authorizeStation($station, UnitPosition::Nurse);
        $station->load(['visit.fitToWork', 'attachments'])->loadCount('attachments');

        $measurements = $station->measurements ?? $this->defaultMeasurements($station, $packages);

        return Inertia::render('cms/units/nurse-form', [
            'item' => new UnitWorkItemResource($station),
            'schema' => $this->forms->schema($station->station),
            'measurements' => $measurements,
            // Item lab kualitatif (narkoba, malaria, dll.) diisi Negatif/Positif.
            'qualitativeItems' => array_values(array_filter(
                array_column($measurements['items'] ?? [], 'name'),
                fn (string $name) => $this->forms->isQualitative($name),
            )),
            'nurseNotes' => $station->nurse_notes,
            'attachments' => $station->attachments->map(fn (StationAttachment $attachment) => $attachment->toRow()),
            'reading' => $station->read_at ? [
                'label' => $this->forms->conclusionLabel($station->station, $station->reading),
                'notes' => $station->reading_notes,
                'readBy' => $station->read_by,
                'readAt' => $station->read_at->toIso8601String(),
            ] : null,
            'canEdit' => $this->isEditableByNurse($station),
            'labFlags' => UnitResultForms::LAB_FLAGS,
            'maxFileMb' => StationAttachment::MAX_BYTES / 1024 / 1024,
        ]);
    }

    /**
     * Simpan hasil nakes. Unit yang dibaca dokter menjadi "menunggu bacaan dokter";
     * Visus langsung selesai dengan penanda hasil otomatis.
     */
    public function update(Request $request, VisitStation $station): RedirectResponse
    {
        $this->authorizeStation($station, UnitPosition::Nurse);
        $station->load('visit.fitToWork');
        abort_unless($this->isEditableByNurse($station), 403, 'Hasil ini sudah dibaca dokter atau resume sudah diputuskan.');

        $data = $request->validate([
            'measurements' => ['nullable', 'array'],
            ...$this->forms->rules($station->station),
            'nurse_notes' => ['nullable', 'string', 'max:1000'],
            'next' => ['sometimes', 'boolean'],
        ], [
            'measurements.items.required' => 'Isi minimal satu item pemeriksaan lab.',
            'measurements.items.*.value.required' => 'Isi hasil setiap item lab.',
        ]);

        $type = $station->station;
        $measurements = $this->forms->clean($type, $data['measurements'] ?? []);
        $name = $this->session->name('cms');

        if ($type->requiresAttachment() && ! $station->attachments()->exists()) {
            throw ValidationException::withMessages(['attachments' => 'Unggah minimal satu file hasil (foto atau PDF) sebelum dikirim ke dokter.']);
        }

        $station->fill([
            'measurements' => $measurements,
            'nurse_notes' => $data['nurse_notes'] ?? null,
            'performed_by' => $name,
            'submitted_at' => now(),
            'started_at' => $station->started_at ?? now(),
        ]);

        if ($type->isReadByDoctor()) {
            // Penanda Lab dari nilai rujukan menjadi usulan awal untuk dokter patologi.
            $station->fill([
                'status' => StationStatus::AwaitingReading,
                'flag' => $type === McuStation::Laboratory ? $this->forms->nurseFlag($type, $measurements) : null,
            ]);
            $message = "{$type->label()} · {$station->visit->patient_name} dikirim ke dokter pembaca.";
        } else {
            $station->fill([
                'status' => StationStatus::Done,
                'flag' => $this->forms->nurseFlag($type, $measurements),
                'result' => $this->forms->summary($type, $measurements).($station->nurse_notes ? '. '.$station->nurse_notes : ''),
                'recorded_by' => $name,
                'finished_at' => now(),
            ]);
            $message = "{$type->label()} · {$station->visit->patient_name} selesai.";
        }

        $station->save();

        // "Simpan & panggil berikutnya": langsung buka form pasien berikutnya tanpa kembali ke dasbor.
        if ($request->boolean('next')) {
            $next = $this->callNext($type);

            if ($next !== null) {
                Inertia::flash('success', $message.' Lanjut: '.$next->visit->queue_number.' '.$next->visit->patient_name.'.');

                return to_route('cms.units.nurse.show', $next);
            }

            $message .= ' Tidak ada pasien berikutnya yang bisa dipanggil.';
        }

        Inertia::flash('success', $message);

        return to_route('cms.units.nurse', ['unit' => $type->value]);
    }

    /**
     * Stasiun unit hari ini untuk kunjungan MCU yang sudah didaftarkan.
     *
     * @param  array<int, string>  $codes
     * @return Collection<int, VisitStation>
     */
    private function todayItems(array $codes): Collection
    {
        if ($codes === []) {
            return new Collection;
        }

        return VisitStation::query()
            ->whereIn('station', $codes)
            ->whereHas('visit', fn ($query) => $query
                ->whereDate('visit_date', today())
                ->where('purpose', VisitPurpose::Mcu)
                ->whereIn('status', VisitStatus::queued()))
            ->with('visit.stations')
            ->withCount('attachments')
            ->get()
            ->sortBy(fn (VisitStation $item) => sprintf('%d-%06d', self::STATUS_ORDER[$item->status->value], $item->visit->queue_sequence ?? 0))
            ->values();
    }

    /**
     * Isian awal: Lab memakai item lab dari paket pasien.
     *
     * @return array<string, mixed>
     */
    private function defaultMeasurements(VisitStation $station, McuPackageCatalog $packages): array
    {
        if ($station->station !== McuStation::Laboratory || $station->visit->mcu_package_id === null) {
            return $station->station === McuStation::Laboratory ? ['items' => []] : [];
        }

        return ['items' => array_map(fn (array $item) => [
            'name' => $item['name'],
            'unit' => $item['unit'],
            'reference' => $item['referenceRange'],
            'value' => '',
            'flag' => 'NORMAL',
        ], $packages->examinationsFor($station->visit->mcu_package_id, McuStation::Laboratory))];
    }
}
