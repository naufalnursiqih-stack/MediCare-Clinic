<?php

namespace App\Services\Mcu;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Models\PatientVisit;
use App\Models\StationAttachment;
use App\Models\VisitConsent;
use App\Models\VisitStation;

/**
 * Data laporan MCU per kunjungan (mengikuti PDF aplikasi lama): Resume Medis, Pemeriksaan MCU,
 * Ringkasan, hasil tiap unit penunjang, dan persetujuan pelepasan informasi medis.
 *
 * Satu sumber untuk "Lihat hasil" di halaman Resume dan halaman cetak/PDF laporan.
 */
class McuReport
{
    public function __construct(
        private readonly ExaminationForm $form,
        private readonly UnitResultForms $unitForms,
        private readonly MedicalSummary $summary,
    ) {}

    /**
     * Hasil tiap unit penunjang (tanpa Pemeriksaan Fisik), urut rute peserta.
     *
     * @param  bool  $withFiles  sertakan isi file foto sebagai data URL (untuk halaman cetak)
     * @return array<int, array<string, mixed>>
     */
    public function units(PatientVisit $visit, bool $withFiles = false): array
    {
        $visit->loadMissing('stations.attachments');

        return $visit->stations
            // Visus termasuk Pemeriksaan Fisik (bagian Mata): tidak dibuat halaman/baris sendiri.
            ->reject(fn (VisitStation $station) => in_array($station->station, [McuStation::Physical, McuStation::Eye], true))
            ->sortBy(fn (VisitStation $station) => $station->sequence)
            ->map(fn (VisitStation $station) => $this->unit($station, $withFiles))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function build(PatientVisit $visit): array
    {
        $visit->loadMissing(['stations.attachments', 'examination', 'fitToWork']);
        $result = $visit->fitToWork;
        $summary = $this->summary->forVisit($visit);

        return [
            'patient' => [
                'name' => $visit->patient_name,
                'medicalRecordNumber' => $visit->medical_record_number,
                'nik' => $visit->nik,
                'gender' => match ($visit->gender) {
                    'L' => 'Laki-laki',
                    'P' => 'Perempuan',
                    default => '-',
                },
                'birthDate' => $visit->birth_date?->translatedFormat('d F Y'),
                'age' => $visit->birth_date?->age,
                'company' => $visit->company_name ?? 'Umum',
                'jobPosition' => $visit->job_position,
                'mcuType' => $visit->mcu_type?->label(),
                'packageName' => $visit->mcu_package_name,
                'visitDate' => $visit->visit_date->translatedFormat('d F Y'),
            ],
            'resume' => [
                'decision' => $result?->decision->label(),
                'decisionValue' => $result?->decision->value,
                'restrictions' => $result?->restrictions ?? [],
                'notes' => $result?->notes,
                'certificateNumber' => $result?->certificate_number,
                'decidedBy' => $result?->decided_by,
                'decidedAt' => $result?->decided_at?->translatedFormat('d F Y'),
                'summary' => $summary,
                'attachments' => collect(MedicalSummary::attachmentGroups())->map(fn (array $group) => [
                    'title' => $group['title'],
                    'items' => collect($group['items'])->map(fn (array $item) => [$item['label'], in_array($item['key'], $this->summary->attachmentsFor($visit), true)])->all(),
                ])->all(),
                'groups' => collect(MedicalSummary::groups())->map(fn (array $group) => [
                    'title' => $group['title'],
                    'rows' => collect($group['fields'])->map(fn (array $field) => [$field['label'], $summary[$field['key']] ?? ''])->all(),
                ])->all(),
            ],
            'examination' => $this->examination($visit),
            'units' => $this->attachedUnits($visit),
            'consents' => $this->consents($visit),
        ];
    }

    /**
     * Halaman hasil unit di laporan: hanya unit yang dicentang "Lampiran" pada Ringkasan.
     * Unit yang tidak ada di daftar centang selalu ikut.
     *
     * @return array<int, array<string, mixed>>
     */
    private function attachedUnits(PatientVisit $visit): array
    {
        $checked = $this->summary->attachmentsFor($visit);
        $keysByStation = collect(MedicalSummary::ATTACHMENT_GROUPS)
            ->flatMap(fn (array $items) => $items)
            ->groupBy(fn (array $item) => $item[1]->value, preserveKeys: true)
            ->map(fn ($items) => $items->keys()->all());

        return array_values(array_filter(
            $this->units($visit, withFiles: true),
            fn (array $unit) => ! $keysByStation->has($unit['code']) || array_intersect($keysByStation[$unit['code']], $checked) !== [],
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function unit(VisitStation $station, bool $withFiles): array
    {
        $measurements = is_array($station->measurements) ? $station->measurements : [];
        $readingFields = $this->unitForms->readingFields($station->station);

        return [
            'code' => $station->station->value,
            'label' => $station->station->label(),
            'unit' => $station->station->unit(),
            'status' => $station->status->value,
            'isDone' => $station->status === StationStatus::Done,
            'notPerformed' => $station->status === StationStatus::NotPerformed ? ($station->not_performed_reason ?: 'Tidak dilakukan') : null,
            'documentNumber' => $station->document_number,
            'result' => $station->result,
            'flag' => $station->flag?->value,
            // Kesimpulan dokter pembaca: isian teks (mis. Auris Dextra/Sinistra) atau pilihan kesimpulan.
            'reading' => $readingFields !== []
                ? ($station->reading_fields ? $this->unitForms->readingFieldsText($station->station, $station->reading_fields) : null)
                : ($this->unitForms->conclusionLabel($station->station, $station->reading) ?? $station->reading),
            'readingNotes' => $station->reading_notes,
            'nurseNotes' => $station->nurse_notes,
            'performedBy' => $station->performed_by,
            'readBy' => $station->read_by,
            'measurementSummary' => $measurements !== [] && $station->station !== McuStation::Laboratory ? $this->unitForms->summary($station->station, $measurements) : null,
            'labItems' => $station->station === McuStation::Laboratory ? array_values(array_filter(UnitResultForms::withLabCategories($measurements)['items'] ?? [], 'is_array')) : [],
            'attachments' => $station->attachments->map(fn (StationAttachment $attachment) => [
                ...$attachment->toRow(),
                'dataUrl' => $withFiles && $attachment->isImage()
                    ? 'data:'.$attachment->mime_type.';base64,'.StationAttachment::query()->whereKey($attachment->id)->value('content')
                    : null,
            ])->all(),
        ];
    }

    /**
     * Tanda vital, anamnesa & pemeriksaan fisik dalam bentuk baris siap cetak.
     *
     * @return array<string, mixed>|null
     */
    private function examination(PatientVisit $visit): ?array
    {
        $examination = $visit->examination;

        if ($examination === null) {
            return null;
        }

        $sections = collect($this->form->sections($visit->gender))->map(function (array $section) use ($examination) {
            $answers = $section['group'] === ExaminationForm::ANAMNESIS ? ($examination->anamnesis ?? []) : ($examination->physical_exam ?? []);

            return [
                'title' => $section['title'],
                'group' => $section['group'],
                'items' => collect($section['items'])->map(function (array $item) use ($answers) {
                    $answer = $answers[$item['key']] ?? [];
                    $value = $answer['value'] ?? null;
                    $isAbnormal = $value !== null && $item['normal'] !== null && $value !== $item['normal'];

                    return [
                        'label' => $item['label'],
                        'value' => $value === null ? '-' : $value
                            .(! empty($answer['side']) ? " ({$answer['side']})" : '')
                            .(($acuity = ExaminationForm::acuityText($answer)) !== '' ? " · {$acuity}" : '')
                            .(! empty($answer['note']) ? " – {$answer['note']}" : ''),
                        'abnormal' => $isAbnormal,
                    ];
                })->all(),
            ];
        })->all();

        $accident = $examination->work_accident === 'Ya' ? array_filter([
            'Waktu kejadian' => $examination->work_accident_details['date'] ?? null,
            'Tempat' => $examination->work_accident_details['place'] ?? null,
            'Jenis kecelakaan' => $examination->work_accident_details['type'] ?? null,
            'Bagian tubuh' => $examination->work_accident_details['body_part'] ?? null,
            'Akibat' => $examination->work_accident_details['outcome'] ?? null,
            'Lama tidak bekerja' => isset($examination->work_accident_details['days_off']) ? $examination->work_accident_details['days_off'].' hari' : null,
            'Kronologi' => $examination->work_accident_details['description'] ?? null,
        ]) : [];

        return [
            'vitals' => array_filter([
                'Tinggi badan' => $examination->height_cm ? "{$examination->height_cm} cm" : null,
                'Berat badan' => $examination->weight_kg ? "{$examination->weight_kg} kg" : null,
                'IMT' => $examination->bodyMassIndex() !== null ? str_replace('.', ',', (string) $examination->bodyMassIndex()) : null,
                'Lingkar perut' => $examination->waist_cm ? "{$examination->waist_cm} cm" : null,
                'Tekanan darah' => $examination->systolic ? "{$examination->systolic}/{$examination->diastolic} mmHg" : null,
                'Nadi' => $examination->pulse ? "{$examination->pulse} x/menit" : null,
                'Respirasi' => $examination->respiration ? "{$examination->respiration} x/menit" : null,
                'Suhu' => $examination->temperature ? "{$examination->temperature} °C" : null,
            ]),
            'occupational' => [
                'Paparan' => implode(', ', $examination->exposures ?? []) ?: '-',
                'Penggunaan APD' => $examination->ppe_usage ?? '-',
                'Riwayat kecelakaan kerja' => $examination->work_accident ?? '-',
            ],
            'accident' => $accident,
            'complaint' => $examination->complaint,
            'anamnesis' => array_values(array_filter($sections, fn (array $section) => $section['group'] === ExaminationForm::ANAMNESIS)),
            'physical' => array_values(array_filter($sections, fn (array $section) => $section['group'] === ExaminationForm::PHYSICAL)),
            'odontogram' => $examination->odontogram ?? [],
            'otherNotes' => $examination->other_notes,
            'examinedBy' => $examination->examined_by,
        ];
    }

    /**
     * Semua persetujuan yang ditandatangani pasien untuk kunjungan ini (informed consent MCU, HIV, narkoba,
     * pelepasan informasi medis, ...), lengkap dengan isi surat versi yang disetujui dan tanda tangan.
     *
     * @return array<int, array<string, mixed>>
     */
    private function consents(PatientVisit $visit): array
    {
        return $visit->consents()
            ->with('template')
            ->where('decision', VisitConsent::AGREE)
            ->get()
            ->sortBy(fn (VisitConsent $consent) => $consent->template?->sort_order ?? 99)
            ->map(function (VisitConsent $consent) use ($visit) {
                $content = $consent->template?->content ?? [];

                return [
                    'document' => $consent->document,
                    'title' => mb_strtoupper((string) ($content['documentTitle'] ?? $content['pageTitle'] ?? $consent->document)),
                    'label' => $content['label'] ?? null,
                    'preamble' => $content['preamble'] ?? null,
                    'clauses' => array_values(array_filter($content['clauses'] ?? [], 'is_string')),
                    'numbered' => (bool) ($content['numbered'] ?? false),
                    'closing' => $content['closing'] ?? null,
                    'version' => $consent->template_version,
                    'decidedAt' => $consent->decided_at?->translatedFormat('d F Y'),
                    'signedVia' => $consent->signed_via === VisitConsent::VIA_FRONT_OFFICE
                        ? 'Ditandatangani di Front Office'.($consent->decided_by ? " (petugas: {$consent->decided_by})" : '')
                        : 'Ditandatangani di portal pasien',
                    'signature' => $visit->signature,
                ];
            })
            ->values()
            ->all();
    }
}
