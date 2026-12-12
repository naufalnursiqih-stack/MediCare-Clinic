<?php

namespace App\Http\Controllers\Cms\Finance;

use App\Enums\PriceChangeType;
use App\Http\Controllers\Cms\CmsController;
use App\Http\Controllers\Cms\McuPackageController;
use App\Models\ArchivedCompany;
use App\Models\ClinicSetting;
use App\Models\McuPackageAddon;
use App\Models\PriceChangeLog;
use App\Services\Billing\PriceChangeRecorder;
use App\Services\Meidac\MeidacApi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Harga & Tarif (Finance & Super User): harga paket MCU, harga khusus perusahaan, harga treadmill,
 * dan tarif konsultasi. Isi paket (checklist) tetap diatur Super User di menu Paket MCU.
 * Setiap perubahan wajib beralasan dan tercatat di Riwayat Perubahan Harga.
 */
class PriceController extends CmsController
{
    private const REASON_RULES = ['required', 'string', 'min:3', 'max:500'];

    private const REASON_MESSAGES = ['reason.required' => 'Isi alasan perubahan harga.', 'reason.min' => 'Alasan perubahan terlalu singkat.'];

    public function __construct(MeidacApi $api, private readonly PriceChangeRecorder $recorder)
    {
        parent::__construct($api);
    }

    public function index(Request $request): Response
    {
        $companyId = $request->integer('company') ?: null;

        return Inertia::render('cms/finance/prices', [
            'consultationFee' => ClinicSetting::consultationFee(),
            'companyId' => $companyId,
            'packages' => Inertia::defer(fn () => $this->packages()),
            'companies' => Inertia::defer(fn () => $this->companies()),
            'companyPackages' => Inertia::defer(fn () => $companyId ? $this->companyPackages($companyId) : []),
            'recentChanges' => PriceChangeLog::query()->latest('created_at')->latest('id')->limit(5)->get()->map(fn (PriceChangeLog $log) => $log->toRow()),
        ]);
    }

    /**
     * Harga paket MCU (PATCH backend) dan harga treadmill paket (lokal).
     */
    public function updatePackage(Request $request, int $package): RedirectResponse
    {
        $data = $request->validate([
            'price' => ['required', 'numeric', 'min:0'],
            'treadmill_enabled' => ['required', 'boolean'],
            'treadmill_price' => ['nullable', 'required_if_accepted:treadmill_enabled', 'numeric', 'min:0'],
            'reason' => self::REASON_RULES,
        ], [...self::REASON_MESSAGES, 'treadmill_price.required_if_accepted' => 'Isi harga treadmill.']);

        $current = $this->api->get("mcu-packages/{$package}")->array();
        $subject = trim(($current['code'] ?? '#'.$package).' · '.($current['name'] ?? ''), ' ·');
        $newPrice = (float) $data['price'];

        if (round((float) ($current['price'] ?? 0), 2) !== round($newPrice, 2)) {
            $this->api->patch("mcu-packages/{$package}", ['price' => $newPrice, 'changeReason' => $data['reason']]);
            $this->recorder->record(PriceChangeType::Package, $subject, $current['price'] ?? null, $newPrice, $data['reason'], $package);
        }

        $oldTreadmill = McuPackageAddon::pricesFor($package)['treadmill'];
        $newTreadmill = $data['treadmill_enabled'] ? (float) $data['treadmill_price'] : null;

        if ($oldTreadmill !== $newTreadmill) {
            McuPackageAddon::query()->updateOrCreate(['mcu_package_id' => $package], [
                'treadmill_enabled' => (bool) $data['treadmill_enabled'],
                'treadmill_price' => $newTreadmill,
            ]);
            $this->recorder->record(PriceChangeType::Treadmill, $subject, $oldTreadmill, $newTreadmill, $data['reason'], $package);
        }

        Inertia::flash('success', "Harga {$subject} disimpan.");

        return back();
    }

