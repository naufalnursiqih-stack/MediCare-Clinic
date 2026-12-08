<?php

namespace App\Services\Mcu;

use App\Enums\McuStation;
use App\Enums\ResultFlag;

/**
 * Isian hasil per unit penunjang: kolom isian nakes, pilihan kesimpulan dokter pembaca,
 * aturan validasi, penanda hasil (Normal/Perhatian/Kritis), dan ringkasan hasil untuk Poli MCU.
 */
class UnitResultForms
{
    /** Ketajaman penglihatan Snellen, dari terbaik ke terburuk. */
    public const SNELLEN = ['6/6', '6/7.5', '6/9', '6/12', '6/15', '6/18', '6/24', '6/36', '6/60', '<6/60'];

    /** Visus lebih buruk dari 6/12 perlu perhatian. */
    private const SNELLEN_LIMIT = 3;

    /** Frekuensi audiometri (Hz). */
    public const AUDIO_FREQUENCIES = [500, 1000, 2000, 3000, 4000, 6000, 8000];

    /** Penanda per item lab. */
    public const LAB_FLAGS = ['NORMAL' => 'Normal', 'LOW' => 'Rendah', 'HIGH' => 'Tinggi', 'ABNORMAL' => 'Abnormal', 'CRITICAL' => 'Kritis'];

    /** Item lab kualitatif (diisi Negatif/Positif). */
    private const QUALITATIVE_PATTERN = '/amphetamine|methamphetamine|thc|morphine|cocaine|benzodiazepine|napza|narkoba|malaria|vivax|falciparum|hbsag|hiv|vdrl|tpha|kehamilan|hcg/i';

    /**
     * Skema satu unit untuk halaman nakes & dokter.
     *
     * @return array{code: string, label: string, unit: string, readByDoctor: bool, requiresAttachment: bool, fields: array<int, array<string, mixed>>, conclusions: array<int, array{value: string, label: string, flag: string}>}
     */
    public function schema(McuStation $station): array
    {
        return [
            ...$station->toArray(),
            'readByDoctor' => $station->isReadByDoctor(),
            'requiresAttachment' => $station->requiresAttachment(),
            'fields' => $this->fields($station),
            'conclusions' => $this->conclusions($station),
        ];
    }

