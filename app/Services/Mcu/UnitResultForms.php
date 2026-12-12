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
            'readingFields' => $this->readingFields($station),
        ];
    }

    /**
     * Isian bacaan dokter berupa teks (dipakai bila unit tidak memakai pilihan kesimpulan).
     *
     * @return array<int, array{key: string, label: string}>
     */
    public function readingFields(McuStation $station): array
    {
        return match ($station) {
            McuStation::Audiometry => [
                ['key' => 'auris_dextra', 'label' => 'Auris Dextra'],
                ['key' => 'auris_sinistra', 'label' => 'Auris Sinistra'],
            ],
            default => [],
        };
    }

    /**
     * Teks hasil dari isian bacaan dokter, mis. "Auris Dextra: normal; Auris Sinistra: tuli ringan".
     *
     * @param  array<string, mixed>  $values
     */
    public function readingFieldsText(McuStation $station, array $values): string
    {
        return collect($this->readingFields($station))
            ->map(fn (array $field) => $field['label'].': '.trim((string) ($values[$field['key']] ?? '-')))
            ->implode('; ');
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
            // Audiometri: nakes cukup mengunggah hasil alat (audiogram); dokter mengisi Auris Dextra & Sinistra.
            McuStation::Audiometry => [],
            McuStation::Treadmill => [
                ['key' => 'protocol', 'label' => 'Protokol', 'type' => 'select', 'options' => ['Bruce', 'Modified Bruce'], 'required' => false],
                $number('duration', 'Durasi', 'menit'),
                $number('max_hr', 'Denyut jantung maksimal', 'bpm'),
                $number('mets', 'METs', 'METs'),
            ],
            McuStation::Eye => [
                // L3: klinik hanya memeriksa visus jauh (buta warna/Ishihara oleh dokter). Format sama dengan
                // sub-bagian "Visus jauh" di form dokter: kacamata Tidak/Ya + nilai Snellen kanan & kiri.
                // Tipe "choice" = tombol besar yang tinggal disentuh (dipakai dari HP).
                ['key' => 'glasses', 'label' => 'Memakai kacamata', 'type' => 'choice', 'options' => ['Tidak', 'Ya'], 'required' => true, 'group' => 'Visus jauh'],
                ['key' => 'far_right', 'label' => 'Mata kanan (tanpa kacamata)', 'type' => 'choice', 'options' => self::SNELLEN, 'required' => true, 'group' => 'Visus jauh'],
                ['key' => 'far_left', 'label' => 'Mata kiri (tanpa kacamata)', 'type' => 'choice', 'options' => self::SNELLEN, 'required' => true, 'group' => 'Visus jauh'],
                ['key' => 'far_right_corrected', 'label' => 'Mata kanan (dengan kacamata)', 'type' => 'choice', 'options' => self::SNELLEN, 'required' => false, 'group' => 'Visus jauh', 'showWhen' => ['glasses', 'Ya']],
                ['key' => 'far_left_corrected', 'label' => 'Mata kiri (dengan kacamata)', 'type' => 'choice', 'options' => self::SNELLEN, 'required' => false, 'group' => 'Visus jauh', 'showWhen' => ['glasses', 'Ya']],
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
                'measurements.items.*.category' => ['nullable', 'string', 'max:80'],
                'measurements.items.*.value' => ['required', 'string', 'max:60'],
                'measurements.items.*.flag' => ['required', 'in:'.implode(',', array_keys(self::LAB_FLAGS))],
            ];
        }

        $rules = [];

        foreach ($this->fields($station) as $field) {
            $rules["measurements.{$field['key']}"] = [
                $field['required'] ? 'required' : 'nullable',
                ...($field['type'] === 'number' ? ['numeric', 'min:-20', 'max:999'] : []),
                ...(in_array($field['type'], ['select', 'choice'], true) ? ['in:'.implode(',', $field['options'])] : []),
            ];
        }

        return $rules;
    }

    /**
     * Kelompok item lab untuk form & laporan, urut seperti formulir lama klinik.
     * Kata kunci dicocokkan ke nama item bila kategori backend kosong atau hanya "Laboratorium".
     */
    public const LAB_CATEGORIES = [
        'Hematologi' => ['leukosit', 'neutrofil', 'lymfosit', 'limfosit', 'monosit', 'eosinofil', 'basofil', 'eritrosit', 'hemoglobin', 'hematokrit', 'mcv', 'mch', 'trombosit', 'rdw', 'led', 'esr', 'laju endap'],
        'Kimia' => ['sgot', 'sgpt', 'ast', 'alt', 'alkali', 'gamma', 'ggt', 'glukosa', 'gula', 'kolesterol', 'ldl', 'hdl', 'trigliserida', 'ureum', 'bun', 'kreatinin', 'asam urat', 'gfr', 'bilirubin', 'albumin', 'protein total', 'hba1c'],
        'Golongan Darah' => ['golongan darah', 'rhesus'],
        'Imunoserologi' => ['hbsag', 'anti hbs', 'anti-hbs', 'hiv', 'vdrl', 'tpha', 'widal', 'hcv', 'malaria', 'tes kehamilan', 'hcg'],
        'Urine' => ['urin', 'berat jenis', 'ph', 'reduksi', 'keton', 'nitrit', 'urobilin', 'sedimen', 'silinder', 'kristal', 'epitel', 'bakteri'],
        'NAPZA' => ['napza', 'narkoba', 'amphetamin', 'amfetamin', 'metamfetamin', 'morfin', 'thc', 'marijuana', 'benzo', 'kokain', 'opiat', 'ekstasi', 'mdma'],
    ];

    /**
     * Lengkapi kelompok item lab yang tersimpan tanpa kategori (hasil lama).
     *
     * @param  array<string, mixed>  $measurements
     * @return array<string, mixed>
     */
    public static function withLabCategories(array $measurements): array
    {
        if (! isset($measurements['items']) || ! is_array($measurements['items'])) {
            return $measurements;
        }

        $measurements['items'] = array_map(fn ($item) => is_array($item)
            ? [...$item, 'category' => self::labCategory((string) ($item['name'] ?? ''), $item['category'] ?? null)]
            : $item, $measurements['items']);

        return $measurements;
    }

    /**
     * Nama kelompok satu item lab: kategori backend bila spesifik, selain itu ditebak dari nama item.
     */
    public static function labCategory(string $name, ?string $category = null): string
    {
        $category = trim((string) $category);

        if ($category !== '' && ! preg_match('/^(lab|laboratorium|penunjang)/i', $category)) {
            return $category;
        }

        $lower = mb_strtolower($name);

        // NAPZA & Urine dicek dulu: "Leukosit urin" termasuk Urine, bukan Hematologi.
        $ordered = array_merge(array_intersect_key(self::LAB_CATEGORIES, array_flip(['NAPZA', 'Urine'])), self::LAB_CATEGORIES);

        foreach ($ordered as $group => $keywords) {
            foreach ($keywords as $keyword) {
                if (preg_match('/(^|[^a-z])'.preg_quote($keyword, '/').'/', $lower)) {
                    return $group;
                }
            }
        }

        return 'Lainnya';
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
                fn (array $item) => array_intersect_key($item, array_flip(['name', 'unit', 'reference', 'category', 'value', 'flag'])),
                $measurements['items'] ?? [],
            ))];
        }

        $fields = $this->fields($station);
        $keys = array_column($fields, 'key');

        // Kolom bersyarat (mis. visus dengan kacamata) dibuang bila syaratnya tidak terpenuhi.
        foreach ($fields as $field) {
            if (isset($field['showWhen']) && ($measurements[$field['showWhen'][0]] ?? null) !== $field['showWhen'][1]) {
                unset($measurements[$field['key']]);
            }
        }

        return array_filter(
            array_intersect_key($measurements, array_flip($keys)),
            fn ($value) => $value !== null && $value !== '',
        );
    }

    /**
     * Penanda hasil dari isian petugas unit yang tidak dibaca dokter (Visus, Laboratorium).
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
                'Visus jauh OD %s, OS %s; %s',
                $this->bestAcuity($measurements, 'right'),
                $this->bestAcuity($measurements, 'left'),
                ($measurements['glasses'] ?? null) === 'Ya' ? 'berkacamata' : 'tanpa kacamata',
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

        return $isAcuityLow ? ResultFlag::Attention : ResultFlag::Normal;
    }

    /**
     * Hasil stasiun Visus dalam bentuk jawaban form Pemeriksaan Fisik dokter (bagian Mata),
     * agar isian visus otomatis masuk ke halaman pemeriksaan Poli MCU.
     *
     * @param  array<string, mixed>  $measurements
     * @return array<string, array<string, string|null>> kunci item form, contoh "mata.visus_jauh"
     */
    public function visusAnswers(array $measurements): array
    {
        $isFarLow = collect(['right', 'left'])->contains(
            fn (string $eye) => array_search($this->bestAcuity($measurements, $eye), self::SNELLEN, true) > self::SNELLEN_LIMIT,
        );

        return array_filter([
            'mata.visus_jauh' => isset($measurements['far_right']) || isset($measurements['far_left']) ? [
                'value' => $isFarLow ? 'Kelainan' : 'Normal',
                'side' => null,
                'note' => null,
                'right' => $this->bestAcuity($measurements, 'right'),
                'left' => $this->bestAcuity($measurements, 'left'),
                // Format sama dengan form dokter: Tidak / Ya.
                'glasses' => in_array($measurements['glasses'] ?? null, ['Tidak', 'Ya'], true) ? $measurements['glasses'] : null,
            ] : null,
        ]);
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
