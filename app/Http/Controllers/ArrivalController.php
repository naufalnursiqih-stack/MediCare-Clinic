<?php

namespace App\Http\Controllers;

use App\Enums\VisitStatus;
use App\Http\Controllers\Concerns\FindsPatientVisit;
use App\Models\PatientVisit;
use App\Services\Meidac\CurrentPatient;
use App\Support\ArrivalCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Kedatangan pasien di klinik: pindai QR harian di meja klinik → tombol "Saya sudah tiba" →
 * nomor antrean diberikan. Nomor antrean mengikuti urutan kedatangan, bukan urutan daftar di HP.
 */
class ArrivalController extends Controller
{
    use FindsPatientVisit;

    public function __construct(private readonly CurrentPatient $patient) {}

    /**
     * Tautan dari QR: simpan penanda di session lalu buka halaman antrean kunjungan hari ini.
     */
    public function scan(Request $request): RedirectResponse
    {
        if (! ArrivalCode::isValid($request->query('kode'))) {
            Inertia::flash('error', 'QR kedatangan tidak berlaku. Pindai QR yang terpasang di meja klinik hari ini.');

            return to_route('visit.create');
        }

        $request->session()->put(ArrivalCode::SESSION_KEY, today()->toDateString());

        $visit = PatientVisit::query()
            ->where('patient_id', $this->patient->id())
            ->whereDate('visit_date', today())
            ->whereNotIn('status', VisitStatus::closed())
            ->latest('created_at')
            ->first();

        if ($visit === null) {
            Inertia::flash('success', 'QR kedatangan terbaca. Silakan buat kunjungan untuk hari ini.');

            return to_route('visit.create');
        }

        return to_route('queue', ['visitId' => $visit->id]);
    }

    /**
     * Tombol "Saya sudah tiba di klinik": nomor antrean diberikan sesuai urutan kedatangan.
     */
    public function store(Request $request): RedirectResponse
    {
        $visit = $this->findVisit($request->input('visitId'), $this->patient);

        if ($request->session()->get(ArrivalCode::SESSION_KEY) !== today()->toDateString()) {
            Inertia::flash('error', 'Pindai QR kedatangan di meja klinik terlebih dahulu.');

            return to_route('queue', ['visitId' => $visit->id]);
        }

        self::markArrived($visit);

        return to_route('queue', ['visitId' => $visit->id]);
    }

    /**
     * Tandai pasien sudah tiba dan beri nomor antrean (dipakai portal & Front Office).
     * Hanya untuk kunjungan hari ini yang persetujuannya sudah lengkap.
     */
    public static function markArrived(PatientVisit $visit): bool
    {
        return DB::transaction(function () use ($visit) {
            $locked = PatientVisit::query()->lockForUpdate()->findOrFail($visit->id);

            if ($locked->status !== VisitStatus::WaitingRegistration || ! $locked->visit_date->isToday()) {
                return false;
            }

            if ($locked->arrived_at === null) {
                $locked->arrived_at = now();
                $locked->assignQueueNumber();
                $locked->save();
            }

            $visit->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }
}
