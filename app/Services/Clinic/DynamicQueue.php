<?php

namespace App\Services\Clinic;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\PatientVisit;
use App\Models\VisitStation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Antrean dinamis per unit (keputusan diskusi A3/A4).
 *
 * Setiap unit punya antrean sendiri. "Panggil berikutnya" memilih pasien yang:
 *  1. masih butuh unit ini,
 *  2. sedang tidak dipanggil/diperiksa di unit lain,
 *  3. sudah diambil sampel lab (Lab selalu di awal, bersama tanda vital),
 *  4. tidak sedang jeda pemulihan setelah treadmill,
 *  5. tidak sedang didahulukan ke treadmill (treadmill diprioritaskan begitu alat kosong),
 * lalu yang datang paling awal. Pasien yang tidak hadir saat dipanggil pindah ke akhir antrean unit itu.
 * Resume dokter selalu terakhir (lihat McuQueue::readyForResume).
 */
class DynamicQueue
{
    public const PLAN_FOLLOW_UP = 'SUSULAN';

    public const PLAN_REFERRAL = 'RUJUKAN';

    public const PLAN_NONE = 'TIDAK_ADA';

    public const PLANS = [self::PLAN_FOLLOW_UP, self::PLAN_REFERRAL, self::PLAN_NONE];

    /**
     * Panggilan yang lewat masa cadangan dilepas: pasien kembali menunggu di akhir antrean unit itu.
     */
    public function releaseExpiredCalls(): int
    {
        return VisitStation::query()
            ->where('status', StationStatus::Called)
            ->where('called_at', '<', now()->subMinutes($this->reserveMinutes()))
            ->update(['status' => StationStatus::Waiting, 'called_at' => null, 'requeued_at' => now()]);
    }

    /**
     * Semua stasiun pasien MCU hari ini (beserta kunjungan & stasiun lainnya) untuk perhitungan antrean.
     *
     * @return Collection<int, VisitStation>
     */
    public function todayStations(): Collection
    {
        return VisitStation::query()
            ->whereHas('visit', fn ($query) => $query
                ->whereDate('visit_date', today())
                ->where('purpose', VisitPurpose::Mcu)
                ->whereIn('status', VisitStatus::queued()))
            ->with(['visit.stations', 'visit.examination'])
            ->get();
    }

    /**
     * Antrean menunggu satu unit, urut kedatangan (yang tidak hadir saat dipanggil di belakang).
     *
     * @param  Collection<int, VisitStation>|null  $stations
     * @return Collection<int, VisitStation>
     */
    public function waitingFor(McuStation $type, ?Collection $stations = null): Collection
    {
        return ($stations ?? $this->todayStations())
            ->filter(fn (VisitStation $station) => $station->station === $type && $station->status === StationStatus::Waiting)
            ->sortBy(fn (VisitStation $station) => $this->orderKey($station))
            ->values();
    }

    /**
     * Alasan pasien belum bisa dipanggil ke stasiun ini, atau null bila bisa.
     *
     * @param  Collection<int, VisitStation>|null  $todayStations  untuk aturan prioritas treadmill
     */
    public function blockReason(VisitStation $station, ?Collection $todayStations = null, bool $withTreadmillPriority = true): ?string
    {
        $visit = $station->visit;

        // Didaftarkan tanpa tanda vital: stasiun menunggu sampai tanda vital & persetujuan selesai di FO.
        if ($visit->intake_pending) {
            return 'Menunggu tanda vital & persetujuan';
        }

        $others = $visit->stations->reject(fn (VisitStation $other) => $other->id === $station->id);

        $busy = $others->first(fn (VisitStation $other) => $other->status === StationStatus::InProgress
            || ($other->status === StationStatus::Called && $other->called_at?->gt(now()->subMinutes($this->reserveMinutes()))));

        if ($busy !== null) {
            return ($busy->status === StationStatus::Called ? 'Dipanggil ke ' : 'Sedang di ').$busy->station->shortLabel();
        }

        // Pengambilan sampel lab dilakukan di awal, sebelum unit dan poli lain.
        $lab = $others->firstWhere('station', McuStation::Laboratory);

        if ($station->station !== McuStation::Laboratory && $lab !== null && ! $lab->status->isLeftByPatient()) {
            return 'Menunggu pengambilan sampel lab';
        }

        // Jeda pemulihan setelah treadmill.
        $treadmill = $others->firstWhere('station', McuStation::Treadmill);
        $recoveryEnds = $treadmill?->status->isLeftByPatient() ? ($treadmill->submitted_at ?? $treadmill->finished_at)?->copy()->addMinutes($this->recoveryMinutes()) : null;

        if ($recoveryEnds !== null && $recoveryEnds->isFuture()) {
            return 'Jeda pemulihan treadmill · '.max(1, (int) ceil(now()->diffInSeconds($recoveryEnds) / 60)).' menit';
        }

        // Treadmill didahulukan begitu alat kosong: pasien berikutnya treadmill tidak dipanggil unit lain.
        if ($withTreadmillPriority && $station->station !== McuStation::Treadmill && $treadmill?->status === StationStatus::Waiting) {
            $next = $this->nextTreadmillCandidate($todayStations ?? $this->todayStations());

            if ($next !== null && $next->patient_visit_id === $visit->id) {
                return 'Didahulukan ke Treadmill';
            }
        }

        return null;
    }

