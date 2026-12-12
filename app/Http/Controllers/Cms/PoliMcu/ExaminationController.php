<?php

namespace App\Http\Controllers\Cms\PoliMcu;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Enums\VisitStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\FitToWorkResult;
use App\Models\McuExamination;
use App\Models\PatientPhoto;
use App\Models\PatientVisit;
use App\Services\Clinic\DynamicQueue;
use App\Services\Clinic\ResultRevisions;
use App\Services\Mcu\Anthropometry;
use App\Services\Mcu\ExaminationForm;
use App\Services\Mcu\ExposureSuggester;
use App\Services\Mcu\McuQueue;
use App\Services\Mcu\UnitResultForms;
use App\Support\ApiSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pemeriksaan Poli MCU mengikuti formulir lama klinik:
 * Anamnesa (keluhan, riwayat penyakit, kebiasaan, okupasi) → Pemeriksaan Fisik per bagian.
 * Antropometri sudah diukur Front Office saat registrasi dan hanya ditampilkan di sini.
 */
class ExaminationController extends Controller
{
    /**
     * Nomor gigi (FDI) untuk odontogram: kanan atas, kiri atas, kanan bawah, kiri bawah.
     */
    public const TEETH = [
        18, 17, 16, 15, 14, 13, 12, 11, 21, 22, 23, 24, 25, 26, 27, 28,
        48, 47, 46, 45, 44, 43, 42, 41, 31, 32, 33, 34, 35, 36, 37, 38,
    ];

    public function __construct(
        private readonly McuQueue $queue,
        private readonly ExposureSuggester $exposures,
        private readonly ExaminationForm $form,
        private readonly UnitResultForms $unitForms,
        private readonly ResultRevisions $revisions,
    ) {}

    /**
     * Halaman pemeriksaan hanya menampilkan data: membuka halaman tidak mengubah status pasien.
     * Pemeriksaan dimulai lewat tombol "Mulai periksa" (lihat start()).
     */
    public function show(?PatientVisit $visit = null): Response|RedirectResponse
    {
        $waiting = $this->queue->awaitingPhysical($this->queue->today());
        $visit ??= $waiting->first();

        if ($visit === null) {
            return Inertia::render('cms/poli-mcu/examination', ['visit' => null, 'nextVisits' => []]);
        }

        abort_unless($visit->isMcu(), 404);
        $visit->load(['stations', 'examination', 'fitToWork']);

        $examination = $visit->examination;
        $physical = $visit->stations->firstWhere('station', McuStation::Physical);

        return Inertia::render('cms/poli-mcu/examination', [
            'visit' => VisitResource::make($visit),
            'photo' => PatientPhoto::urlFor($visit->patient_id),
            'measurements' => Anthropometry::summaryOf($examination),
            'measuredBy' => $examination?->measured_by,
            // Tensi diukur ulang dokter: hasil FO ditampilkan sebagai pembanding.
            'foBloodPressure' => $examination?->bp_rechecked_by ? "{$examination->fo_systolic}/{$examination->fo_diastolic}" : null,
            'examination' => $this->formData($visit),
            'sections' => $this->sectionsFor($visit->gender),
            'teeth' => self::TEETH,
            'lastResult' => $this->lastFitResult($visit),
            'nextVisits' => VisitResource::collection($waiting->reject(fn (PatientVisit $item) => $item->is($visit))->take(5)->values()),
            'exposureOptions' => ExposureSuggester::EXPOSURES,
            'accidentOptions' => ['types' => McuExamination::ACCIDENT_TYPES, 'outcomes' => McuExamination::ACCIDENT_OUTCOMES],
            // Alasan pasien belum bisa diperiksa dokter (antrean dinamis).
            'busyAt' => $physical !== null && $physical->status === StationStatus::Waiting
                ? app(DynamicQueue::class)->blockReason($physical->setRelation('visit', $visit), null, false)
                : null,
            'physical' => [
                'status' => $physical?->status->value,
                'performedBy' => $physical?->performed_by,
                'startedAt' => $physical?->started_at?->toIso8601String(),
            ],
            // Setelah sertifikat terbit, pemeriksaan dokter terkunci (perubahan lewat revisi).
            'isLocked' => $visit->fitToWork !== null,
            // Pemeriksaan sudah selesai: bisa diubah sebagai revisi beralasan.
            'canRevise' => $physical?->status === StationStatus::Done,
        ]);
    }

