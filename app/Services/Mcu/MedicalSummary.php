<?php

namespace App\Services\Mcu;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Models\PatientVisit;
use App\Models\VisitStation;
use Illuminate\Validation\Rule;

/**
 * Isian Resume Medis & Ringkasan (mengikuti formulir lama klinik).
 *
 * Nilai awal disusun dari hasil tiap unit dan anamnesa dokter; dokter tinggal mengoreksi
 * sebelum menetapkan Fit to Work. Disimpan di fit_to_work_results.medical_summary dan dipakai PDF laporan.
 */
class MedicalSummary
{
    public const NOT_PERFORMED = 'Tidak dilakukan pemeriksaan';

    /**
     * Centang "Lampiran" pada Ringkasan (formulir lama): hasil mana yang dilampirkan di laporan.
     * Kunci => [label, stasiun sumber].
     *
     * @var array<string, array<string, array{0: string, 1: McuStation}>>
     */
    public const ATTACHMENT_GROUPS = [
        'Laboratorium dan X-Ray' => [
            'xray' => ['X-Ray', McuStation::Radiology],
            'hematology' => ['Hematology', McuStation::Laboratory],
            'chemistry' => ['Chemistry', McuStation::Laboratory],
            'urine' => ['Urine', McuStation::Laboratory],
        ],
        'Pemeriksaan khusus' => [
            'ecg' => ['ECG', McuStation::Ecg],
            'treadmill' => ['Treadmill', McuStation::Treadmill],
            'audiometry' => ['Audiometri', McuStation::Audiometry],
            'spirometry' => ['Spirometri', McuStation::Spirometry],
        ],
    ];

    public function __construct(private readonly ExaminationForm $form, private readonly UnitResultForms $unitForms) {}

