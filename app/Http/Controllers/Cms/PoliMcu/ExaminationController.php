<?php

namespace App\Http\Controllers\Cms\PoliMcu;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Enums\VisitStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\FitToWorkResult;
use App\Models\McuExamination;
use App\Models\PatientVisit;
use App\Services\Mcu\ExposureSuggester;
use App\Services\Mcu\McuQueue;
use App\Support\ApiSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pemeriksaan di Poli MCU dalam 3 langkah (file role):
 * Triage & Antropometri → Anamnesa Okupasi → Pemeriksaan Fisik.
 */
class ExaminationController extends Controller
{
    public const SYSTEMS = [
        'Kepala & leher', 'Mata (inspeksi)', 'Telinga, hidung, tenggorok', 'Gigi & mulut', 'Jantung', 'Paru',
        'Abdomen', 'Ekstremitas', 'Tulang belakang & muskuloskeletal', 'Kulit', 'Neurologis',
    ];

    public const MEDICAL_HISTORY = ['Hipertensi', 'Diabetes', 'Asma', 'Penyakit jantung', 'Hepatitis', 'Low back pain', 'Operasi', 'Epilepsi'];

    public function __construct(
        private readonly McuQueue $queue,
        private readonly ExposureSuggester $exposures,
    ) {}

    public function show(?PatientVisit $visit = null): Response|RedirectResponse
    {
        $waiting = $this->queue->awaitingPhysical($this->queue->today());
        $visit ??= $waiting->first();

        if ($visit === null) {
            return Inertia::render('cms/poli-mcu/examination', ['visit' => null, 'nextVisits' => []]);
        }

        abort_unless($visit->isMcu(), 404);
        $visit->load(['stations', 'examination']);
        $this->startPhysicalStation($visit);

        $previous = $this->previousExamination($visit);

        return Inertia::render('cms/poli-mcu/examination', [
            'visit' => VisitResource::make($visit),
            'examination' => $this->formData($visit, $previous),
            'heightFromPrevious' => $visit->examination === null && $previous?->height_cm !== null,
            'lastResult' => $this->lastFitResult($visit),
            'nextVisits' => VisitResource::collection($waiting->reject(fn (PatientVisit $item) => $item->is($visit))->take(5)->values()),
            'options' => [
                'exposures' => ExposureSuggester::EXPOSURES,
                'medicalHistory' => self::MEDICAL_HISTORY,
                'systems' => self::SYSTEMS,
            ],
        ]);
    }

    /**
     * Simpan ketiga langkah, tandai stasiun Fisik selesai, dan arahkan peserta ke stasiun berikutnya.
     */
    public function update(Request $request, PatientVisit $visit, ApiSession $session): RedirectResponse
    {
        $data = $request->validate([
            'height_cm' => ['required', 'numeric', 'between:100,230'],
            'weight_kg' => ['required', 'numeric', 'between:25,250'],
            'waist_cm' => ['nullable', 'numeric', 'between:40,200'],
            'systolic' => ['required', 'integer', 'between:60,260'],
            'diastolic' => ['required', 'integer', 'between:30,160'],
            'pulse' => ['nullable', 'integer', 'between:30,220'],
            'respiration' => ['nullable', 'integer', 'between:5,60'],
            'temperature' => ['nullable', 'numeric', 'between:33,43'],
            'exposures' => ['array'],
            'exposures.*' => ['string', Rule::in(ExposureSuggester::EXPOSURES)],
            'ppe_usage' => ['required', Rule::in(['Selalu', 'Kadang', 'Tidak'])],
            'work_accident' => ['required', Rule::in(['Tidak', 'Ya'])],
            'smoking' => ['required', Rule::in(['Tidak', 'Ya', 'Berhenti'])],
            'alcohol' => ['required', Rule::in(['Tidak', 'Ya'])],
            'medical_history' => ['array'],
            'medical_history.*' => ['string', Rule::in(self::MEDICAL_HISTORY)],
            'complaint' => ['nullable', 'string', 'max:1000'],
            'physical_findings' => ['array'],
            'physical_findings.*' => ['nullable', 'string', 'max:255'],
        ], [
            'height_cm.required' => 'Tinggi badan wajib diisi.',
            'weight_kg.required' => 'Berat badan wajib diisi.',
            'systolic.required' => 'Tekanan darah sistolik wajib diisi.',
            'diastolic.required' => 'Tekanan darah diastolik wajib diisi.',
        ]);

        $data['physical_findings'] = collect($data['physical_findings'] ?? [])
            ->only(self::SYSTEMS)
            ->map(fn (?string $note) => $note ?: 'Abnormal')
            ->all();

        $nextStation = DB::transaction(function () use ($visit, $data, $session) {
            $examination = $visit->examination()->updateOrCreate([], [
                ...$data,
                'examined_by' => $session->name('cms'),
                'examined_at' => now(),
            ]);

            $assessment = $examination->assessment($visit->gender);

            $visit->stations()->where('station', McuStation::Physical)->update([
                'status' => StationStatus::Done,
                'result' => $assessment['summary'],
                'flag' => $assessment['flag'],
                'recorded_by' => $session->name('cms'),
                'finished_at' => now(),
            ]);

            $next = $visit->stations()->where('status', StationStatus::Waiting)->orderBy('sequence')->first();
            $next?->update(['status' => StationStatus::InProgress, 'started_at' => now()]);
            $visit->update(['status' => VisitStatus::InProgress]);

            return $next;
        });

        Inertia::flash('success', "{$visit->patient_name} selesai di Poli MCU".($nextStation ? ' · lanjut ke '.$nextStation->station->label() : ''));

        $after = $this->queue->awaitingPhysical($this->queue->today())->first();

        return $after ? to_route('cms.poli-mcu.examination', $after) : to_route('cms.poli-mcu.home');
    }

