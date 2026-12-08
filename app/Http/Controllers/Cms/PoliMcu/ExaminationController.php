<?php

namespace App\Http\Controllers\Cms\PoliMcu;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Enums\VisitStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\FitToWorkResult;
use App\Models\PatientPhoto;
use App\Models\PatientVisit;
use App\Services\Mcu\Anthropometry;
use App\Services\Mcu\ExaminationForm;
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
    ) {}

    public function show(ApiSession $session, ?PatientVisit $visit = null): Response|RedirectResponse
    {
        $waiting = $this->queue->awaitingPhysical($this->queue->today());
        $visit ??= $waiting->first();

        if ($visit === null) {
            return Inertia::render('cms/poli-mcu/examination', ['visit' => null, 'nextVisits' => []]);
        }

        abort_unless($visit->isMcu(), 404);
        $visit->load(['stations', 'examination']);
        $this->startPhysicalStation($visit, $session->name('cms'));

        $examination = $visit->examination;

        return Inertia::render('cms/poli-mcu/examination', [
            'visit' => VisitResource::make($visit),
            'photo' => PatientPhoto::urlFor($visit->patient_id),
            'measurements' => Anthropometry::summaryOf($examination),
            'measuredBy' => $examination?->measured_by,
            'examination' => $this->formData($visit),
            'sections' => $this->sectionsFor($visit->gender),
            'teeth' => self::TEETH,
            'lastResult' => $this->lastFitResult($visit),
            'nextVisits' => VisitResource::collection($waiting->reject(fn (PatientVisit $item) => $item->is($visit))->take(5)->values()),
            'exposureOptions' => ExposureSuggester::EXPOSURES,
            'busyAt' => $visit->busyStation($visit->stations->firstWhere('station', McuStation::Physical)?->id)?->station->label(),
        ]);
    }

    /**
     * Simpan anamnesa & pemeriksaan fisik, tandai stasiun Fisik selesai, dan arahkan peserta ke stasiun berikutnya.
     */
    public function update(Request $request, PatientVisit $visit, ApiSession $session): RedirectResponse
    {
        abort_unless($visit->isMcu(), 404);
        $gender = $visit->gender;

        $data = $request->validate([
            'exposures' => ['array'],
            'exposures.*' => ['string', Rule::in(ExposureSuggester::EXPOSURES)],
            'ppe_usage' => ['required', Rule::in(['Selalu', 'Kadang', 'Tidak'])],
            'work_accident' => ['required', Rule::in(['Tidak', 'Ya'])],
            'complaint' => ['nullable', 'string', 'max:1000'],
            ...$this->form->rules('anamnesis', ExaminationForm::ANAMNESIS, $gender),
            ...$this->form->rules('physical_exam', ExaminationForm::PHYSICAL, $gender),
            'odontogram' => ['array'],
            'odontogram.*' => ['nullable', 'string', 'max:3'],
            'other_notes' => ['nullable', 'string', 'max:1000'],
            'control_date' => ['nullable', 'date', 'after_or_equal:today'],
        ], [
            ...$this->form->messages('anamnesis', ExaminationForm::ANAMNESIS, $gender),
            ...$this->form->messages('physical_exam', ExaminationForm::PHYSICAL, $gender),
            'control_date.after_or_equal' => 'Tanggal kontrol tidak boleh sebelum hari ini.',
        ]);

        $anamnesis = $this->form->normalize($data['anamnesis'] ?? [], ExaminationForm::ANAMNESIS, $gender);
        $physical = $this->form->normalize($data['physical_exam'] ?? [], ExaminationForm::PHYSICAL, $gender);

        $nextStation = DB::transaction(function () use ($visit, $data, $anamnesis, $physical, $gender, $session) {
            $examination = $visit->examination()->updateOrCreate([], [
                'exposures' => $data['exposures'] ?? [],
                'ppe_usage' => $data['ppe_usage'],
                'work_accident' => $data['work_accident'],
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

            $assessment = $examination->assessment($visit->gender);

            $visit->stations()->where('station', McuStation::Physical)->update([
                'status' => StationStatus::Done,
                'result' => $assessment['summary'],
                'flag' => $assessment['flag'],
                'recorded_by' => $session->name('cms'),
                'finished_at' => now(),
            ]);

            // Stasiun berikutnya tetap "menunggu": nakes unit yang memanggil pasien dari dasbornya.
            $next = $visit->stations()->where('status', StationStatus::Waiting)->orderBy('sequence')->first();
            $visit->update(['status' => VisitStatus::InProgress]);

            return $next;
        });

        Inertia::flash('success', "{$visit->patient_name} selesai di Poli MCU".($nextStation ? ' · lanjut ke '.$nextStation->station->label() : ''));

        $after = $this->queue->awaitingPhysical($this->queue->today())->first();

        return $after ? to_route('cms.poli-mcu.examination', $after) : to_route('cms.poli-mcu.home');
    }

    private function startPhysicalStation(PatientVisit $visit, ?string $doctorName): void
    {
        $physical = $visit->stations->firstWhere('station', McuStation::Physical);

        // Pasien yang sedang diperiksa di unit penunjang belum bisa dimulai di Poli MCU.
        if ($physical?->status === StationStatus::Waiting && $visit->busyStation($physical->id) === null) {
            $physical->update(['status' => StationStatus::InProgress, 'started_at' => now(), 'performed_by' => $doctorName]);
            $visit->update(['status' => VisitStatus::InProgress]);
        }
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
     * Isi form: data tersimpan, atau nilai awal (item wajib normal, paparan dari jabatan & area kerja).
     *
     * @return array<string, mixed>
     */
    private function formData(PatientVisit $visit): array
    {
        $saved = $visit->examination;
        $gender = $visit->gender;

        $answers = fn (string $group, ?array $stored) => collect([
            ...$this->form->defaults($group, $gender),
            ...($stored ?? []),
        ])->mapWithKeys(fn (array $answer, string $key) => [$this->form->inputKey($key) => $answer])->all();

        return [
            'exposures' => $saved?->exposures ?? $this->exposures->suggest($visit->job_position, $visit->work_area),
            'ppe_usage' => $saved?->ppe_usage ?? 'Selalu',
            'work_accident' => $saved?->work_accident ?? 'Tidak',
            'complaint' => $saved?->complaint ?? '',
            'anamnesis' => (object) $answers(ExaminationForm::ANAMNESIS, $saved?->anamnesis),
            'physical_exam' => (object) $answers(ExaminationForm::PHYSICAL, $saved?->physical_exam),
            'odontogram' => (object) ($saved?->odontogram ?? []),
            'other_notes' => $saved?->other_notes ?? '',
            'control_date' => $saved?->control_date?->toDateString() ?? '',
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
