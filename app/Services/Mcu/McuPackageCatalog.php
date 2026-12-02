<?php

namespace App\Services\Mcu;

use App\Enums\McuStation;
use App\Services\Meidac\MeidacApi;

/**
 * Paket MCU dari backend MEIDAC untuk keperluan pendaftaran:
 * pilihan paket per perusahaan & jenis kelamin, harga kontrak, dan rute stasiun.
 */
class McuPackageCatalog
{
    /**
     * Kata kunci nama unit/kategori/item pemeriksaan → stasiun. Dicek berurutan.
     *
     * @var array<string, McuStation>
     */
    private const STATION_KEYWORDS = [
        'napza|narkoba|amphetamine|methamphetamine|thc|morphine|cocaine|benzodiazepine' => McuStation::Narcotics,
        'malaria|vivax|falciparum' => McuStation::Malaria,
        'radiologi|rontgen|thora|x-ray|xray' => McuStation::Radiology,
        'spiro' => McuStation::Spirometry,
        'audio' => McuStation::Audiometry,
        'treadmill' => McuStation::Treadmill,
        'ekg|ecg|elektrokardio' => McuStation::Ecg,
        'mata|visus|buta warna|ishihara|refraksi' => McuStation::Eye,
        'lab|hematologi|kimia|urin|darah|imuno|serologi|feses' => McuStation::Laboratory,
    ];

    private readonly MeidacApi $api;

    public function __construct(MeidacApi $api)
    {
        $this->api = $api->as('cms');
    }

    /**
     * Pilihan paket untuk pasien. Paket kontrak perusahaan didahulukan (dengan harga khusus),
     * lalu disaring sesuai jenis kelamin (nama paket berisi MALE / FEMALE).
     *
     * @return array{contracted: bool, options: array<int, array{id: int, code: string, name: string, price: float, normalPrice: float}>}
     */
    public function optionsFor(?int $companyId, ?string $gender): array
    {
        $contracted = $companyId ? $this->companyPackages($companyId) : [];
        $options = $contracted !== [] ? $contracted : $this->activePackages();

        $matching = array_values(array_filter($options, fn (array $option) => $this->matchesGender($option['name'], $gender)));

        return [
            'contracted' => $contracted !== [],
            'options' => $matching !== [] ? $matching : $options,
        ];
    }

    /**
     * Satu pilihan paket (dengan harga kontrak bila ada).
     *
     * @return array{id: int, code: string, name: string, price: float, normalPrice: float}|null
     */
    public function find(int $packageId, ?int $companyId): ?array
    {
        $options = [...($companyId ? $this->companyPackages($companyId) : []), ...$this->activePackages()];

        return collect($options)->firstWhere('id', $packageId);
    }

    /**
     * Rute stasiun dari isi paket. Pemeriksaan fisik (Poli MCU) selalu menjadi stasiun pertama.
     *
     * @return array<int, McuStation>
     */
    public function stationsFor(int $packageId): array
    {
        $package = rescue(fn () => $this->api->cachedGet("mcu-packages/{$packageId}")->array(), [], false);
        $examinations = is_array($package['examinations'] ?? null) ? $package['examinations'] : [];

        $found = [McuStation::Physical->value => McuStation::Physical];

        foreach ($examinations as $examination) {
            $station = $this->stationForText(implode(' ', [
                $examination['category']['unit']['name'] ?? '',
                $examination['category']['name'] ?? '',
                $examination['name'] ?? '',
            ]));

            if ($station) {
                $found[$station->value] = $station;
            }
        }

        if (count($found) === 1) {
            $found[McuStation::Laboratory->value] = McuStation::Laboratory;
        }

        return array_values(array_filter(McuStation::cases(), fn (McuStation $station) => isset($found[$station->value])));
    }

    private function stationForText(string $text): ?McuStation
    {
        $text = strtolower($text);

        foreach (self::STATION_KEYWORDS as $pattern => $station) {
            if (preg_match('/'.$pattern.'/', $text)) {
                return $station;
            }
        }

        return null;
    }

    private function matchesGender(string $name, ?string $gender): bool
    {
        $name = strtoupper($name);
        $isFemale = str_contains($name, 'FEMALE') || str_contains($name, 'WANITA');
        $isMale = ! $isFemale && (str_contains($name, 'MALE') || str_contains($name, 'PRIA'));

        return match ($gender) {
            'L' => ! $isFemale,
            'P' => ! $isMale,
            default => true,
        };
    }

    /**
     * @return array<int, array{id: int, code: string, name: string, price: float, normalPrice: float}>
     */
    private function activePackages(): array
    {
        $packages = rescue(fn () => $this->api->cachedGet('mcu-packages', ['status' => 'ACTIVE', 'limit' => 100])->array(), [], false);

        return array_values(array_map(fn (array $package) => [
            'id' => (int) $package['id'],
            'code' => (string) ($package['code'] ?? ''),
            'name' => (string) ($package['name'] ?? '-'),
            'price' => (float) ($package['price'] ?? 0),
            'normalPrice' => (float) ($package['price'] ?? 0),
        ], array_filter($packages, fn ($package) => is_array($package) && isset($package['id']))));
    }

    /**
     * Paket kontrak perusahaan (GET companies/{id}/mcu-packages), hanya yang aktif.
     *
     * @return array<int, array{id: int, code: string, name: string, price: float, normalPrice: float}>
     */
    private function companyPackages(int $companyId): array
    {
        $rows = rescue(fn () => $this->api->cachedGet("companies/{$companyId}/mcu-packages")->array(), [], false);

        $options = [];

        foreach ($rows as $row) {
            if (! is_array($row) || ($row['status'] ?? 'ACTIVE') !== 'ACTIVE') {
                continue;
            }

            $package = $row['mcuPackage'] ?? $row['package'] ?? $row;
            $id = $row['mcuPackageId'] ?? $package['id'] ?? null;

            if ($id === null) {
                continue;
            }

            $normalPrice = (float) ($package['price'] ?? 0);

            $options[] = [
                'id' => (int) $id,
                'code' => (string) ($row['packageCodeAlias'] ?? $package['code'] ?? ''),
                'name' => (string) ($package['name'] ?? 'Paket #'.$id),
                'price' => isset($row['customPrice']) ? (float) $row['customPrice'] : $normalPrice,
                'normalPrice' => $normalPrice,
            ];
        }

        return $options;
    }
}
