<?php

namespace App\Enums;

/**
 * Stasiun pemeriksaan MCU. Urutan case = urutan rute peserta.
 */
enum McuStation: string
{
    case Physical = 'FIS';
    case Eye = 'MTA';
    case Laboratory = 'LAB';
    case Narcotics = 'NAR';
    case Radiology = 'RAD';
    case Spirometry = 'SPR';
    case Audiometry = 'AUD';
    case Ecg = 'EKG';
    case Treadmill = 'TRD';
    case Malaria = 'MAL';

    public function label(): string
    {
        return match ($this) {
            self::Physical => 'Pemeriksaan Fisik',
            self::Eye => 'Mata & Buta Warna',
            self::Laboratory => 'Laboratorium',
            self::Narcotics => 'Tes Narkoba',
            self::Radiology => 'Rontgen Toraks',
            self::Spirometry => 'Spirometri',
            self::Audiometry => 'Audiometri',
            self::Ecg => 'EKG 12-lead',
            self::Treadmill => 'Treadmill',
            self::Malaria => 'Tes Malaria',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Physical => 'Fisik',
            self::Eye => 'Mata',
            self::Laboratory => 'Lab',
            self::Narcotics => 'Narkoba',
            self::Radiology => 'Rontgen',
            self::Spirometry => 'Spiro',
            self::Audiometry => 'Audio',
            self::Ecg => 'EKG',
            self::Treadmill => 'Treadmill',
            self::Malaria => 'Malaria',
        };
    }

    /**
     * Unit kerja yang mengisi hasil stasiun (sesuai file role).
     */
    public function unit(): string
    {
        return match ($this) {
            self::Physical => 'Poli MCU',
            self::Eye => 'Poli Mata',
            self::Laboratory, self::Narcotics, self::Malaria => 'Laboratorium',
            self::Radiology => 'Radiologi',
            self::Spirometry => 'Spirometri',
            self::Audiometry => 'Audiometri',
            self::Ecg => 'EKG',
            self::Treadmill => 'Treadmill',
        };
    }

    /**
     * Poli kontrol lanjutan bila stasiun ini punya temuan.
     */
    public function followUpPoli(): ?string
    {
        return match ($this) {
            self::Audiometry => 'Poli THT',
            self::Ecg, self::Treadmill => 'Poli Jantung',
            self::Laboratory => 'Poli Penyakit Dalam',
            self::Eye => 'Poli Mata',
            default => null,
        };
    }

    /**
     * @return array{code: string, label: string, short: string, unit: string}
     */
    public function toArray(): array
    {
        return [
            'code' => $this->value,
            'label' => $this->label(),
            'short' => $this->shortLabel(),
            'unit' => $this->unit(),
        ];
    }
}
