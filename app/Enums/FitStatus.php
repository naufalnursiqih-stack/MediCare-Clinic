<?php

namespace App\Enums;

/**
 * Kesimpulan kelayakan kerja (file role: Fit / Fit with Note / Temporary Unfit / Unfit).
 */
enum FitStatus: string
{
    case Fit = 'FIT';
    case FitWithNote = 'FIT_WITH_NOTE';
    case TemporaryUnfit = 'TEMPORARY_UNFIT';
    case Unfit = 'UNFIT';

    public function label(): string
    {
        return match ($this) {
            self::Fit => 'Fit',
            self::FitWithNote => 'Fit with Note',
            self::TemporaryUnfit => 'Temporary Unfit',
            self::Unfit => 'Unfit',
        };
    }

    /**
     * Masa berlaku sertifikat (hari). Temporary Unfit dievaluasi ulang setelah 30 hari.
     */
    public function validDays(): int
    {
        return $this === self::TemporaryUnfit ? 30 : 365;
    }
}
