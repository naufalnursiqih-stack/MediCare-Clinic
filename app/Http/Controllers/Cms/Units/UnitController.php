<?php

namespace App\Http\Controllers\Cms\Units;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Enums\UnitPosition;
use App\Http\Controllers\Controller;
use App\Models\VisitStation;
use App\Services\Mcu\UnitResultForms;
use App\Support\ApiSession;
use App\Support\StaffAccess;

/**
 * Dasar halaman unit penunjang: hak akses per unit & kapan hasil masih boleh diubah.
 */
abstract class UnitController extends Controller
{
    public function __construct(
        protected readonly StaffAccess $staff,
        protected readonly UnitResultForms $forms,
        protected readonly ApiSession $session,
    ) {}

    protected function authorizeStation(VisitStation $station, UnitPosition $position): void
    {
        abort_unless(
            $this->staff->canHandle($station->station, $position),
            403,
            $station->station->label().' bukan unit akun Anda.',
        );
    }

    /**
     * Nakes boleh mengubah hasil selama belum dibaca dokter; Visus selama resume belum diputuskan.
     */
    protected function isEditableByNurse(VisitStation $station): bool
    {
        if ($station->station->isReadByDoctor()) {
            return $station->status !== StationStatus::Done;
        }

        return $station->status !== StationStatus::Done || $station->visit->fitToWork === null;
    }

    /**
     * Dokter boleh membaca hasil yang sudah diunggah, dan merevisi bacaan selama resume belum diputuskan.
     */
    protected function isEditableByDoctor(VisitStation $station): bool
    {
        return $station->status === StationStatus::AwaitingReading
            || ($station->status === StationStatus::Done && $station->read_at !== null && $station->visit->fitToWork === null);
    }

    /**
     * Unit akun untuk satu jenis petugas (dokter hanya unit yang dibaca dokter).
     *
     * @return array<int, McuStation>
     */
    protected function placedStations(UnitPosition $position): array
    {
        return array_values(array_filter(
            $this->staff->stations(),
            fn (McuStation $station) => $position === UnitPosition::Nurse || $station->isReadByDoctor(),
        ));
    }

    /**
     * @param  array<int, McuStation>  $stations
     * @return array<int, string>
     */
    protected function codes(array $stations): array
    {
        return array_map(fn (McuStation $station) => $station->value, $stations);
    }
}
