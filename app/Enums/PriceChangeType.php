<?php

namespace App\Enums;

/**
 * Jenis harga yang perubahannya dicatat di Riwayat Perubahan Harga.
 */
enum PriceChangeType: string
{
    case Package = 'PACKAGE';
    case CompanyPackage = 'COMPANY_PACKAGE';
    case Treadmill = 'TREADMILL';
    case ConsultationFee = 'CONSULTATION_FEE';

    public function label(): string
    {
        return match ($this) {
            self::Package => 'Harga paket MCU',
            self::CompanyPackage => 'Harga khusus perusahaan',
            self::Treadmill => 'Harga treadmill',
            self::ConsultationFee => 'Tarif konsultasi',
        };
    }
}
