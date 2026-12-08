<?php

namespace App\Http\Controllers\Cms;

use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Http\Controllers\Controller;
use App\Models\ClinicSetting;
use App\Models\ControlSchedule;
use App\Models\PatientVisit;
use App\Services\Clinic\PatientBoard;
use App\Support\ApiSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Daftar kontrol pasien di beranda: tambah jadwal, check-in menjadi antrean Kontrol (K-xxx), batalkan.
 */
class ControlScheduleController extends Controller
{
    /**
     * Cari pasien dari riwayat kunjungan klinik (nama, No. RM, NIK, atau telepon).
     */
    public function patients(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->query('q'));

        if (mb_strlen($keyword) < 2) {
            return response()->json(['data' => []]);
        }

        $like = '%'.mb_strtolower($keyword).'%';

        $patients = PatientVisit::query()
            ->whereNotNull('patient_id')
            ->where(fn ($query) => $query
                ->whereRaw('LOWER(patient_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(medical_record_number) LIKE ?', [$like])
                ->orWhere('nik', 'like', "%{$keyword}%")
                ->orWhere('phone', 'like', "%{$keyword}%"))
            ->latest('visit_date')
            ->limit(50)
            ->get()
            ->unique('patient_id')
            ->take(8)
            ->map(fn (PatientVisit $visit) => [
                'id' => $visit->patient_id,
                'name' => $visit->patient_name,
                'medicalRecordNumber' => $visit->medical_record_number,
                'phone' => $visit->phone,
                'companyName' => $visit->company_name,
            ])
            ->values();

        return response()->json(['data' => $patients]);
    }

    public function store(Request $request, ApiSession $session): RedirectResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'integer'],
            'poli' => ['required', 'string', Rule::in(PatientBoard::CONTROL_POLIS)],
            'control_date' => ['required', 'date', 'after_or_equal:today'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'patient_id.required' => 'Pilih pasien terlebih dahulu.',
            'control_date.after_or_equal' => 'Tanggal kontrol tidak boleh sebelum hari ini.',
        ]);

        $patient = PatientBoard::latestPatientSnapshot((int) $data['patient_id']);

        if ($patient === null) {
            throw ValidationException::withMessages(['patient_id' => 'Pasien belum pernah berkunjung ke klinik.']);
        }

        ControlSchedule::create([
            'patient_id' => $patient['patient_id'],
            'patient_name' => $patient['patient_name'],
            'medical_record_number' => $patient['medical_record_number'],
            'phone' => $patient['phone'],
            'poli' => $data['poli'],
            'control_date' => $data['control_date'],
            'reason' => $data['reason'] ?? null,
            'source' => ControlSchedule::SOURCE_MANUAL,
            'created_by' => $session->name('cms'),
        ]);

        Inertia::flash('success', "Jadwal kontrol {$patient['patient_name']} ditambahkan.");

        return back();
    }

    /**
     * Pasien datang: buat kunjungan Kontrol hari ini dengan nomor antrean K-xxx menuju poli tujuan.
     */
    public function checkIn(ControlSchedule $schedule): RedirectResponse
    {
        if (! $schedule->control_date->isToday()) {
            throw ValidationException::withMessages(['schedule' => 'Check-in hanya untuk jadwal kontrol hari ini.']);
        }

        $visit = DB::transaction(function () use ($schedule) {
            $schedule = ControlSchedule::query()->lockForUpdate()->findOrFail($schedule->id);

            if ($schedule->patient_visit_id !== null) {
                throw ValidationException::withMessages(['schedule' => 'Pasien ini sudah check-in.']);
            }

            $snapshot = $schedule->patient_id ? PatientBoard::latestPatientSnapshot($schedule->patient_id) : null;

            $visit = new PatientVisit([
                ...($snapshot ?? []),
                'patient_id' => $schedule->patient_id,
                'patient_name' => $schedule->patient_name,
                'medical_record_number' => $schedule->medical_record_number,
                'phone' => $schedule->phone ?? $snapshot['phone'] ?? null,
                'source' => PatientVisit::SOURCE_FRONT_OFFICE,
                'purpose' => VisitPurpose::Control,
                'destination_poli' => $schedule->poli,
                'complaint' => $schedule->reason ?: 'Kontrol rutin',
                'consultation_fee' => (string) ClinicSetting::consultationFee(),
                'visit_date' => today(),
                'status' => VisitStatus::Waiting,
                'registered_at' => now(),
            ]);
            $visit->assignQueueNumber();
            $visit->save();

            $schedule->update(['patient_visit_id' => $visit->id, 'checked_in_at' => now()]);

            return $visit;
        });

        Inertia::flash('success', "{$schedule->patient_name} check-in kontrol · antrean {$visit->queue_number}.");

        return back();
    }

    public function destroy(ControlSchedule $schedule): RedirectResponse
    {
        if ($schedule->patient_visit_id !== null) {
            throw ValidationException::withMessages(['schedule' => 'Jadwal yang sudah check-in tidak bisa dibatalkan.']);
        }

        $schedule->delete();
        Inertia::flash('success', "Jadwal kontrol {$schedule->patient_name} dibatalkan.");

        return back();
    }
}
