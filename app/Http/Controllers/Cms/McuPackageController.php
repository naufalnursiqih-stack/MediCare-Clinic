<?php

namespace App\Http\Controllers\Cms;

use App\Enums\PriceChangeType;
use App\Models\ArchivedCompany;
use App\Models\ArchivedMcuPackage;
use App\Models\McuPackageAddon;
use App\Models\PriceChangeLog;
use App\Services\Billing\PriceChangeRecorder;
use App\Services\Mcu\PackageCodeGenerator;
use App\Services\Meidac\CodeGenerator;
use App\Services\Meidac\MeidacApi;
use App\Support\ApiSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master paket MCU: data paket, checklist item pemeriksaan, harga, status, histori harga,
 * serta Treadmill (tambahan berbayar) & Visus (item checklist) yang disimpan lokal per paket.
 */
class McuPackageController extends CmsController
{
    private const STATUSES = ['DRAFT', 'ACTIVE', 'INACTIVE'];

    private const ADDON_RULES = [
        'treadmillEnabled' => ['sometimes', 'boolean'],
        'treadmillPrice' => ['nullable', 'required_if_accepted:treadmillEnabled', 'numeric', 'min:0'],
        'visusEnabled' => ['sometimes', 'boolean'],
        'isGeneral' => ['sometimes', 'boolean'],
        'ownerCompanyId' => ['nullable', 'integer'],
    ];

    private const ADDON_MESSAGES = [
        'treadmillPrice.required_if_accepted' => 'Isi harga tambahan Treadmill.',
    ];

    public function __construct(MeidacApi $api, private readonly PackageCodeGenerator $codes)
    {
        parent::__construct($api);
    }

    /**
     * GET /api/v1/mcu-packages
     */
    public function index(Request $request): Response
    {
        $filters = $this->filters($request, ['search', 'status', 'page']);

        return Inertia::render('cms/mcu-packages/index', [
            'packages' => self::withoutArchived($this->api->get('mcu-packages', [...$filters, 'limit' => self::PER_PAGE])->paginated()),
            'owners' => (object) McuPackageAddon::ownerNames(),
            'filters' => $filters,
        ]);
    }

    public function create(): Response
    {
        $existingCodes = $this->codes->existingCodes();

        return Inertia::render('cms/mcu-packages/form', [
            'package' => null,
            'tree' => $this->packageChecklistTree(),
            'addons' => McuPackageAddon::formDataFor(null),
            'companies' => $this->companyOptions(),
            'suggestedCode' => $this->codes->next($existingCodes),
            'usedCodes' => $existingCodes,
        ]);
    }