    /**
     * Harga khusus (kontrak) satu paket untuk satu perusahaan. Backend menerima daftar paket perusahaan
     * secara utuh (PUT), jadi daftar saat ini diambil dulu lalu hanya harga paket ini yang diganti.
     */
    public function updateCompanyPackage(Request $request, int $company, int $package): RedirectResponse
    {
        $data = $request->validate([
            'custom_price' => ['nullable', 'numeric', 'min:0'],
            'reason' => self::REASON_RULES,
        ], self::REASON_MESSAGES);

        $rows = $this->api->get("companies/{$company}/mcu-packages")->array();
        $target = collect($rows)->first(fn (array $row) => self::companyPackageId($row) === $package);

        if ($target === null) {
            throw ValidationException::withMessages(['custom_price' => 'Paket ini tidak ada di kontrak perusahaan.']);
        }

        $newPrice = $data['custom_price'] === null ? null : (float) $data['custom_price'];

        $this->api->put("companies/{$company}/mcu-packages", [
            'packages' => collect($rows)->map(fn (array $row) => [
                'mcuPackageId' => self::companyPackageId($row),
                'customPrice' => self::companyPackageId($row) === $package ? $newPrice : (isset($row['customPrice']) ? (float) $row['customPrice'] : null),
                'packageCodeAlias' => $row['packageCodeAlias'] ?? null,
                'status' => $row['status'] ?? 'ACTIVE',
                'effectiveFrom' => isset($row['effectiveFrom']) ? substr((string) $row['effectiveFrom'], 0, 10) : null,
                'effectiveUntil' => isset($row['effectiveUntil']) ? substr((string) $row['effectiveUntil'], 0, 10) : null,
            ])->values()->all(),
        ]);

        $companyName = rescue(fn () => $this->api->get("companies/{$company}")->array()['name'] ?? null, null, false) ?? 'Perusahaan #'.$company;
        $packageName = self::companyPackageName($target) ?? 'Paket #'.$package;
        $subject = "{$companyName} · {$packageName}";

        $this->recorder->record(PriceChangeType::CompanyPackage, $subject, $target['customPrice'] ?? null, $newPrice, $data['reason'], $package, $company);
        Inertia::flash('success', "Harga khusus {$subject} disimpan.");

        return back();
    }

    /**
     * Tarif konsultasi Pelayanan Umum & Kontrol (berlaku untuk pendaftaran berikutnya).
     */
    public function updateConsultationFee(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'fee' => ['required', 'numeric', 'min:0'],
            'reason' => self::REASON_RULES,
        ], self::REASON_MESSAGES);

        $old = ClinicSetting::consultationFee();
        ClinicSetting::setConsultationFee((float) $data['fee']);
        $this->recorder->record(PriceChangeType::ConsultationFee, 'Konsultasi Pelayanan Umum & Kontrol', $old, (float) $data['fee'], $data['reason']);

        Inertia::flash('success', 'Tarif konsultasi disimpan. Berlaku untuk pendaftaran berikutnya.');

        return back();
    }

    /**
     * @return array<int, array{id: int, code: string|null, name: string|null, price: float, status: string|null, treadmillEnabled: bool, treadmillPrice: float|null}>
     */
    private function packages(): array
    {
        $items = $this->api->get('mcu-packages', ['limit' => 100])->array();
        $items = McuPackageController::withoutArchived(['items' => array_is_list($items) ? $items : ($items['items'] ?? []), 'meta' => []])['items'];

        return collect($items)
            ->map(function (array $item) {
                $treadmill = McuPackageAddon::pricesFor((int) $item['id'])['treadmill'];

                return [
                    'id' => (int) $item['id'],
                    'code' => $item['code'] ?? null,
                    'name' => $item['name'] ?? null,
                    'price' => (float) ($item['price'] ?? 0),
                    'status' => $item['status'] ?? null,
                    'treadmillEnabled' => $treadmill !== null,
                    'treadmillPrice' => $treadmill,
                ];
            })
            ->sortBy('code')
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{id: int, code: string|null, name: string|null}>
     */
    private function companies(): array
    {
        $items = $this->api->get('companies', ['limit' => 100])->array();

        return collect(ArchivedCompany::withoutArchived(array_is_list($items) ? $items : ($items['items'] ?? [])))
            ->map(fn (array $item) => ['id' => (int) $item['id'], 'code' => $item['code'] ?? null, 'name' => $item['name'] ?? null])
            ->sortBy('name')
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{packageId: int, code: string|null, name: string|null, basePrice: float|null, customPrice: float|null, status: string}>
     */
    private function companyPackages(int $company): array
    {
        return collect($this->api->get("companies/{$company}/mcu-packages")->array())
            ->filter(fn ($row) => is_array($row) && self::companyPackageId($row) !== null)
            ->map(function (array $row) {
                $package = $row['mcuPackage'] ?? $row['package'] ?? [];

                return [
                    'packageId' => (int) self::companyPackageId($row),
                    'code' => $package['code'] ?? null,
                    'name' => self::companyPackageName($row),
                    'basePrice' => isset($package['price']) ? (float) $package['price'] : null,
                    'customPrice' => isset($row['customPrice']) ? (float) $row['customPrice'] : null,
                    'status' => $row['status'] ?? 'ACTIVE',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function companyPackageId(array $row): ?int
    {
        $id = $row['mcuPackageId'] ?? $row['mcuPackage']['id'] ?? $row['package']['id'] ?? null;

        return $id !== null ? (int) $id : null;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function companyPackageName(array $row): ?string
    {
        return $row['mcuPackage']['name'] ?? $row['package']['name'] ?? $row['name'] ?? null;
    }
}
