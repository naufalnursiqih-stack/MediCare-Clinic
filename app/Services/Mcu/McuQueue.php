<?php

namespace App\Services\Mcu;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Enums\VisitPurpose;
use App\Models\PatientVisit;
use App\Models\VisitStation;
use Illuminate\Database\Eloquent\Collection;

/**
 * Kelompok peserta MCU hari ini menurut posisinya di alur pemeriksaan.
 */
class McuQueue
{
    /**
     * @return Collection<int, PatientVisit>
     */
    public function today(): Collection
    {
        return PatientVisit::query()
            ->queuedToday()
            ->where('purpose', VisitPurpose::Mcu)
            ->with(['stations', 'fitToWork'])
            ->orderBy('queue_sequence')
            ->get();
    }

    /**
     * Belum selesai di Poli MCU. Yang sedang diperiksa ditaruh paling atas.
     *
     * @param  Collection<int, PatientVisit>  $visits
     * @return Collection<int, PatientVisit>
     */
    public function awaitingPhysical(Collection $visits): Collection
    {
        return $visits
            ->filter(fn (PatientVisit $visit) => ($this->physical($visit)?->status ?? StationStatus::Done) !== StationStatus::Done)
            ->sortBy(fn (PatientVisit $visit) => $this->physical($visit)?->status === StationStatus::InProgress ? 0 : 1)
            ->values();
    }

    /**
     * Sudah selesai fisik, masih ada stasiun penunjang yang belum selesai.
     *
     * @param  Collection<int, PatientVisit>  $visits
     * @return Collection<int, PatientVisit>
     */
    public function inSupportingStations(Collection $visits): Collection
    {
        return $visits
            ->filter(fn (PatientVisit $visit) => $this->physical($visit)?->status === StationStatus::Done && ! $visit->allStationsDone())
            ->values();
    }

    /**
     * Semua stasiun selesai, keputusan Fit to Work belum dibuat.
     *
     * @param  Collection<int, PatientVisit>  $visits
     * @return Collection<int, PatientVisit>
     */
    public function readyForResume(Collection $visits): Collection
    {
        return $visits->filter(fn (PatientVisit $visit) => $visit->allStationsDone() && $visit->fitToWork === null)->values();
    }

    private function physical(PatientVisit $visit): ?VisitStation
    {
        return $visit->stations->firstWhere('station', McuStation::Physical);
    }
}
