<?php

namespace App\Services\Mcu;

use App\Services\Meidac\MeidacApi;

/**
 * Kode paket MCU otomatis: melanjutkan pola kode yang paling banyak dipakai
 * (mis. KMU-007 → KMU-008), dan daftar kode yang sudah terpakai untuk dicek di form.
 */
class PackageCodeGenerator
{
    public const DEFAULT_PREFIX = 'MCU-';

    private readonly MeidacApi $api;

    public function __construct(MeidacApi $api)
    {
        $this->api = $api->as('cms');
    }

    /**
     * Semua kode paket yang sudah ada di backend (huruf besar).
     *
     * @return array<int, string>
     */
    public function existingCodes(): array
    {
        $packages = rescue(fn () => $this->api->cachedGet('mcu-packages', ['limit' => 100])->array(), [], false);

        return collect($packages)
            ->pluck('code')
            ->filter(fn ($code) => is_string($code) && $code !== '')
            ->map(fn (string $code) => strtoupper(trim($code)))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Kode berikutnya dari daftar kode yang ada.
     *
     * @param  array<int, string>  $codes
     */
    public function next(array $codes): string
    {
        $patterns = collect($codes)
            ->map(fn (string $code) => preg_match('/^([A-Z]+[-_ ]?)(\d+)$/', $code, $match) ? ['prefix' => $match[1], 'number' => $match[2]] : null)
            ->filter();

        if ($patterns->isEmpty()) {
            return $this->candidate(self::DEFAULT_PREFIX, 1, 3, $codes);
        }

        $prefix = $patterns->countBy('prefix')->sortDesc()->keys()->first();
        $samePrefix = $patterns->where('prefix', $prefix);
        $width = max(3, (int) $samePrefix->max(fn (array $pattern) => strlen($pattern['number'])));
        $number = (int) $samePrefix->max(fn (array $pattern) => (int) $pattern['number']) + 1;

        return $this->candidate($prefix, $number, $width, $codes);
    }

    /**
     * @param  array<int, string>  $codes
     */
    private function candidate(string $prefix, int $number, int $width, array $codes): string
    {
        do {
            $code = $prefix.str_pad((string) $number++, $width, '0', STR_PAD_LEFT);
        } while (in_array($code, $codes, true));

        return $code;
    }
}