    /**
     * Tombol "Mulai periksa": stasiun Fisik menjadi "Sedang diperiksa" dan nama dokter tercatat.
     * Pasien yang sedang berada di unit lain belum bisa dimulai. Pemeriksaan yang sedang
     * dipegang dokter lain hanya bisa diambil alih dengan konfirmasi (`take_over`).
     */
    public function start(Request $request, PatientVisit $visit, ApiSession $session): RedirectResponse
    {
        abort_unless($visit->isMcu(), 404);
        $doctorName = $session->name('cms');

        $error = DB::transaction(function () use ($request, $visit, $doctorName) {
            PatientVisit::query()->lockForUpdate()->find($visit->id);
            $visit->load(['stations', 'fitToWork']);
            $physical = $visit->stations->firstWhere('station', McuStation::Physical);

            if ($physical === null || $visit->fitToWork !== null || $physical->status === StationStatus::Done) {
                return 'Pemeriksaan fisik pasien ini sudah selesai.';
            }

            // Antrean dinamis: pasien sedang/dipanggil di unit lain, sampel lab belum diambil, atau jeda treadmill.
            if ($physical->status !== StationStatus::InProgress && ($reason = app(DynamicQueue::class)->blockReason($physical->setRelation('visit', $visit), null, false))) {
                return "{$visit->patient_name}: {$reason}. Panggil pasien lain dulu.";
            }

            $takenByOther = $physical->status === StationStatus::InProgress && $physical->performed_by !== $doctorName;

            if ($takenByOther && ! $request->boolean('take_over')) {
                return "{$visit->patient_name} sedang diperiksa oleh {$physical->performed_by}.";
            }

            $physical->update([
                'status' => StationStatus::InProgress,
                'started_at' => $physical->status === StationStatus::InProgress ? $physical->started_at : now(),
                'performed_by' => $doctorName,
            ]);
            $visit->update(['status' => VisitStatus::InProgress]);

            return null;
        });

        if ($error !== null) {
            throw ValidationException::withMessages(['start' => $error]);
        }

        Inertia::flash('success', "Pemeriksaan {$visit->patient_name} dimulai.");

        return to_route('cms.poli-mcu.examination', $visit);
    }

