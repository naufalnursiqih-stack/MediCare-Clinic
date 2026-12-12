<?php

namespace App\Services\Mcu;

use App\Enums\StationStatus;
use App\Enums\VisitStatus;
use App\Models\PatientVisit;
use App\Models\VisitStation;

/**
 * Tahapan langkah pasien untuk halaman antrean portal.
 *
 * MCU: tanda vital → stasiun sesuai paket (sama dengan Monitoring Stasiun, urutan bebas).
 *   Resume dan bacaan dokter tidak ditampilkan karena hanya berlaku di lingkup klinik.
 * Pelayanan Umum: tanda vital → dokter Poli Umum → pembayaran.
 */
class PatientJourney
{
    public const DONE = 'done';

    public const CURRENT = 'current';

    public const UPCOMING = 'upcoming';

    /**
     * Nama stasiun untuk pasien (bahasa sehari-hari) dan keterangannya.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const PATIENT_LABELS = [
        'FIS' => ['Dokter Umum', 'Pemeriksaan fisik oleh dokter'],
        'LAB' => ['Pengambilan sampel', 'Darah dan urine di laboratorium'],
        'RAD' => ['Rontgen', 'Foto rontgen dada'],
        'SPR' => ['Spirometri', 'Tes fungsi paru'],
        'AUD' => ['Audiometri', 'Tes pendengaran'],
        'EKG' => ['EKG', 'Rekam jantung'],
        'MTA' => ['Visus', 'Tes ketajaman penglihatan'],
        'TRD' => ['Treadmill', 'Tes jantung dengan treadmill'],
    ];

    /**
     * @return array<int, array{key: string, label: string, hint: string, state: string}>
     */
    public function stepsFor(PatientVisit $visit): array
    {
        $visit->loadMissing(['stations', 'examination', 'fitToWork']);

        $hasStarted = in_array($visit->status, [VisitStatus::InProgress, VisitStatus::Done], true);

        $steps = [
            $this->step('vitals', 'Pengukuran tanda vital', 'Tinggi, berat badan, dan tekanan darah', $hasStarted || (bool) $visit->examination?->hasMeasurements()),
            ...($visit->isGeneral() ? $this->generalSteps($visit) : $this->mcuSteps($visit)),
        ];

        return $this->markNextStep($steps);
    }

    /**
     * @return array<int, array{key: string, label: string, hint: string, state: string}>
     */
    private function mcuSteps(PatientVisit $visit): array
    {
        $stations = $visit->stations
            ->sortBy('sequence')
            ->map(fn (VisitStation $station) => $this->step(
                "station-{$station->station->value}",
                self::PATIENT_LABELS[$station->station->value][0] ?? $station->station->label(),
                self::PATIENT_LABELS[$station->station->value][1] ?? '',
                // Bagi pasien, pemeriksaan yang tinggal menunggu bacaan dokter sudah selesai.
                // Pemeriksaan yang tidak dilakukan (susulan/rujukan) tidak lagi ditunggu hari ini.
                $station->status->isLeftByPatient(),
                in_array($station->status, [StationStatus::InProgress, StationStatus::Called], true),
            ))
            ->values()
            ->all();

        // Stasiun disusun dari paket yang dipilih Front Office; sebelum itu tampil satu baris penanda.
        if ($stations === []) {
            $stations = [$this->step('stations', 'Pemeriksaan sesuai paket MCU', 'Daftar stasiun (lab, rontgen, dll.) muncul setelah petugas Front Office memilih paket Anda', false)];
        }

        return $stations;
    }

    /**
     * MCU selesai bagi pasien: semua stasiun sudah dijalani (hasil yang menunggu bacaan dokter dihitung selesai).
     */
    public function isFinished(PatientVisit $visit): bool
    {
        if ($visit->isGeneral()) {
            return false;
        }

        $visit->loadMissing('stations');

        return $visit->status === VisitStatus::Done
            || ($visit->stations->isNotEmpty() && $visit->stations->every(fn (VisitStation $station) => $station->status->isLeftByPatient()));
    }

    /**
     * @return array<int, array{key: string, label: string, hint: string, state: string}>
     */
    private function generalSteps(PatientVisit $visit): array
    {
        $isExamined = $visit->status === VisitStatus::Done;

        return [
            $this->step('doctor', 'Pemeriksaan dokter Poli Umum', 'Tunggu nomor antrean Anda dipanggil', $isExamined, $visit->status === VisitStatus::InProgress),
            $this->step('payment', 'Pembayaran & obat', 'Selesaikan di Front Office', false, $isExamined),
        ];
    }

    /**
     * @return array{key: string, label: string, hint: string, state: string}
     */
    private function step(string $key, string $label, string $hint, bool $isDone, bool $isCurrent = false): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'hint' => $hint,
            'state' => $isDone ? self::DONE : ($isCurrent ? self::CURRENT : self::UPCOMING),
        ];
    }

    /**
     * Bila tidak ada tahap yang sedang berjalan, tahap pertama yang belum selesai ditandai sebagai tahap sekarang,
     * kecuali stasiun MCU: urutannya bebas (pasien diarahkan ke ruangan yang kosong).
     *
     * @param  array<int, array{key: string, label: string, hint: string, state: string}>  $steps
     * @return array<int, array{key: string, label: string, hint: string, state: string}>
     */
    private function markNextStep(array $steps): array
    {
        if (in_array(self::CURRENT, array_column($steps, 'state'), true)) {
            return $steps;
        }

        foreach ($steps as $index => $step) {
            if ($step['state'] === self::UPCOMING) {
                if (! str_starts_with($step['key'], 'station-')) {
                    $steps[$index]['state'] = self::CURRENT;
                }

                break;
            }
        }

        return $steps;
    }
}
