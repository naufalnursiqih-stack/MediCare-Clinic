<?php

namespace App\Support;

use App\Models\PatientVisit;
use App\Models\TrashedPatient;
use Illuminate\Support\Facades\DB;

/**
 * Pasien yang didaftarkan hari ini (lewat /register) dan belum didaftarkan kunjungannya,
 * agar tampil di Pendaftaran FO tanpa harus dicari. Disimpan di database supaya tidak hilang
 * saat cache dibersihkan.
 */
class NewPatientsToday
{
    private const TABLE = 'new_patient_entries';

    /**
     * @param  array{id: int, name: string, medicalRecordNumber?: string|null, nik?: string|null, company?: string|null}  $patient
     */
    public static function record(array $patient): void
    {
        DB::table(self::TABLE)->updateOrInsert(
            ['patient_id' => $patient['id'], 'entry_date' => today()->toDateString()],
            [
                'name' => $patient['name'],
                'medical_record_number' => $patient['medicalRecordNumber'] ?? null,
                'nik' => $patient['nik'] ?? null,
                'company' => $patient['company'] ?? null,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    /**
     * Yang belum punya kunjungan hari ini dan tidak ada di Sampah, terbaru di atas.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function pending(): array
    {
        $rows = DB::table(self::TABLE)->whereDate('entry_date', today())->orderByDesc('created_at')->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $registered = PatientVisit::query()->whereDate('visit_date', today())->whereIn('patient_id', $rows->pluck('patient_id'))->pluck('patient_id')->map(fn ($id) => (int) $id)->all();
        $list = $rows
            ->reject(fn ($row) => in_array((int) $row->patient_id, $registered, true))
            ->map(fn ($row) => [
                'id' => (int) $row->patient_id,
                'name' => $row->name,
                'medicalRecordNumber' => $row->medical_record_number,
                'nik' => $row->nik,
                'company' => $row->company,
                'addedAt' => (string) $row->created_at,
            ])
            ->values()
            ->all();

        return TrashedPatient::withoutTrashed($list);
    }

    /**
     * Buang catatan yang ternyata tidak cocok dengan data pasien di backend (NIK berbeda).
     */
    public static function forgetIfMismatched(int $patientId, ?string $nik): void
    {
        if ($nik === null) {
            return;
        }

        DB::table(self::TABLE)
            ->where('patient_id', $patientId)
            ->whereDate('entry_date', today())
            ->whereNotNull('nik')
            ->where('nik', '!=', $nik)
            ->delete();
    }
}