    /**
     * Kolom isian nakes. type: number | select | text. Visus memakai kolom-kolom select;
     * Laboratorium memakai tabel item (bukan daftar kolom ini).
     *
     * @return array<int, array{key: string, label: string, type: string, unit?: string, options?: array<int, string>, required: bool, group?: string}>
     */
    public function fields(McuStation $station): array
    {
        $number = fn (string $key, string $label, string $unit, ?string $group = null) => array_filter(
            ['key' => $key, 'label' => $label, 'type' => 'number', 'unit' => $unit, 'required' => false, 'group' => $group],
            fn ($value) => $value !== null,
        );

        return match ($station) {
            McuStation::Radiology => [
                ['key' => 'exposure', 'label' => 'Jenis foto', 'type' => 'select', 'options' => ['Toraks PA', 'Lumbosakral', 'Toraks PA + Lumbosakral'], 'required' => true],
            ],
            McuStation::Spirometry => [
                $number('fvc', 'FVC', 'L'),
                $number('fev1', 'FEV1', 'L'),
            ],
            McuStation::Audiometry => [
                ...array_map(fn (int $hz) => $number("right_{$hz}", "{$hz} Hz", 'dB', 'Telinga kanan'), self::AUDIO_FREQUENCIES),
                ...array_map(fn (int $hz) => $number("left_{$hz}", "{$hz} Hz", 'dB', 'Telinga kiri'), self::AUDIO_FREQUENCIES),
            ],
            McuStation::Treadmill => [
                ['key' => 'protocol', 'label' => 'Protokol', 'type' => 'select', 'options' => ['Bruce', 'Modified Bruce'], 'required' => false],
                $number('duration', 'Durasi', 'menit'),
                $number('max_hr', 'Denyut jantung maksimal', 'bpm'),
                $number('mets', 'METs', 'METs'),
            ],
            McuStation::Eye => [
                ['key' => 'far_right', 'label' => 'Visus jauh kanan (tanpa koreksi)', 'type' => 'select', 'options' => self::SNELLEN, 'required' => true, 'group' => 'Visus jauh'],
                ['key' => 'far_left', 'label' => 'Visus jauh kiri (tanpa koreksi)', 'type' => 'select', 'options' => self::SNELLEN, 'required' => true, 'group' => 'Visus jauh'],
                ['key' => 'far_right_corrected', 'label' => 'Visus jauh kanan (dengan koreksi)', 'type' => 'select', 'options' => self::SNELLEN, 'required' => false, 'group' => 'Visus jauh'],
                ['key' => 'far_left_corrected', 'label' => 'Visus jauh kiri (dengan koreksi)', 'type' => 'select', 'options' => self::SNELLEN, 'required' => false, 'group' => 'Visus jauh'],
                ['key' => 'near', 'label' => 'Visus dekat', 'type' => 'select', 'options' => ['N5', 'N6', 'N8', 'N10', 'N12 atau lebih'], 'required' => true, 'group' => 'Visus dekat & warna'],
                ['key' => 'color_vision', 'label' => 'Buta warna (Ishihara)', 'type' => 'select', 'options' => ['Normal', 'Buta warna parsial', 'Buta warna total'], 'required' => true, 'group' => 'Visus dekat & warna'],
                ['key' => 'visual_field', 'label' => 'Lapang pandang', 'type' => 'select', 'options' => ['Normal', 'Menyempit'], 'required' => true, 'group' => 'Visus dekat & warna'],
                ['key' => 'glasses', 'label' => 'Rekomendasi kacamata', 'type' => 'select', 'options' => ['Tidak perlu', 'Kacamata koreksi', 'Kacamata safety dengan koreksi'], 'required' => true, 'group' => 'Visus dekat & warna'],
            ],
            default => [],
        };
    }

    /**
     * Pilihan kesimpulan dokter pembaca beserta penanda bawaannya (dokter boleh mengubah penanda).
     *
     * @return array<int, array{value: string, label: string, flag: string}>
     */
    public function conclusions(McuStation $station): array
    {
        $options = match ($station) {
            McuStation::Ecg => [
                'NORMAL' => ['Irama sinus normal', ResultFlag::Normal],
                'SINUS_TACHY' => ['Sinus takikardia', ResultFlag::Attention],
                'SINUS_BRADY' => ['Sinus bradikardia', ResultFlag::Attention],
                'ARRHYTHMIA' => ['Aritmia', ResultFlag::Attention],
                'ISCHEMIA' => ['Iskemia / infark', ResultFlag::Critical],
                'OTHER' => ['Kelainan lain', ResultFlag::Attention],
            ],
            McuStation::Treadmill => [
                'NEGATIVE' => ['Negatif iskemia', ResultFlag::Normal],
                'POSITIVE' => ['Positif iskemia', ResultFlag::Critical],
                'INCONCLUSIVE' => ['Tidak konklusif', ResultFlag::Attention],
            ],
            McuStation::Spirometry => [
                'NORMAL' => ['Normal', ResultFlag::Normal],
                'RESTRICTIVE' => ['Restriktif', ResultFlag::Attention],
                'OBSTRUCTIVE' => ['Obstruktif', ResultFlag::Attention],
                'MIXED' => ['Campuran', ResultFlag::Attention],
            ],
            McuStation::Audiometry => [
                'NORMAL' => ['Pendengaran normal', ResultFlag::Normal],
                'NIHL' => ['Noise Induced Hearing Loss (NIHL)', ResultFlag::Attention],
                'CONDUCTIVE' => ['Tuli konduktif', ResultFlag::Attention],
                'SENSORINEURAL' => ['Tuli sensorineural', ResultFlag::Attention],
                'MIXED' => ['Tuli campuran', ResultFlag::Attention],
            ],
            McuStation::Laboratory => [
                'NORMAL' => ['Hasil valid, dalam batas normal', ResultFlag::Normal],
                'ABNORMAL' => ['Hasil valid, ada nilai di luar rujukan', ResultFlag::Attention],
                'CRITICAL' => ['Ada nilai kritis', ResultFlag::Critical],
                'REPEAT' => ['Perlu pemeriksaan ulang', ResultFlag::Attention],
            ],
            McuStation::Radiology => [
                'NORMAL' => ['Toraks normal', ResultFlag::Normal],
                'NONSPECIFIC' => ['Kelainan tidak spesifik', ResultFlag::Attention],
                'PNEUMOCONIOSIS' => ['Curiga pneumokoniosis / silikosis', ResultFlag::Critical],
                'TUBERCULOSIS' => ['Curiga TB paru', ResultFlag::Critical],
                'CARDIOMEGALY' => ['Kardiomegali', ResultFlag::Attention],
                'OTHER' => ['Kelainan lain', ResultFlag::Attention],
            ],
            default => [],
        };

        return array_map(
            fn (string $value, array $option) => ['value' => $value, 'label' => $option[0], 'flag' => $option[1]->value],
            array_keys($options),
            $options,
        );
    }

