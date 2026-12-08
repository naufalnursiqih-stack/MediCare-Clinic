<?php

namespace App\Enums;

/**
 * Jenis kunjungan: Medical Check Up dan Pelayanan Umum (Poli Umum) bisa dipilih pasien;
 * Kontrol dipertahankan agar data lama tetap terbaca. Nomor antrean per jenis (M-, U-, K-).
 */
enum VisitPurpose: string
{
    case Mcu = 'MCU';
    case General = 'GENERAL';
    case Control = 'CONTROL';

    public function label(): string
    {
        return match ($this) {
            self::Mcu => 'Medical Check Up',
            self::General => 'Pelayanan Umum',
            self::Control => 'Kontrol lanjutan',
        };
    }

    /**
     * Kunjungan yang diperiksa dokter Poli Umum: Pelayanan Umum dan Kontrol.
     *
     * @return array<int, self>
     */
    public static function seenByGeneralDoctor(): array
    {
        return [self::General, self::Control];
    }

    public function queuePrefix(): string
    {
        return match ($this) {
            self::Mcu => 'M',
            self::General => 'U',
            self::Control => 'K',
        };
    }
}
