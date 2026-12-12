<?php

namespace App\Services\Mcu;

use App\Enums\McuStation;
use App\Enums\McuType;
use App\Enums\StationStatus;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\ClinicSetting;
use App\Models\McuPackageAddon;
use App\Models\PatientVisit;
use App\Services\Clinic\VisitConsents;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mendaftarkan kunjungan ke antrean klinik (Front Office).
 *
 * - MCU: nomor antrean M-, paket MCU + harga kontrak, tambahan treadmill, antropometri, dan rute stasiun.
 * - Pelayanan Umum: nomor antrean U-, keluhan, tarif konsultasi, antropometri, lalu diarahkan ke Poli Umum.
 *
 * @phpstan-type VisitData array{purpose?: string|null, complaint?: string|null, mcu_type?: string|null, mcu_package_id?: int|string|null, work_area?: string|null, include_treadmill?: bool|null, measurements?: array<string, mixed>|null, measured_by?: string|null, examination_ids?: array<int, int>|null, examination_tree?: array<int, array<string, mixed>>, custom_price?: float|int|string|null, price_change_reason?: string|null}
 */
class VisitRegistrar
{
    public function __construct(
        private readonly McuPackageCatalog $packages,
        private readonly Anthropometry $anthropometry,
    ) {}

    /**
     * Treadmill otomatis dicentang untuk peserta berumur 40 tahun ke atas (lihat config/clinic.php).
     */
    public static function suggestsTreadmill(Carbon|string|null $birthDate): bool
    {
        if ($birthDate === null || $birthDate === '') {
            return false;
        }

        return Carbon::parse($birthDate)->age >= (int) config('clinic.treadmill_min_age');
    }

    /**
     * Kunjungan baru dari meja pendaftaran atau check-in rombongan.
     *
     * @param  array<string, mixed>  $snapshot  data pasien (lihat PatientSnapshot)
     * @param  VisitData  $data
     */
    public function register(array $snapshot, array $data, string $source): PatientVisit
    {
        return DB::transaction(function () use ($snapshot, $data, $source) {
            $this->guardAgainstDoubleSubmit($snapshot['patient_id'] ?? null, (bool) ($snapshot['is_self_pay'] ?? false), $data);

            $visit = new PatientVisit([
                ...$snapshot,
                'source' => $source,
                'visit_date' => today(),
                'status' => VisitStatus::Waiting,
            ]);

            return $this->complete($visit, $data);
        });
    }

    /**
     * Tombol Simpan yang tertekan dua kali (jaringan lambat) tidak boleh membuat dua kunjungan.
     * Pendaftaran yang memang berbeda (paket lain, atau paket pribadi bayar sendiri) tetap bisa.
     *
     * @param  VisitData  $data
     */
    private function guardAgainstDoubleSubmit(mixed $patientId, bool $isSelfPay, array $data): void
    {
        if ($patientId === null) {
            return;
        }

        $isDuplicate = PatientVisit::query()
            ->where('patient_id', (int) $patientId)
            ->whereDate('visit_date', today())
            ->where('purpose', (string) ($data['purpose'] ?? VisitPurpose::Mcu->value))
            ->when(! empty($data['mcu_package_id']), fn ($query) => $query->where('mcu_package_id', (int) $data['mcu_package_id']))
            ->when($isSelfPay, fn ($query) => $query->where('is_self_pay', true), fn ($query) => $query->where(fn ($inner) => $inner->whereNull('is_self_pay')->orWhere('is_self_pay', false)))
            ->where('created_at', '>=', now()->subSeconds(15))
            ->lockForUpdate()
            ->exists();

        if ($isDuplicate) {
            throw ValidationException::withMessages(['patient_id' => 'Pendaftaran yang sama baru saja disimpan. Periksa daftar antrean sebelum mendaftar ulang.']);
        }
    }

    /**
     * Verifikasi kunjungan dari portal pasien yang sudah mengisi persetujuan:
     * Front Office melengkapi paket & antropometri, lalu pasien masuk antrean stasiun.
     *
     * @param  VisitData  $data
     */
    public function verifyPortalVisit(PatientVisit $visit, array $data): PatientVisit
    {
        if ($visit->status !== VisitStatus::WaitingRegistration) {
            throw ValidationException::withMessages(['visit' => 'Kunjungan ini sudah diverifikasi atau belum mengisi persetujuan.']);
        }

        return DB::transaction(function () use ($visit, $data) {
            $visit->status = VisitStatus::Waiting;

            return $this->complete($visit, $data);
        });
    }

    /**
     * @param  VisitData  $data
     */
    private function complete(PatientVisit $visit, array $data): PatientVisit
    {
        $purpose = VisitPurpose::tryFrom((string) ($data['purpose'] ?? '')) ?? $visit->purpose ?? VisitPurpose::Mcu;

        if ($purpose === VisitPurpose::General) {
            return $this->completeGeneral($visit, $data);
        }

        $this->applyPackage($visit, $data);

        // FO-4: isi pemeriksaan kunjungan ini (paket, atau centang yang disesuaikan FO) disalin ke kunjungan.
        $list = $this->packages->visitExaminationList(
            (int) $visit->mcu_package_id,
            isset($data['examination_ids']) && is_array($data['examination_ids']) ? $data['examination_ids'] : null,
            $visit->gender,
            $data['examination_tree'] ?? [],
        );
        $visit->examinations = $list['examinations'];
        $visit->examination_changes = $list['changes'];
        $stations = $this->packages->stationsForExaminations($list['examinations'], (int) $visit->mcu_package_id);
        $this->applyCustomPrice($visit, $data);
        $addonPrices = McuPackageAddon::pricesFor((int) $visit->mcu_package_id);
        $this->applyTreadmill($visit, $data['include_treadmill'] ?? null, $stations, $addonPrices['treadmill']);
        // Visus bagian dari isi paket (tanpa biaya tambahan); stasiunnya sudah ada di rute paket.
        $visit->includes_visus = in_array(McuStation::Eye, $stations, true);
        $visit->visus_price = null;

        $visit->arrived_at ??= now();
        $visit->assignQueueNumber();
        $visit->save();
        $this->createStations($visit, $stations);
        // FO-2: consent yang sudah ditandatangani (portal) diteruskan ke resume sesuai isi pemeriksaan.
        app(VisitConsents::class)->applyForwardingDefaults($visit);

        if (! empty($data['measurements'])) {
            $this->anthropometry->record($visit, $data['measurements'], $data['measured_by'] ?? null);
        }

        return $visit;
    }

