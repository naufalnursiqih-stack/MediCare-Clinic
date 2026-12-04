<?php

namespace App\Enums;

/**
 * Jenis kunjungan. Klinik saat ini hanya melayani MCU (pilihan jenis kunjungan sudah dihapus);
 * Berobat & Kontrol dipertahankan agar data lama tetap terbaca. Nomor antrean per jenis (M-, U-, K-).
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
}