    private function startPhysicalStation(PatientVisit $visit): void
    {
        $physical = $visit->stations->firstWhere('station', McuStation::Physical);

        if ($physical?->status === StationStatus::Waiting) {
            $physical->update(['status' => StationStatus::InProgress, 'started_at' => now()]);
            $visit->update(['status' => VisitStatus::InProgress]);
        }
    }

    /**
     * Isi form: data tersimpan, atau nilai awal otomatis (tinggi dari MCU lalu, paparan dari jabatan & area).
     *
     * @return array<string, mixed>
     */
    private function formData(PatientVisit $visit, ?McuExamination $previous): array
    {
        $saved = $visit->examination;

        return [
            'height_cm' => $saved?->height_cm ?? $previous?->height_cm,
            'weight_kg' => $saved?->weight_kg,
            'waist_cm' => $saved?->waist_cm,
            'systolic' => $saved?->systolic,
            'diastolic' => $saved?->diastolic,
            'pulse' => $saved?->pulse,
            'respiration' => $saved?->respiration,
            'temperature' => $saved?->temperature,
            'exposures' => $saved?->exposures ?? $this->exposures->suggest($visit->job_position, $visit->work_area),
            'ppe_usage' => $saved?->ppe_usage ?? 'Selalu',
            'work_accident' => $saved?->work_accident ?? 'Tidak',
            'smoking' => $saved?->smoking ?? 'Tidak',
            'alcohol' => $saved?->alcohol ?? 'Tidak',
            'medical_history' => $saved?->medical_history ?? [],
            'complaint' => $saved?->complaint ?? '',
            'physical_findings' => (object) ($saved?->physical_findings ?? []),
        ];
    }

    /**
     * Pemeriksaan MCU sebelumnya milik peserta yang sama (dicocokkan lewat NIK).
     */
    private function previousExamination(PatientVisit $visit): ?McuExamination
    {
        if (! $visit->nik) {
            return null;
        }

        return McuExamination::query()
            ->whereHas('visit', fn ($query) => $query->where('nik', $visit->nik)->whereKeyNot($visit->id))
            ->latest('examined_at')
            ->first();
    }

    /**
     * @return array{decision: string, label: string, date: string}|null
     */
    private function lastFitResult(PatientVisit $visit): ?array
    {
        if (! $visit->nik) {
            return null;
        }

        $result = FitToWorkResult::query()
            ->whereHas('visit', fn ($query) => $query->where('nik', $visit->nik)->whereKeyNot($visit->id))
            ->latest('decided_at')
            ->first();

        return $result ? [
            'decision' => $result->decision->value,
            'label' => $result->decision->label(),
            'date' => $result->decided_at->toDateString(),
        ] : null;
    }
}
