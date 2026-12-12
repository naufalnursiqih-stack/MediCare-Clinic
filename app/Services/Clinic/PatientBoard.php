<?php

namespace App\Services\Clinic;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Models\ControlSchedule;
use App\Models\PatientVisit;
use App\Models\VisitStation;

/**
 * Papan beranda semua role: antrean pasien hari ini, daftar kontrol pasien, dan pengingat kontrol besok.
 */
class PatientBoard
{
    /** Rentang daftar kontrol yang ditampilkan (hari ke belakang / ke depan). */
    private const CONTROL_DAYS_BACK = 14;

    private const CONTROL_DAYS_AHEAD = 60;

    /** Pilihan poli tujuan kontrol. */
    public const CONTROL_POLIS = ['Poli Umum', 'Poli Penyakit Dalam', 'Poli Jantung', 'Poli THT', 'Poli Mata', 'Poli Gigi', 'Poli Paru'];

    /**
     * Untuk petugas unit penunjang ($unitStations terisi), antrean hanya memuat pasien MCU yang paketnya
     * mencakup unit tersebut, beserta status stasiun di unit itu.
     *
     * @param  array<int, McuStation>  $unitStations
     * @return array{queue: array<int, array<string, mixed>>, controls: array<int, array<string, mixed>>, polis: array<int, string>}
     */
    public function toArray(array $unitStations = []): array
    {
        return [
            'queue' => $this->queue($unitStations),
            'controls' => $this->controls(),
            'polis' => self::CONTROL_POLIS,
        ];
    }

    /**
     * Pasien hari ini yang sudah masuk antrean klinik, urut jenis lalu nomor antrean.
     *
     * @param  array<int, McuStation>  $unitStations
     * @return array<int, array<string, mixed>>
     */
    private function queue(array $unitStations): array
    {
        $unitCodes = array_map(fn (McuStation $station) => $station->value, $unitStations);

        return PatientVisit::query()
            ->with(['stations', 'examination'])
            ->queuedToday()
            ->when($unitCodes !== [], fn ($query) => $query->whereHas('stations', fn ($stations) => $stations->whereIn('station', $unitCodes)))
            ->orderBy('purpose')
            ->orderBy('queue_sequence')
            ->get()
            ->map(fn (PatientVisit $visit) => [
                'id' => $visit->id,
                'queueNumber' => $visit->queue_number,
                'purpose' => $visit->purpose->value,
                'patientName' => $visit->patient_name,
                'medicalRecordNumber' => $visit->medical_record_number,
                'companyName' => $visit->company_name,
                'service' => $visit->isMcu() ? $visit->mcu_package_name : ($visit->complaint ?: $visit->purpose->label()),
                'unit' => $this->unitOf($visit),
                'status' => $visit->status->value,
                'statusLabel' => $visit->status->label(),
                'registeredAt' => $visit->registered_at?->toIso8601String(),
                'hasMeasurements' => (bool) $visit->examination?->hasMeasurements(),
                // Stasiun tempat pasien sedang diperiksa / dipanggil; unit lain belum bisa memanggilnya.
                'busyAt' => $this->busyLabel($visit),
                'unitStations' => $visit->stations
                    ->filter(fn (VisitStation $station) => in_array($station->station, $unitStations, true))
                    ->map(fn (VisitStation $station) => [
                        'id' => $station->id,
                        'code' => $station->station->value,
                        'short' => $station->station->shortLabel(),
                        'status' => $station->status->value,
                    ])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    private function busyLabel(PatientVisit $visit): ?string
    {
        $busy = $visit->stations->first(fn (VisitStation $station) => $station->status === StationStatus::InProgress)
            ?? $visit->stations->first(fn (VisitStation $station) => $station->status === StationStatus::Called);

        if ($busy === null) {
            return null;
        }

        return ($busy->status === StationStatus::Called ? 'Dipanggil ke ' : 'Sedang di ').$busy->station->label();
    }

    /**
     * Unit/poli tempat pasien berada: stasiun MCU yang sedang/akan dikunjungi, atau poli tujuan.
     */
    private function unitOf(PatientVisit $visit): string
    {
        if (! $visit->isMcu()) {
            return $visit->destination_poli ?? 'Poli Umum';
        }

        $station = $visit->stations->first(fn (VisitStation $station) => in_array($station->status, [StationStatus::InProgress, StationStatus::Called], true))
            ?? $visit->stations->first(fn (VisitStation $station) => $station->status === StationStatus::Waiting);

        return $station?->station->label() ?? 'Poli MCU';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function controls(): array
    {
        return ControlSchedule::query()
            ->with('visit')
            ->whereBetween('control_date', [today()->subDays(self::CONTROL_DAYS_BACK)->toDateString(), today()->addDays(self::CONTROL_DAYS_AHEAD)->toDateString()])
            ->orderBy('control_date')
            ->orderBy('id')
            ->get()
            ->map(fn (ControlSchedule $schedule) => [
                'id' => $schedule->id,
                'patientName' => $schedule->patient_name,
                'medicalRecordNumber' => $schedule->medical_record_number,
                'phone' => $schedule->phone,
                'poli' => $schedule->poli,
                'date' => $schedule->control_date->toDateString(),
                'reason' => $schedule->reason,
                'source' => $schedule->source,
                'status' => $schedule->status(),
                'queueNumber' => $schedule->visit?->queue_number,
                'visitId' => $schedule->patient_visit_id,
            ])
            ->values()
            ->all();
    }

    /**
     * Snapshot data pasien dari kunjungan terakhirnya, untuk jadwal kontrol & kunjungan Kontrol.
     *
     * @return array<string, mixed>|null
     */
    public static function latestPatientSnapshot(int $patientId): ?array
    {
        $visit = PatientVisit::query()->where('patient_id', $patientId)->latest('visit_date')->latest('created_at')->first();

        return $visit?->only([
            'patient_id', 'patient_name', 'medical_record_number', 'nik', 'gender', 'birth_date', 'phone',
            'company_id', 'company_name', 'job_position', 'work_area',
        ]);
    }
}