    public function conclusionLabel(McuStation $station, ?string $value): ?string
    {
        return collect($this->conclusions($station))->firstWhere('value', $value)['label'] ?? null;
    }

    /**
     * Aturan validasi isian nakes (di bawah kunci `measurements`).
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(McuStation $station): array
    {
        if ($station === McuStation::Laboratory) {
            return [
                'measurements.items' => ['required', 'array', 'min:1'],
                'measurements.items.*.name' => ['required', 'string', 'max:120'],
                'measurements.items.*.unit' => ['nullable', 'string', 'max:40'],
                'measurements.items.*.reference' => ['nullable', 'string', 'max:60'],
                'measurements.items.*.value' => ['required', 'string', 'max:60'],
                'measurements.items.*.flag' => ['required', 'in:'.implode(',', array_keys(self::LAB_FLAGS))],
            ];
        }

        $rules = [];

        foreach ($this->fields($station) as $field) {
            $rules["measurements.{$field['key']}"] = [
                $field['required'] ? 'required' : 'nullable',
                ...($field['type'] === 'number' ? ['numeric', 'min:-20', 'max:999'] : []),
                ...($field['type'] === 'select' ? ['in:'.implode(',', $field['options'])] : []),
            ];
        }

        return $rules;
    }

    /**
     * Hanya kolom milik unit ini yang disimpan.
     *
     * @param  array<string, mixed>  $measurements
     * @return array<string, mixed>
     */
    public function clean(McuStation $station, array $measurements): array
    {
        if ($station === McuStation::Laboratory) {
            return ['items' => array_values(array_map(
                fn (array $item) => array_intersect_key($item, array_flip(['name', 'unit', 'reference', 'value', 'flag'])),
                $measurements['items'] ?? [],
            ))];
        }

        $keys = array_column($this->fields($station), 'key');

        return array_filter(
            array_intersect_key($measurements, array_flip($keys)),
            fn ($value) => $value !== null && $value !== '',
        );
    }

    /**
     * Penanda hasil dari isian nakes: penanda akhir Visus, usulan awal untuk dokter Lab.
     *
     * @param  array<string, mixed>  $measurements
     */
    public function nurseFlag(McuStation $station, array $measurements): ResultFlag
    {
        return match ($station) {
            McuStation::Laboratory => $this->labFlag($measurements['items'] ?? []),
            McuStation::Eye => $this->visusFlag($measurements),
            default => ResultFlag::Normal,
        };
    }

    /**
     * Item lab kualitatif diisi Negatif/Positif, bukan angka.
     */
    public function isQualitative(string $name): bool
    {
        return preg_match(self::QUALITATIVE_PATTERN, $name) === 1;
    }

    /**
     * Ringkasan satu baris untuk Monitoring & Resume Poli MCU.
     *
     * @param  array<string, mixed>  $measurements
     */
    public function summary(McuStation $station, array $measurements): string
    {
        $number = fn (mixed $value) => rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',');

