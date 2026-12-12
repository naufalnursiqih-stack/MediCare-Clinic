<?php

namespace App\Http\Controllers\Cms\Units;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Enums\UnitPosition;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Http\Resources\UnitWorkItemResource;
use App\Models\PatientPhoto;
use App\Models\StationAttachment;
use App\Models\StationRevision;
use App\Models\VisitStation;
use App\Services\Clinic\DynamicQueue;
use App\Services\Clinic\PatientBoard;
use App\Services\Clinic\ResultRevisions;
use App\Services\Mcu\McuPackageCatalog;
use App\Services\Mcu\UnitResultForms;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
        StationStatus::Called->value => 0,
        StationStatus::Waiting->value => 1,
        StationStatus::SampleTaken->value => 2,
        StationStatus::NotPerformed->value => 3,
        StationStatus::AwaitingReading->value => 2,
        StationStatus::Done->value => 3,
    ];

    public function index(Request $request, PatientBoard $board, DynamicQueue $queue): Response
    {
        $queue->releaseExpiredCalls();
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
                'active' => $items->filter(fn (VisitStation $item) => $item->station === $station && in_array($item->status, [StationStatus::Waiting, StationStatus::Called, StationStatus::InProgress], true))->count(),
            ], $stations),
            'stats' => [
                'waiting' => $items->where('status', StationStatus::Waiting)->count(),
                'inProgress' => $items->whereIn('status', [StationStatus::InProgress, StationStatus::Called])->count(),
                'awaitingReading' => $items->where('status', StationStatus::AwaitingReading)->count(),
                'sampleTaken' => $items->where('status', StationStatus::SampleTaken)->count(),
                'done' => $items->where('status', StationStatus::Done)->count(),
            ],
            'items' => UnitWorkItemResource::collection($this->withQueueInfo($shown, $queue)),
            // Pasien yang direkomendasikan "Panggil berikutnya" per unit (antrean dinamis).
            'recommended' => collect($selected ? [$selected] : $stations)
                ->mapWithKeys(fn (McuStation $type) => [$type->value => $queue->nextCandidate($type)?->id])
                ->all(),
            'reserveMinutes' => (int) config('clinic.call_reserve_minutes'),
        ]);
    }

    /**
     * Panggil pasien ke unit (dicadangkan beberapa menit; muncul di HP pasien & layar TV).
     */
    public function call(VisitStation $station, DynamicQueue $queue): RedirectResponse
    {
        $this->authorizeStation($station, UnitPosition::Nurse);
        $queue->call($station, $this->session->name('cms'));

        Inertia::flash('success', "{$station->visit->queue_number} {$station->visit->patient_name} dipanggil ke {$station->station->label()}.");

        return back();
    }

    /**
     * "Panggil berikutnya": pasien yang direkomendasikan antrean dinamis untuk unit ini.
     */
    public function callNext(Request $request, DynamicQueue $queue): RedirectResponse
    {
        $type = McuStation::tryFrom((string) $request->input('unit'));
        abort_unless($type !== null && in_array($type, $this->placedStations(UnitPosition::Nurse), true), 403);

        $next = $queue->nextCandidate($type);

        if ($next === null) {
            Inertia::flash('error', 'Belum ada pasien yang bisa dipanggil ke '.$type->label().'.');

            return back();
        }

        $queue->call($next, $this->session->name('cms'));
        Inertia::flash('success', "{$next->visit->queue_number} {$next->visit->patient_name} dipanggil ke {$type->label()}.");

        return back();
    }

    /**
     * Pasien sudah tiba di unit: pemeriksaan dimulai, lalu form hasil dibuka.
     */
    public function start(Request $request, VisitStation $station, DynamicQueue $queue): RedirectResponse
    {
        $this->authorizeStation($station, UnitPosition::Nurse);

        // Laboratorium tidak membuka form saat pasien datang: cukup ambil sampel, hasil diisi belakangan.
        if ($station->station === McuStation::Laboratory) {
            return $this->takeSample($request, $station, $queue);
        }

        $queue->start($station, $this->session->name('cms'));

        return to_route('cms.units.nurse.show', $station);
    }

    /**
     * Laboratorium: sampel diambil, pasien lanjut ke unit lain. Dengan `next`, pasien berikutnya langsung dipanggil.
     */
    public function takeSample(Request $request, VisitStation $station, DynamicQueue $queue): RedirectResponse
    {
        $this->authorizeStation($station, UnitPosition::Nurse);
        $name = $this->session->name('cms');
        $queue->takeSample($station, $name);
        $message = "Sampel {$station->visit->queue_number} {$station->visit->patient_name} diambil ({$station->refresh()->document_number}). Pasien boleh lanjut ke unit lain.";

        if ($request->boolean('next') && ($next = $queue->nextCandidate(McuStation::Laboratory))) {
            $queue->call($next, $name);
            $message .= " Dipanggil: {$next->visit->queue_number} {$next->visit->patient_name}.";
        }

        Inertia::flash('success', $message);

        return to_route('cms.units.nurse', ['unit' => McuStation::Laboratory->value]);
    }

    /**
     * Pasien tidak datang saat dipanggil: pindah ke akhir antrean unit ini.
     */
    public function skip(VisitStation $station, DynamicQueue $queue): RedirectResponse
    {
        $this->authorizeStation($station, UnitPosition::Nurse);
        $queue->skip($station);
        Inertia::flash('success', "{$station->visit->queue_number} dipindah ke akhir antrean {$station->station->label()}.");

        return to_route('cms.units.nurse', ['unit' => $station->station->value]);
    }

    /**
     * Pemeriksaan ada di paket tetapi tidak bisa dikerjakan (alasan + rencana susulan/rujukan).
     */
    public function notPerformed(Request $request, VisitStation $station, DynamicQueue $queue): RedirectResponse
    {
        $this->authorizeStation($station, UnitPosition::Nurse);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'plan' => ['required', Rule::in(DynamicQueue::PLANS)],
        ], ['reason.required' => 'Isi alasan pemeriksaan tidak dilakukan.']);

        $queue->markNotPerformed($station, $data['reason'], $data['plan'], $this->session->name('cms'));
        Inertia::flash('success', "{$station->station->label()} · {$station->visit->patient_name} ditandai tidak dilakukan.");

        return to_route('cms.units.nurse', ['unit' => $station->station->value]);
    }

    public function show(VisitStation $station, McuPackageCatalog $packages): Response
    {
        $this->authorizeStation($station, UnitPosition::Nurse);
        $station->load(['visit.fitToWork', 'attachments'])->loadCount('attachments');

        $measurements = $station->measurements ?? $this->defaultMeasurements($station, $packages);

        if ($station->station === McuStation::Laboratory) {
            $measurements = UnitResultForms::withLabCategories($measurements);
        }

        return Inertia::render('cms/units/nurse-form', [
            'item' => new UnitWorkItemResource($station),
            // Foto pasien untuk mencocokkan identitas sebelum diperiksa.
            'photo' => PatientPhoto::urlFor($station->visit->patient_id),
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
                'label' => $station->reading_fields
                    ? $this->forms->readingFieldsText($station->station, $station->reading_fields)
                    : $this->forms->conclusionLabel($station->station, $station->reading),
                'notes' => $station->reading_notes,
                'readBy' => $station->read_by,
                'readAt' => $station->read_at->toIso8601String(),
            ] : null,
            'canEdit' => $this->isEditableByNurse($station),
            'canRevise' => $this->isRevisableByNurse($station),
            'revisions' => $this->revisionRows($station),
            // Peringatan tekanan darah saat treadmill (ambang dari dokter klinik).
            'alert' => $station->station === McuStation::Treadmill ? app(DynamicQueue::class)->treadmillAlert($station->visit) : null,
            'reserveMinutes' => (int) config('clinic.call_reserve_minutes'),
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
        $isRevision = ! $this->isEditableByNurse($station) && $this->isRevisableByNurse($station);
        abort_unless($this->isEditableByNurse($station) || $isRevision, 403, 'Hasil ini sudah dibaca dokter atau resume sudah diputuskan.');

        $data = $request->validate([
            'measurements' => ['nullable', 'array'],
            ...$this->forms->rules($station->station),
            'nurse_notes' => ['nullable', 'string', 'max:1000'],
            'next' => ['sometimes', 'boolean'],
            // Hasil yang sudah terkunci hanya bisa direvisi dengan alasan.
            'revision_reason' => $isRevision ? ResultRevisions::reasonRules() : ['prohibited'],
        ], [
            'measurements.items.required' => 'Isi minimal satu item pemeriksaan lab.',
            'measurements.items.*.value.required' => 'Isi hasil setiap item lab.',
            ...ResultRevisions::reasonMessages(),
        ]);

        $type = $station->station;
        $measurements = $this->forms->clean($type, $data['measurements'] ?? []);
        $name = $this->session->name('cms');

        if ($type->requiresAttachment() && ! $station->attachments()->exists()) {
            throw ValidationException::withMessages(['attachments' => 'Unggah minimal satu file hasil (foto atau PDF) sebelum dikirim ke dokter.']);
        }

        if ($isRevision) {
            app(ResultRevisions::class)->record($station, StationRevision::ROLE_NURSE, $data['revision_reason'], $name);
        }

        // Hasil susulan/rujukan masuk: penanda tindak lanjut dilepas (alasan tetap tersimpan sebagai riwayat).
        if ($station->status === StationStatus::NotPerformed) {
            $station->follow_up_plan = null;
        }

        // No. Lab / No. Radiologi bila pemeriksaan diisi tanpa tombol Mulai.
        $station->assignDocumentNumber();

        $station->fill([
            'measurements' => $measurements,
            'nurse_notes' => $data['nurse_notes'] ?? null,
            'performed_by' => $name,
            'submitted_at' => now(),
            'started_at' => $station->started_at ?? now(),
        ]);

        if ($type->isReadByDoctor()) {
            $station->fill([
                'status' => StationStatus::AwaitingReading,
                'flag' => null,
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

        if ($isRevision) {
            $message = "Revisi {$type->label()} · {$station->visit->patient_name} tersimpan".($type->isReadByDoctor() ? ' dan dikirim ulang ke dokter pembaca.' : '.');
        }

        // "Simpan & panggil berikutnya": pasien rekomendasi antrean dinamis dipanggil, lalu formnya dibuka.
        if ($request->boolean('next') && ! $isRevision) {
            $queue = app(DynamicQueue::class);
            $next = $queue->nextCandidate($type);

            if ($next !== null) {
                $queue->call($next, $name);
                Inertia::flash('success', $message.' Dipanggil: '.$next->visit->queue_number.' '.$next->visit->patient_name.'.');

                return to_route('cms.units.nurse.show', $next);
            }

            $message .= ' Tidak ada pasien berikutnya yang bisa dipanggil.';
        }

        Inertia::flash('success', $message);

        return to_route('cms.units.nurse', ['unit' => $type->value]);
    }

    /**
     * Tandai alasan pasien belum bisa dipanggil (sedang di unit lain, menunggu lab, jeda treadmill, ...).
     *
     * @param  Collection<int, VisitStation>  $items
     * @return Collection<int, VisitStation>
     */
    private function withQueueInfo(Collection $items, DynamicQueue $queue): Collection
    {
        $today = $queue->todayStations();

        return $items->each(function (VisitStation $item) use ($queue, $today) {
            $item->setAttribute('queue_block', $item->status === StationStatus::Waiting ? $queue->blockReason($item, $today) : null);
            $item->setAttribute('queue_alert', $item->station === McuStation::Treadmill ? $queue->treadmillAlert($item->visit) : null);
        });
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
            ->where(fn ($query) => $query
                ->whereHas('visit', fn ($visit) => $visit
                    ->whereDate('visit_date', today())
                    ->where('purpose', VisitPurpose::Mcu)
                    ->whereIn('status', VisitStatus::queued()))
                // Hasil susulan/rujukan dari hari sebelumnya yang belum diisi tetap tampil.
                // Sampel lab yang hasilnya belum diisi juga tetap tampil walau beda hari.
                ->orWhere('status', StationStatus::SampleTaken)
                ->orWhere(fn ($pending) => $pending
                    ->where('status', StationStatus::NotPerformed)
                    ->whereIn('follow_up_plan', [DynamicQueue::PLAN_FOLLOW_UP, DynamicQueue::PLAN_REFERRAL])))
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
            // Kelompok tampilan form & laporan (Hematologi, Kimia, Urin, ...), dari kategori pemeriksaan backend.
            'category' => UnitResultForms::labCategory($item['name'], $item['category'] ?? null),
            'value' => '',
            'flag' => 'NORMAL',
        ], $packages->visitExaminationsFor($station->visit, McuStation::Laboratory))];
    }
}
