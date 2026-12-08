<?php

namespace App\Services\Meidac;

/**
 * Kode master otomatis: melanjutkan pola kode yang paling banyak dipakai
 * (mis. KMU-007 → KMU-008), dan daftar kode yang sudah terpakai untuk dicek di form.
 */
abstract class CodeGenerator
{
    private readonly MeidacApi $api;

    public function __construct(MeidacApi $api)
    {
        $this->api = $api->as('cms');
    }

    /** Endpoint daftar master, mis. "mcu-packages". */
    abstract protected function endpoint(): string;

    /** Awalan kode bila belum ada kode berpola. */
    abstract protected function defaultPrefix(): string;

    /**
     * Semua kode yang sudah ada di backend (huruf besar).
     *
     * @return array<int, string>
     */
    public function existingCodes(): array
    {
        $rows = rescue(fn () => $this->api->cachedGet($this->endpoint(), ['limit' => 100])->array(), [], false);

        return collect($rows)
            ->pluck('code')
            ->filter(fn ($code) => is_string($code) && $code !== '')
            ->map(fn (string $code) => strtoupper(trim($code)))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Kode yang sudah dipakai data lain (kode milik data yang sedang diubah tidak dihitung).
     *
     * @return array<int, string>
     */
    public function codesExcept(?string $ownCode): array
    {
        return array_values(array_diff($this->existingCodes(), [strtoupper(trim((string) $ownCode))]));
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
            return $this->candidate($this->defaultPrefix(), 1, 3, $codes);
        }

        $prefix = $patterns->countBy('prefix')->sortDesc()->keys()->first();
        $samePrefix = $patterns->where('prefix', $prefix);
        $width = max(3, (int) $samePrefix->max(fn (array $pattern) => strlen($pattern['number'])));
        $number = (int) $samePrefix->max(fn (array $pattern) => (int) $pattern['number']) + 1;

        return $this->candidate($prefix, $number, $width, $codes);
    }

    /**
     * Aturan validasi: kode wajib dan belum dipakai data lain.
     *
     * @param  array<int, string>  $usedCodes
     * @return array<int, mixed>
     */
    public static function uniqueRule(array $usedCodes, string $message): array
    {
        return ['required', 'string', 'max:50', function (string $attribute, mixed $value, \Closure $fail) use ($usedCodes, $message) {
            if (in_array(strtoupper(trim((string) $value)), $usedCodes, true)) {
                $fail($message);
            }
        }];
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