    /**
     * Simpan anamnesa & pemeriksaan fisik, tandai stasiun Fisik selesai, dan arahkan peserta ke stasiun berikutnya.
     */
    public function update(Request $request, PatientVisit $visit, ApiSession $session): RedirectResponse
    {
        abort_unless($visit->isMcu(), 404);
        $visit->load(['fitToWork', 'examination']);

        // Pemeriksaan fisik yang sudah selesai (termasuk setelah sertifikat terbit) diubah sebagai revisi:
        // wajib beralasan, isi lama tercatat, status stasiun & kunjungan tidak mundur.
        $physicalStation = $visit->stations()->where('station', McuStation::Physical)->first();
        $isRevision = $physicalStation?->status === StationStatus::Done;

        $gender = $visit->gender;

        $data = $request->validate([
            'exposures' => ['array'],
            'exposures.*' => ['string', Rule::in(ExposureSuggester::EXPOSURES)],
            'ppe_usage' => ['required', Rule::in(['Selalu', 'Kadang', 'Tidak'])],
            'work_accident' => ['required', Rule::in(['Tidak', 'Ya'])],
            'revision_reason' => $isRevision ? ResultRevisions::reasonRules() : ['prohibited'],
            // Rincian wajib diisi bila pernah mengalami kecelakaan kerja.
            'work_accident_details' => ['nullable', 'array'],
            'work_accident_details.date' => ['nullable', 'required_if:work_accident,Ya', 'string', 'max:50'],
            'work_accident_details.place' => ['nullable', 'string', 'max:150'],
            'work_accident_details.type' => ['nullable', 'required_if:work_accident,Ya', Rule::in(McuExamination::ACCIDENT_TYPES)],
            'work_accident_details.body_part' => ['nullable', 'required_if:work_accident,Ya', 'string', 'max:150'],
            'work_accident_details.outcome' => ['nullable', 'required_if:work_accident,Ya', Rule::in(McuExamination::ACCIDENT_OUTCOMES)],
            'work_accident_details.days_off' => ['nullable', 'integer', 'between:0,3650'],
            'work_accident_details.description' => ['nullable', 'string', 'max:1000'],
            'complaint' => ['nullable', 'string', 'max:1000'],
            ...$this->form->rules('anamnesis', ExaminationForm::ANAMNESIS, $gender),
            ...$this->form->rules('physical_exam', ExaminationForm::PHYSICAL, $gender),
            'odontogram' => ['array'],
            'odontogram.*' => ['nullable', 'string', 'max:3'],
            'other_notes' => ['nullable', 'string', 'max:1000'],
            'control_date' => ['nullable', 'date', 'after_or_equal:today'],
            // Ukur ulang tensi oleh dokter (opsional): menjadi patokan utama, hasil FO tetap tersimpan.
            'doctor_systolic' => ['nullable', 'required_with:doctor_diastolic', 'integer', 'between:60,260'],
            'doctor_diastolic' => ['nullable', 'required_with:doctor_systolic', 'integer', 'between:30,160', 'lt:doctor_systolic'],
        ], [
            'doctor_systolic.required_with' => 'Isi sistolik dan diastolik.',
            'doctor_diastolic.required_with' => 'Isi sistolik dan diastolik.',
            'doctor_diastolic.lt' => 'Diastolik harus lebih kecil dari sistolik.',
            'work_accident_details.date.required_if' => 'Waktu kejadian wajib diisi.',
            'work_accident_details.type.required_if' => 'Jenis kecelakaan wajib dipilih.',
            'work_accident_details.body_part.required_if' => 'Bagian tubuh yang cedera wajib diisi.',
            'work_accident_details.outcome.required_if' => 'Akibat kecelakaan wajib dipilih.',
            ...$this->form->messages('anamnesis', ExaminationForm::ANAMNESIS, $gender),
            ...$this->form->messages('physical_exam', ExaminationForm::PHYSICAL, $gender),
            'control_date.after_or_equal' => 'Tanggal kontrol tidak boleh sebelum hari ini.',
            ...ResultRevisions::reasonMessages(),
        ]);

        $anamnesis = $this->form->normalize($data['anamnesis'] ?? [], ExaminationForm::ANAMNESIS, $gender);
        $physical = $this->form->normalize($data['physical_exam'] ?? [], ExaminationForm::PHYSICAL, $gender);

        $nextStation = DB::transaction(function () use ($visit, $data, $anamnesis, $physical, $gender, $session, $isRevision, $physicalStation) {
            if ($isRevision) {
                $revision = $this->revisions->record($physicalStation->setRelation('visit', $visit), 'DOCTOR', $data['revision_reason'], $session->name('cms'));
                // Simpan juga isi anamnesa & pemeriksaan fisik sebelum direvisi.
                $revision->update(['before' => [...$revision->before, 'examination' => $visit->examination?->only([
                    'exposures', 'ppe_usage', 'work_accident', 'work_accident_details', 'complaint', 'anamnesis', 'physical_exam',
                    'physical_findings', 'odontogram', 'other_notes', 'control_date', 'systolic', 'diastolic', 'examined_by', 'examined_at',
                ])]]);
            }

            $examination = $visit->examination()->updateOrCreate([], [
                'exposures' => $data['exposures'] ?? [],
                'ppe_usage' => $data['ppe_usage'],
                'work_accident' => $data['work_accident'],
                'work_accident_details' => $data['work_accident'] === 'Ya' ? $this->accidentDetails($data['work_accident_details'] ?? []) : null,
                'complaint' => $data['complaint'] ?? null,
                'anamnesis' => $anamnesis,
                'smoking' => $anamnesis['kebiasaan.merokok']['value'] ?? null,
                'alcohol' => $anamnesis['kebiasaan.minuman_keras']['value'] ?? null,
                'medical_history' => $this->form->medicalHistory($anamnesis, $gender),
                'physical_exam' => $physical,
                'physical_findings' => $this->form->findings($physical, $gender),
                'odontogram' => collect($data['odontogram'] ?? [])
                    ->only(array_map('strval', self::TEETH))
                    ->map(fn (?string $code) => strtoupper(trim((string) $code)))
                    ->filter()
                    ->all(),
                'other_notes' => $data['other_notes'] ?? null,
                'control_date' => $data['control_date'] ?? null,
                'examined_by' => $session->name('cms'),
                'examined_at' => now(),
            ]);

            if (filled($data['doctor_systolic'] ?? null)) {
                $examination->update([
                    // Simpan hasil FO sekali saja (pengukuran pertama).
                    'fo_systolic' => $examination->bp_rechecked_by === null ? $examination->systolic : $examination->fo_systolic,
                    'fo_diastolic' => $examination->bp_rechecked_by === null ? $examination->diastolic : $examination->fo_diastolic,
                    'systolic' => (int) $data['doctor_systolic'],
                    'diastolic' => (int) $data['doctor_diastolic'],
                    'bp_rechecked_by' => $session->name('cms'),
                ]);
            }

            $assessment = $examination->assessment($visit->gender);

            $physical = $visit->stations()->where('station', McuStation::Physical)->first();
            $physical?->update([
                'status' => StationStatus::Done,
                'result' => $assessment['summary'],
                'flag' => $assessment['flag'],
                'recorded_by' => $session->name('cms'),
                'performed_by' => $physical->performed_by ?? $session->name('cms'),
                'started_at' => $physical->started_at ?? now(),
                'finished_at' => $isRevision ? $physical->finished_at : now(),
            ]);

            if ($isRevision) {
                return null;
            }

            // Stasiun berikutnya tetap "menunggu": nakes unit yang memanggil pasien dari dasbornya.
            $next = $visit->stations()->where('status', StationStatus::Waiting)->orderBy('sequence')->first();
            $visit->update(['status' => VisitStatus::InProgress]);

            return $next;
        });

        if ($isRevision) {
            Inertia::flash('success', $visit->fitToWork !== null
                ? "Revisi pemeriksaan {$visit->patient_name} tersimpan. Resume ditandai perlu ditinjau ulang."
                : "Revisi pemeriksaan {$visit->patient_name} tersimpan.");

            return to_route('cms.poli-mcu.examination', $visit);
        }

        Inertia::flash('success', "{$visit->patient_name} selesai di Poli MCU".($nextStation ? ' · lanjut ke '.$nextStation->station->label() : ''));

        $after = $this->queue->awaitingPhysical($this->queue->today())->first();

        return $after ? to_route('cms.poli-mcu.examination', $after) : to_route('cms.poli-mcu.home');
    }

