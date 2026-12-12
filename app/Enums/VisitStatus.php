<?php

namespace App\Enums;

/**
 * Tahapan kunjungan pasien, dari portal pasien sampai selesai di klinik.
 */
enum VisitStatus: string
{
    /** Dibuat dari portal pasien, persetujuan belum diisi. */
    case WaitingConsent = 'WAITING_CONSENT';

    /** Pasien menekan "Saya belum setuju / ada pertanyaan": perlu penjelasan Front Office, belum dapat nomor antrean. */
    case ConsentQuestion = 'CONSENT_QUESTION';

    /** Persetujuan selesai di portal; menunggu verifikasi Front Office. */
    case WaitingRegistration = 'WAITING_REGISTRATION';

    /** Sudah didaftarkan Front Office; menunggu dipanggil stasiun pertama. */
    case Waiting = 'WAITING';

    /** Sedang menjalani pemeriksaan di stasiun. */
    case InProgress = 'IN_PROGRESS';

    /** Semua pemeriksaan selesai (MCU: sertifikat Fit to Work terbit). */
    case Done = 'DONE';

    /** Dibatalkan pasien (sebelum disubmit FO) atau Front Office. */
    case Cancelled = 'CANCELLED';

    /** Belum disubmit Front Office sampai tengah malam pada tanggal kunjungan. */
    case Expired = 'EXPIRED';

    public function label(): string
    {
        return match ($this) {
            self::WaitingConsent => 'Menunggu persetujuan',
            self::ConsentQuestion => 'Perlu penjelasan consent',
            self::WaitingRegistration => 'Menunggu verifikasi',
            self::Waiting => 'Menunggu',
            self::InProgress => 'Diperiksa',
            self::Done => 'Selesai',
            self::Cancelled => 'Dibatalkan',
            self::Expired => 'Kedaluwarsa',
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

    /**
     * Kunjungan yang sudah berakhir (tidak lagi dianggap kunjungan aktif hari itu).
     *
     * @return array<int, self>
     */
    public static function closed(): array
    {
        return [self::Done, self::Cancelled, self::Expired];
    }

    /**
     * Kunjungan portal yang belum disubmit Front Office: masih bisa dibatalkan pasien dan akan kedaluwarsa.
     *
     * @return array<int, self>
     */
    public static function beforeFrontOffice(): array
    {
        return [self::WaitingConsent, self::ConsentQuestion, self::WaitingRegistration];
    }

    public function isClosed(): bool
    {
        return in_array($this, self::closed(), true);
    }
}
