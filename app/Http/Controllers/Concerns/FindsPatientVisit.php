<?php

namespace App\Http\Controllers\Concerns;

use App\Models\PatientVisit;
use App\Services\Meidac\CurrentPatient;
use Illuminate\Http\Exceptions\HttpResponseException;
use Inertia\Inertia;

trait FindsPatientVisit
{
    /**
     * Kunjungan berdasarkan `?visitId=` yang harus milik pasien yang sedang login.
     *
     * Link tanpa / dengan `visitId` yang sudah tidak ada (mis. bookmark lama) diarahkan
     * ke halaman kunjungan, yang meneruskan ke langkah kunjungan hari ini bila ada.
     */
    protected function findVisit(?string $visitId, CurrentPatient $patient): PatientVisit
    {
        $visit = $visitId ? PatientVisit::find($visitId) : null;

        if ($visit === null) {
            Inertia::flash('error', 'Kunjungan tidak ditemukan. Silakan lanjutkan dari halaman kunjungan.');

            throw new HttpResponseException(to_route('visit.create'));
        }

        abort_unless($visit->isOwnedBy($patient->id()), 403, 'Kunjungan ini bukan milik akun Anda.');

        return $visit;
    }
}