    /**
     * Bagian formulir untuk tampilan, dengan kunci item yang aman untuk input form.
     *
     * @return array<int, array<string, mixed>>
     */
    private function sectionsFor(?string $gender): array
    {
        return array_map(fn (array $section) => [
            ...$section,
            'items' => array_map(fn (array $item) => [...$item, 'key' => $this->form->inputKey($item['key'])], $section['items']),
        ], $this->form->sections($gender));
    }

    /**
     * Rincian kecelakaan kerja yang disimpan: teks dirapikan, isian kosong menjadi null.
     *
     * @param  array<string, mixed>  $details
     * @return array<string, string|int|null>
     */
    private function accidentDetails(array $details): array
    {
        $text = fn (string $key) => trim((string) ($details[$key] ?? '')) ?: null;

        return [
            'date' => $text('date'),
            'place' => $text('place'),
            'type' => $text('type'),
            'body_part' => $text('body_part'),
            'outcome' => $text('outcome'),
            'days_off' => isset($details['days_off']) && $details['days_off'] !== '' ? (int) $details['days_off'] : null,
            'description' => $text('description'),
        ];
    }

    /**
     * Isi form: data tersimpan, atau nilai awal (item wajib normal, paparan dari jabatan & area kerja).
     *
     * @return array<string, mixed>
     */
    private function formData(PatientVisit $visit): array
    {
        $saved = $visit->examination;
        $gender = $visit->gender;

        // Hasil stasiun Visus (diisi nakes) otomatis masuk ke bagian Mata, kecuali dokter sudah mengisinya.
        $eye = $visit->stations->firstWhere('station', McuStation::Eye);
        $visus = $eye?->status === StationStatus::Done && is_array($eye->measurements) ? $this->unitForms->visusAnswers($eye->measurements) : [];

        $answers = fn (string $group, ?array $stored) => collect([
            ...$this->form->defaults($group, $gender),
            ...($group === ExaminationForm::PHYSICAL ? $visus : []),
            ...array_filter($stored ?? [], fn (array $answer) => ($answer['value'] ?? null) !== null),
        ])->mapWithKeys(fn (array $answer, string $key) => [$this->form->inputKey($key) => $answer])->all();

        return [
            'exposures' => $saved?->exposures ?? $this->exposures->suggest($visit->job_position, $visit->work_area),
            'ppe_usage' => $saved?->ppe_usage ?? 'Selalu',
            'work_accident' => $saved?->work_accident ?? 'Tidak',
            'work_accident_details' => [
                'date' => '', 'place' => '', 'type' => '', 'body_part' => '', 'outcome' => '', 'days_off' => '', 'description' => '',
                ...array_map(fn ($value) => $value === null ? '' : (string) $value, $saved?->work_accident_details ?? []),
            ],
            'complaint' => $saved?->complaint ?? '',
            'anamnesis' => (object) $answers(ExaminationForm::ANAMNESIS, $saved?->anamnesis),
            'physical_exam' => (object) $answers(ExaminationForm::PHYSICAL, $saved?->physical_exam),
            'odontogram' => (object) ($saved?->odontogram ?? []),
            'other_notes' => $saved?->other_notes ?? '',
            'control_date' => $saved?->control_date?->toDateString() ?? '',
            'doctor_systolic' => $saved?->bp_rechecked_by ? (string) $saved->systolic : '',
            'doctor_diastolic' => $saved?->bp_rechecked_by ? (string) $saved->diastolic : '',
        ];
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
