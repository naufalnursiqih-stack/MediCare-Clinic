<?php

namespace App\Enums;

/**
 * Tahapan kunjungan pasien, dari portal pasien sampai selesai di klinik.
 */
enum VisitStatus: string
{
    /** Dibuat dari portal pasien, persetujuan belum diisi. */
    case WaitingConsent = 'WAITING_CONSENT';

    /** Persetujuan selesai di portal; menunggu verifikasi Front Office. */
    case WaitingRegistration = 'WAITING_REGISTRATION';

    /** Sudah didaftarkan Front Office; menunggu dipanggil stasiun pertama. */
    case Waiting = 'WAITING';

    /** Sedang menjalani pemeriksaan di stasiun. */
    case InProgress = 'IN_PROGRESS';

    /** Semua pemeriksaan selesai (MCU: sertifikat Fit to Work terbit). */
    case Done = 'DONE';

    public function label(): string
    {
        return match ($this) {
            self::WaitingConsent => 'Menunggu persetujuan',
            self::WaitingRegistration => 'Menunggu verifikasi',
            self::Waiting => 'Menunggu',
            self::InProgress => 'Diperiksa',
            self::Done => 'Selesai',
        };
    }

    /**
     * Status yang sudah masuk antrean klinik (sudah diverifikasi Front Office).
     *
     * @return array<int, self>
     */
    public static function queued(): array
    {
        return [self::Waiting, self::InProgress, self::Done];
    }
}
