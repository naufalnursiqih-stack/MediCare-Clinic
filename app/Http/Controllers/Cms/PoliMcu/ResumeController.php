<?php

namespace App\Http\Controllers\Cms\PoliMcu;

use App\Enums\FitStatus;
use App\Enums\VisitStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\ControlSchedule;
use App\Models\FitToWorkResult;
use App\Models\PatientVisit;
use App\Services\Clinic\PatientBoard;
use App\Services\Mcu\FitToWorkAdvisor;
use App\Services\Mcu\McuQueue;
use App\Support\ApiSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Resume & Fit to Work (file role): gabungkan hasil semua stasiun, tetapkan
 * Fit / Fit with Note / Temporary Unfit / Unfit, dan terbitkan sertifikat MCU.
 */
class ResumeController extends Controller
{
    /** Kontrol lanjutan dijadwalkan H+7 setelah resume. */
    private const FOLLOW_UP_DAYS = 7;

    public function __construct(
        private readonly McuQueue $queue,
        private readonly FitToWorkAdvisor $advisor,
    ) {}

    public function show(?PatientVisit $visit = null): Response
    {
        $today = $this->queue->today();
        $ready = $this->queue->readyForResume($today);
        $visit ??= $ready->first();

        return Inertia::render('cms/poli-mcu/resume', [
            'ready' => $ready->map(fn (PatientVisit $item) => [
                ...VisitResource::make($item)->resolve(),
                'suggestion' => $this->advisor->suggest($item)['decision']->value,
            ]),
            'decidedToday' => VisitResource::collection($today->filter(fn (PatientVisit $item) => $item->fitToWork !== null)->values()),
            'visit' => $visit ? $this->detail($visit) : null,
            'fitStatuses' => collect(FitStatus::cases())->map(fn (FitStatus $status) => ['value' => $status->value, 'label' => $status->label()]),
            'restrictionOptions' => FitToWorkAdvisor::RESTRICTIONS,
            'followUpPolis' => PatientBoard::CONTROL_POLIS,
        ]);
    }

    public function store(Request $request, PatientVisit $visit, ApiSession $session): RedirectResponse
    {
        $visit->load(['stations', 'examination', 'fitToWork']);

        if (! $visit->allStationsDone()) {
            throw ValidationException::withMessages(['decision' => 'Masih ada stasiun yang belum selesai.']);
        }

        $data = $request->validate([
            'decision' => ['required', Rule::enum(FitStatus::class)],
            'restrictions' => ['array'],
            'restrictions.*' => ['string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'follow_up_poli' => ['nullable', 'string', 'max:100'],
        ]);

        $decision = FitStatus::from($data['decision']);

        DB::transaction(function () use ($visit, $data, $decision, $session) {
            $visit->fitToWork()->updateOrCreate([], [
                'decision' => $decision,
                'suggested_decision' => $this->advisor->suggest($visit)['decision'],
                'restrictions' => $decision === FitStatus::Fit ? [] : ($data['restrictions'] ?? []),
                'notes' => $data['notes'] ?? null,
                'follow_up_poli' => $data['follow_up_poli'] ?? null,
                'follow_up_date' => ($data['follow_up_poli'] ?? null) ? today()->addDays(self::FOLLOW_UP_DAYS) : null,
                'valid_until' => today()->addDays($decision->validDays()),
                'certificate_number' => $visit->fitToWork?->certificate_number ?? FitToWorkResult::nextCertificateNumber(),
                'decided_by' => $session->name('cms'),
                'decided_at' => now(),
            ]);

            $visit->update(['status' => VisitStatus::Done, 'finished_at' => now()]);
            $this->syncFollowUpControl($visit, $data['follow_up_poli'] ?? null, $session->name('cms'));
        });

        Inertia::flash('success', "Sertifikat {$decision->label()} diterbitkan untuk {$visit->patient_name}.");

        $next = $this->queue->readyForResume($this->queue->today())->first();

        return $next ? to_route('cms.poli-mcu.resume', $next) : to_route('cms.poli-mcu.resume');
    }

    /**
     * Rujukan Fit to Work otomatis masuk Daftar Kontrol Pasien; dihapus bila rujukan dibatalkan (selama belum check-in).
     */
    private function syncFollowUpControl(PatientVisit $visit, ?string $poli, ?string $staffName): void
    {
        $schedule = ControlSchedule::query()->where('source_visit_id', $visit->id)->first();

        if ($poli === null) {
            if ($schedule !== null && $schedule->patient_visit_id === null) {
                $schedule->delete();
            }

            return;
        }

        if ($schedule?->patient_visit_id !== null) {
            return;
        }

        ControlSchedule::updateOrCreate(['source_visit_id' => $visit->id], [
            'patient_id' => $visit->patient_id,
            'patient_name' => (string) $visit->patient_name,
            'medical_record_number' => $visit->medical_record_number,
            'phone' => $visit->phone,
            'poli' => $poli,
            'control_date' => today()->addDays(self::FOLLOW_UP_DAYS),
            'reason' => 'Tindak lanjut hasil MCU',
            'source' => ControlSchedule::SOURCE_FIT_TO_WORK,
            'created_by' => $staffName,
        ]);
    }

    /**
     * Sertifikat MCU siap cetak.
     */
    public function certificate(PatientVisit $visit): Response
    {
        $visit->load(['fitToWork', 'stations']);
        abort_if($visit->fitToWork === null, 404, 'Sertifikat belum diterbitkan.');

        $result = $visit->fitToWork;

        return Inertia::render('cms/poli-mcu/certificate', [
            'visit' => VisitResource::make($visit),
            'certificate' => [
                'number' => $result->certificate_number,
                'decision' => $result->decision->value,
                'decisionLabel' => $result->decision->label(),
                'restrictions' => $result->restrictions ?? [],
                'notes' => $result->notes,
                'followUpPoli' => $result->follow_up_poli,
                'followUpDate' => $result->follow_up_date?->toDateString(),
                'validUntil' => $result->valid_until->toDateString(),
                'decidedBy' => $result->decided_by,
                'decidedAt' => $result->decided_at->toDateString(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(PatientVisit $visit): array
    {
        $visit->load(['stations', 'examination', 'fitToWork']);
        $suggestion = $this->advisor->suggest($visit);
        $examination = $visit->examination;

        return [
            ...VisitResource::make($visit)->resolve(),
            'isComplete' => $visit->allStationsDone(),
            'examination' => $examination ? [
                'bmi' => $examination->bodyMassIndex(),
                'bloodPressure' => $examination->systolic ? "{$examination->systolic}/{$examination->diastolic}" : null,
                'exposures' => $examination->exposures ?? [],
                'smoking' => $examination->smoking,
                'physicalFindings' => (object) ($examination->physical_findings ?? []),
            ] : null,
            'suggestion' => [
                ...$suggestion,
                'decision' => $suggestion['decision']->value,
                'decisionLabel' => $suggestion['decision']->label(),
            ],
            'decided' => $visit->fitToWork ? [
                'decision' => $visit->fitToWork->decision->value,
                'restrictions' => $visit->fitToWork->restrictions ?? [],
                'notes' => $visit->fitToWork->notes,
                'followUpPoli' => $visit->fitToWork->follow_up_poli,
            ] : null,
        ];
    }
}