        return match ($station) {
            McuStation::Laboratory => $this->labSummary($measurements['items'] ?? []),
            McuStation::Eye => sprintf(
                'Visus OD %s, OS %s; dekat %s; buta warna: %s; lapang pandang: %s; %s',
                $this->bestAcuity($measurements, 'right'),
                $this->bestAcuity($measurements, 'left'),
                $measurements['near'] ?? '-',
                $measurements['color_vision'] ?? '-',
                $measurements['visual_field'] ?? '-',
                $measurements['glasses'] ?? '-',
            ),
            McuStation::Spirometry => implode(' · ', array_filter([
                isset($measurements['fvc']) ? 'FVC '.$number($measurements['fvc']).' L' : null,
                isset($measurements['fev1']) ? 'FEV1 '.$number($measurements['fev1']).' L' : null,
                ($ratio = $this->spirometryRatio($measurements)) !== null ? 'FEV1/FVC '.$number($ratio).'%' : null,
            ])),
            McuStation::Treadmill => implode(' · ', array_filter([
                $measurements['protocol'] ?? null,
                isset($measurements['duration']) ? $number($measurements['duration']).' menit' : null,
                isset($measurements['max_hr']) ? 'HR maks '.$number($measurements['max_hr']).' bpm' : null,
                isset($measurements['mets']) ? $number($measurements['mets']).' METs' : null,
            ])),
            McuStation::Radiology => (string) ($measurements['exposure'] ?? ''),
            default => '',
        };
    }

    /**
     * Rasio FEV1/FVC (%) bila kedua nilai terisi.
     *
     * @param  array<string, mixed>  $measurements
     */
    public function spirometryRatio(array $measurements): ?float
    {
        $fvc = (float) ($measurements['fvc'] ?? 0);

        return $fvc > 0 && isset($measurements['fev1']) ? round((float) $measurements['fev1'] / $fvc * 100, 1) : null;
    }

    /**
     * @param  array<string, mixed>  $measurements
     */
    private function visusFlag(array $measurements): ResultFlag
    {
        $isAcuityLow = collect(['right', 'left'])->contains(
            fn (string $eye) => array_search($this->bestAcuity($measurements, $eye), self::SNELLEN, true) > self::SNELLEN_LIMIT,
        );

        $hasFinding = $isAcuityLow
            || ! in_array($measurements['near'] ?? 'N5', ['N5', 'N6'], true)
            || ($measurements['color_vision'] ?? 'Normal') !== 'Normal'
            || ($measurements['visual_field'] ?? 'Normal') !== 'Normal';

        return $hasFinding ? ResultFlag::Attention : ResultFlag::Normal;
    }

    /**
     * Visus terbaik satu mata (dengan koreksi bila lebih baik).
     *
     * @param  array<string, mixed>  $measurements
     */
    private function bestAcuity(array $measurements, string $eye): string
    {
        $candidates = array_filter([$measurements["far_{$eye}"] ?? null, $measurements["far_{$eye}_corrected"] ?? null]);
        $ranks = array_filter(array_map(fn ($value) => array_search($value, self::SNELLEN, true), $candidates), fn ($rank) => $rank !== false);

        return $ranks === [] ? '-' : self::SNELLEN[min($ranks)];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function labFlag(array $items): ResultFlag
    {
        $flags = array_column($items, 'flag');

        return match (true) {
            in_array('CRITICAL', $flags, true) => ResultFlag::Critical,
            array_intersect(['LOW', 'HIGH', 'ABNORMAL'], $flags) !== [] => ResultFlag::Attention,
            default => ResultFlag::Normal,
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function labSummary(array $items): string
    {
        $abnormal = array_values(array_filter($items, fn (array $item) => ($item['flag'] ?? 'NORMAL') !== 'NORMAL'));

        if ($abnormal === []) {
            return count($items).' item, semua dalam batas normal';
        }

        return count($items).' item · di luar normal: '.implode(', ', array_map(
            fn (array $item) => sprintf('%s %s (%s)', $item['name'], $item['value'], self::LAB_FLAGS[$item['flag']] ?? $item['flag']),
            $abnormal,
        ));
    }
}
