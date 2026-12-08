<?php

namespace App\Enums;

/**
 * Jenis petugas unit penunjang (akun backend NURSE / DOCTOR dengan unitCode).
 */
enum UnitPosition: string
{
    /** Menjalankan alat, mengunggah hasil, mengisi form hasil. */
    case Nurse = 'NAKES';

    /** Membaca / memvalidasi hasil yang dikirim nakes. */
    case Doctor = 'DOKTER';

    public function label(): string
    {
        return match ($this) {
            self::Nurse => 'Nakes',
            self::Doctor => 'Dokter Pembaca',
        };
    }
}