    /**
     * Pelayanan Umum: tanpa paket & stasiun MCU, pasien langsung menuju dokter Poli Umum.
     *
     * @param  VisitData  $data
     */
    private function completeGeneral(PatientVisit $visit, array $data): PatientVisit
    {
        $visit->purpose = VisitPurpose::General;
        $visit->destination_poli = 'Poli Umum';
        $visit->registered_at = now();
        $visit->complaint = $data['complaint'] ?? $visit->complaint;
        $visit->consultation_fee = (string) ClinicSetting::consultationFee();
        $visit->fill([
            'mcu_type' => null,
            'mcu_package_id' => null,
            'mcu_package_name' => null,
            'package_price' => null,
            'includes_treadmill' => false,
            'treadmill_price' => null,
            'includes_visus' => false,
            'visus_price' => null,
        ]);

        $visit->arrived_at ??= now();
        $visit->assignQueueNumber();
        $visit->save();
        $visit->stations()->delete();

        if (! empty($data['measurements'])) {
            $this->anthropometry->record($visit, $data['measurements'], $data['measured_by'] ?? null);
        }

        return $visit;
    }

    /**
     * @param  VisitData  $data
     */
    private function applyPackage(PatientVisit $visit, array $data): void
    {
        // Karyawan yang membayar sendiri memakai harga umum, bukan harga kontrak perusahaan.
        $package = $this->packages->find((int) ($data['mcu_package_id'] ?? 0), $visit->is_self_pay ? null : $visit->company_id);

        if ($package === null) {
            throw ValidationException::withMessages(['mcu_package_id' => 'Paket MCU tidak ditemukan atau tidak aktif.']);
        }

        $visit->purpose = VisitPurpose::Mcu;
        $visit->destination_poli = 'Poli MCU';
        $visit->registered_at = now();
        $visit->work_area = $data['work_area'] ?? $visit->work_area ?? 'SURFACE';
        $visit->mcu_type = McuType::from($data['mcu_type'] ?? McuType::Annual->value);
        $visit->mcu_package_id = $package['id'];
        $visit->mcu_package_name = $package['name'];
        $visit->package_price = (string) $package['price'];
    }

    /**
     * FO-4: harga paket untuk kunjungan ini bisa diubah manual oleh FO (persetujuan manajemen lisan).
     * Alasan wajib dan tampil di invoice; harga paket asli tetap tersimpan.
     *
     * @param  VisitData  $data
     */
    private function applyCustomPrice(PatientVisit $visit, array $data): void
    {
        $custom = $data['custom_price'] ?? null;

        if ($custom === null || $custom === '' || (float) $custom === (float) $visit->package_price) {
            $visit->original_package_price = null;
            $visit->price_change_reason = null;

            return;
        }

        if (blank($data['price_change_reason'] ?? null)) {
            throw ValidationException::withMessages(['price_change_reason' => 'Isi alasan perubahan harga (tampil di invoice).']);
        }

        $visit->original_package_price = $visit->package_price;
        $visit->package_price = (string) $custom;
        $visit->price_change_reason = trim((string) $data['price_change_reason']);
    }

    /**
     * Tambahan treadmill: bila tidak dipilih petugas, mengikuti umur peserta.
     * Harga mengikuti pengaturan paket; paket yang tidak menyediakan treadmill tidak bisa ditambah.
     * Paket yang sudah berisi treadmill tidak dikenai biaya tambahan.
     *
     * @param  array<int, McuStation>  $stations
     */
    private function applyTreadmill(PatientVisit $visit, ?bool $include, array $stations, ?float $price): void
    {
        $includedInPackage = in_array(McuStation::Treadmill, $stations, true);
        $isAdded = ! $includedInPackage && $price !== null && ($include ?? self::suggestsTreadmill($visit->birth_date));

        $visit->includes_treadmill = $includedInPackage || $isAdded;
        $visit->treadmill_price = $isAdded ? (string) $price : null;
    }

    /**
     * @param  array<int, McuStation>  $stations  stasiun dari isi paket
     */
    private function createStations(PatientVisit $visit, array $stations): void
    {
        $visit->stations()->delete();

        if ($visit->includes_treadmill && ! in_array(McuStation::Treadmill, $stations, true)) {
            $stations[] = McuStation::Treadmill;
        }

        // Urutan rute mengikuti urutan case McuStation.
        $ordered = array_values(array_filter(McuStation::cases(), fn (McuStation $station) => in_array($station, $stations, true)));

        foreach ($ordered as $index => $station) {
            $visit->stations()->create([
                'station' => $station,
                'sequence' => $index + 1,
                'status' => StationStatus::Waiting,
            ]);
        }
    }
}
