<?php

namespace App\Http\Controllers\Cms\PoliMcu;

use App\Enums\FitStatus;
use App\Enums\McuStation;
use App\Enums\VisitStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\CertificateHistory;
use App\Models\ControlSchedule;
use App\Models\FitToWorkResult;
use App\Models\PatientVisit;
use App\Models\StationRevision;
use App\Models\VisitConsent;
use App\Services\Clinic\PatientBoard;
use App\Services\Clinic\ResultRevisions;
use App\Services\Clinic\WhatsAppNotifier;
use App\Services\Mcu\FitToWorkAdvisor;
use App\Services\Mcu\McuQueue;
use App\Services\Mcu\McuReport;
use App\Services\Mcu\MedicalSummary;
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
        private readonly ResultRevisions $revisions,
        private readonly MedicalSummary $summary,
        private readonly McuReport $report,
        private readonly WhatsAppNotifier $whatsapp,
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
            // Hasil direvisi unit setelah sertifikat terbit (semua tanggal): perlu ditinjau ulang Poli MCU.
            'needsReview' => PatientVisit::query()
                ->whereNotNull('review_requested_at')
                ->whereHas('fitToWork')
                ->oldest('review_requested_at')
                ->get()
                ->map(fn (PatientVisit $item) => [
                    ...VisitResource::make($item)->resolve(),
                    'reviewReason' => $item->review_reason,
                    'reviewRequestedAt' => $item->review_requested_at?->toIso8601String(),
                ]),
            'visit' => $visit ? $this->detail($visit) : null,
            'fitStatuses' => collect(FitStatus::cases())->map(fn (FitStatus $status) => ['value' => $status->value, 'label' => $status->label()]),
            'restrictionOptions' => FitToWorkAdvisor::RESTRICTIONS,
            'followUpPolis' => PatientBoard::CONTROL_POLIS,
            'summaryGroups' => MedicalSummary::groups(),
            'attachmentGroups' => MedicalSummary::attachmentGroups(),
        ]);
    }

    public function store(Request $request, PatientVisit $visit, ApiSession $session): RedirectResponse
    {
        $visit->load(['stations', 'examination', 'fitToWork']);

        if (! $visit->allStationsDone()) {
            throw ValidationException::withMessages(['decision' => 'Masih ada stasiun yang belum selesai.']);
        }

        $isRevision = $visit->fitToWork !== null;

        $data = $request->validate([
            'decision' => ['required', Rule::enum(FitStatus::class)],
            'restrictions' => ['array'],
            'restrictions.*' => ['string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'follow_up_poli' => ['nullable', 'string', 'max:100'],
            // Sertifikat yang sudah terbit hanya bisa diganti dengan alasan; yang lama berstatus DICABUT.
            'revision_reason' => $isRevision ? ResultRevisions::reasonRules() : ['prohibited'],
            ...MedicalSummary::rules(),
        ], ResultRevisions::reasonMessages());

        $decision = FitStatus::from($data['decision']);
        $name = $session->name('cms');

        $result = DB::transaction(function () use ($visit, $data, $decision, $name) {
            // Kunci kunjungan agar klik ganda tidak membuat dua nomor sertifikat.
            PatientVisit::query()->lockForUpdate()->findOrFail($visit->id);
            $visit->load('fitToWork');

            $attributes = [
                'decision' => $decision,
                'suggested_decision' => $this->advisor->suggest($visit)['decision'],
                'restrictions' => $decision === FitStatus::Fit ? [] : ($data['restrictions'] ?? []),
                'notes' => $data['notes'] ?? null,
                'medical_summary' => $this->summary->normalize($data['medical_summary'] ?? [], $data['summary_attachments'] ?? []),
                'follow_up_poli' => $data['follow_up_poli'] ?? null,
                'follow_up_date' => ($data['follow_up_poli'] ?? null) ? today()->addDays(self::FOLLOW_UP_DAYS) : null,
                'decided_by' => $name,
                'decided_at' => now(),
            ];

            $result = $visit->fitToWork !== null
                ? $this->revisions->reissue($visit, $visit->fitToWork, $attributes, $data['revision_reason'], $name)
                : $visit->fitToWork()->create([...$attributes, 'certificate_number' => FitToWorkResult::nextCertificateNumber()]);

            $visit->update(['status' => VisitStatus::Done, 'finished_at' => $visit->finished_at ?? now()]);
            $this->syncFollowUpControl($visit, $data['follow_up_poli'] ?? null, $name);

            return $result;
        });

        // Pasien diberi tahu lewat WhatsApp: hasil selesai (sekali) dan jadwal kontrol bila dirujuk.
        if (! $isRevision) {
            $this->whatsapp->resultReady($visit);
        }

        if ($result->follow_up_poli) {
            $this->whatsapp->fitReferral($visit, $result->follow_up_poli, $result->follow_up_date?->toDateString());
        }

        Inertia::flash('success', $isRevision
            ? "Sertifikat revisi {$result->certificate_number} ({$decision->label()}) diterbitkan untuk {$visit->patient_name}; sertifikat lama berstatus DICABUT."
            : "Sertifikat {$decision->label()} diterbitkan untuk {$visit->patient_name}.");

        if ($isRevision) {
            return to_route('cms.poli-mcu.certificate', $visit);
        }

        $next = $this->queue->readyForResume($this->queue->today())->first();

        return $next ? to_route('cms.poli-mcu.resume', $next) : to_route('cms.poli-mcu.resume');
    }

    /**
     * Revisi hasil sudah ditinjau dan kesimpulan tidak berubah: sertifikat tetap, penanda dilepas.
     */
    public function confirmReview(PatientVisit $visit): RedirectResponse
    {
        abort_if($visit->fitToWork()->doesntExist(), 404);
        $this->revisions->clearReview($visit);
        Inertia::flash('success', "Revisi hasil {$visit->patient_name} sudah ditinjau; sertifikat tetap berlaku.");

        return to_route('cms.poli-mcu.resume');
    }

    /**
     * Tandai sertifikat sudah diserahkan ke perusahaan (hasil MCU hanya diserahkan ke perusahaan).
     */
    public function handOver(PatientVisit $visit, ApiSession $session): RedirectResponse
    {
        $result = $visit->fitToWork;
        abort_if($result === null, 404);

        if ($result->handed_over_at === null) {
            $result->update(['handed_over_at' => now(), 'handed_over_by' => $session->name('cms')]);
        }

        Inertia::flash('success', "Sertifikat {$result->certificate_number} ditandai sudah diserahkan ke perusahaan.");

        return back();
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
        $visit->load(['fitToWork', 'stations', 'certificateHistories']);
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
                'examinedAt' => $visit->visit_date->toDateString(),
                'decidedBy' => $result->decided_by,
                'decidedAt' => $result->decided_at->toDateString(),
                'revision' => $result->revision,
                'handedOverAt' => $result->handed_over_at?->toIso8601String(),
                'handedOverBy' => $result->handed_over_by,
            ],
            // Sertifikat lama yang diganti revisi (DICABUT).
            'histories' => $visit->certificateHistories->map(fn (CertificateHistory $history) => $history->toRow()),
            'reviewReason' => $visit->review_reason,
            // Masih menunggu hasil susulan/rujukan: sertifikat dicetak dengan tanda DRAF.
            'pendingFollowUps' => $visit->pendingFollowUps(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * Hasil tes kehamilan dari isian Lab (item bernama hamil/hCG/pregnancy), bila ada.
     *
     * @return array{value: string, flag: string|null}|null
     */
    private function pregnancyTest(PatientVisit $visit): ?array
    {
        $lab = $visit->stations->firstWhere('station', McuStation::Laboratory);

        foreach ($lab?->measurements['items'] ?? [] as $item) {
            if (is_array($item) && preg_match('/hamil|hcg|pregnan/i', (string) ($item['name'] ?? '')) && filled($item['value'] ?? null)) {
                return ['value' => (string) $item['value'], 'flag' => $item['flag'] ?? null];
            }
        }

        return null;
    }

    private function detail(PatientVisit $visit): array
    {
        $visit->load(['stations', 'examination', 'fitToWork']);
        $suggestion = $this->advisor->suggest($visit);
        $examination = $visit->examination;

        return [
            ...VisitResource::make($visit)->resolve(),
            'isComplete' => $visit->allStationsDone(),
            'pendingFollowUps' => $visit->pendingFollowUps(),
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
                'certificateNumber' => $visit->fitToWork->certificate_number,
                'handedOverAt' => $visit->fitToWork->handed_over_at?->toIso8601String(),
            ] : null,
            // FO-2: consent yang dipilih FO untuk diteruskan ke resume.
            'consents' => $visit->consents()->with('template')->where('forwarded_to_resume', true)->get()->map(fn (VisitConsent $consent) => [
                'document' => $consent->document,
                'title' => $consent->template?->content['shortTitle'] ?? $consent->document,
                'version' => $consent->template_version,
                'decision' => $consent->decision,
                'decidedAt' => $consent->decided_at?->toIso8601String(),
                'signedVia' => $consent->signed_via,
            ]),
            // FO-3: hasil tes kehamilan ditampilkan menonjol untuk keputusan dokter.
            'pregnancyTest' => $this->pregnancyTest($visit),
            // Resume Medis & Ringkasan: tersimpan, atau disusun dari hasil unit.
            'medicalSummary' => $this->summary->forVisit($visit),
            'summaryAttachments' => $this->summary->attachmentsFor($visit),
            // Penunjang medis: hasil tiap unit untuk tombol "Lihat hasil".
            'units' => $this->report->units($visit),
            // FO-4: isi pemeriksaan yang disesuaikan FO untuk kunjungan ini.
            'examinationChanges' => $visit->examination_changes,
            'review' => $visit->review_requested_at ? [
                'reason' => $visit->review_reason,
                'requestedAt' => $visit->review_requested_at->toIso8601String(),
            ] : null,
            // Riwayat revisi hasil unit (alasan, oleh siapa, hasil sebelum direvisi).
            'revisions' => $visit->stationRevisions()->with('station')->get()->map(fn (StationRevision $revision) => [
                'id' => $revision->id,
                'station' => $revision->station?->station->label(),
                'role' => $revision->role,
                'reason' => $revision->reason,
                'revisedBy' => $revision->revised_by,
                'revisedAt' => $revision->created_at->toIso8601String(),
                'previousResult' => $revision->before['result'] ?? null,
            ]),
        ];
    }
}
