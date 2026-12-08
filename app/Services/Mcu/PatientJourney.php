<?php

namespace App\Services\Mcu;

use App\Enums\StationStatus;
use App\Enums\VisitStatus;
use App\Models\PatientVisit;
use App\Models\VisitStation;

/**
 * Tahapan langkah pasien untuk halaman antrean portal.
 *
 * MCU: pendaftaran → tanda vital → stasiun sesuai paket (urutan bebas) → resume dokter.
 * Pelayanan Umum: pendaftaran → tanda vital → dokter Poli Umum → pembayaran.
 */
class PatientJourney
{
    public const DONE = 'done';

    public const CURRENT = 'current';

    public const UPCOMING = 'upcoming';

    /**
     * @return array<int, array{key: string, label: string, hint: string, state: string}>
     */
    public function stepsFor(PatientVisit $visit): array
    {
        $visit->loadMissing(['stations', 'examination', 'fitToWork']);

        $isRegistered = in_array($visit->status, VisitStatus::queued(), true);
        $hasStarted = in_array($visit->status, [VisitStatus::InProgress, VisitStatus::Done], true);

        $steps = [
            $this->step('registration', 'Pendaftaran di Front Office', 'Petugas memverifikasi data dan memberi nomor antrean', $isRegistered),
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
                $station->station->label(),
                $station->station->unit() === $station->station->label() ? '' : $station->station->unit(),
                // Bagi pasien, pemeriksaan yang tinggal menunggu bacaan dokter sudah selesai.
                in_array($station->status, [StationStatus::Done, StationStatus::AwaitingReading], true),
                $station->status === StationStatus::InProgress,
            ))
            ->values()
            ->all();

        return [
            ...$stations,
            $this->step('resume', 'Resume & Fit to Work', 'Kesimpulan hasil pemeriksaan oleh dokter', $visit->fitToWork !== null || $visit->status === VisitStatus::Done),
        ];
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
