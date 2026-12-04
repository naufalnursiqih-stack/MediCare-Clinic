<?php

namespace App\Services\Mcu;

use App\Models\McuExamination;
use App\Models\PatientVisit;

/**
 * Antropometri & tanda vital yang diukur Front Office saat registrasi peserta MCU.
 * Hasilnya disimpan di `mcu_examinations` dan dibaca (tanpa diubah) oleh Poli MCU.
 */
class Anthropometry
{
    public const FIELDS = ['height_cm', 'weight_kg', 'waist_cm', 'systolic', 'diastolic', 'pulse', 'respiration', 'temperature'];

    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'height_cm' => ['required', 'numeric', 'between:100,230'],
            'weight_kg' => ['required', 'numeric', 'between:25,250'],
            'waist_cm' => ['nullable', 'numeric', 'between:40,200'],
            'systolic' => ['required', 'integer', 'between:60,260'],
            'diastolic' => ['required', 'integer', 'between:30,160'],
            'pulse' => ['nullable', 'integer', 'between:30,220'],
            'respiration' => ['nullable', 'integer', 'between:5,60'],
            'temperature' => ['nullable', 'numeric', 'between:33,43'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'height_cm.required' => 'Tinggi badan wajib diisi.',
            'weight_kg.required' => 'Berat badan wajib diisi.',
            'systolic.required' => 'Tekanan darah sistolik wajib diisi.',
            'diastolic.required' => 'Tekanan darah diastolik wajib diisi.',
        ];
    }

    /**
     * @param  array<string, mixed>  $measurements
     */
    public function record(PatientVisit $visit, array $measurements, ?string $staffName): McuExamination
    {
        return $visit->examination()->updateOrCreate([], [
            ...array_intersect_key($measurements, array_flip(self::FIELDS)),
            'measured_by' => $staffName,
            'measured_at' => now(),
        ]);
    }

    /**
     * Hasil ukur yang sudah lengkap (baca saja), atau null bila Front Office belum mengukur.
     *
     * @return array<string, mixed>|null
     */
    public static function summaryOf(?McuExamination $examination): ?array
    {
        if (! $examination?->hasMeasurements()) {
            return null;
        }

        return collect(self::FIELDS)->mapWithKeys(fn (string $field) => [$field => $examination->{$field}])->all();
    }

    /**
     * Isian awal form: hasil yang sudah tersimpan, atau tinggi badan dari MCU sebelumnya (dicocokkan lewat NIK).
     *
     * @return array<string, mixed>
     */
    public function formData(?PatientVisit $visit, ?string $nik): array
    {
        $saved = $visit?->examination;
        $previousHeight = $saved?->height_cm === null ? $this->previousHeight($nik, $visit?->id) : null;

        return [
            ...collect(self::FIELDS)->mapWithKeys(fn (string $field) => [$field => $saved?->{$field} ?? ''])->all(),
            'height_cm' => $saved?->height_cm ?? $previousHeight ?? '',
            'heightFromPrevious' => $previousHeight !== null,
        ];
    }

    private function previousHeight(?string $nik, ?string $exceptVisitId): ?string
    {
        if (! $nik) {
            return null;
        }

        return McuExamination::query()
            ->whereNotNull('height_cm')
            ->whereHas('visit', fn ($query) => $query->where('nik', $nik)->when($exceptVisitId, fn ($query) => $query->whereKeyNot($exceptVisitId)))
            ->latest('updated_at')
            ->value('height_cm');
    }
}
