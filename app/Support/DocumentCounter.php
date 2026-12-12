<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Penghitung nomor dokumen yang aman dipakai bersamaan.
 *
 * Setiap jenis nomor + periode punya satu baris di `document_counters`. Baris itu dikunci
 * (SELECT ... FOR UPDATE) selama nomor diambil, sehingga dua petugas yang menekan tombol
 * di detik yang sama tetap mendapat nomor berbeda dan berurutan.
 *
 * Contoh:
 *   DocumentCounter::next('invoice:2026');                       // 1, 2, 3, ...
 *   DocumentCounter::next('queue:2026-12-10:MCU', fn () => 12);  // lanjut dari nomor yang sudah ada
 */
class DocumentCounter
{
    /**
     * @param  Closure(): int|null  $startAfter  nilai awal bila penghitung belum ada (mis. nomor terbesar yang sudah terpakai)
     */
    public static function next(string $key, ?Closure $startAfter = null): int
    {
        return DB::transaction(function () use ($key, $startAfter) {
            $exists = DB::table('document_counters')->where('key', $key)->exists();

            if (! $exists) {
                DB::table('document_counters')->insertOrIgnore([
                    'key' => $key,
                    'value' => $startAfter ? max(0, (int) $startAfter()) : 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $current = (int) DB::table('document_counters')->where('key', $key)->lockForUpdate()->value('value');
            $next = $current + 1;

            DB::table('document_counters')->where('key', $key)->update(['value' => $next, 'updated_at' => now()]);

            return $next;
        });
    }

    /**
     * Nomor urut terbesar dari nomor yang sudah ada dengan awalan tertentu, dibaca sebagai angka
     * (bukan teks, agar "1000" dianggap lebih besar dari "999").
     *
     * @param  iterable<int, string|null>  $numbers
     */
    public static function maxSequence(iterable $numbers, string $prefix): int
    {
        $max = 0;

        foreach ($numbers as $number) {
            if (is_string($number) && str_starts_with($number, $prefix)) {
                // Bagian setelah awalan; bila masih ada "/" (mis. bulan), ambil segmen terakhir: "12/0007-R1" → "0007-R1".
                $tail = substr($number, strlen($prefix));
                $segment = str_contains($tail, '/') ? substr($tail, strrpos($tail, '/') + 1) : $tail;

                if (preg_match('/^(\d+)/', $segment, $match)) {
                    $max = max($max, (int) $match[1]);
                }
            }
        }

        return $max;
    }
}
