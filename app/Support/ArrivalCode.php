<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Kode QR kedatangan harian di meja klinik. Pasien memindai QR ini dengan HP-nya
 * untuk memunculkan tombol "Saya sudah tiba di klinik". Kode berganti setiap hari,
 * sehingga foto QR dari hari lain tidak bisa dipakai dari luar klinik.
 */
class ArrivalCode
{
    /** Penanda di session pasien bahwa QR hari ini sudah dipindai (berisi tanggal). */
    public const SESSION_KEY = 'arrival_scanned_on';

    public static function for(?Carbon $date = null): string
    {
        $day = ($date ?? today())->toDateString();

        return substr(hash_hmac('sha256', "arrival|{$day}", (string) config('app.key')), 0, 20);
    }

    public static function isValid(?string $code): bool
    {
        return is_string($code) && hash_equals(self::for(), $code);
    }

    /** Alamat yang dikodekan dalam QR hari ini. */
    public static function url(): string
    {
        return route('arrival.scan', ['kode' => self::for()]);
    }
}
