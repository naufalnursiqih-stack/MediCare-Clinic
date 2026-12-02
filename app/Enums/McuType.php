<?php

namespace App\Enums;

/**
 * Jenis MCU (file role: Pre-Employment, Annual, Special/Specific).
 */
enum McuType: string
{
    case PreEmployment = 'PRE_EMPLOYMENT';
    case Annual = 'ANNUAL';
    case Special = 'SPECIAL';
    case Exit = 'EXIT';

    public function label(): string
    {
        return match ($this) {
            self::PreEmployment => 'Pre-Employment',
            self::Annual => 'Annual',
            self::Special => 'Special / Khusus',
            self::Exit => 'Exit',
        };
    }
}