    /**
     * Pasien yang direkomendasikan untuk dipanggil berikutnya di unit ini.
     */
    public function nextCandidate(McuStation $type): ?VisitStation
    {
        $this->releaseExpiredCalls();
        $stations = $this->todayStations();

        return $this->waitingFor($type, $stations)->first(fn (VisitStation $station) => $this->blockReason($station, $stations) === null);
    }

    /**
     * Panggil pasien ke unit: dicadangkan beberapa menit. Pasien yang sedang dipanggil/diperiksa
     * di unit lain tidak bisa dipanggil; alasan lain (lab, jeda, prioritas treadmill) hanya peringatan
     * agar petugas tetap bisa memilih manual.
     */
    public function call(VisitStation $station, ?string $staffName): void
    {
        DB::transaction(function () use ($station, $staffName) {
            PatientVisit::query()->lockForUpdate()->findOrFail($station->patient_visit_id);
            $station->refresh()->load('visit.stations');

            if ($station->status !== StationStatus::Waiting) {
                throw ValidationException::withMessages(['station' => 'Pasien ini sudah dipanggil atau sudah diperiksa.']);
            }

            $this->ensureIntakeDone($station->visit);

            if ($busy = $station->visit->busyStation($station->id)) {
                throw ValidationException::withMessages(['station' => "{$station->visit->patient_name} sedang di {$busy->station->label()}. Panggil pasien lain dulu."]);
            }

            $station->update(['status' => StationStatus::Called, 'called_at' => now(), 'performed_by' => $staffName]);
        });

        // Pasien juga dipanggil lewat WhatsApp (setelah transaksi, agar gateway lambat tidak menahan kunci).
        app(WhatsAppNotifier::class)->stationCalled($station);
    }

    /**
     * Pasien sudah di unit: pemeriksaan dimulai.
     */
    public function start(VisitStation $station, ?string $staffName): void
    {
        DB::transaction(function () use ($station, $staffName) {
            PatientVisit::query()->lockForUpdate()->findOrFail($station->patient_visit_id);
            $station->refresh();

            if (! in_array($station->status, [StationStatus::Waiting, StationStatus::Called], true)) {
                return;
            }

            $this->ensureIntakeDone($station->visit);

            if ($station->status === StationStatus::Waiting && ($busy = $station->visit->busyStation($station->id))) {
                throw ValidationException::withMessages(['station' => "{$station->visit->patient_name} sedang di {$busy->station->label()}."]);
            }

            $station->assignDocumentNumber();
            $station->fill(['status' => StationStatus::InProgress, 'started_at' => now(), 'performed_by' => $staffName ?? $station->performed_by])->save();
        });
    }

    /**
     * @throws ValidationException
     */
    private function ensureIntakeDone(PatientVisit $visit): void
    {
        if ($visit->intake_pending) {
            throw ValidationException::withMessages(['station' => "{$visit->patient_name} belum menjalani tanda vital & tanda tangan persetujuan di Front Office."]);
        }
    }

    /**
     * Pasien tidak datang saat dipanggil: kembali menunggu, pindah ke akhir antrean unit ini.
     */
    public function skip(VisitStation $station): void
    {
        if ($station->status !== StationStatus::Called) {
            return;
        }

        $station->update(['status' => StationStatus::Waiting, 'called_at' => null, 'requeued_at' => now()]);
    }