    /**
     * POST /api/v1/mcu-packages (data paket + examinationIds sekaligus)
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            ...$this->packageRules($this->codes->existingCodes()),
            ...self::ADDON_RULES,
            'effectiveFrom' => ['nullable', 'date'],
            'examinationIds' => ['array'],
            'examinationIds.*' => ['integer'],
        ], self::ADDON_MESSAGES);

        $response = $this->api->post('mcu-packages', $this->castNumbers($this->withoutAddons($data)));
        Inertia::flash('success', $response->message ?: 'Paket MCU berhasil dibuat.');

        $id = $response->array()['id'] ?? null;

        if ($id) {
            $this->saveAddons((int) $id, $data);
            $this->assignOwner((int) $id, $data, null);
        }

        return $id ? to_route('cms.mcu-packages.show', $id) : to_route('cms.mcu-packages.index');
    }

    /**
     * GET /api/v1/mcu-packages/{id} + GET /api/v1/mcu-packages/{id}/price-histories
     */
    public function show(int $package): Response
    {
        $this->abortIfArchived($package);

        return Inertia::render('cms/mcu-packages/show', [
            'package' => $this->api->get("mcu-packages/{$package}")->array(),
            'addons' => McuPackageAddon::formDataFor($package),
            'priceChanges' => PriceChangeLog::query()
                ->where('mcu_package_id', $package)
                ->whereIn('type', [PriceChangeType::Package, PriceChangeType::Treadmill])
                ->latest('created_at')
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn (PriceChangeLog $log) => $log->toRow()),
            // Checklist & riwayat harga dimuat setelah halaman tampil.
            'tree' => Inertia::defer(fn () => $this->packageChecklistTree($package)),
            'priceHistories' => Inertia::defer(fn () => rescue(
                fn () => self::priceHistoryRows($this->api->get("mcu-packages/{$package}/price-histories")->array()),
                null,
                false,
            )),
        ]);
    }

    public function edit(int $package): Response
    {
        $this->abortIfArchived($package);

        $mcuPackage = $this->api->get("mcu-packages/{$package}")->array();

        return Inertia::render('cms/mcu-packages/form', [
            'package' => $mcuPackage,
            'tree' => $this->packageChecklistTree($package),
            'addons' => McuPackageAddon::formDataFor($package),
            'companies' => $this->companyOptions(),
            'suggestedCode' => null,
            'usedCodes' => $this->codes->codesExcept($mcuPackage['code'] ?? null),
        ]);
    }

    /**
     * PATCH /api/v1/mcu-packages/{id} — backend otomatis menaikkan versi & mencatat histori harga.
     */
    public function update(Request $request, int $package, PriceChangeRecorder $recorder): RedirectResponse
    {
        $this->abortIfArchived($package);

        $current = $this->api->get("mcu-packages/{$package}")->array();
        $data = $request->validate([
            ...$this->packageRules($this->codes->codesExcept($current['code'] ?? null)),
            ...self::ADDON_RULES,
        ], self::ADDON_MESSAGES);

        $oldTreadmill = McuPackageAddon::pricesFor($package)['treadmill'];
        $previousOwnerId = McuPackageAddon::formDataFor($package)['ownerCompanyId'];
        $response = $this->api->patch("mcu-packages/{$package}", $this->castNumbers($this->withoutAddons($data)));
        $this->saveAddons($package, $data);
        $this->assignOwner($package, $data, $previousOwnerId);

        $subject = trim(($data['code'] ?? $current['code'] ?? '#'.$package).' · '.($data['name'] ?? $current['name'] ?? ''), ' ·');
        $reason = $data['changeReason'] ?? null;
        $recorder->record(PriceChangeType::Package, $subject, $current['price'] ?? null, $data['price'] ?? null, $reason, $package);
        $recorder->record(PriceChangeType::Treadmill, $subject, $oldTreadmill, McuPackageAddon::pricesFor($package)['treadmill'], $reason, $package);
        Inertia::flash('success', $response->message ?: 'Paket MCU berhasil diperbarui.');

        return to_route('cms.mcu-packages.show', $package);
    }

    /**
     * PUT /api/v1/mcu-packages/{id}/examinations — sinkronisasi checklist item.
     * Centang Visus (item checklist milik CMS) disimpan lokal bersama checklist.
     */
    public function syncExaminations(Request $request, int $package): RedirectResponse
    {
        $this->abortIfArchived($package);

        $data = $request->validate([
            'examinationIds' => ['present', 'array'],
            'examinationIds.*' => ['integer'],
            'visusEnabled' => ['sometimes', 'boolean'],
            'changeReason' => ['nullable', 'string', 'max:255'],
        ]);

        $response = $this->api->put("mcu-packages/{$package}/examinations", $this->castNumbers($this->withoutAddons($data)));

        if (array_key_exists('visusEnabled', $data)) {
            McuPackageAddon::setVisus($package, (bool) $data['visusEnabled']);
        }

        Inertia::flash('success', $response->message ?: 'Checklist pemeriksaan diperbarui.');

        return to_route('cms.mcu-packages.show', $package);
    }

    /**
     * PATCH /api/v1/mcu-packages/{id}/status
     */
    public function updateStatus(Request $request, int $package): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(self::STATUSES)]]);

        $response = $this->api->patch("mcu-packages/{$package}/status", $data);
        Inertia::flash('success', $response->message ?: 'Status paket diperbarui.');

        return back();
    }

    /**
     * Hapus paket dari CMS. Backend belum menyediakan DELETE paket, jadi paket dinonaktifkan
     * (PATCH status INACTIVE) lalu disembunyikan dari daftar, pilihan pendaftaran, dan kontrak perusahaan.
     */
    public function destroy(int $package, ApiSession $session): RedirectResponse
    {
        $this->abortIfArchived($package);

        $current = $this->api->get("mcu-packages/{$package}")->array();

        if (($current['status'] ?? null) !== 'INACTIVE') {
            $this->api->patch("mcu-packages/{$package}/status", ['status' => 'INACTIVE']);
        }

        ArchivedMcuPackage::query()->create([
            'mcu_package_id' => $package,
            'code' => $current['code'] ?? null,
            'name' => $current['name'] ?? null,
            'archived_by' => $session->name('cms'),
        ]);

        Inertia::flash('success', 'Paket '.($current['name'] ?? '#'.$package).' dihapus.');

        return to_route('cms.mcu-packages.index');
    }

    /**
     * Sembunyikan paket yang sudah dihapus dari satu halaman daftar.
     *
     * @param  array{items: array<int, array<string, mixed>>, meta: array<string, mixed>}  $page
     * @return array{items: array<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    public static function withoutArchived(array $page): array
    {
        $archivedIds = ArchivedMcuPackage::packageIds();
        $items = array_values(array_filter($page['items'], fn (array $row) => ! in_array((int) ($row['id'] ?? 0), $archivedIds, true)));
        $hidden = count($page['items']) - count($items);

        if ($hidden > 0 && isset($page['meta']['total'])) {
            $page['meta']['total'] = max(0, (int) $page['meta']['total'] - $hidden);
        }

        return [...$page, 'items' => $items];
    }

    private function abortIfArchived(int $package): void
    {
        abort_if(ArchivedMcuPackage::isArchived($package), 404, 'Paket MCU ini sudah dihapus.');
    }

    /**
     * Bentuk respons riwayat harga tidak dijelaskan di OpenAPI: bisa berupa daftar,
     * atau objek berisi daftar (mis. {"priceHistories": [...], "versions": [...]}).
     * Halaman detail selalu menerima daftar baris.
     *
     * @param  array<int|string, mixed>  $response
     * @return array<int, array<string, mixed>>
     */
    public static function priceHistoryRows(array $response): array
    {
        if (array_is_list($response)) {
            return array_values(array_filter($response, 'is_array'));
        }

        foreach (['priceHistories', 'histories', 'priceHistory', 'items', 'data', 'rows'] as $key) {
            if (isset($response[$key]) && is_array($response[$key]) && array_is_list($response[$key])) {
                return array_values(array_filter($response[$key], 'is_array'));
            }
        }

        return [];
    }

    /**
     * Pengaturan tambahan tidak dikirim ke backend MEIDAC.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withoutAddons(array $data): array
    {
        return array_diff_key($data, self::ADDON_RULES);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveAddons(int $packageId, array $data): void
    {
        $treadmillEnabled = (bool) ($data['treadmillEnabled'] ?? false);

        McuPackageAddon::query()->updateOrCreate(['mcu_package_id' => $packageId], [
            'treadmill_enabled' => $treadmillEnabled,
            'treadmill_price' => $treadmillEnabled ? (float) $data['treadmillPrice'] : null,
            // Saat ubah paket, Visus disimpan bersama checklist (syncExaminations), bukan di sini.
            ...(array_key_exists('visusEnabled', $data) ? ['visus_enabled' => (bool) $data['visusEnabled'], 'visus_price' => null] : []),
            ...(array_key_exists('isGeneral', $data) ? ['is_general' => (bool) $data['isGeneral'] && empty($data['ownerCompanyId'])] : []),
            ...(array_key_exists('ownerCompanyId', $data) ? [
                'owner_company_id' => $data['ownerCompanyId'] ?: null,
                'owner_company_name' => $data['ownerCompanyId'] ? ($this->companyOptions()[(int) $data['ownerCompanyId']] ?? null) : null,
            ] : []),
        ]);
    }

    /**
     * Paket khusus perusahaan langsung masuk kontrak paket perusahaan pemiliknya (harga kontrak = harga paket).
     * Bila pemilik diganti, paket dilepas dari kontrak perusahaan sebelumnya.
     *
     * @param  array<string, mixed>  $data
     */
    private function assignOwner(int $packageId, array $data, ?int $previousOwnerId): void
    {
        if (! array_key_exists('ownerCompanyId', $data)) {
            return;
        }

        $ownerId = $data['ownerCompanyId'] ? (int) $data['ownerCompanyId'] : null;

        // Lepas dari kontrak pemilik lama. Pemilik yang sudah dihapus dilewati (perusahaannya nonaktif),
        // dan kegagalan di sini tidak menggagalkan penyimpanan paket.
        if ($previousOwnerId !== null && $previousOwnerId !== $ownerId && ! ArchivedCompany::isArchived($previousOwnerId)) {
            rescue(function () use ($previousOwnerId, $packageId) {
                $rows = array_values(array_filter($this->contractRows($previousOwnerId), fn (array $row) => $row['mcuPackageId'] !== $packageId));
                $this->api->put("companies/{$previousOwnerId}/mcu-packages", ['packages' => $rows]);
            }, null, false);
        }

        if ($ownerId === null) {
            return;
        }

        $rows = $this->contractRows($ownerId);

        if (! collect($rows)->contains('mcuPackageId', $packageId)) {
            $rows[] = ['mcuPackageId' => $packageId, 'customPrice' => (float) ($data['price'] ?? 0), 'status' => 'ACTIVE'];
            $this->api->put("companies/{$ownerId}/mcu-packages", ['packages' => $rows]);
        }
    }

    /**
     * Kontrak paket perusahaan saat ini, dalam bentuk payload PUT /companies/{id}/mcu-packages.
     *
     * @return array<int, array{mcuPackageId: int, customPrice: float|null, packageCodeAlias?: string|null, status: string, effectiveFrom?: string|null, effectiveUntil?: string|null}>
     */
    private function contractRows(int $companyId): array
    {
        $rows = rescue(fn () => $this->api->get("companies/{$companyId}/mcu-packages")->array(), [], false);

        $archivedIds = ArchivedMcuPackage::packageIds();

        $mapped = array_values(array_map(fn (array $row) => array_filter([
            'mcuPackageId' => (int) ($row['mcuPackageId'] ?? $row['mcuPackage']['id'] ?? $row['package']['id'] ?? 0),
            'customPrice' => isset($row['customPrice']) ? (float) $row['customPrice'] : null,
            'packageCodeAlias' => $row['packageCodeAlias'] ?? null,
            'status' => (string) ($row['status'] ?? 'ACTIVE'),
            'effectiveFrom' => isset($row['effectiveFrom']) ? substr((string) $row['effectiveFrom'], 0, 10) : null,
            'effectiveUntil' => isset($row['effectiveUntil']) ? substr((string) $row['effectiveUntil'], 0, 10) : null,
        ], fn ($value, string $key) => $value !== null || $key === 'customPrice', ARRAY_FILTER_USE_BOTH), array_filter($rows, 'is_array')));

        // Baris tanpa paket atau paket yang sudah dihapus ditolak backend ("paket MCU tidak ditemukan").
        return array_values(array_filter($mapped, fn (array $row) => $row['mcuPackageId'] > 0 && ! in_array($row['mcuPackageId'], $archivedIds, true)));
    }

    /**
     * Daftar perusahaan untuk pilihan pemilik paket.
     *
     * @return array<int, string>
     */
    private function companyOptions(): array
    {
        return once(fn () => collect(ArchivedCompany::withoutArchived(rescue(fn () => $this->api->cachedGet('companies', ['limit' => 100])->array(), [], false)))
            ->filter(fn ($company) => is_array($company) && isset($company['id']))
            ->mapWithKeys(fn (array $company) => [(int) $company['id'] => (string) ($company['name'] ?? 'Perusahaan #'.$company['id'])])
            ->all());
    }

    /**
     * Form HTML mengirim angka sebagai teks; backend mengharapkan tipe angka.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function castNumbers(array $data): array
    {
        if (array_key_exists('price', $data)) {
            $data['price'] = (float) $data['price'];
        }

        if (array_key_exists('examinationIds', $data)) {
            $data['examinationIds'] = array_map('intval', $data['examinationIds'] ?? []);
        }

        return $data;
    }

    /**
     * @param  array<int, string>  $usedCodes
     * @return array<string, array<int, mixed>>
     */
    private function packageRules(array $usedCodes): array
    {
        return [
            'code' => CodeGenerator::uniqueRule($usedCodes, 'Kode paket sudah terpakai. Gunakan kode lain.'),
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'status' => ['required', Rule::in(self::STATUSES)],
            'changeReason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
