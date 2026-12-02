<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Membaca data dasar dari 16 digit NIK:
 *  - digit 7–12: tanggal lahir (DDMMYY), tanggal + 40 untuk perempuan
 *  - digit 1–4: kode kabupaten/kota
 */
final readonly class Nik
{
    private function __construct(
        public string $number,
        public string $gender,
        public Carbon $birthDate,
        public string $regencyCode,
    ) {}

    public static function parse(?string $nik): ?self
    {
        $nik = preg_replace('/\D/', '', (string) $nik);

        if (strlen($nik) !== 16) {
            return null;
        }

        $day = (int) substr($nik, 6, 2);
        $month = (int) substr($nik, 8, 2);
        $year = (int) substr($nik, 10, 2);

        $gender = $day > 40 ? 'P' : 'L';
        $day = $day > 40 ? $day - 40 : $day;
        $fullYear = $year > (int) now()->format('y') ? 1900 + $year : 2000 + $year;

        if (! checkdate($month, $day, $fullYear)) {
            return null;
        }

        return new self($nik, $gender, Carbon::create($fullYear, $month, $day), substr($nik, 0, 4));
    }
}
