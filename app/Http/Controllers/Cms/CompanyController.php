<?php

namespace App\Http\Controllers\Cms;

use App\Enums\InvoiceStatus;
use App\Enums\PriceChangeType;
use App\Models\ArchivedCompany;
use App\Models\CompanyInvoice;
use App\Models\McuPackageAddon;
use App\Services\Billing\PriceChangeRecorder;
use App\Services\Meidac\CodeGenerator;
use App\Services\Meidac\CompanyCodeGenerator;
use App\Services\Meidac\MeidacApi;
use App\Services\Meidac\MeidacApiException;
use App\Support\ApiSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master perusahaan mitra + penetapan paket MCU perusahaan.
 */
class CompanyController extends CmsController
{
    private const STATUSES = ['ACTIVE', 'INACTIVE', 'EXPIRED'];

    private const COOPERATION_TYPES = ['MOU', 'NON_MOU'];

    public function __construct(MeidacApi $api, private readonly CompanyCodeGenerator $codes)
    {
        parent::__construct($api);
    }

    /**
     * GET /api/v1/companies
     */
    public function index(Request $request): Response
    {
        $filters = $this->filters($request, ['search', 'status', 'cooperationType', 'page']);

        $page = $this->api->get('companies', [...$filters, 'limit' => self::PER_PAGE])->paginated();
        $visible = ArchivedCompany::withoutArchived($page['items']);
        $page['meta']['total'] = max(0, (int) ($page['meta']['total'] ?? count($page['items'])) - (count($page['items']) - count($visible)));
        $page['items'] = $visible;

        return Inertia::render('cms/companies/index', [
            'companies' => $page,
            'filters' => $filters,
        ]);
    }

    public function create(): Response
    {
        $existingCodes = $this->codes->existingCodes();

        return Inertia::render('cms/companies/form', [
            'company' => null,
            'suggestedCode' => $this->codes->next($existingCodes),
            'usedCodes' => $existingCodes,
        ]);
    }

    /**
     * POST /api/v1/companies
     */
    public function store(Request $request): RedirectResponse
    {
        $response = $this->api->post('companies', $this->validated($request, $this->codes->existingCodes()));
        Inertia::flash('success', $response->message ?: 'Perusahaan berhasil ditambahkan.');

        $id = $response->array()['id'] ?? null;

        return $id ? to_route('cms.companies.show', $id) : to_route('cms.companies.index');
    }

    /**
     * GET /api/v1/companies/{id} + GET /api/v1/companies/{id}/mcu-packages
     */
    public function show(int $company): Response
    {
        $this->abortIfArchived($company);

        // Dua request dijalankan paralel agar halaman tidak menunggu dua kali.
        $responses = $this->api->getMany([
            'company' => "companies/{$company}",
            'packages' => "companies/{$company}/mcu-packages",
        ]);

        foreach ($responses as $response) {
            if ($response instanceof MeidacApiException) {
                throw $response;
            }
        }

        return Inertia::render('cms/companies/show', [
            'company' => $responses['company']->array(),
            'companyPackages' => $responses['packages']->array(),
            // Paket khusus milik perusahaan lain tidak bisa dipilih.
            'availablePackages' => Inertia::defer(function () use ($company) {
                $ownedByOthers = McuPackageAddon::packageIdsOwnedByOthers($company);
                $packages = rescue(
                    fn () => McuPackageController::withoutArchived(['items' => $this->api->cachedGet('mcu-packages', ['status' => 'ACTIVE', 'limit' => 100])->array(), 'meta' => []])['items'],
                    [],
                    false,
                );

                return array_values(array_filter($packages, fn (array $package) => ! in_array((int) ($package['id'] ?? 0), $ownedByOthers, true)));
            }),
        ]);
    }

    public function edit(int $company): Response
    {
        $this->abortIfArchived($company);

        $current = $this->api->get("companies/{$company}")->array();

        return Inertia::render('cms/companies/form', [
            'company' => $current,
            'suggestedCode' => null,
            'usedCodes' => $this->codes->codesExcept($current['code'] ?? null),
        ]);
    }

    /**
     * PATCH /api/v1/companies/{id}
     */
    public function update(Request $request, int $company): RedirectResponse
    {
        $current = $this->api->get("companies/{$company}")->array();
        $response = $this->api->patch("companies/{$company}", $this->validated($request, $this->codes->codesExcept($current['code'] ?? null)));
        Inertia::flash('success', $response->message ?: 'Data perusahaan diperbarui.');

        return to_route('cms.companies.show', $company);
    }