    /**
     * Susunan isian per kelompok.
     *
     * @return array<int, array{title: string, fields: array<int, array{key: string, label: string}>}>
     */
    public static function groups(): array
    {
        return [
            // Urutan sama dengan tab "Ringkasan dan Kesimpulan" aplikasi lama; centang lampiran tampil setelah penyakit saat ini.
            ['title' => 'Ringkasan', 'fields' => [
                ['key' => 'main_complaint', 'label' => 'Keluhan utama'],
                ['key' => 'past_illness', 'label' => 'Penyakit terdahulu'],
                ['key' => 'current_illness', 'label' => 'Penyakit saat ini'],
                ['key' => 'treatment', 'label' => 'Pengobatan yang diberikan'],
                ['key' => 'advice', 'label' => 'Saran dan motivasi'],
            ]],
            ['title' => 'Radiologi', 'fields' => [
                ['key' => 'thorax', 'label' => 'Hasil foto thorax'],
            ]],
            ['title' => 'Laboratorium', 'fields' => [
                ['key' => 'lab_hematology', 'label' => 'Hematology'],
                ['key' => 'lab_chemistry', 'label' => 'Chemistry'],
                ['key' => 'lab_immunology', 'label' => 'Imunology'],
                ['key' => 'lab_urine', 'label' => 'Urine lengkap'],
                ['key' => 'lab_napza', 'label' => 'Urinalysis NAPZA'],
            ]],
            ['title' => 'Pemeriksaan khusus', 'fields' => [
                ['key' => 'ecg', 'label' => 'EKG'],
                ['key' => 'audiometry', 'label' => 'Audiometri'],
                ['key' => 'spirometry', 'label' => 'Spirometri'],
                ['key' => 'treadmill', 'label' => 'Treadmill'],
                ['key' => 'visus', 'label' => 'Visus'],
            ]],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return collect(self::groups())->flatMap(fn (array $group) => array_column($group['fields'], 'key'))->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'medical_summary' => ['array'],
            ...collect(self::keys())->mapWithKeys(fn (string $key) => ["medical_summary.{$key}" => ['nullable', 'string', 'max:1000']])->all(),
            'summary_attachments' => ['array'],
            'summary_attachments.*' => ['string', Rule::in(self::attachmentKeys())],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function attachmentKeys(): array
    {
        return collect(self::ATTACHMENT_GROUPS)->flatMap(fn (array $items) => array_keys($items))->all();
    }

    /**
     * Pilihan lampiran untuk form: [{title, items: [{key, label}]}].
     *
     * @return array<int, array{title: string, items: array<int, array{key: string, label: string}>}>
     */
    public static function attachmentGroups(): array
    {
        return collect(self::ATTACHMENT_GROUPS)->map(fn (array $items, string $title) => [
            'title' => $title,
            'items' => collect($items)->map(fn (array $item, string $key) => ['key' => $key, 'label' => $item[0]])->values()->all(),
        ])->values()->all();
    }

    /**
     * Lampiran tercentang: tersimpan, atau semua hasil unit yang sudah selesai.
     *
     * @return array<int, string>
     */
    public function attachmentsFor(PatientVisit $visit): array
    {
        $saved = $visit->fitToWork?->medical_summary['attachments'] ?? null;

        if (is_array($saved)) {
            return array_values(array_intersect(self::attachmentKeys(), $saved));
        }

        $visit->loadMissing('stations');

        return collect(self::ATTACHMENT_GROUPS)
            ->flatMap(fn (array $items) => $items)
            ->filter(fn (array $item) => $this->station($visit, $item[1])?->status === StationStatus::Done)
            ->keys()
            ->values()
            ->all();
    }

    /**
     * Isian tersimpan, dilengkapi nilai awal untuk kunci yang belum ada.
     *
     * @return array<string, string>
     */
    public function forVisit(PatientVisit $visit): array
    {
        $saved = $visit->fitToWork?->medical_summary ?? [];

        return collect($this->defaults($visit))
            ->map(fn (string $value, string $key) => array_key_exists($key, $saved) ? (string) ($saved[$key] ?? '') : $value)
            ->all();
    }

    /**
     * Rapikan isian tervalidasi: hanya kunci yang dikenal, teks dipangkas.
     *
     * @param  array<string, mixed>  $input
     * @param  array<int, string>  $attachments
     * @return array<string, string|array<int, string>>
     */
    public function normalize(array $input, array $attachments = []): array
    {
        return [
            ...collect(self::keys())->mapWithKeys(fn (string $key) => [$key => trim((string) ($input[$key] ?? ''))])->all(),
            'attachments' => array_values(array_intersect(self::attachmentKeys(), $attachments)),
        ];
    }

    /**
     * Nilai awal dari hasil unit & anamnesa.
     *
     * @return array<string, string>
     */
    public function defaults(PatientVisit $visit): array
    {
        $visit->loadMissing(['stations', 'examination']);
        $examination = $visit->examination;
        $lab = $this->labByField($visit);

        return [
            'main_complaint' => $this->complaints($visit) ?: 'Tidak ada',
            'past_illness' => implode(', ', $examination?->medical_history ?? []) ?: 'Tidak ada',
            'current_illness' => '',
            'treatment' => 'Tidak ada',
            'thorax' => $this->stationText($visit, McuStation::Radiology),
            // Hasil Lab dipilah per kelompok item (Hematologi, Kimia, Imunoserologi, Urine, NAPZA).
            'lab_hematology' => $lab['lab_hematology'],
            'lab_chemistry' => $lab['lab_chemistry'],
            'lab_immunology' => $lab['lab_immunology'],
            'lab_urine' => $lab['lab_urine'],
            'lab_napza' => $lab['lab_napza'],
            'ecg' => $this->stationText($visit, McuStation::Ecg),
            'audiometry' => $this->stationText($visit, McuStation::Audiometry),
            'spirometry' => $this->stationText($visit, McuStation::Spirometry),
            'treadmill' => $this->stationText($visit, McuStation::Treadmill),
            'visus' => $this->visus($visit),
            'advice' => '',
        ];
    }

    private function station(PatientVisit $visit, McuStation $code): ?VisitStation
    {
        return $visit->stations->firstWhere('station', $code);
    }

    /**
     * Hasil unit: kesimpulan baca dokter bila ada, selain itu hasil ringkas stasiun.
     */
    private function stationText(PatientVisit $visit, McuStation $code): string
    {
        $station = $this->station($visit, $code);

        if ($station === null || $station->status === StationStatus::NotPerformed) {
            return self::NOT_PERFORMED;
        }

        if ($station->status !== StationStatus::Done) {
            return '';
        }

        return trim((string) ($station->result ?: $station->reading));
    }

    /**
     * Ringkasan Lab per isian resume. Per kelompok: "Dalam batas normal" (atau "Negatif" untuk item
     * kualitatif), selain itu daftar item di luar normal. Kelompok tanpa item ditulis tidak diperiksa.
     *
     * @return array{lab_hematology: string, lab_chemistry: string, lab_immunology: string, lab_urine: string, lab_napza: string}
     */
    private function labByField(PatientVisit $visit): array
    {
        $fields = ['lab_hematology', 'lab_chemistry', 'lab_immunology', 'lab_urine', 'lab_napza'];
        $status = $this->stationText($visit, McuStation::Laboratory);
        $station = $this->station($visit, McuStation::Laboratory);

        // Lab tidak dilakukan atau hasil belum ada: semua isian sama.
        if ($station === null || $station->status !== StationStatus::Done) {
            return array_fill_keys($fields, $status);
        }

        $items = UnitResultForms::withLabCategories(is_array($station->measurements) ? $station->measurements : [])['items'] ?? [];

        // Hasil tanpa rincian item (hanya teks): taruh utuh di Hematology untuk dipilah dokter.
        if ($items === []) {
            return ['lab_hematology' => $status, 'lab_chemistry' => '', 'lab_immunology' => '', 'lab_urine' => '', 'lab_napza' => ''];
        }
        $groups = collect($items)
            ->filter(fn ($item) => is_array($item) && trim((string) ($item['value'] ?? '')) !== '')
            ->groupBy(fn (array $item) => self::labField((string) ($item['category'] ?? ''), (string) ($item['name'] ?? '')));

        return collect($fields)->mapWithKeys(function (string $field) use ($groups) {
            $rows = $groups->get($field);

            if ($rows === null || $rows->isEmpty()) {
                return [$field => self::NOT_PERFORMED];
            }

            $abnormal = $rows->reject(fn (array $item) => ($item['flag'] ?? 'NORMAL') === 'NORMAL');

            if ($abnormal->isEmpty()) {
                $allNegative = $rows->every(fn (array $item) => preg_match('/^(negatif|non ?reaktif)$/i', trim((string) $item['value'])));

                return [$field => $allNegative ? 'Negatif' : 'Dalam batas normal'];
            }

            return [$field => $abnormal
                ->map(fn (array $item) => trim(($item['name'] ?? '').' '.$item['value'].' '.($item['unit'] ?? '')).' ('.(UnitResultForms::LAB_FLAGS[$item['flag']] ?? $item['flag']).')')
                ->implode(', ')];
        })->all();
    }

    /**
     * Isian resume untuk satu kelompok Lab. Golongan darah ikut Hematology; NAPZA dicek sebelum Urine.
     */
    public static function labField(string $category, string $name = ''): string
    {
        $text = mb_strtolower($category.' '.UnitResultForms::labCategory($name, $category));

        return match (true) {
            (bool) preg_match('/napza|narkoba|drug/', $text) => 'lab_napza',
            (bool) preg_match('/urin|sedimen/', $text) => 'lab_urine',
            (bool) preg_match('/imun|sero/', $text) => 'lab_immunology',
            (bool) preg_match('/kimia|chem/', $text) => 'lab_chemistry',
            default => 'lab_hematology',
        };
    }

    private function visus(PatientVisit $visit): string
    {
        $station = $this->station($visit, McuStation::Eye);

        if ($station === null) {
            return self::NOT_PERFORMED;
        }

        $answer = is_array($station->measurements) ? ($this->unitForms->visusAnswers($station->measurements)['mata.visus_jauh'] ?? null) : null;

        if ($answer === null) {
            return $this->stationText($visit, McuStation::Eye);
        }

        return trim("VOD: {$answer['right']}, VOS: {$answer['left']}".($answer['glasses'] === 'Ya' ? ' (berkacamata)' : ''));
    }

    /**
     * Keluhan saat ini yang dijawab "Ada" ditambah keluhan lain yang ditulis dokter.
     */
    private function complaints(PatientVisit $visit): string
    {
        $examination = $visit->examination;

        if ($examination === null) {
            return '';
        }

        $labels = collect($this->form->sections($visit->gender))
            ->firstWhere('key', 'keluhan')['items'] ?? [];

        return collect($labels)
            ->filter(fn (array $item) => ($examination->anamnesis[$item['key']]['value'] ?? null) === 'Ada')
            ->map(fn (array $item) => $item['label'].(($note = $examination->anamnesis[$item['key']]['note'] ?? null) ? " ({$note})" : ''))
            ->push(trim((string) $examination->complaint))
            ->filter()
            ->implode(', ');
    }
}
