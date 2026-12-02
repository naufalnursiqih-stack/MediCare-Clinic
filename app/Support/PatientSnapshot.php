<?php

namespace App\Support;

/**
 * Mengubah data pasien dari backend MEIDAC menjadi kolom salinan pada `patient_visits`.
 *
 * Salinan disimpan agar antrean, sertifikat, dan invoice tetap bisa ditampilkan
 * tanpa memanggil backend (±2 detik per request) untuk setiap baris.
 */
class PatientSnapshot
{
    /**
     * @param  array<string, mixed>  $patient  respons GET patients/me atau cms/patients/{id}
     * @return array<string, mixed>
     */
    public static function fromApi(array $patient): array
    {
        $employment = is_array($patient['currentEmployment'] ?? null) ? $patient['currentEmployment'] : [];

        return [
            'patient_id' => isset($patient['id']) ? (int) $patient['id'] : null,
            'patient_name' => $patient['fullName'] ?? null,
            'medical_record_number' => $patient['medicalRecordNumber'] ?? null,
            'nik' => $patient['nik'] ?? null,
            'gender' => in_array($patient['gender'] ?? null, ['L', 'P'], true) ? $patient['gender'] : null,
            'birth_date' => $patient['birthDate'] ?? null,
            'phone' => $patient['phone'] ?? null,
            'company_id' => isset($employment['companyId']) ? (int) $employment['companyId'] : null,
            'company_name' => $employment['companyName'] ?? null,
            'job_position' => $employment['position'] ?? null,
        ];
    }
}