    /**
     * Hapus perusahaan: backend belum punya hapus, jadi perusahaan dinonaktifkan di backend lalu
     * disembunyikan di aplikasi ini. Ditolak bila masih ada invoice yang belum lunas.
     * Kunjungan & invoice lama tidak berubah.
     */
    public function destroy(int $company, ApiSession $session): RedirectResponse
    {
        $this->abortIfArchived($company);

        $current = $this->api->get("companies/{$company}")->array();
        $name = $current['name'] ?? '#'.$company;

        $unpaid = CompanyInvoice::query()->where('company_id', $company)->where('status', InvoiceStatus::Issued)->count();

        if ($unpaid > 0) {
            Inertia::flash('error', "{$name} masih punya {$unpaid} invoice yang belum lunas. Selesaikan dulu sebelum menghapus perusahaan.");

            return to_route('cms.companies.show', $company);
        }

        if (($current['status'] ?? null) !== 'INACTIVE') {
            $this->api->patch("companies/{$company}/status", ['status' => 'INACTIVE']);
        }

        ArchivedCompany::query()->create([
            'company_id' => $company,
            'code' => $current['code'] ?? null,
            'name' => $current['name'] ?? null,
            'archived_by' => $session->name('cms'),
        ]);

        // Pasien yang masih terhubung perlu dirapikan agar paket kontrak perusahaan baru muncul untuk mereka.
        $linked = (int) rescue(fn () => $this->api->get('cms/patients', ['companyId' => $company, 'limit' => 1])->paginated()['meta']['total'], 0, false);

        if ($linked > 0) {
            Inertia::flash('success', "Perusahaan {$name} dihapus. Masih ada {$linked} pasien yang terhubung: pindahkan ke perusahaan lain, jadikan pasien umum, atau pindahkan ke Sampah.");

            return to_route('cms.companies.archived');
        }

        Inertia::flash('success', "Perusahaan {$name} dihapus.");

        return to_route('cms.companies.index');
    }

    private function abortIfArchived(int $company): void
    {
        abort_if(ArchivedCompany::isArchived($company), 404, 'Perusahaan ini sudah dihapus.');
    }

    /**
     * PATCH /api/v1/companies/{id}/status
     */
    public function updateStatus(Request $request, int $company): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(self::STATUSES)]]);

        $response = $this->api->patch("companies/{$company}/status", $data);
        Inertia::flash('success', $response->message ?: 'Status perusahaan diperbarui.');

        return back();
    }

    /**
     * PUT /api/v1/companies/{id}/mcu-packages
     */
    public function syncPackages(Request $request, int $company, PriceChangeRecorder $recorder): RedirectResponse
    {
        $data = $request->validate([
            'packages' => ['present', 'array'],
            'packages.*.mcuPackageId' => ['required', 'integer'],
            'packages.*.customPrice' => ['nullable', 'numeric', 'min:0'],
            'packages.*.packageCodeAlias' => ['nullable', 'string', 'max:50'],
            'packages.*.status' => ['required', Rule::in(['ACTIVE', 'INACTIVE'])],
            'packages.*.effectiveFrom' => ['nullable', 'date'],
            'packages.*.effectiveUntil' => ['nullable', 'date', 'after_or_equal:packages.*.effectiveFrom'],
        ]);

        $before = collect(rescue(fn () => $this->api->get("companies/{$company}/mcu-packages")->array(), [], false))
            ->filter(fn ($row) => is_array($row))
            ->keyBy(fn (array $row) => (int) ($row['mcuPackageId'] ?? $row['mcuPackage']['id'] ?? $row['package']['id'] ?? 0));

        $response = $this->api->put("companies/{$company}/mcu-packages", $data);

        $companyName = rescue(fn () => $this->api->get("companies/{$company}")->array()['name'] ?? null, null, false) ?? 'Perusahaan #'.$company;

        foreach ($data['packages'] as $row) {
            $previous = $before->get((int) $row['mcuPackageId']);

            if ($previous !== null) {
                $packageName = $previous['mcuPackage']['name'] ?? $previous['package']['name'] ?? 'Paket #'.$row['mcuPackageId'];
                $recorder->record(PriceChangeType::CompanyPackage, "{$companyName} · {$packageName}", $previous['customPrice'] ?? null, $row['customPrice'] ?? null, 'Diubah dari halaman perusahaan', (int) $row['mcuPackageId'], $company);
            }
        }
        Inertia::flash('success', $response->message ?: 'Paket MCU perusahaan berhasil disimpan.');

        return to_route('cms.companies.show', $company);
    }

    /**
     * @param  array<int, string>  $usedCodes  kode perusahaan lain yang sudah terpakai
     * @return array<string, mixed>
     */
    private function validated(Request $request, array $usedCodes): array
    {
        $data = $request->validate([
            'code' => CodeGenerator::uniqueRule($usedCodes, 'Kode perusahaan sudah terpakai. Gunakan kode lain.'),
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string'],
            'phone' => ['required', 'string', 'max:30'],
            'contactEmail' => ['required', 'email'],
            'picName' => ['nullable', 'string', 'max:255'],
            'picPhone' => ['nullable', 'string', 'max:30'],
            'cooperationType' => ['required', Rule::in(self::COOPERATION_TYPES)],
            'contractNumber' => ['nullable', 'string', 'max:100'],
            'cooperationStartDate' => ['nullable', 'date'],
            'cooperationEndDate' => ['nullable', 'date', 'after_or_equal:cooperationStartDate'],
            'cooperationNotes' => ['nullable', 'string'],
            'status' => ['required', Rule::in(self::STATUSES)],
        ]);

        return [...$data, 'code' => strtoupper(trim($data['code']))];
    }
}
