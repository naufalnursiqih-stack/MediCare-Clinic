<?php

namespace App\Enums;

/**
 * Stasiun pemeriksaan MCU. Urutan case = urutan rute peserta.
 * Tes narkoba & malaria termasuk stasiun Laboratorium (tidak punya stasiun sendiri).
 */
enum McuStation: string
{
    case Physical = 'FIS';
    case Eye = 'MTA';
    case Laboratory = 'LAB';
    case Radiology = 'RAD';
    case Spirometry = 'SPR';
    case Audiometry = 'AUD';
    case Ecg = 'EKG';
    case Treadmill = 'TRD';

    public function label(): string
    {
        return match ($this) {
            self::Physical => 'Pemeriksaan Fisik',
            self::Eye => 'Visus & Buta Warna',
            self::Laboratory => 'Laboratorium',
            self::Radiology => 'Rontgen Toraks',
            self::Spirometry => 'Spirometri',
            self::Audiometry => 'Audiometri',
            self::Ecg => 'EKG 12-lead',
            self::Treadmill => 'Treadmill',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Physical => 'Fisik',
            self::Eye => 'Visus',
            self::Laboratory => 'Lab',
            self::Radiology => 'Rontgen',
            self::Spirometry => 'Spiro',
            self::Audiometry => 'Audio',
            self::Ecg => 'EKG',
            self::Treadmill => 'Treadmill',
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
            self::Laboratory => 'Laboratorium',
            self::Radiology => 'Radiologi',
            self::Spirometry => 'Spirometri',
            self::Audiometry => 'Audiometri',
            self::Ecg => 'EKG',
            self::Treadmill => 'Treadmill',
        };
    }

    /**
     * Stasiun yang dikerjakan unit penunjang (semua kecuali pemeriksaan fisik Poli MCU).
     *
     * @return array<int, self>
     */
    public static function supportUnits(): array
    {
        return array_values(array_filter(self::cases(), fn (self $station) => $station !== self::Physical));
    }

    /**
     * Hasil nakes dibaca / divalidasi dokter unit (akun DOCTOR ber-unitCode). Visus cukup diisi nakes.
     */
    public function isReadByDoctor(): bool
    {
        return in_array($this, [self::Laboratory, self::Ecg, self::Treadmill, self::Spirometry, self::Audiometry, self::Radiology], true);
    }

    /**
     * Nakes wajib mengunggah foto/PDF hasil alat sebelum dikirim ke dokter. Lab cukup isian nilai (lampiran opsional).
     */
    public function requiresAttachment(): bool
    {
        return $this->isReadByDoctor() && $this !== self::Laboratory;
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
