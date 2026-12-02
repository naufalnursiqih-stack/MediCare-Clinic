<?php

namespace App\Services\Mcu;

use App\Enums\McuType;
use App\Enums\StationStatus;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\PatientVisit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mendaftarkan kunjungan ke antrean klinik (Front Office):
 * nomor antrean, paket MCU + harga kontrak, dan rute stasiun pemeriksaan.
 */
class VisitRegistrar
{
    public function __construct(private readonly McuPackageCatalog $packages) {}

    /**
     * Kunjungan baru dari meja pendaftaran atau check-in rombongan.
     *
     * @param  array<string, mixed>  $snapshot  data pasien (lihat PatientSnapshot)
     * @param  array{purpose: string, mcu_type?: string|null, mcu_package_id?: int|null, destination_poli?: string|null, complaint?: string|null, work_area?: string|null}  $data
     */
    public function register(array $snapshot, array $data, string $source): PatientVisit
    {
        return DB::transaction(function () use ($snapshot, $data, $source) {
            $visit = new PatientVisit([
                ...$snapshot,
                'source' => $source,
                'visit_date' => today(),
                'status' => VisitStatus::Waiting,
            ]);

            $this->applyVisitData($visit, $data);
            $visit->assignQueueNumber();
            $visit->save();
            $this->createStations($visit);

            return $visit;
        });
    }

    /**
     * Verifikasi kunjungan dari portal pasien yang sudah mengisi persetujuan:
     * Front Office melengkapi paket/poli, lalu pasien masuk antrean stasiun.
     *
     * @param  array{purpose: string, mcu_type?: string|null, mcu_package_id?: int|null, destination_poli?: string|null, complaint?: string|null, work_area?: string|null}  $data
     */
    public function verifyPortalVisit(PatientVisit $visit, array $data): PatientVisit
    {
        if ($visit->status !== VisitStatus::WaitingRegistration) {
            throw ValidationException::withMessages(['visit' => 'Kunjungan ini sudah diverifikasi atau belum mengisi persetujuan.']);
        }

        return DB::transaction(function () use ($visit, $data) {
            $visit->status = VisitStatus::Waiting;
            $this->applyVisitData($visit, $data);
            $visit->assignQueueNumber();
            $visit->save();
            $this->createStations($visit);

            return $visit;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyVisitData(PatientVisit $visit, array $data): void
    {
        $purpose = VisitPurpose::from($data['purpose']);

        $visit->purpose = $purpose;
        $visit->registered_at = now();
        $visit->work_area = $data['work_area'] ?? $visit->work_area;
        $visit->complaint = $data['complaint'] ?? null;
        $visit->destination_poli = match ($purpose) {
            VisitPurpose::Mcu => 'Poli MCU',
            VisitPurpose::General => 'Poli Umum',
            VisitPurpose::Control => $data['destination_poli'] ?? 'Poli Umum',
        };

        if ($purpose !== VisitPurpose::Mcu) {
            $visit->mcu_type = null;
            $visit->mcu_package_id = null;
            $visit->mcu_package_name = null;
            $visit->package_price = null;

            return;
        }

        $package = $this->packages->find((int) ($data['mcu_package_id'] ?? 0), $visit->company_id);

        if ($package === null) {
            throw ValidationException::withMessages(['mcu_package_id' => 'Paket MCU tidak ditemukan atau tidak aktif.']);
        }

        $visit->mcu_type = McuType::from($data['mcu_type'] ?? McuType::Annual->value);
        $visit->mcu_package_id = $package['id'];
        $visit->mcu_package_name = $package['name'];
        $visit->package_price = (string) $package['price'];
    }

    private function createStations(PatientVisit $visit): void
    {
        $visit->stations()->delete();

        if (! $visit->isMcu()) {
            return;
        }

        foreach ($this->packages->stationsFor((int) $visit->mcu_package_id) as $index => $station) {
            $visit->stations()->create([
                'station' => $station,
                'sequence' => $index + 1,
                'status' => StationStatus::Waiting,
            ]);
        }
    }
}
