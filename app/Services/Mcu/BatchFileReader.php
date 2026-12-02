<?php

namespace App\Services\Mcu;

use App\Support\Nik;
use Illuminate\Http\UploadedFile;

/**
 * Membaca file peserta rombongan (CSV dari Excel: "Simpan sebagai → CSV").
 *
 * Kolom wajib: NIK, Nama, Jabatan, Area kerja. Kolom opsional: NRP, No HP.
 * Tanggal lahir & jenis kelamin dibaca otomatis dari NIK.
 */
class BatchFileReader
{
    /** Judul kolom template, dipakai juga untuk file contoh yang bisa diunduh. */
    public const HEADERS = ['NIK', 'Nama', 'Jabatan', 'Area kerja', 'NRP', 'No HP'];

    /**
     * Nama kolom yang diterima (huruf kecil) → key data.
     *
     * @var array<string, string>
     */
    private const COLUMN_ALIASES = [
        'nik' => 'nik',
        'nama' => 'full_name',
        'nama lengkap' => 'full_name',
        'jabatan' => 'job_position',
        'posisi' => 'job_position',
        'area kerja' => 'work_area',
        'area' => 'work_area',
        'nrp' => 'employee_number',
        'id karyawan' => 'employee_number',
        'no hp' => 'phone',
        'telepon' => 'phone',
    ];

    /**
     * @return array{valid: array<int, array<string, mixed>>, invalid: array<int, array{row: int, nik: string, name: string, reason: string}>}
     */
    public function read(UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'r');
        $firstLine = (string) fgets($handle);
        rewind($handle);

        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        $header = array_map(fn ($column) => self::COLUMN_ALIASES[strtolower(trim((string) $column, " \t\n\r\0\x0B\u{FEFF}"))] ?? null, fgetcsv($handle, 0, $delimiter) ?: []);

        $valid = [];
        $invalid = [];
        $seen = [];
        $rowNumber = 1;

        while (($columns = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rowNumber++;
            $row = [];

            foreach ($columns as $index => $value) {
                if ($header[$index] ?? null) {
                    $row[$header[$index]] = trim((string) $value);
                }
            }

            if (array_filter($row) === []) {
                continue;
            }

            $nik = Nik::parse($row['nik'] ?? null);
            $name = $row['full_name'] ?? '';

            $reason = match (true) {
                $name === '' => 'Nama kosong',
                $nik === null => 'NIK tidak valid (harus 16 digit dengan tanggal lahir yang benar)',
                isset($seen[$nik->number]) => 'NIK ganda di file',
                default => null,
            };

            if ($reason !== null) {
                $invalid[] = ['row' => $rowNumber, 'nik' => (string) ($row['nik'] ?? ''), 'name' => $name, 'reason' => $reason];

                continue;
            }

            $seen[$nik->number] = true;
            $valid[] = [
                'nik' => $nik->number,
                'full_name' => mb_strtoupper($name),
                'gender' => $nik->gender,
                'birth_date' => $nik->birthDate->toDateString(),
                'job_position' => $row['job_position'] ?? null,
                'work_area' => str_contains(strtolower($row['work_area'] ?? ''), 'under') ? 'UNDERGROUND' : 'SURFACE',
                'employee_number' => ($row['employee_number'] ?? '') ?: null,
                'phone' => ($row['phone'] ?? '') ?: null,
            ];
        }

        fclose($handle);

        return ['valid' => $valid, 'invalid' => $invalid];
    }
}
