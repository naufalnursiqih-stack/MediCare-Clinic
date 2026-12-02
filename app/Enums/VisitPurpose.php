<?php

namespace App\Enums;

/**
 * Jenis kunjungan. Nomor antrean dipisahkan per jenis (M-, U-, K-).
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
            self::General => 'Berobat (Poli Umum)',
            self::Control => 'Kontrol lanjutan',
        };
    }

    public function queuePrefix(): string
    {
        return match ($this) {
            self::Mcu => 'M',
            self::General => 'U',
            self::Control => 'K',
        };
    }

    /**
     * Jenis kunjungan yang bisa dipilih pasien sendiri di portal.
     *
     * @return array<int, string>
     */
    public static function portalValues(): array
    {
        return [self::Mcu->value, self::General->value];
    }
}