    /**
     * Laboratorium: sampel sudah diambil. Pasien langsung boleh dipanggil unit lain;
     * hasil diisi analis belakangan dari daftar "Menunggu input hasil".
     */
    public function takeSample(VisitStation $station, ?string $staffName): void
    {
        DB::transaction(function () use ($station, $staffName) {
            PatientVisit::query()->lockForUpdate()->findOrFail($station->patient_visit_id);
            $station->refresh()->load('visit.stations');

            if ($station->station !== McuStation::Laboratory) {
                throw ValidationException::withMessages(['station' => 'Pengambilan sampel hanya untuk Laboratorium.']);
            }

            if (! in_array($station->status, [StationStatus::Waiting, StationStatus::Called, StationStatus::InProgress], true)) {
                throw ValidationException::withMessages(['station' => 'Sampel pasien ini sudah diambil.']);
            }

            if ($station->status === StationStatus::Waiting && ($busy = $station->visit->busyStation($station->id))) {
                throw ValidationException::withMessages(['station' => "{$station->visit->patient_name} sedang di {$busy->station->label()}."]);
            }

            $station->assignDocumentNumber();
            $station->fill([
                'status' => StationStatus::SampleTaken,
                'sample_taken_at' => now(),
                'started_at' => $station->started_at ?? now(),
                'called_at' => null,
                'performed_by' => $staffName ?? $station->performed_by,
            ])->save();
        });
    }

    /**
     * Pemeriksaan ada di paket tetapi tidak bisa dikerjakan hari ini. Tidak menahan resume;
     * bila direncanakan susulan/rujukan, laporan berstatus draft sampai hasil masuk.
     */
    public function markNotPerformed(VisitStation $station, string $reason, string $plan, ?string $staffName): void
    {
        abort_if($station->visit->fitToWork()->exists(), 403, 'Kesimpulan sudah terbit; gunakan revisi.');

        $station->update([
            'status' => StationStatus::NotPerformed,
            'not_performed_reason' => $reason,
            'follow_up_plan' => $plan,
            'result' => 'Tidak dilakukan: '.$reason.match ($plan) {
                self::PLAN_FOLLOW_UP => ' (pemeriksaan susulan)',
                self::PLAN_REFERRAL => ' (dirujuk)',
                default => '',
            },
            'called_at' => null,
            'recorded_by' => $staffName,
            'finished_at' => now(),
        ]);

        app(WhatsAppNotifier::class)->followUpPlanned($station, $plan);
    }

    /**
     * Peringatan tekanan darah saat petugas treadmill memanggil pasien.
     */
    public function treadmillAlert(PatientVisit $visit): ?string
    {
        $examination = $visit->examination;

        if ($examination === null || $examination->systolic === null) {
            return null;
        }

        $isHigh = $examination->systolic >= (int) config('clinic.treadmill_alert_systolic')
            || ($examination->diastolic ?? 0) >= (int) config('clinic.treadmill_alert_diastolic');

        return $isHigh ? "Tekanan darah {$examination->systolic}/{$examination->diastolic} mmHg. Konsultasikan ke dokter sebelum treadmill." : null;
    }

    /**
     * Perkiraan waktu tunggu (menit) untuk unit: antrean di depan × lama pemeriksaan unit.
     */
    public function estimatedWaitMinutes(McuStation $type, int $position): int
    {
        $minutes = (int) (config('clinic.duration_minutes')[$type->value] ?? 5);

        return max(0, $position) * $minutes;
    }

    /**
     * Urutan antrean: urut kedatangan (nomor antrean); yang tidak hadir saat dipanggil di belakang.
     */
    public function orderKey(VisitStation $station): string
    {
        return $station->requeued_at !== null
            ? '1-'.$station->requeued_at->format('YmdHis')
            : '0-'.str_pad((string) ($station->visit->queue_sequence ?? 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * @param  Collection<int, VisitStation>  $stations
     */
    private function nextTreadmillCandidate(Collection $stations): ?VisitStation
    {
        $treadmillBusy = $stations->contains(fn (VisitStation $station) => $station->station === McuStation::Treadmill
            && in_array($station->status, [StationStatus::Called, StationStatus::InProgress], true));

        if ($treadmillBusy) {
            return null;
        }

        return $this->waitingFor(McuStation::Treadmill, $stations)
            ->first(fn (VisitStation $station) => $this->blockReason($station, $stations, withTreadmillPriority: false) === null);
    }

    private function reserveMinutes(): int
    {
        return (int) config('clinic.call_reserve_minutes');
    }

    private function recoveryMinutes(): int
    {
        return (int) config('clinic.treadmill_recovery_minutes');
    }
}
