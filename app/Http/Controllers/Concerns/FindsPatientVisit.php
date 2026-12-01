<?php

namespace App\Http\Controllers\Concerns;

use App\Models\PatientVisit;
use App\Services\Meidac\CurrentPatient;

trait FindsPatientVisit
{
    /**
     * Kunjungan berdasarkan `?visitId=` yang harus milik pasien yang sedang login.
     */
    protected function findVisit(?string $visitId, CurrentPatient $patient): PatientVisit
    {
        $visit = $visitId ? PatientVisit::find($visitId) : null;

        abort_if($visit === null, 404, 'Kunjungan tidak ditemukan.');
        abort_unless($visit->isOwnedBy($patient->id()), 403, 'Kunjungan ini bukan milik akun Anda.');

        return $visit;
    }
}
