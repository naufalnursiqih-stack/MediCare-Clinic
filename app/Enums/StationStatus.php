<?php

namespace App\Enums;

enum StationStatus: string
{
    case Waiting = 'WAITING';

    /** Dipanggil ke unit; pasien dicadangkan beberapa menit (config clinic.call_reserve_minutes). */
    case Called = 'CALLED';

    case InProgress = 'IN_PROGRESS';

    /** Laboratorium: sampel sudah diambil, pasien boleh lanjut; hasil diisi analis belakangan. */
    case SampleTaken = 'SAMPLE_TAKEN';

    /** Nakes sudah mengunggah hasil; menunggu dibaca dokter. Pasien sudah boleh lanjut ke stasiun lain. */
    case AwaitingReading = 'AWAITING_READING';

    case Done = 'DONE';

    /** Ada di paket tetapi tidak bisa dikerjakan (alat rusak, sampel tidak bisa diambil, kontraindikasi, ...). */
    case NotPerformed = 'NOT_PERFORMED';

    /**
     * Stasiun yang sudah selesai dari sisi pasien dan dokter (tidak menahan resume).
     */
    public function isFinished(): bool
    {
        return in_array($this, [self::Done, self::NotPerformed], true);
    }

    /**
     * Pasien sudah tidak perlu datang lagi ke unit ini (hasil boleh masih menunggu bacaan dokter).
     */
    public function isLeftByPatient(): bool
    {
        return in_array($this, [self::SampleTaken, self::AwaitingReading, self::Done, self::NotPerformed], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Menunggu',
            self::Called => 'Dipanggil',
            self::InProgress => 'Sedang diperiksa',
            self::SampleTaken => 'Sampel diambil · menunggu hasil',
            self::AwaitingReading => 'Menunggu bacaan dokter',
            self::Done => 'Selesai',
            self::NotPerformed => 'Tidak dilakukan',
        };
    }
}
